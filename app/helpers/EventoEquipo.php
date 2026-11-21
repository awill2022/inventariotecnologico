<?php
/**
 * Convierte una fila de Reporte::lineaDeTiempo() en un evento de la hoja de vida del equipo:
 * ['tipo' => rótulo corto, 'titulo' => qué pasó, 'detalle' => nota breve, 'fecha' => texto, 'clase' => color].
 */
final class EventoEquipo
{
    public static function desde(array $r): array
    {
        [$tipo, $clase, $titulo, $detalle] = match (true) {
            $r['clase'] === 'entrega'    => ['Entrega', 'navy', "Entregado a {$r['texto1']}", $r['texto2']],
            $r['clase'] === 'devolucion' => ['Devolución', 'navy', "Devuelto por {$r['texto1']}", $r['texto2']],
            $r['clase'] === 'movimiento' => self::movimiento($r),
            $r['clase'] === 'baja'       => ['Baja', 'bad', 'Dado de baja', $r['texto1']],
            default                      => self::mantenimiento($r),
        };

        return [
            'tipo'    => $tipo,
            'clase'   => $clase,
            'titulo'  => $titulo,
            'detalle' => Formato::resumen((string) $detalle, 110),
            'fecha'   => strlen((string) $r['fecha']) > 10 ? Formato::fechaHora($r['fecha']) : Formato::fecha($r['fecha']),
        ];
    }

    private static function movimiento(array $r): array
    {
        return $r['texto1']
            ? ['Traslado', 'muted', "De {$r['texto1']} a {$r['texto2']}", $r['texto3']]
            : ['Ingreso', 'muted', "Ubicado en {$r['texto2']}", $r['texto3']];
    }

    private static function mantenimiento(array $r): array
    {
        [, $tipo, $estado] = explode(':', $r['clase']);
        $nombre  = Formato::TIPOS_MANTENIMIENTO[$tipo] ?? $tipo;
        $numero  = Mantenimiento::numero((int) $r['ref']);
        $tecnico = $r['texto2'] !== '' && $r['texto2'] !== null ? " · {$r['texto2']}" : '';

        return match (true) {
            $estado === 'finalizado' => ['Mantenimiento', 'ok', "$numero · Mantenimiento $nombre finalizado$tecnico", $r['texto1']],
            $estado === 'en_proceso' => ['Mantenimiento', 'maint', "$numero · Mantenimiento $nombre en proceso$tecnico", $r['texto1']],
            $tipo === 'diagnostico' && $r['texto3'] === null
                                     => ['Falla', 'warn', "$numero · Falla reportada", $r['texto1']],
            default                  => ['Mantenimiento', 'maint',
                                         "$numero · Mantenimiento $nombre programado"
                                         . ($r['texto3'] ? ' para el ' . Formato::fecha($r['texto3']) : ''),
                                         $r['texto1']],
        };
    }
}
