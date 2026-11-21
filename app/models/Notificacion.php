<?php
/**
 * Tabla `notificaciones`: avisos de la campana del panel.
 * Una fila por destinatario. Se borran a los DIAS_VIDA días.
 */
final class Notificacion extends Model
{
    /** Días que se conserva una notificación. */
    public const DIAS_VIDA = 15;

    /** Avisa a los administradores y técnicos activos de un reporte de falla nuevo. */
    public function reporteFalla(int $mantenimientoId, string $codigo, string $equipo, string $problema, ?int $personaId): void
    {
        $reporta = $personaId
            ? ($this->fetchOne("SELECT CONCAT(nombres, ' ', apellidos) AS n FROM personas WHERE id = :id", [':id' => $personaId])['n'] ?? null)
            : null;
        $titulo  ="Reporte de falla: $codigo · $equipo";
        $detalle = trim(($reporta ? "$reporta: " : '') . Formato::resumen($problema, 200));

        $this->execute(
            "INSERT INTO notificaciones (usuario_id, tipo, mantenimiento_id, titulo, detalle)
             SELECT u.id, 'reporte_falla', :mant, :titulo, :detalle
               FROM usuarios u
          LEFT JOIN personas p ON p.id = u.persona_id
              WHERE u.activo = 1 AND u.rol IN ('administrador', 'tecnico')
                AND (p.id IS NULL OR p.activo = 1)",
            [':mant' => $mantenimientoId, ':titulo' => mb_substr($titulo, 0, 190), ':detalle' => mb_substr($detalle, 0, 255)]
        );
    }

    /**
     * Últimas notificaciones del usuario y cuántas no ha leído.
     * @return array{filas: array, sin_leer: int}
     */
    public function de(int $usuarioId, int $limite = 8): array
    {
        $sinLeer = (int) $this->fetchOne(
            'SELECT COUNT(*) AS n FROM notificaciones WHERE usuario_id = :u AND leida_en IS NULL',
            [':u' => $usuarioId]
        )['n'];
        $filas = $this->fetchAll(
            'SELECT id, mantenimiento_id, titulo, detalle, creado_en, leida_en
               FROM notificaciones
              WHERE usuario_id = :u
           ORDER BY creado_en DESC, id DESC
              LIMIT ' . max(1, $limite),
            [':u' => $usuarioId]
        );
        return ['filas' => $filas, 'sin_leer' => $sinLeer];
    }

    public function marcarLeidas(int $usuarioId): void
    {
        $this->execute(
            'UPDATE notificaciones SET leida_en = NOW() WHERE usuario_id = :u AND leida_en IS NULL',
            [':u' => $usuarioId]
        );
    }

    /** Borra las notificaciones con más de DIAS_VIDA días. */
    public function purgar(): void
    {
        $this->execute(
            'DELETE FROM notificaciones WHERE creado_en < NOW() - INTERVAL ' . self::DIAS_VIDA . ' DAY'
        );
    }
}
