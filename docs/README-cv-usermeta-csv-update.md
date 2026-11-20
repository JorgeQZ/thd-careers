# Actualizacion de usermeta de CVs desde CSV

Este flujo reemplaza las sentencias `UPDATE wp_usermeta ...` por un comando WP-CLI desplegado en `client-mu-plugins`. No usa `wp eval`, no ejecuta SQL crudo y por defecto corre en dry-run.

## Archivos

```text
wp-content/client-mu-plugins/cli-update-cv-usermeta-from-csv.php
wp-content/client-mu-plugins/thd-cv-migration/data/cv-usermeta-updates.csv
```

CSV esperado:

```csv
user_id,gcs_url_name,cv_gcs_url
29296,Avi_osc_CV83623hd862395345.pdf,https://storage.googleapis.com/download/storage/v1/b/thdmx-bucket-prod-careers-docs/o/Avi_osc_CV83623hd862395345.pdf?generation=1783986853062284&alt=media
```

## Validar sin actualizar

```bash
vip @APP.ENV -- wp --url=SITE_URL carreras update-cv-usermeta wp-content/client-mu-plugins/thd-cv-migration/data/cv-usermeta-updates.csv
```

Tambien se puede escribir explicitamente:

```bash
vip @APP.ENV -- wp --url=SITE_URL carreras update-cv-usermeta wp-content/client-mu-plugins/thd-cv-migration/data/cv-usermeta-updates.csv --dry-run
```

Nota: `--dry-run` no es obligatorio; si no se indica `--execute`, el comando no modifica la base de datos.

## Ejecutar cambios

```bash
vip @APP.ENV -- wp --url=SITE_URL carreras update-cv-usermeta wp-content/client-mu-plugins/thd-cv-migration/data/cv-usermeta-updates.csv --execute
```

## Ejecutar por lote

```bash
vip @APP.ENV -- wp --url=SITE_URL carreras update-cv-usermeta wp-content/client-mu-plugins/thd-cv-migration/data/cv-usermeta-updates.csv --limit=25 --offset=0
vip @APP.ENV -- wp --url=SITE_URL carreras update-cv-usermeta wp-content/client-mu-plugins/thd-cv-migration/data/cv-usermeta-updates.csv --limit=25 --offset=0 --execute
```

Subir `--offset` solo despues de confirmar el dry-run del lote anterior.

## Comportamiento

- Identifica cada fila por `user_id`.
- Actualiza solamente los metas existentes `gcs_url_name` y `cv_gcs_url`.
- Usa `metadata_exists()`, `get_user_meta()` y `update_user_meta()` para respetar invalidacion de cache.
- No crea usermeta faltante; lo reporta como `MISSING`.
- Si el valor actual ya coincide, lo reporta como `SAME`.
- Sin `--execute`, solo imprime lo que cambiaria.
- Tambien acepta `--file=wp-content/client-mu-plugins/thd-cv-migration/data/cv-usermeta-updates.csv` si prefieren no usar el argumento posicional.

## Limpieza

El CSV contiene datos sensibles. Despues de completar la migracion, removerlo del repositorio y purgarlo del historial de git para que no quede almacenado permanentemente.
