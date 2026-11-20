<?php
/**
 * Antigüedad de un equipo: Nuevo / Seminuevo / En uso / Por renovar (o Sin datos).
 *
 * El nivel no se guarda: se calcula al consultar con el año actual, así cambia solo con el tiempo.
 *   año base = equipos.anio_equipo o, si falta, el año de fecha_adquisicion
 *   edad     = año actual − año base   (años completos de calendario)
 *   - procesador sin soporte para Windows 11 (equipos.cpu_sin_win11) → Por renovar
 *   - sin año base                                                  → Sin datos
 *   - edad ≥ vida útil de la categoría                              → Por renovar
 *   - edad < 1                                                      → Nuevo
 *   - edad ≤ la mitad de la vida útil                               → Seminuevo
 *   - el resto                                                      → En uso
 *
 * La regla vive en sql() para que el listado, el filtro, la ficha y el dashboard usen la misma.
 * leerProcesador() interpreta el texto libre del procesador (especificaciones): sugiere el año
 * aproximado y dice si admite Windows 11. Es orientativo: el año lo confirma quien edita el equipo.
 */
final class Antiguedad
{
    /** [clave => [texto, clase]] en el orden en que se muestran. */
    public const NIVELES = [
        'nuevo'       => ['Nuevo', 'nuevo'],
        'seminuevo'   => ['Seminuevo', 'seminuevo'],
        'en_uso'      => ['En uso', 'en-uso'],
        'por_renovar' => ['Por renovar', 'por-renovar'],
        'sin_datos'   => ['Sin datos', 'sin-datos'],
    ];

    /** Año más antiguo que se acepta como año del equipo. */
    public const ANIO_MINIMO = 1990;

    /** Año aproximado de cada generación de Intel Core i3/i5/i7/i9. */
    private const INTEL_GENERACION = [
        1 => 2010, 2 => 2011, 3 => 2012, 4 => 2013, 5 => 2015, 6 => 2015, 7 => 2017,
        8 => 2018, 9 => 2019, 10 => 2020, 11 => 2021, 12 => 2022, 13 => 2023, 14 => 2024,
    ];

    /** Año aproximado de cada serie de AMD Ryzen (primer dígito del modelo: 7530U → serie 7000). */
    private const RYZEN_SERIE = [1 => 2017, 2 => 2018, 3 => 2019, 4 => 2020, 5 => 2021, 6 => 2022, 7 => 2023, 8 => 2024, 9 => 2024];

    /** Año de cada chip de Apple (M1, M2...). */
    private const APPLE_M = [1 => 2020, 2 => 2022, 3 => 2023, 4 => 2024];

