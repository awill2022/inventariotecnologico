<?php
/**
 * Consultas de los reportes (Sprint 8): hoja de vida del equipo y reporte general con filtros
 * y su listado en CSV. Solo lectura.
 *
 * Filtros del reporte general ($f): sede (sede de la ubicación actual), area (área propietaria)
 * y categoria; cada uno es un id o null.
 */
final class Reporte extends Model
{
    /** Días hacia adelante en que una garantía cuenta como "por vencer". */
    public const DIAS_GARANTIA = 60;
    /** Filas que muestra cada lista de "Requiere atención" (el resto va en el CSV). */
    public const FILAS_ATENCION = 5;
    /** Tipos de ubicación de uso compartido: un equipo en uso ahí no necesita responsable. */
    private const COMPARTIDAS = ['aula', 'laboratorio'];

    private const DESDE_EQUIPOS = 'FROM equipos e
               JOIN categorias c   ON c.id = e.categoria_id
          LEFT JOIN ubicaciones u  ON u.id = e.ubicacion_actual_id
          LEFT JOIN sedes s        ON s.id = u.sede_id';

    // ------------------------------------------------------------------
    // Hoja de vida del equipo

    /**
     * Cifras del equipo: entregas, traslados, mantenimientos finalizados, fallas reportadas,
     * fecha del último mantenimiento finalizado y del próximo programado.
     */
    public function cifrasEquipo(int $id): array
    {
        $fila = $this->fetchOne(
            "SELECT (SELECT COUNT(*) FROM asignaciones WHERE equipo_id = :e1) AS entregas,
                    (SELECT COUNT(*) FROM movimientos WHERE equipo_id = :e2 AND ubicacion_origen_id IS NOT NULL) AS traslados,
                    (SELECT COUNT(*) FROM mantenimientos WHERE equipo_id = :e3 AND estado = 'finalizado') AS mantenimientos,
                    (SELECT COUNT(*) FROM mantenimientos WHERE equipo_id = :e4 AND tipo = 'diagnostico'
                        AND estado <> 'cancelado') AS fallas,
                    (SELECT MAX(fecha_fin) FROM mantenimientos WHERE equipo_id = :e5 AND estado = 'finalizado') AS ultimo,
                    (SELECT MIN(fecha_programada) FROM mantenimientos WHERE equipo_id = :e6 AND estado = 'programado'
                        AND fecha_programada IS NOT NULL) AS proximo",
            [':e1' => $id, ':e2' => $id, ':e3' => $id, ':e4' => $id, ':e5' => $id, ':e6' => $id]
        );
        return $fila;
    }

    /**
     * Línea de tiempo del equipo: entregas, devoluciones, movimientos, mantenimientos (en su estado
     * actual, sin los cancelados) y la baja, del más reciente al más antiguo.
     * $limite null = todos.
     * @return array{filas: array, total: int}
     */
    public function lineaDeTiempo(int $id, ?int $limite): array
    {
        $union = "
            SELECT 'entrega' AS clase, a.fecha_entrega AS fecha, a.id AS ref,
                   CONCAT(p.nombres, ' ', p.apellidos) AS texto1, a.estado_entrega AS texto2, NULL AS texto3
              FROM asignaciones a JOIN personas p ON p.id = a.persona_id
             WHERE a.equipo_id = :e1

            UNION ALL
            SELECT 'devolucion', a.fecha_devolucion, a.id,
                   CONCAT(p.nombres, ' ', p.apellidos), a.estado_devolucion, NULL
              FROM asignaciones a JOIN personas p ON p.id = a.persona_id
             WHERE a.equipo_id = :e2 AND a.fecha_devolucion IS NOT NULL

            UNION ALL
            SELECT 'movimiento', m.fecha, m.id, uo.nombre, ud.nombre, m.motivo
              FROM movimientos m
         LEFT JOIN ubicaciones uo ON uo.id = m.ubicacion_origen_id
              JOIN ubicaciones ud ON ud.id = m.ubicacion_destino_id
             WHERE m.equipo_id = :e3

            UNION ALL
            SELECT CONCAT('mantenimiento:', mt.tipo, ':', mt.estado),
                   CASE mt.estado
                        WHEN 'finalizado' THEN COALESCE(mt.fecha_fin, mt.fecha_inicio, mt.creado_en)
                        WHEN 'en_proceso' THEN COALESCE(mt.fecha_inicio, mt.creado_en)
                        ELSE mt.creado_en END,
                   mt.id,
                   COALESCE(mt.resultado, mt.trabajo_realizado, mt.diagnostico, mt.problema_reportado),
                   TRIM(CONCAT(COALESCE(t.nombres, ''), ' ', COALESCE(t.apellidos, ''))),
                   mt.fecha_programada
              FROM mantenimientos mt
         LEFT JOIN personas t ON t.id = mt.tecnico_id
             WHERE mt.equipo_id = :e4 AND mt.estado <> 'cancelado'

            UNION ALL
            SELECT 'baja', e.fecha_baja, e.id, e.motivo_baja, NULL, NULL
              FROM equipos e
             WHERE e.id = :e5 AND e.fecha_baja IS NOT NULL";
        $params = [':e1' => $id, ':e2' => $id, ':e3' => $id, ':e4' => $id, ':e5' => $id];

        $total = (int) $this->fetchOne("SELECT COUNT(*) AS n FROM ($union) h", $params)['n'];
        $filas = $this->fetchAll(
            "SELECT * FROM ($union) h ORDER BY h.fecha DESC, h.ref DESC" . ($limite ? ' LIMIT ' . max(1, $limite) : ''),
            $params
        );
        return ['filas' => $filas, 'total' => $total];
    }

