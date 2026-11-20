-- =====================================================================
-- 006_antiguedad_equipos.sql
-- Antigüedad de los equipos (Nuevo / Seminuevo / En uso / Por renovar).
-- El nivel NO se guarda: se calcula al consultar con el año actual, así
-- cambia solo con el paso del tiempo (ver app/helpers/Antiguedad.php).
--
-- - equipos.anio_equipo: año de fabricación o del modelo. Si está vacío
--   se usa el año de fecha_adquisicion.
-- - equipos.cpu_sin_win11: 1 si el procesador registrado en las
--   especificaciones no admite Windows 11 (Intel 7.ª generación o
--   anterior, Ryzen 1000, AMD A/FX/E, Core 2). Lo actualiza el sistema al
--   guardar las especificaciones; para los equipos que ya existían,
--   ejecuta después:  php database/recalcular_cpu.php
-- - categorias.vida_util_anios: años de vida útil de la categoría; con
--   ella se fijan los niveles (seminuevo hasta la mitad, por renovar al
--   cumplirla). Se edita en Catálogos → Categorías.
--
-- Se aplica sobre db_mysql.sql + 001..005. Se puede ejecutar varias veces.
-- =====================================================================
USE inventario_tecnologico;

ALTER TABLE equipos
  ADD COLUMN IF NOT EXISTS anio_equipo SMALLINT UNSIGNED NULL AFTER numero_serie,
  ADD COLUMN IF NOT EXISTS cpu_sin_win11 BOOLEAN NOT NULL DEFAULT FALSE AFTER anio_equipo;

ALTER TABLE categorias
  ADD COLUMN IF NOT EXISTS vida_util_anios TINYINT UNSIGNED NOT NULL DEFAULT 5 AFTER prefijo;

-- Vida útil inicial de las categorías conocidas (solo si siguen con el valor por defecto)
UPDATE categorias SET vida_util_anios = CASE prefijo
    WHEN 'PC'  THEN 6
    WHEN 'NB'  THEN 5
    WHEN 'IMP' THEN 7
    WHEN 'AV'  THEN 8
    WHEN 'SIM' THEN 10
    WHEN 'MON' THEN 7
    WHEN 'RED' THEN 7
  END
 WHERE vida_util_anios = 5
   AND prefijo IN ('PC', 'NB', 'IMP', 'AV', 'SIM', 'MON', 'RED');
