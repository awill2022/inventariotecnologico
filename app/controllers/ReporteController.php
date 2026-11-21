<?php
/**
 * Reportes (Sprint 8): hojas A4 para imprimir con window.print(), sin librerías.
 * - Equipo: hoja de vida (identificación, cifras y los 10 eventos más recientes; ?completo=1 trae todos).
 * - General: cifras, categorías, sedes y antigüedad, lo que requiere atención y el mantenimiento
 *   del período, con filtros de sede, área y categoría; el listado completo sale en CSV.
 *
 * No hay reporte por persona: el documento individual es el acta de entrega de cada equipo
 * (/asignaciones/{id}/acta), que se abre desde la ficha de la persona.
 *
 * Solo administrador e inventario (el técnico y el docente no ven reportes).
 */
final class ReporteController extends Controller
{
    public const VER = ['administrador', 'inventario'];

    /** Eventos de la hoja de vida cuando no se pide el historial completo. */
    private const EVENTOS = 10;

    /** GET /reportes */
    public function index(): void
    {
        $modelo = new Reporte();
        [$desde, $hasta] = self::periodoPorDefecto();

        $this->view('reportes/inicio', [
            'titulo'     => 'Reportes',
            'equipos'    => $modelo->opcionesEquipos(),
            'opciones'   => self::opcionesFiltro(),
            'desde'      => $desde,
            'hasta'      => $hasta,
            'estilos'    => ['reportes.css'],
        ], 'panel');
    }

    /** GET /reportes/equipo?codigo=EQ-PC-0001 — abre la hoja de vida del equipo con ese código. */
    public function buscarEquipo(): void
    {
        $codigo = trim(is_string($_GET['codigo'] ?? null) ? $_GET['codigo'] : '');
        // El buscador muestra "Código · Nombre": se usa solo el código
        $codigo = trim(explode(' · ', $codigo)[0]);
        $id = $codigo !== '' ? (new Reporte())->idPorCodigo(mb_substr($codigo, 0, 60)) : null;
        if (!$id) {
            Session::flash('error', $codigo === ''
                ? 'Escribe el código del equipo para ver su hoja de vida.'
                : "No encontramos un equipo con el código «{$codigo}». Revisa que esté bien escrito.");
            $this->redirect('/reportes');
        }
        $this->redirect("/reportes/equipos/$id?volver=/reportes");
    }

    /** GET /reportes/equipos/{id} — hoja de vida (?completo=1: historial completo). */
    public function equipo(int $id): void
    {
        $equipo   = (new Equipo())->porId($id) ?? $this->notFound();
        $completo = ($_GET['completo'] ?? '') === '1';
        $reporte  = new Reporte();
        $linea    = $reporte->lineaDeTiempo($id, $completo ? null : self::EVENTOS);

        $this->view('reportes/equipo', [
            'titulo'           => 'Hoja de vida ' . $equipo['codigo'],
            'e'                => $equipo,
            'especificaciones' => (new Especificacion())->deEquipo($id),
            'cifras'           => $reporte->cifrasEquipo($id),
            'eventos'          => array_map([EventoEquipo::class, 'desde'], $linea['filas']),
            'totalEventos'     => $linea['total'],
            'completo'         => $completo,
            'limite'           => self::EVENTOS,
            'emitido'          => date('Y-m-d H:i:s'),
            'volver'           => $this->volver("/equipos/$id"),
            'estilos'          => ['acta.css', 'reportes.css'],
        ], 'impresion');
    }

    /** GET /reportes/general?sede=&area=&categoria=&desde=&hasta= */
    public function general(): void
    {
        $opciones = self::opcionesFiltro();
        $f        = self::filtros($opciones);
        [$desde, $hasta, $avisoPeriodo] = self::periodo();
        $reporte  = new Reporte();

        $this->view('reportes/general', [
            'titulo'        => 'Reporte general',
            'filtros'       => $f,
            'textoFiltros'  => self::textoFiltros($f, $opciones),
            'consulta'      => self::consulta($f),
            'desde'         => $desde,
            'hasta'         => $hasta,
            'avisoPeriodo'  => $avisoPeriodo,
            'cifras'        => $reporte->cifrasGenerales($f),
            'categorias'    => $reporte->porCategoria($f),
            'sedes'         => $reporte->porSedeYAntiguedad($f),
            'atencion'      => $reporte->requiereAtencion($f),
            'periodo'       => $reporte->mantenimientoDelPeriodo($f, $desde, $hasta),
            'emitido'       => date('Y-m-d H:i:s'),
            'volver'        => '/reportes',
            'estilos'       => ['acta.css', 'reportes.css'],
        ], 'impresion');
    }

