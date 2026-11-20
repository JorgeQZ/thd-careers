<?php
/**
 * WP-CLI command for migrating duplicated CV object names in GCS.
 *
 * Register this file from the VIP repository client-mu-plugins directory.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

if ( class_exists( 'WPCOM_VIP_CLI_Command' ) ) {
	class THD_CV_GCS_Migration_Base_Command extends WPCOM_VIP_CLI_Command {
		protected function thd_cleanup_memory(): void {
			if ( method_exists( $this, 'vip_inmemory_cleanup' ) ) {
				$this->vip_inmemory_cleanup();
			}
		}
	}
} else {
	class THD_CV_GCS_Migration_Base_Command {
		protected function thd_cleanup_memory(): void {
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}
	}
}

/**
 * Migrates users whose gcs_url_name points to a duplicated CV object name.
 */
class THD_CV_GCS_Migration_Command extends THD_CV_GCS_Migration_Base_Command {
	private const DEFAULT_LIMIT = 50;
	private const MAX_LIMIT     = 50;

	/**
	 * Detect duplicated user CV object names, copy each source object to a unique
	 * GCS object, and update usermeta with the new object name and media URL.
	 *
	 * ## OPTIONS
	 *
	 * [--list]
	 * : Print duplicated user CV records without copying or updating data.
	 *
	 * [--dry-run]
	 * : Preview the first pending batch or selected users.
	 *
	 * [--execute]
	 * : Copy the GCS object and update cv_gcs_url and gcs_url_name.
	 *
	 * [--limit=<number>]
	 * : Records to process. Default: 50. Maximum: 50.
	 *
	 * [--offset=<number>]
	 * : Offset for list/dry-run only. Ignored for execute to avoid skipping rows.
	 *
	 * [--users=<ids>]
	 * : Comma-separated user IDs. Ignores limit and offset.
	 *
	 * ## EXAMPLES
	 *
	 *     wp carreras migrate-cv --list --limit=50 --offset=0
	 *     wp carreras migrate-cv --dry-run --limit=50
	 *     wp carreras migrate-cv --execute --limit=50
	 *     wp carreras migrate-cv --execute --users=1,36,37
	 *
	 * @when after_wp_load
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		global $wpdb;

		$modes = array_filter(
			[
				'list'    => (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'list', false ),
				'dry-run' => (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false ),
				'execute' => (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false ),
			]
		);

		if ( count( $modes ) > 1 ) {
			WP_CLI::error( 'Use solo un modo: --list, --dry-run o --execute.' );
		}

		$mode = key( $modes ) ?: 'dry-run';
		if ( 'dry-run' === $mode && empty( $modes ) ) {
			WP_CLI::warning( 'No se indico modo. Se ejecuta --dry-run por defecto.' );
		}

		$limit     = max( 1, min( self::MAX_LIMIT, absint( $assoc_args['limit'] ?? self::DEFAULT_LIMIT ) ) );
		$offset    = max( 0, absint( $assoc_args['offset'] ?? 0 ) );
		$user_ids  = $this->parse_user_ids( (string) ( $assoc_args['users'] ?? '' ) );
		$all_rows  = $this->get_duplicate_user_rows();
		$rows      = $this->select_rows( $all_rows, $user_ids, $limit, 'execute' === $mode ? 0 : $offset );
		$next_hint = 'execute' === $mode ? 0 : $offset + count( $rows );

		if ( 'execute' === $mode && $offset > 0 && empty( $user_ids ) ) {
			WP_CLI::warning( 'En --execute se ignora --offset para evitar saltar usuarios mientras cambia el conjunto de duplicados.' );
		}

		WP_CLI::log( 'Candidatos duplicados totales: ' . count( $all_rows ) );
		WP_CLI::log( 'Filas en esta ejecucion: ' . count( $rows ) );
		WP_CLI::log( 'Columnas: user_id | email | old_gcs_url_name | source_bucket | source_object | source_generation | new_gcs_url_name' );

		if ( empty( $rows ) ) {
			WP_CLI::success( 'No hay candidatos para procesar.' );
			return;
		}

		if ( 'list' === $mode || 'dry-run' === $mode ) {
			foreach ( $rows as $item ) {
				$this->print_row( $item );
			}

			if ( 'list' === $mode ) {
				WP_CLI::log( 'Siguiente offset sugerido para listado: ' . $next_hint );
				WP_CLI::success( 'Listado completado. Sin cambios aplicados.' );
			} else {
				WP_CLI::success( 'Dry-run completado. No se copio nada en GCS ni se actualizo la base de datos.' );
			}
			return;
		}

		$destination_bucket = $this->get_env( 'CARRERAS_BUCKET_NAME' );
		$access_token       = $this->get_access_token();
		$table              = $wpdb->prefix . 'usermeta';
		$updated            = 0;
		$errors             = 0;

		foreach ( $rows as $item ) {
			$row      = $item['row'];
			$parsed   = $item['parsed'];
			$new_name = $this->new_object_name( $row );

			try {
				$resource = $this->rewrite_object(
					$parsed['bucket'],
					$parsed['object_name'],
					$parsed['generation'],
					$destination_bucket,
					$new_name,
					$access_token
				);

				$new_generation = (string) $resource['generation'];
				$new_url        = $this->download_url( $destination_bucket, $new_name, $new_generation );

				$url_updated = $wpdb->update(
					$table,
					[ 'meta_value' => esc_url_raw( $new_url ) ],
					[ 'umeta_id' => (int) $row->cv_umeta_id ],
					[ '%s' ],
					[ '%d' ]
				);

				if ( false === $url_updated ) {
					throw new RuntimeException( 'No se pudo actualizar cv_gcs_url.' );
				}

				$name_updated = $wpdb->update(
					$table,
					[ 'meta_value' => sanitize_text_field( $new_name ) ],
					[ 'umeta_id' => (int) $row->name_umeta_id ],
					[ '%s' ],
					[ '%d' ]
				);

				if ( false === $name_updated ) {
					throw new RuntimeException( 'No se pudo actualizar gcs_url_name.' );
				}

				$updated++;
				$this->thd_cleanup_memory();

				WP_CLI::log( "OK | user_id={$row->user_id} | new_gcs_url_name={$new_name} | new_cv_gcs_url={$new_url}" );
			} catch ( Throwable $e ) {
				$errors++;
				WP_CLI::warning( "ERROR | user_id={$row->user_id} | " . $e->getMessage() );
			}
		}

		WP_CLI::log( "Actualizados: {$updated}" );
		WP_CLI::log( "Errores: {$errors}" );
		WP_CLI::log( 'Para continuar, vuelva a ejecutar --execute --limit=' . $limit . ' --offset=0 hasta que no haya candidatos.' );

		if ( $errors > 0 ) {
			WP_CLI::warning( 'La migracion termino con errores. Revise los mensajes anteriores.' );
			return;
		}

		WP_CLI::success( 'Migracion completada para este lote.' );
	}

	private function parse_user_ids( string $users_raw ): array {
		if ( '' === trim( $users_raw ) ) {
			return [];
		}

		return array_values(
			array_unique(
				array_filter(
					array_map( 'absint', explode( ',', $users_raw ) )
				)
			)
		);
	}

	private function get_env( string $key ): string {
		if ( function_exists( 'vip_get_env_var' ) ) {
			$value = vip_get_env_var( $key, '' );
			if ( is_string( $value ) && '' !== $value ) {
				return $value;
			}
		}

		if ( defined( $key ) && is_string( constant( $key ) ) && '' !== constant( $key ) ) {
			return constant( $key );
		}

		$value = getenv( $key );
		if ( is_string( $value ) && '' !== $value ) {
			return $value;
		}

		throw new RuntimeException( 'Falta la variable requerida: ' . $key );
	}

	private function get_access_token(): string {
		static $token = '';

		if ( '' !== $token ) {
			return $token;
		}

		$client_email = $this->get_env( 'CARRERAS_CLIENT_EMAIL' );
		$private_key  = str_replace( [ "\\r\\n", "\\n", "\\r" ], "\n", $this->get_env( 'CARRERAS_PRIVATE_KEY' ) );
		$issued_at    = time();
		$expires_at   = $issued_at + HOUR_IN_SECONDS;

		$header  = [ 'alg' => 'RS256', 'typ' => 'JWT' ];
		$payload = [
			'iss'   => $client_email,
			'scope' => 'https://www.googleapis.com/auth/devstorage.read_write',
			'aud'   => 'https://oauth2.googleapis.com/token',
			'iat'   => $issued_at,
			'exp'   => $expires_at,
		];

		$message = $this->base64url_encode( wp_json_encode( $header, JSON_THROW_ON_ERROR ) )
			. '.'
			. $this->base64url_encode( wp_json_encode( $payload, JSON_THROW_ON_ERROR ) );

		$key = openssl_pkey_get_private( trim( $private_key ) );
		if ( ! $key ) {
			throw new RuntimeException( 'No se pudo cargar CARRERAS_PRIVATE_KEY.' );
		}

		$signature = '';
		if ( ! openssl_sign( $message, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
			throw new RuntimeException( 'No se pudo firmar el JWT.' );
		}

		$response = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			[
				'timeout' => 60,
				'body'    => [
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $message . '.' . $this->base64url_encode( $signature ),
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			throw new RuntimeException( 'Error OAuth: ' . $response->get_error_message() );
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $decoded ) || empty( $decoded['access_token'] ) ) {
			throw new RuntimeException( 'Google OAuth no devolvio access_token. HTTP ' . $code );
		}

		$token = (string) $decoded['access_token'];
		return $token;
	}

	private function base64url_encode( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	private function get_duplicate_user_rows(): array {
		global $wpdb;

		$table = $wpdb->prefix . 'usermeta';
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT cv.umeta_id AS cv_umeta_id,
						cv.user_id,
						cv.meta_value AS cv_gcs_url,
						name.umeta_id AS name_umeta_id,
						name.meta_value AS gcs_url_name,
						users.user_email
				 FROM {$table} cv
				 INNER JOIN {$table} name
					ON name.user_id = cv.user_id
				   AND name.meta_key = %s
				   AND name.meta_value <> ''
				 INNER JOIN {$wpdb->users} users
					ON users.ID = cv.user_id
				 WHERE cv.meta_key = %s
				   AND cv.meta_value LIKE %s
				   AND cv.meta_value LIKE %s
				 ORDER BY name.meta_value ASC, cv.user_id ASC",
				'gcs_url_name',
				'cv_gcs_url',
				'%storage.googleapis.com%',
				'%generation=%'
			)
		);

		$parsed_rows = [];
		$counts      = [];

		foreach ( $rows as $row ) {
			try {
				$parsed = $this->parse_gcs_url( (string) $row->cv_gcs_url );
			} catch ( Throwable $e ) {
				WP_CLI::warning( "user_id={$row->user_id}: cv_gcs_url invalida, se omite. " . $e->getMessage() );
				continue;
			}

			$name          = (string) $row->gcs_url_name;
			$counts[ $name ] = ( $counts[ $name ] ?? 0 ) + 1;
			$parsed_rows[] = [
				'row'    => $row,
				'parsed' => $parsed,
			];
		}

		return array_values(
			array_filter(
				$parsed_rows,
				static fn( array $item ): bool => ( $counts[ (string) $item['row']->gcs_url_name ] ?? 0 ) > 1
			)
		);
	}

	private function select_rows( array $rows, array $user_ids, int $limit, int $offset ): array {
		if ( ! empty( $user_ids ) ) {
			return array_values(
				array_filter(
					$rows,
					static fn( array $item ): bool => in_array( (int) $item['row']->user_id, $user_ids, true )
				)
			);
		}

		return array_slice( $rows, $offset, $limit );
	}

	private function parse_gcs_url( string $url ): array {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || 'storage.googleapis.com' !== $parts['host'] ) {
			throw new InvalidArgumentException( 'La URL no pertenece a storage.googleapis.com.' );
		}

		$path          = trim( $parts['path'] ?? '', '/' );
		$segments      = '' === $path ? [] : explode( '/', $path );
		$bucket_index  = array_search( 'b', $segments, true );
		$object_index  = array_search( 'o', $segments, true );
		$has_gcs_shape = false !== $bucket_index
			&& false !== $object_index
			&& ! empty( $segments[ $bucket_index + 1 ] )
			&& isset( $segments[ $object_index + 1 ] );

		if ( ! $has_gcs_shape ) {
			throw new InvalidArgumentException( 'La URL GCS no tiene bucket u object_name valido.' );
		}

		parse_str( $parts['query'] ?? '', $query );
		if ( empty( $query['generation'] ) ) {
			throw new InvalidArgumentException( 'La URL GCS no incluye generation.' );
		}

		return [
			'bucket'      => rawurldecode( (string) $segments[ $bucket_index + 1 ] ),
			'object_name' => rawurldecode( implode( '/', array_slice( $segments, $object_index + 1 ) ) ),
			'generation'  => sanitize_text_field( (string) $query['generation'] ),
		];
	}

	private function new_object_name( object $row ): string {
		$source_name = basename( str_replace( '\\', '/', (string) $row->gcs_url_name ) );
		$source_name = sanitize_file_name( $source_name );
		$source_name = '' !== $source_name ? $source_name : 'cv';

		return time() . '-' . wp_generate_uuid4() . '-' . (int) $row->user_id . '-' . $source_name;
	}

	private function download_url( string $bucket, string $object_name, string $generation ): string {
		return 'https://storage.googleapis.com/download/storage/v1/b/'
			. rawurlencode( $bucket )
			. '/o/'
			. rawurlencode( $object_name )
			. '?generation='
			. rawurlencode( $generation )
			. '&alt=media';
	}

	private function rewrite_object(
		string $source_bucket,
		string $source_object,
		string $source_generation,
		string $destination_bucket,
		string $destination_object,
		string $access_token
	): array {
		$rewrite_token = '';
		$last_response = [];

		do {
			$query = [ 'sourceGeneration' => $source_generation ];
			if ( '' !== $rewrite_token ) {
				$query['rewriteToken'] = $rewrite_token;
			}

			$url = add_query_arg(
				$query,
				'https://storage.googleapis.com/storage/v1/b/'
				. rawurlencode( $source_bucket )
				. '/o/'
				. rawurlencode( $source_object )
				. '/rewriteTo/b/'
				. rawurlencode( $destination_bucket )
				. '/o/'
				. rawurlencode( $destination_object )
			);

			$response = wp_remote_post(
				$url,
				[
					'timeout' => 120,
					'headers' => [
						'Authorization' => 'Bearer ' . $access_token,
						'Content-Type'  => 'application/json',
					],
					'body'    => '{}',
				]
			);

			if ( is_wp_error( $response ) ) {
				throw new RuntimeException( 'Error al copiar en GCS: ' . $response->get_error_message() );
			}

			$code    = (int) wp_remote_retrieve_response_code( $response );
			$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( $code < 200 || $code >= 300 || ! is_array( $decoded ) ) {
				throw new RuntimeException( 'GCS rewriteTo fallo. HTTP ' . $code );
			}

			$last_response = $decoded;
			$rewrite_token = isset( $decoded['rewriteToken'] ) ? (string) $decoded['rewriteToken'] : '';
		} while ( empty( $last_response['done'] ) );

		if ( empty( $last_response['resource']['generation'] ) || empty( $last_response['resource']['name'] ) ) {
			throw new RuntimeException( 'GCS no devolvio name/generation del nuevo objeto.' );
		}

		return $last_response['resource'];
	}

	private function print_row( array $item ): void {
		$row      = $item['row'];
		$parsed   = $item['parsed'];
		$new_name = $this->new_object_name( $row );

		WP_CLI::log(
			implode(
				' | ',
				[
					'user_id=' . $row->user_id,
					'email=' . $row->user_email,
					'old_gcs_url_name=' . $row->gcs_url_name,
					'source_bucket=' . $parsed['bucket'],
					'source_object=' . $parsed['object_name'],
					'source_generation=' . $parsed['generation'],
					'new_gcs_url_name_sample=' . $new_name,
				]
			)
		);
	}
}

WP_CLI::add_command( 'carreras migrate-cv', 'THD_CV_GCS_Migration_Command' );
