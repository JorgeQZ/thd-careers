/*
  Consultas de verificacion despues de ejecutar:
  wp carreras migrate-cv

  El entorno local observado usa prefijo thd_.
  Si cambia el prefijo de tablas, reemplazar thd_usermeta,
  thd_users, thd_posts y thd_postmeta.
*/

/*
  1. No deberian quedar gcs_url_name duplicados en usuarios.
*/
SELECT
  meta_value AS gcs_url_name,
  COUNT(*) AS total
FROM thd_usermeta
WHERE meta_key = 'gcs_url_name'
  AND meta_value <> ''
GROUP BY meta_value
HAVING COUNT(*) > 1
ORDER BY total DESC;

/*
  2. Revisar usuarios con CV y URL actual.
*/
SELECT
  u.ID AS user_id,
  u.user_email,
  MAX(CASE WHEN um.meta_key = 'gcs_url_name' THEN um.meta_value END) AS gcs_url_name,
  MAX(CASE WHEN um.meta_key = 'cv_gcs_url' THEN um.meta_value END) AS cv_gcs_url
FROM thd_users u
INNER JOIN thd_usermeta um
  ON um.user_id = u.ID
  AND um.meta_key IN ('gcs_url_name', 'cv_gcs_url')
GROUP BY
  u.ID,
  u.user_email
HAVING cv_gcs_url IS NOT NULL
ORDER BY u.ID ASC;

/*
  3. Revisar postulaciones historicas con nombre_de_cv duplicado.
  El comando principal no modifica postmeta; esta consulta indica si hay
  referencias de postulaciones que requieren tratamiento aparte.
*/
SELECT
  pm.meta_value AS nombre_de_cv,
  COUNT(*) AS total
FROM thd_postmeta pm
INNER JOIN thd_posts p
  ON p.ID = pm.post_id
WHERE pm.meta_key = 'nombre_de_cv'
  AND pm.meta_value <> ''
  AND p.post_status NOT IN ('trash', 'auto-draft')
GROUP BY pm.meta_value
HAVING COUNT(*) > 1
ORDER BY total DESC;

/*
  4. Revisar que los usuarios migrados tengan URL GCS con generation.
*/
SELECT
  u.ID AS user_id,
  u.user_email,
  name.meta_value AS gcs_url_name,
  cv.meta_value AS cv_gcs_url
FROM thd_users u
INNER JOIN thd_usermeta name
  ON name.user_id = u.ID
  AND name.meta_key = 'gcs_url_name'
  AND name.meta_value <> ''
INNER JOIN thd_usermeta cv
  ON cv.user_id = u.ID
  AND cv.meta_key = 'cv_gcs_url'
WHERE cv.meta_value NOT LIKE '%storage.googleapis.com%'
   OR cv.meta_value NOT LIKE '%generation=%'
ORDER BY u.ID ASC;
