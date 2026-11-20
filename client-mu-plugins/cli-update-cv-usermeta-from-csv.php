<?php
/**
 * WP-CLI command to update CV usermeta from a reviewed CSV file.
 *
 * Deploy this file in the VIP repository client-mu-plugins directory.
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

if ( class_exists( 'WPCOM_VIP_CLI_Command' ) ) {
	class THD_CV_Usermeta_CSV_Base_Command extends WPCOM_VIP_CLI_Command {
		protected function thd_cleanup_memory(): void {
			if ( method_exists( $this, 'vip_inmemory_cleanup' ) ) {
				$this->vip_inmemory_cleanup();
			}
		}
	}
} else {
	class THD_CV_Usermeta_CSV_Base_Command {
		protected function thd_cleanup_memory(): void {
			if ( function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}
	}
}

/**
 * Updates gcs_url_name and cv_gcs_url usermeta from CSV.
 */
class THD_CV_Usermeta_CSV_Command extends THD_CV_Usermeta_CSV_Base_Command {
	private const REQUIRED_COLUMNS = [
		'user_id',
		'gcs_url_name',
		'cv_gcs_url',
	];

	/**
	 * Read a CSV mapping and update CV usermeta.
	 *
	 * ## OPTIONS
	 *
	 * <csv>
	 * : CSV file with columns: user_id,gcs_url_name,cv_gcs_url.
	 *
	 * [--file=<path>]
	 * : CSV file with columns: user_id,gcs_url_name,cv_gcs_url.
	 *
	 * [--execute]
	 * : Apply updates. Without this flag the command runs as dry-run.
	 *
	 * [--dry-run]
	 * : Preview updates without modifying the database. This is the default mode.
	 *
	 * [--limit=<number>]
	 * : Maximum rows to process.
	 *
	 * [--offset=<number>]
	 * : Number of rows to skip before processing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp carreras update-cv-usermeta wp-content/client-mu-plugins/thd-cv-migration/data/cv-usermeta-updates.csv
	 *     wp carreras update-cv-usermeta wp-content/client-mu-plugins/thd-cv-migration/data/cv-usermeta-updates.csv --execute
	 *
	 * @when after_wp_load
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$file    = (string) ( $args[0] ?? WP_CLI\Utils\get_flag_value( $assoc_args, 'file', '' ) );
		$execute = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'execute', false );
		$dry_run = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$limit   = absint( WP_CLI\Utils\get_flag_value( $assoc_args, 'limit', 0 ) );
		$offset  = absint( WP_CLI\Utils\get_flag_value( $assoc_args, 'offset', 0 ) );

		if ( $execute && $dry_run ) {
			WP_CLI::error( 'Use solo un modo: --dry-run o --execute.' );
		}

		if ( '' === $file ) {
			WP_CLI::error( 'Debe indicar la ruta del CSV.' );
		}

		$rows = $this->read_csv( $file );
		if ( $offset > 0 || $limit > 0 ) {
			$rows = array_slice( $rows, $offset, $limit > 0 ? $limit : null );
		}

		if ( empty( $rows ) ) {
			WP_CLI::success( 'No hay filas para procesar.' );
			return;
		}

		$mode_label   = $execute ? 'execute' : 'dry-run';
		$updated      = 0;
		$already_same = 0;
		$missing      = 0;
		$errors       = 0;

		WP_CLI::log( 'Modo: ' . $mode_label );
		WP_CLI::log( 'Filas a procesar: ' . count( $rows ) );

		foreach ( $rows as $row_number => $row ) {
			$user_id = absint( $row['user_id'] );
			if ( $user_id <= 0 ) {
				$errors++;
				WP_CLI::warning( "Fila {$row_number}: user_id invalido." );
				continue;
			}

			$updates = [
				'gcs_url_name' => sanitize_text_field( $row['gcs_url_name'] ),
				'cv_gcs_url'   => esc_url_raw( $row['cv_gcs_url'] ),
			];

			foreach ( $updates as $meta_key => $new_value ) {
				if ( ! metadata_exists( 'user', $user_id, $meta_key ) ) {
					$missing++;
					WP_CLI::warning( "MISSING | user_id={$user_id} | meta_key={$meta_key} | no existe el usermeta; no se crea registro nuevo." );
					continue;
				}

				$current = (string) get_user_meta( $user_id, $meta_key, true );

				if ( $current === $new_value ) {
					$already_same++;
					WP_CLI::log( "SAME | user_id={$user_id} | meta_key={$meta_key}" );
					continue;
				}

				if ( ! $execute ) {
					WP_CLI::log( "DRY-RUN | user_id={$user_id} | meta_key={$meta_key} | old={$current} | new={$new_value}" );
					continue;
				}

				$result = update_user_meta( $user_id, $meta_key, $new_value, $current );

				if ( false === $result ) {
					$errors++;
					WP_CLI::warning( "ERROR | user_id={$user_id} | meta_key={$meta_key} | no se pudo actualizar el usermeta." );
					continue;
				}

				$updated++;
				WP_CLI::log( "UPDATED | user_id={$user_id} | meta_key={$meta_key}" );
			}

			$this->thd_cleanup_memory();
		}

		WP_CLI::log( 'Actualizaciones aplicadas: ' . $updated );
		WP_CLI::log( 'Sin cambio porque ya coincidian: ' . $already_same );
		WP_CLI::log( 'Usermeta faltantes: ' . $missing );
		WP_CLI::log( 'Errores: ' . $errors );

		if ( $errors > 0 || $missing > 0 ) {
			WP_CLI::warning( 'Revise los mensajes anteriores antes de continuar.' );
			return;
		}

		if ( ! $execute ) {
			WP_CLI::success( 'Dry-run completado. No se actualizo la base de datos.' );
			return;
		}

		WP_CLI::success( 'Actualizacion completada.' );
	}

	private function read_csv( string $file ): array {
		if ( ! file_exists( $file ) || ! is_readable( $file ) ) {
			WP_CLI::error( 'No se puede leer el archivo: ' . $file );
		}

		$handle = fopen( $file, 'r' );
		if ( false === $handle ) {
			WP_CLI::error( 'No se pudo abrir el archivo: ' . $file );
		}

		$headers = fgetcsv( $handle );
		if ( false === $headers ) {
			fclose( $handle );
			WP_CLI::error( 'El CSV esta vacio.' );
		}

		$headers = array_map( 'trim', $headers );
		foreach ( self::REQUIRED_COLUMNS as $required ) {
			if ( ! in_array( $required, $headers, true ) ) {
				fclose( $handle );
				WP_CLI::error( 'Falta la columna requerida: ' . $required );
			}
		}

		$rows        = [];
		$seen_users  = [];
		$line_number = 1;

		while ( false !== ( $values = fgetcsv( $handle ) ) ) {
			$line_number++;

			if ( [ null ] === $values || false === $values ) {
				continue;
			}

			$row = array_combine( $headers, array_pad( $values, count( $headers ), '' ) );
			if ( false === $row ) {
				fclose( $handle );
				WP_CLI::error( 'No se pudo leer la fila ' . $line_number . '.' );
			}

			$user_id = absint( $row['user_id'] ?? 0 );
			if ( $user_id <= 0 ) {
				fclose( $handle );
				WP_CLI::error( 'user_id invalido en fila ' . $line_number . '.' );
			}

			if ( isset( $seen_users[ $user_id ] ) ) {
				fclose( $handle );
				WP_CLI::error( 'user_id duplicado en CSV: ' . $user_id );
			}

			if ( '' === trim( (string) $row['gcs_url_name'] ) || '' === trim( (string) $row['cv_gcs_url'] ) ) {
				fclose( $handle );
				WP_CLI::error( 'gcs_url_name y cv_gcs_url son requeridos en fila ' . $line_number . '.' );
			}

			$seen_users[ $user_id ] = true;
			$rows[ $line_number ]  = [
				'user_id'      => (string) $user_id,
				'gcs_url_name' => (string) $row['gcs_url_name'],
				'cv_gcs_url'   => (string) $row['cv_gcs_url'],
			];
		}

		fclose( $handle );

		return $rows;
	}
}

WP_CLI::add_command( 'carreras update-cv-usermeta', 'THD_CV_Usermeta_CSV_Command' );
