-- =====================================================================
-- 008_notificaciones.sql
-- Notificaciones de la campana del panel.
--
-- - Cuando un docente reporta una falla se crea una fila por cada
--   administrador y técnico activo (usuario_id = destinatario).
-- - leida_en queda NULL hasta que el usuario las marca como leídas.
-- - Se borran solas a los 15 días (lo hace la aplicación, ver
--   Notificacion::purgar). El reporte en `mantenimientos` no se toca.
--
-- Se aplica sobre db_mysql.sql + 001..007. Se puede ejecutar varias veces.
-- =====================================================================
USE inventario_tecnologico;

CREATE TABLE IF NOT EXISTS notificaciones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL,
 tipo VARCHAR(30) NOT NULL DEFAULT 'reporte_falla',
 mantenimiento_id BIGINT UNSIGNED NULL,
 titulo VARCHAR(190) NOT NULL,
 detalle VARCHAR(255) NULL,
 creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 leida_en DATETIME NULL,
 CONSTRAINT fk_notif_usuario FOREIGN KEY(usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
 CONSTRAINT fk_notif_mant FOREIGN KEY(mantenimiento_id) REFERENCES mantenimientos(id) ON DELETE CASCADE,
 INDEX idx_notif_usuario(usuario_id, leida_en, creado_en),
 INDEX idx_notif_creado(creado_en)
) ENGINE=InnoDB;
