# Migracion de CVs duplicados en GCS

Este flujo corrige usuarios cuyo `gcs_url_name` esta duplicado. El comando copia el objeto real indicado por `cv_gcs_url`, usando su `generation`, crea un objeto nuevo con nombre unico y actualiza `cv_gcs_url` y `gcs_url_name` en `usermeta`.

## Archivo

```text
client-mu-plugins/cli-migrate-cv-gcs.php
```

Debe desplegarse via GitHub en el repo VIP. No se ejecuta con `wp eval-file`.

## Variables requeridas

```text
CARRERAS_CLIENT_EMAIL
CARRERAS_PRIVATE_KEY
CARRERAS_BUCKET_NAME
```

## Ver candidatos

```bash
vip @APP.ENV -- wp --url=SITE_URL carreras migrate-cv --list --limit=50 --offset=0
```

## Simular primer lote pendiente

```bash
vip @APP.ENV -- wp --url=SITE_URL carreras migrate-cv --dry-run --limit=50
```

## Ejecutar primer lote pendiente

```bash
vip @APP.ENV -- wp --url=SITE_URL carreras migrate-cv --execute --limit=50
```

Para continuar, repetir el mismo comando con `--offset=0` hasta que `--list` ya no muestre duplicados. No incrementar `--offset` durante `--execute`, porque el conjunto de duplicados cambia despues de cada lote.

## Ejecutar usuarios especificos

```bash
vip @APP.ENV -- wp --url=SITE_URL carreras migrate-cv --dry-run --users=1,36,37
vip @APP.ENV -- wp --url=SITE_URL carreras migrate-cv --execute --users=1,36,37
```

## Nombre nuevo

El nuevo `gcs_url_name` queda plano, sin carpeta, para seguir siendo compatible con `obtener_url_archivo()`:

```text
{timestamp}-{uuid}-{user_id}-{archivo_original}
```

El objeto fuente se identifica desde `cv_gcs_url`, incluyendo `bucket`, `object_name` y `generation`. El objeto nuevo se crea con GCS `rewriteTo`; no se descarga el CV a WordPress y no se borran objetos viejos.

## Verificacion

Usar:

```text
docs/04_verificar_resultado.sql
```

La primera consulta no debe devolver duplicados en `gcs_url_name`.

Nota: este comando actualiza los CVs guardados en `usermeta`. Las postulaciones historicas que tengan `nombre_de_cv` propio se verifican por separado en el SQL, porque viven en `postmeta`.
