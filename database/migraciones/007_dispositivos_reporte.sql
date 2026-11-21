-- =====================================================================
-- 007_dispositivos_reporte.sql
-- Dispositivos recordados para reportar fallas desde el QR sin iniciar
-- sesión cada vez (solo docentes, rol consulta).
--
-- - El navegador guarda la cookie ISTSGA_DISP = selector:validador
--   (solo se envía a las rutas /q/...). Aquí se guarda el selector y el
--   SHA-256 del validador: con la tabla sola no se puede rehacer la cookie.
-- - Solo sirve para reportar fallas de los equipos a cargo del docente:
--   no abre sesión, ni el panel, ni Mi perfil.
-- - Se borran al cambiar o restablecer la clave, al desactivar la cuenta o
--   la persona, y desde Mi perfil («Olvidar dispositivos»).
--
-- Se aplica sobre db_mysql.sql + 001..006. Se puede ejecutar varias veces.
-- =====================================================================
USE inventario_tecnologico;

CREATE TABLE IF NOT EXISTS dispositivos_reporte (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id BIGINT UNSIGNED NOT NULL,
 selector CHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 validador_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 descripcion VARCHAR(120) NULL COMMENT 'Sistema y navegador, p. ej. Android · Chrome',
 creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 ultimo_uso DATETIME NULL,
 expira_en DATETIME NOT NULL,
 CONSTRAINT fk_disp_usuario FOREIGN KEY(usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
 UNIQUE KEY uq_disp_selector(selector),
 INDEX idx_disp_usuario(usuario_id, expira_en)
) ENGINE=InnoDB;
