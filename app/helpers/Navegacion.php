<?php
/**
 * Botón «Volver» que respeta de dónde llegó el usuario.
 *
 * - Los enlaces hacia una ficha llevan ?volver= con la página actual y sus filtros
 *   (Navegacion::desde()), sin la página de «Cargar más».
 * - La ficha (Navegacion::ficha()) lee ese origen y recuerda en la sesión la cadena de fichas
 *   abiertas. Así, al regresar de editar, entregar o finalizar (redirecciones sin ?volver=),
 *   la ficha sigue sabiendo a dónde volver.
 * - Si una ficha abre otra que ya estaba en la cadena (equipo → persona → el mismo equipo),
 *   la cadena se recorta hasta ella: «Volver» nunca da vueltas en círculo.
 */
final class Navegacion
{
    /** Secciones del panel a las que se puede volver. */
    private const SECCIONES = [
        'panel', 'equipos', 'personas', 'asignaciones', 'movimientos', 'mantenimientos', 'repuestos',
        'reportes', 'auditoria', 'usuarios', 'categorias', 'sedes', 'areas', 'ubicaciones',
    ];

    /** Texto del botón para volver a cada listado. */
    private const LISTADOS = [
        '/panel'          => 'al inicio',
        '/equipos'        => 'a equipos',
        '/personas'       => 'a personas',
        '/asignaciones'   => 'a asignaciones',
        '/movimientos'    => 'a movimientos',
        '/mantenimientos' => 'a mantenimientos',
        '/repuestos'      => 'a repuestos',
        '/reportes'       => 'a reportes',
        '/auditoria'      => 'a la auditoría',
        '/usuarios'       => 'a usuarios',
        '/categorias'     => 'a categorías',
        '/sedes'          => 'a sedes',
        '/areas'          => 'a áreas',
        '/ubicaciones'    => 'a ubicaciones',
    ];

    /** Parámetros que no se conservan al volver: el propio origen y la tanda de «Cargar más». */
    private const SIN_CONSERVAR = ['volver', 'pagina', 'parcial'];

    private const CLAVE_SESION = '_navegacion';
    private const MAX_CADENA   = 10;

    private static ?string $aqui = null;

    /** Página actual con sus filtros, lista para pasarla como ?volver=. */
    public static function aqui(): string
    {
        if (self::$aqui === null) {
            parse_str((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY), $consulta);
            $consulta   = http_build_query(array_diff_key($consulta, array_flip(self::SIN_CONSERVAR)));
            self::$aqui = App::path() . ($consulta !== '' ? "?$consulta" : '');
        }
        return self::$aqui;
    }

    /** Ruta hacia $ruta que recuerda la página actual: View::url(Navegacion::desde("/equipos/$id")). */
    public static function desde(string $ruta): string
    {
        [$ruta, $ancla] = array_pad(explode('#', $ruta, 2), 2, null);
        return $ruta . (str_contains($ruta, '?') ? '&' : '?') . 'volver=' . rawurlencode(self::aqui())
             . ($ancla !== null ? "#$ancla" : '');
    }

    /**
     * ¿Es $ruta un destino interno al que se puede volver? Un listado (con sus filtros) o una ficha.
     * Nunca una URL externa: siempre empieza por una sola barra y una sección conocida.
     */
    public static function valida(string $ruta, ?array $secciones = null): bool
    {
        if (strlen($ruta) > 500
            || !preg_match('#^/([a-z]+)(?:/\d+(?:/adjuntos)?|\?[\w\-.~%=&+]*)?$#', $ruta, $m)) {
            return false;
        }
        return in_array($m[1], $secciones ?? self::SECCIONES, true);
    }

    /**
     * «Volver» de una ficha (equipo, persona, mantenimiento, adjuntos).
     * @param string $nombre      cómo la nombran las fichas que abre: «la ficha de EQ-LAP-1»
     * @param string $porDefecto  a dónde vuelve si no se sabe de dónde llegó
     * @return array{url: string, texto: string}
     */
    public static function ficha(string $nombre, string $porDefecto): array
    {
        $ruta   = App::path();
        $cadena = Session::get(self::CLAVE_SESION, []);
        $origen = $_GET['volver'] ?? null;
        $origen = is_string($origen) && $origen !== $ruta && self::valida($origen) ? $origen : null;

        if ($origen === null) {
            // Regresa de una subpágina o de guardar: conserva la cadena si la ficha ya estaba en ella
            $pos    = self::posicion($cadena, $ruta);
            $cadena = $pos !== null ? array_slice($cadena, 0, $pos + 1) : [['ruta' => $ruta, 'volver' => $porDefecto]];
        } else {
            $padre    = self::fichaDe($origen);
            $posPadre = $padre !== null ? self::posicion($cadena, $padre) : null;
            if ($posPadre === null) {
                // Llega desde un listado (o una ficha desconocida): empieza una cadena nueva
                $cadena = [['ruta' => $ruta, 'volver' => $origen]];
            } else {
                $cadena = array_slice($cadena, 0, $posPadre + 1);
                $pos    = self::posicion($cadena, $ruta);
                if ($pos !== null) {
                    $cadena = array_slice($cadena, 0, $pos + 1);
                } else {
                    $cadena[] = ['ruta' => $ruta, 'volver' => $origen];
                }
            }
        }

        $cadena = array_slice($cadena, -self::MAX_CADENA);
        $cadena[count($cadena) - 1]['nombre'] = $nombre;
        Session::set(self::CLAVE_SESION, $cadena);

        $volver = $cadena[count($cadena) - 1]['volver'];
        return ['url' => $volver, 'texto' => 'Volver ' . self::texto($volver, $cadena)];
    }

    /** Ficha a la que pertenece una ruta: ella misma, o el equipo de un listado filtrado por equipo. */
    private static function fichaDe(string $ruta): ?string
    {
        [$camino, $consulta] = array_pad(explode('?', $ruta, 2), 2, '');
        if (preg_match('#^/[a-z]+/\d+(?:/adjuntos)?$#', $camino)) {
            return $camino;
        }
        parse_str($consulta, $q);
        return isset($q['equipo']) && is_string($q['equipo']) && ctype_digit($q['equipo']) ? '/equipos/' . (int) $q['equipo'] : null;
    }

    private static function posicion(array $cadena, string $ruta): ?int
    {
        foreach ($cadena as $i => $paso) {
            if (($paso['ruta'] ?? null) === $ruta) {
                return $i;
            }
        }
        return null;
    }

    private static function texto(string $destino, array $cadena): string
    {
        $pos = self::posicion($cadena, $destino);
        if ($pos !== null && !empty($cadena[$pos]['nombre'])) {
            return 'a ' . $cadena[$pos]['nombre'];
        }
        $camino = explode('?', $destino, 2)[0];
        if (preg_match('#^/([a-z]+)/\d+(/adjuntos)?$#', $camino, $m)) {
            return match (true) {
                isset($m[2])                => 'a los adjuntos',
                $m[1] === 'equipos'         => 'a la ficha del equipo',
                $m[1] === 'personas'        => 'a la ficha de la persona',
                $m[1] === 'mantenimientos'  => 'al mantenimiento',
                default                     => 'atrás',
            };
        }
        return self::LISTADOS[$camino] ?? 'atrás';
    }
}
