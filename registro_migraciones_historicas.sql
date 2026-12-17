-- INGECO | Historial inicial para el respaldo SERVERMEMLA del 09/12/2026.
-- Selecciona la base donde se restauró COMPLETO el respaldo antes de ejecutar.
-- Las 15 migraciones de Archivo.zip corresponden al esquema histórico.
-- comprobante_pagos es el nombre histórico de la tabla de comprobantes.
-- La migración posterior de diciembre de 2026 incorpora los ajustes a periodos.
-- Este script solo inserta registros faltantes en migrations.
-- Ejecútalo sin un proceso de migración concurrente.

SET @esquema_historico_presente = (
    (SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
       AND TABLE_NAME IN ('users', 'password_resets', 'failed_jobs', 'personal_access_tokens', 'mesas', 'autores_correspondencias', 'articulos', 'asigna_revisores', 'comprobante_pagos', 'periodos_articulos', 'archivos_derechos')) = 11
    AND
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND (
        (TABLE_NAME = 'users' AND COLUMN_NAME IN ('id_mesa', 'telefono', 'user_type'))
        OR (TABLE_NAME = 'articulos' AND COLUMN_NAME IN ('id_user', 'modalidad', 'revista', 'archivo_plagio'))
        OR (TABLE_NAME = 'periodos_articulos' AND COLUMN_NAME IN ('id_periodo', 'fecha_inicio', 'fecha_fin'))
     )) = 10
    AND NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'articulos' AND COLUMN_NAME = 'deleted_at'
    )
);

START TRANSACTION;

INSERT INTO migrations (migration, batch)
SELECT inicial.migration, 1
FROM (
    SELECT '2014_10_12_000000_create_users_table' AS migration
        UNION ALL SELECT '2014_10_12_100000_create_password_resets_table'
    UNION ALL SELECT '2019_08_19_000000_create_failed_jobs_table'
    UNION ALL SELECT '2019_12_14_000001_create_personal_access_tokens_table'
    UNION ALL SELECT '2022_06_17_143004_create_mesas_table'
    UNION ALL SELECT '2022_06_17_143649_add_field_table_users'
    UNION ALL SELECT '2022_06_19_024436_create_autores_correspondencia_table'
    UNION ALL SELECT '2022_06_19_030326_create_articulos_table'
    UNION ALL SELECT '2023_06_19_152640_alter_user_foreignkey'
    UNION ALL SELECT '2023_06_20_013807_alter_articles_modality'
    UNION ALL SELECT '2023_06_20_060848_alter_user_phone'
    UNION ALL SELECT '2023_06_21_173057_create_asigna_revisores'
    UNION ALL SELECT '2024_07_09_185503_create_comprobantes_pagos_table'
    UNION ALL SELECT '2024_07_11_162640_create_periodos_articulos_table'
    UNION ALL SELECT '2024_09_22_075246_create_archivos_derechos_table'
) AS inicial
WHERE @esquema_historico_presente = 1
  AND NOT EXISTS (
      SELECT 1 FROM migrations AS registrada
      WHERE registrada.migration = inicial.migration
  );

SELECT ROW_COUNT() AS migraciones_insertadas, @esquema_historico_presente AS esquema_historico_presente;

COMMIT;