    /**
     * GET /reportes/general/csv — listado completo de equipos del filtro (también los de baja).
     * Separado por punto y coma y con BOM UTF-8 para que Excel en español lo abra con tildes.
     */
    public function csv(): never
    {
        $f     = self::filtros(self::opcionesFiltro());
        $filas = (new Reporte())->listadoCompleto($f);

        $columnas = [
            'Código', 'Equipo', 'Categoría', 'Marca', 'Modelo', 'Número de serie', 'Año del equipo', 'Antigüedad',
            'Estado operativo', 'Inventario', 'Sede', 'Ubicación', 'Área propietaria', 'Responsable', 'Entregado el',
            'Fecha de adquisición', 'Origen', 'Proveedor', 'Valor de adquisición', 'Garantía hasta', 'Fecha de baja', 'Motivo de baja',
        ];
        $inventario = ['activo' => 'En uso', 'en_bodega' => 'En bodega', 'prestado' => 'Prestado', 'de_baja' => 'De baja'];

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="inventario-equipos-' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');

        $salida = fopen('php://output', 'w');
        fwrite($salida, "\xEF\xBB\xBF");
        fputcsv($salida, $columnas, ';', '"', '');
        foreach ($filas as $r) {
            $fila = [
                $r['codigo'], $r['nombre'], $r['categoria'], $r['marca'], $r['modelo'], $r['numero_serie'],
                $r['anio_equipo'], Antiguedad::sello($r['antiguedad'])['texto'],
                Equipo::OPERATIVOS[$r['estado_operativo']] ?? $r['estado_operativo'],
                $inventario[$r['estado_inventario']] ?? $r['estado_inventario'],
                $r['sede'], $r['ubicacion'], $r['area_propietaria'], $r['responsable'],
                $r['fecha_entrega'] ? substr($r['fecha_entrega'], 0, 10) : '',
                $r['fecha_adquisicion'], Formato::ORIGENES[$r['origen']] ?? 'No especificado', $r['proveedor'],
                $r['valor_adquisicion'] !== null ? str_replace('.', ',', $r['valor_adquisicion']) : '',
                $r['fecha_fin_garantia'], $r['fecha_baja'], $r['motivo_baja'],
            ];
            fputcsv($salida, array_map([self::class, 'celdaSegura'], $fila), ';', '"', '');
        }
        fclose($salida);
        exit;
    }

    // ------------------------------------------------------------------

    /**
     * Evita que una hoja de cálculo interprete un texto como fórmula (=, +, -, @ al inicio):
     * un nombre o una observación escritos con mala intención no se ejecutan al abrir el CSV.
     */
    private static function celdaSegura(mixed $valor): string
    {
        $texto = (string) ($valor ?? '');
        return $texto !== '' && strpbrk($texto[0], "=+-@\t\r") !== false ? "'" . $texto : $texto;
    }

    /** Sedes, áreas y categorías activas para los filtros. */
    private static function opcionesFiltro(): array
    {
        return [
            'sede'      => (new Sede())->opciones(),
            'area'      => (new Area())->opciones(),
            'categoria' => (new Categoria())->opciones(),
        ];
    }

    /** Filtros de la consulta: solo ids que existen en las opciones; el resto queda en null. */
    private static function filtros(array $opciones): array
    {
        $f = [];
        foreach (['sede', 'area', 'categoria'] as $clave) {
            $id = filter_var($_GET[$clave] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $f[$clave] = $id && isset($opciones[$clave][$id]) ? $id : null;
        }
        return $f;
    }

    /** "Sede Matriz · Categoría Computadoras" o "Todo el instituto". */
    private static function textoFiltros(array $f, array $opciones): string
    {
        $nombres = ['sede' => 'Sede', 'area' => 'Área', 'categoria' => 'Categoría'];
        $partes  = [];
        foreach ($nombres as $clave => $rotulo) {
            if ($f[$clave] !== null) {
                $partes[] = "$rotulo: " . $opciones[$clave][$f[$clave]];
            }
        }
        return $partes ? implode(' · ', $partes) : 'Todo el instituto';
    }

    /** Query string de los filtros activos (para el enlace al CSV). */
    private static function consulta(array $f): string
    {
        $activos = array_filter($f, fn ($v) => $v !== null);
        return $activos ? '?' . http_build_query($activos) : '';
    }

    /** Período por defecto: del 1 de enero del año en curso a hoy. */
    private static function periodoPorDefecto(): array
    {
        return [date('Y') . '-01-01', date('Y-m-d')];
    }

    /**
     * Período pedido (desde, hasta). Una fecha inválida se reemplaza por la predeterminada;
     * si vienen al revés, se intercambian. @return array{0: string, 1: string, 2: ?string}
     */
    private static function periodo(): array
    {
        [$desdeDef, $hastaDef] = self::periodoPorDefecto();
        $leer = function (string $clave, string $porDefecto): array {
            $v = $_GET[$clave] ?? '';
            if (!is_string($v) || $v === '') {
                return [$porDefecto, false];
            }
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            return $d && $d->format('Y-m-d') === $v ? [$v, false] : [$porDefecto, true];
        };
        [$desde, $malDesde] = $leer('desde', $desdeDef);
        [$hasta, $malHasta] = $leer('hasta', $hastaDef);

        $aviso = $malDesde || $malHasta ? 'Fecha no válida: se usó el período predeterminado.' : null;
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        return [$desde, $hasta, $aviso];
    }

    /** Ruta del botón "Volver": la ficha desde la que se abrió o la página de reportes. */
    private function volver(string $porDefecto): string
    {
        $v = $_GET['volver'] ?? '';
        return is_string($v) && preg_match('#^/equipos/\d+$|^/reportes$#', $v) ? $v : $porDefecto;
    }
}