    // ------------------------------------------------------------------
    // Página de reportes: listas para elegir

    /** Equipos para el buscador de la hoja de vida: [[codigo, nombre], ...] (incluye los de baja). */
    public function opcionesEquipos(): array
    {
        return $this->fetchAll('SELECT codigo, nombre FROM equipos ORDER BY codigo');
    }

    /** Id del equipo con ese código (sin distinguir mayúsculas), o null. */
    public function idPorCodigo(string $codigo): ?int
    {
        $fila = $this->fetchOne('SELECT id FROM equipos WHERE codigo = :c LIMIT 1', [':c' => $codigo]);
        return $fila ? (int) $fila['id'] : null;
    }

    // ------------------------------------------------------------------
    // Reporte general

    /** Cifras clave de los equipos del filtro. */
    public function cifrasGenerales(array $f): array
    {
        [$where, $params] = self::condicion($f);
        $vigente = "e.estado_inventario <> 'de_baja'";
        $fila = $this->fetchOne(
            "SELECT COUNT(*) AS registrados,
                    COALESCE(SUM($vigente), 0) AS vigentes,
                    COALESCE(SUM(e.estado_inventario = 'activo'), 0) AS en_uso,
                    COALESCE(SUM(e.estado_inventario = 'en_bodega'), 0) AS en_bodega,
                    COALESCE(SUM(e.estado_inventario = 'de_baja'), 0) AS de_baja,
                    COALESCE(SUM($vigente AND e.estado_operativo = 'operativo'), 0) AS operativos,
                    COALESCE(SUM($vigente AND e.estado_operativo <> 'operativo'), 0) AS con_problemas,
                    COALESCE(SUM($vigente AND " . Antiguedad::sql() . " = 'por_renovar'), 0) AS por_renovar
             " . self::DESDE_EQUIPOS . " WHERE $where",
            $params
        );
        return array_map('intval', $fila);
    }

    /** Equipos vigentes por categoría con su estado operativo y cuántos están por renovar. */
    public function porCategoria(array $f): array
    {
        [$where, $params] = self::condicion($f, true);
        return $this->fetchAll(
            "SELECT c.nombre, COUNT(*) AS total,
                    SUM(e.estado_operativo = 'operativo') AS operativo,
                    SUM(e.estado_operativo = 'con_fallas') AS con_fallas,
                    SUM(e.estado_operativo = 'en_mantenimiento') AS en_mantenimiento,
                    SUM(e.estado_operativo = 'inoperativo') AS inoperativo,
                    SUM(" . Antiguedad::sql() . " = 'por_renovar') AS por_renovar
             " . self::DESDE_EQUIPOS . " WHERE $where
           GROUP BY c.id, c.nombre
           ORDER BY total DESC, c.nombre",
            $params
        );
    }

    /**
     * Equipos vigentes por sede (de su ubicación actual) y nivel de antigüedad:
     * [['sede' => ..., 'niveles' => [nivel => n], 'total' => n], ...]; "Sin ubicación" al final.
     */
    public function porSedeYAntiguedad(array $f): array
    {
        [$where, $params] = self::condicion($f, true);
        $filas = $this->fetchAll(
            "SELECT s.id, COALESCE(s.nombre, 'Sin ubicación') AS sede, " . Antiguedad::sql() . " AS nivel, COUNT(*) AS n
             " . self::DESDE_EQUIPOS . " WHERE $where
           GROUP BY s.id, s.nombre, nivel",
            $params
        );

        $sedes = [];
        foreach ($filas as $r) {
            $clave = $r['id'] ?? 'sin';
            $sedes[$clave] ??= ['sede' => $r['sede'], 'niveles' => [], 'total' => 0, 'sin_ubicacion' => $r['id'] === null];
            $sedes[$clave]['niveles'][$r['nivel']] = (int) $r['n'];
            $sedes[$clave]['total'] += (int) $r['n'];
        }
        uasort($sedes, fn ($a, $b) => [$a['sin_ubicacion'], -$a['total'], $a['sede']] <=> [$b['sin_ubicacion'], -$b['total'], $b['sede']]);
        return array_values($sedes);
    }