    /**
     * Expresión SQL con la clave del nivel (nuevo, seminuevo, en_uso, por_renovar, sin_datos).
     * $e es el alias de `equipos` y $c el de `categorias` en la consulta.
     * El año actual va como número desde PHP para que coincida con la zona horaria de la aplicación.
     */
    public static function sql(string $e = 'e', string $c = 'c'): string
    {
        $actual = (int) date('Y');
        // CAST: anio_equipo es UNSIGNED y una resta negativa daría error
        $base = "CAST(COALESCE($e.anio_equipo, YEAR($e.fecha_adquisicion)) AS SIGNED)";
        $edad = "($actual - $base)";
        return "(CASE
                    WHEN $e.cpu_sin_win11 THEN 'por_renovar'
                    WHEN $base IS NULL THEN 'sin_datos'
                    WHEN $edad >= $c.vida_util_anios THEN 'por_renovar'
                    WHEN $edad < 1 THEN 'nuevo'
                    WHEN $edad * 2 <= $c.vida_util_anios THEN 'seminuevo'
                    ELSE 'en_uso'
                 END)";
    }

    /** Texto y clase del sello de un nivel. @return array{texto: string, clase: string} */
    public static function sello(?string $nivel): array
    {
        [$texto, $clase] = self::NIVELES[$nivel] ?? self::NIVELES['sin_datos'];
        return ['texto' => $texto, 'clase' => $clase];
    }

    /** Año con el que se calcula: el del equipo o, si falta, el de la fecha de adquisición. */
    public static function anioBase(array $e): ?int
    {
        if (!empty($e['anio_equipo'])) {
            return (int) $e['anio_equipo'];
        }
        return !empty($e['fecha_adquisicion']) ? (int) substr($e['fecha_adquisicion'], 0, 4) : null;
    }

    /**
     * Explicación del nivel para la ficha, p. ej. "3 de 6 años de vida útil (año del equipo: 2023)".
     * $e necesita anio_equipo, fecha_adquisicion, vida_util_anios, cpu_sin_win11 y antiguedad.
     */
    public static function detalle(array $e): string
    {
        $base = self::anioBase($e);
        $vida = (int) $e['vida_util_anios'];
        $cpu  = !empty($e['cpu_sin_win11']) ? 'Su procesador no admite Windows 11.' : '';

        if ($base === null) {
            return trim($cpu . ' Falta el año del equipo o su fecha de adquisición.');
        }

        $edad   = max(0, (int) date('Y') - $base);
        $origen = !empty($e['anio_equipo']) ? "año del equipo: $base" : "según la fecha de adquisición: $base";
        $anios  = $edad < 1 ? 'Menos de 1 año' : Formato::plural($edad, 'año', 'años');
        $vidaUtil = ($edad >= $vida ? 'cumplió su vida útil de ' : 'vida útil de ') . Formato::plural($vida, 'año', 'años');
        return trim("$anios · $vidaUtil ($origen). $cpu");
    }

    /**
     * Busca el procesador entre las especificaciones (atributo "Procesador", "CPU"...) y lo interpreta.
     * @param array $especificaciones filas con atributo y valor
     * @return ?array{valor: string, anio: ?int, sin_win11: bool, descripcion: string}
     */
    public static function procesadorDe(array $especificaciones): ?array
    {
        foreach ($especificaciones as $s) {
            $atributo = self::normalizar($s['atributo'] ?? '');
            if (preg_match('/^(micro)?procesador|^cpu\b|^processor/', $atributo)) {
                $leido = self::leerProcesador((string) $s['valor']);
                return $leido ? ['valor' => (string) $s['valor']] + $leido : null;
            }
        }
        return null;
    }

    /**
     * Interpreta el texto de un procesador. null si no se reconoce (Celeron, Xeon, texto libre...).
     * @return ?array{anio: ?int, sin_win11: bool, descripcion: string}
     */
    public static function leerProcesador(string $texto): ?array
    {
        $t = self::normalizar($texto);
        if ($t === '') {
            return null;
        }

        // Apple M1–M4 (Windows 11 no aplica)
        if (str_contains($t, 'apple') && preg_match('/\bm([1-4])\b/', $t, $m)) {
            return self::resultado(self::APPLE_M[(int) $m[1]], false, "Apple M{$m[1]}");
        }

        // Intel Core Ultra 5 125H (serie 1), Ultra 7 258V (serie 2)...
        if (preg_match('/core\s+ultra\s+[3579]\s+(\d)\d{2}/', $t, $m)) {
            $serie = (int) $m[1];
            return self::resultado(2022 + max(1, min($serie, 3)), false, "Intel Core Ultra serie $serie");
        }

        // Intel Core 3/5/7 sin "i" (Core 5 120U, 2024)
        if (preg_match('/\bcore\s+[3579]\s+\d{3}[a-z]/', $t)) {
            return self::resultado(2024, false, 'Intel Core serie 1');
        }

        // Intel Core i3/i5/i7/i9 con número de modelo: i5-13500, i7 1355U, i5-1035G1, i7-4770
        if (preg_match('/\bi[3579]\s*-?\s*(\d{3,5})(?:[a-z]{1,2}\d?)?\b/', $t, $m)) {
            $n   = $m[1];
            $gen = match (true) {
                strlen($n) === 5                    => (int) substr($n, 0, 2),
                strlen($n) === 4 && $n[0] === '1'   => (int) substr($n, 0, 2),   // portátiles 10.ª a 14.ª: 1035G1, 1355U
                strlen($n) === 4                    => (int) $n[0],
                default                             => 1,                        // i5-750: primera generación
            };
            return self::intel($gen);
        }

        // "Intel Core i5 de 8va generación", "i7 10th gen"
        if (preg_match('/\b(intel|core|i[3579])\b/', $t)
            && preg_match('/\b(\d{1,2})\s*(?:ª|º|°|va|ma|da|ra|na|ta|a|th|st|nd|rd)?\.?\s*gen/u', $t, $m)) {
            return self::intel((int) $m[1]);
        }

        // Intel Core 2 Duo / Quad
        if (preg_match('/core\s*2\s*(duo|quad|extreme)|\bcore2\b/', $t)) {
            return self::resultado(2008, true, 'Intel Core 2');
        }

        // AMD Ryzen AI (2024)
        if (preg_match('/ryzen\s+ai\b/', $t)) {
            return self::resultado(2024, false, 'AMD Ryzen AI');
        }

        // AMD Ryzen 5 7530U, Ryzen 7 PRO 5850U, Ryzen 3 3200G
        if (preg_match('/ryzen\s+(?:threadripper\s+)?(?:[3579]\s+)?(?:pro\s+)?(\d)\d{3}/', $t, $m)) {
            $serie = (int) $m[1];
            if (isset(self::RYZEN_SERIE[$serie])) {
                return self::resultado(self::RYZEN_SERIE[$serie], $serie === 1, "AMD Ryzen serie {$serie}000");
            }
        }

        // AMD A4/A6/A8/A9/A10/A12, E1/E2 y FX: anteriores a Ryzen, sin Windows 11
        if ((str_contains($t, 'amd') && preg_match('/\b(a(?:4|6|8|9|10|12)|e[12])\s*-\s*\d{4}/', $t))
            || preg_match('/\bfx\s*-\s*\d{4}/', $t)) {
            return self::resultado(null, true, 'AMD anterior a Ryzen');
        }

        return null;
    }

    /** Resultado de un Intel Core i por generación (1.ª a 14.ª). */
    private static function intel(int $gen): ?array
    {
        if (!isset(self::INTEL_GENERACION[$gen])) {
            return null;
        }
        return self::resultado(self::INTEL_GENERACION[$gen], $gen <= 7, "Intel Core de $gen.ª generación");
    }

    private static function resultado(?int $anio, bool $sinWin11, string $descripcion): array
    {
        return ['anio' => $anio, 'sin_win11' => $sinWin11, 'descripcion' => $descripcion];
    }

    /** Minúsculas, sin tildes ni marcas ™ ®, con espacios simples. */
    private static function normalizar(string $texto): string
    {
        $t = mb_strtolower($texto, 'UTF-8');
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', '™' => ' ', '®' => ' ']);
        $t = str_replace(['(tm)', '(r)'], ' ', $t);
        return trim(preg_replace('/\s+/u', ' ', $t));
    }
}
