-- =====================================================================
-- 005_ajustes_v2.sql
-- Ajustes de la revisión V2:
-- - Los equipos ya no llevan código patrimonial: se identifican por su
--   código interno (EQ-{PREFIJO}-{número}) y su QR.
-- - El instituto solo registra cantidades de repuestos: se quitan el costo
--   de referencia del repuesto, el costo unitario de cada repuesto usado y
--   el costo de mano de obra del mantenimiento.
--
-- Borra datos: haz un respaldo (mysqldump) antes de aplicarla.
-- Se aplica sobre db_mysql.sql + 001..004. Se puede ejecutar varias veces.
-- =====================================================================
USE inventario_tecnologico;

-- El índice UNIQUE de la columna se elimina junto con ella
ALTER TABLE equipos
  DROP COLUMN IF EXISTS codigo_patrimonial;

ALTER TABLE repuestos
  DROP COLUMN IF EXISTS costo_referencial;

-- Las restricciones CHECK que usan la columna se quitan antes que ella
ALTER TABLE mantenimiento_repuestos
  DROP CONSTRAINT IF EXISTS ck_mr_costo;
ALTER TABLE mantenimiento_repuestos
  DROP COLUMN IF EXISTS costo_unitario;

ALTER TABLE mantenimientos
  DROP CONSTRAINT IF EXISTS ck_mant_costo;
ALTER TABLE mantenimientos
  DROP COLUMN IF EXISTS costo_mano_obra;