    /**
     * Lo que requiere atención entre los equipos vigentes del filtro. Cada lista trae sus primeras
     * filas y el total: ['fallas' | 'vencidos' | 'garantias' | 'sin_responsable' => [filas, total], 'repuestos' => ...].
     * Los repuestos son de todo el instituto (no dependen del filtro).
     */
    public function requiereAtencion(array $f): array
    {
        [$where, $params] = self::condicion($f, true);
        $n = self::FILAS_ATENCION;
        $compartidas = "'" . implode("','", self::COMPARTIDAS) . "'";

        $listas = [
            'fallas' => [
                "e.estado_operativo IN ('con_fallas', 'inoperativo')",
                "e.codigo, e.nombre, e.estado_operativo AS dato, u.nombre AS ubicacion",
                'e.estado_operativo DESC, e.codigo',
            ],
            'garantias' => [
                'e.fecha_fin_garantia BETWEEN CURDATE() AND CURDATE() + INTERVAL ' . self::DIAS_GARANTIA . ' DAY',
                'e.codigo, e.nombre, e.fecha_fin_garantia AS dato, u.nombre AS ubicacion',
                'e.fecha_fin_garantia, e.codigo',
            ],
            'sin_responsable' => [
                "(e.ubicacion_actual_id IS NULL
                  OR (e.estado_inventario = 'activo' AND u.tipo NOT IN ($compartidas)
                      AND NOT EXISTS (SELECT 1 FROM asignaciones a WHERE a.equipo_activo_id = e.id)))",
                "e.codigo, e.nombre, IF(e.ubicacion_actual_id IS NULL, 'sin_ubicacion', 'sin_responsable') AS dato, u.nombre AS ubicacion",
                'e.ubicacion_actual_id IS NOT NULL, e.codigo',
            ],
        ];

        $resultado = [];
        foreach ($listas as $clave => [$condicion, $columnas, $orden]) {
            $base = self::DESDE_EQUIPOS . " WHERE $where AND $condicion";
            $resultado[$clave] = [
                'total' => (int) $this->fetchOne("SELECT COUNT(*) AS n $base", $params)['n'],
                'filas' => $this->fetchAll("SELECT $columnas $base ORDER BY $orden LIMIT $n", $params),
            ];
        }

        // Mantenimientos programados con fecha pasada
        $base = "FROM mantenimientos m
                 JOIN equipos e      ON e.id = m.equipo_id
                 JOIN categorias c   ON c.id = e.categoria_id
            LEFT JOIN ubicaciones u  ON u.id = e.ubicacion_actual_id
            LEFT JOIN sedes s        ON s.id = u.sede_id
                WHERE $where AND m.estado = 'programado' AND m.fecha_programada < CURDATE()";
        $resultado['vencidos'] = [
            'total' => (int) $this->fetchOne("SELECT COUNT(*) AS n $base", $params)['n'],
            'filas' => $this->fetchAll(
                "SELECT e.codigo, e.nombre, m.fecha_programada AS dato, m.tipo, m.id $base
                 ORDER BY m.fecha_programada, m.id LIMIT $n",
                $params
            ),
        ];

        $resultado['repuestos'] = [
            'total' => (int) $this->fetchOne('SELECT COUNT(*) AS n FROM repuestos WHERE activo = 1 AND stock <= stock_minimo')['n'],
            'filas' => $this->fetchAll(
                "SELECT codigo, nombre, stock, stock_minimo, unidad FROM repuestos
                  WHERE activo = 1 AND stock <= stock_minimo
               ORDER BY stock - stock_minimo, nombre LIMIT $n"
            ),
        ];

        return $resultado;
    }

    /**
     * Mantenimiento del período [desde, hasta] (fechas Y-m-d, ambas incluidas) en los equipos del filtro:
     * reportes de falla recibidos, finalizados por tipo, equipos atendidos, pendientes hoy y los
     * repuestos más usados.
     */
    public function mantenimientoDelPeriodo(array $f, string $desde, string $hasta): array
    {
        [$where, $params] = self::condicion($f);
        $desdeMt = "FROM mantenimientos m
                    JOIN equipos e      ON e.id = m.equipo_id
                    JOIN categorias c   ON c.id = e.categoria_id
               LEFT JOIN ubicaciones u  ON u.id = e.ubicacion_actual_id
               LEFT JOIN sedes s        ON s.id = u.sede_id";
        $p = $params + [':d1' => $desde, ':h1' => $hasta, ':d2' => $desde, ':h2' => $hasta,
                        ':d3' => $desde, ':h3' => $hasta];
        $enRango = fn (string $col, int $i) => "$col >= :d$i AND $col < :h$i + INTERVAL 1 DAY";

        $cifras = $this->fetchOne(
            "SELECT COALESCE(SUM(m.tipo = 'diagnostico' AND m.estado <> 'cancelado' AND {$enRango('m.creado_en', 1)}), 0) AS reportes,
                    COALESCE(SUM(m.estado = 'finalizado' AND {$enRango('m.fecha_fin', 2)}), 0) AS finalizados,
                    COUNT(DISTINCT IF(m.estado = 'finalizado' AND {$enRango('m.fecha_fin', 3)}, m.equipo_id, NULL)) AS equipos,
                    COALESCE(SUM(m.estado = 'programado'), 0) AS programados,
                    COALESCE(SUM(m.estado = 'en_proceso'), 0) AS en_proceso
             $desdeMt WHERE $where",
            $p
        );

        $porTipo = $this->fetchAll(
            "SELECT m.tipo, COUNT(*) AS n $desdeMt
              WHERE $where AND m.estado = 'finalizado' AND {$enRango('m.fecha_fin', 1)}
           GROUP BY m.tipo",
            $params + [':d1' => $desde, ':h1' => $hasta]
        );

        // Repuestos de los mantenimientos finalizados en el período o todavía en proceso dentro de él
        $repuestos = $this->fetchAll(
            "SELECT r.nombre, r.unidad, SUM(mr.cantidad) AS cantidad, COUNT(DISTINCT m.id) AS trabajos
               FROM mantenimiento_repuestos mr
               JOIN repuestos r ON r.id = mr.repuesto_id
               JOIN mantenimientos m ON m.id = mr.mantenimiento_id
               JOIN equipos e      ON e.id = m.equipo_id
               JOIN categorias c   ON c.id = e.categoria_id
          LEFT JOIN ubicaciones u  ON u.id = e.ubicacion_actual_id
          LEFT JOIN sedes s        ON s.id = u.sede_id
              WHERE $where AND m.estado IN ('finalizado', 'en_proceso')
                AND {$enRango('COALESCE(m.fecha_fin, m.fecha_inicio)', 1)}
           GROUP BY r.id, r.nombre, r.unidad
           ORDER BY cantidad DESC, r.nombre
              LIMIT " . self::FILAS_ATENCION,
            $params + [':d1' => $desde, ':h1' => $hasta]
        );

        return [
            'cifras'    => array_map('intval', $cifras),
            'por_tipo'  => array_map('intval', array_column($porTipo, 'n', 'tipo')),
            'repuestos' => $repuestos,
        ];
    }

    /** Listado completo de equipos del filtro (todos los estados de inventario) para el CSV. */
    public function listadoCompleto(array $f): array
    {
        [$where, $params] = self::condicion($f);
        return $this->fetchAll(
            "SELECT e.codigo, e.nombre, c.nombre AS categoria, e.marca, e.modelo, e.numero_serie,
                    e.anio_equipo, " . Antiguedad::sql() . " AS antiguedad,
                    e.estado_operativo, e.estado_inventario,
                    s.nombre AS sede, u.nombre AS ubicacion, ar.nombre AS area_propietaria,
                    CONCAT(p.nombres, ' ', p.apellidos) AS responsable, a.fecha_entrega,
                    e.fecha_adquisicion, e.origen, e.proveedor, e.valor_adquisicion, e.fecha_fin_garantia,
                    e.fecha_baja, e.motivo_baja
             " . self::DESDE_EQUIPOS . "
          LEFT JOIN areas ar        ON ar.id = e.area_propietaria_id
          LEFT JOIN asignaciones a  ON a.equipo_activo_id = e.id
          LEFT JOIN personas p      ON p.id = a.persona_id
              WHERE $where
           ORDER BY e.codigo",
            $params
        );
    }

    /**
     * WHERE de los filtros sobre `equipos e` / `ubicaciones u`. $soloVigentes quita los de baja.
     * @return array{0: string, 1: array}
     */
    private static function condicion(array $f, bool $soloVigentes = false): array
    {
        $where  = ['1 = 1'];
        $params = [];
        foreach (['sede' => 'u.sede_id', 'area' => 'e.area_propietaria_id', 'categoria' => 'e.categoria_id'] as $clave => $columna) {
            if (($f[$clave] ?? null) !== null) {
                $where[]            = "$columna = :f_$clave";
                $params[":f_$clave"] = $f[$clave];
            }
        }
        if ($soloVigentes) {
            $where[] = "e.estado_inventario <> 'de_baja'";
        }
        return [implode(' AND ', $where), $params];
    }
}
