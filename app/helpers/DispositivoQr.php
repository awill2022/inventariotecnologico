<?php
/**
 * Cookie del dispositivo recordado para reportar fallas desde el QR (tabla dispositivos_reporte).
 *
 * - Valor: selector:validador (hex). Solo viaja a las rutas /q/..., con HttpOnly y SameSite=Lax.
 * - Identifica al docente únicamente para reportar fallas de sus equipos: no abre sesión.
 */
final class DispositivoQr
{
    private const COOKIE = 'ISTSGA_DISP';

    /** Resultado de identidad() en esta petición (false = aún no se consultó). */
    private static array|null|false $identidad = false;

    /** Días que se recuerda un dispositivo (config dispositivos.dias). */
    public static function dias(): int
    {
        return max(1, (int) App::config('dispositivos.dias', 90));
    }

    /** Recuerda este dispositivo para la cuenta (solo docentes). */
    public static function recordar(array $usuario): void
    {
        if (($usuario['rol'] ?? null) !== 'consulta') {
            return;
        }
        $dias  = self::dias();
        $valor = (new DispositivoReporte())->crear((int) $usuario['id'], self::describir(), $dias);
        self::escribirCookie($valor, time() + $dias * 86400);
        (new Auditoria())->registrar((int) $usuario['id'], 'usuarios', (int) $usuario['id'], 'editar', [
            'nota' => 'Recordó un dispositivo para reportar por QR',
        ]);
    }

    /**
     * Docente del dispositivo (id, usuario, rol, persona_id, nombre) o null.
     * Si la cookie ya no sirve, la borra.
     */
    public static function identidad(): ?array
    {
        if (self::$identidad !== false) {
            return self::$identidad;
        }
        self::$identidad = null;

        $partes = self::partes();
        if ($partes === null) {
            if (isset($_COOKIE[self::COOKIE])) {
                self::borrarCookie();
            }
            return null;
        }

        try {
            self::$identidad = (new DispositivoReporte())->validar(...$partes);
        } catch (PDOException $e) {
            error_log('[dispositivo] ' . $e->getMessage());
            return null;
        }
        if (self::$identidad === null) {
            self::borrarCookie();
        }
        return self::$identidad;
    }

    /** Olvida este dispositivo (registro y cookie). */
    public static function olvidarEste(): void
    {
        if ($partes = self::partes()) {
            (new DispositivoReporte())->olvidarSelector($partes[0]);
        }
        self::borrarCookie();
        self::$identidad = null;
    }

    /** [selector, validador] de la cookie, si tiene el formato esperado. */
    private static function partes(): ?array
    {
        $valor = $_COOKIE[self::COOKIE] ?? null;
        if (!is_string($valor) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $valor, $m)) {
            return null;
        }
        return [$m[1], $m[2]];
    }

    private static function escribirCookie(string $valor, int $expira): void
    {
        setcookie(self::COOKIE, $valor, [
            'expires'  => $expira,
            'path'     => App::basePath() . '/q/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']),
        ]);
    }

    private static function borrarCookie(): void
    {
        self::escribirCookie('', time() - 42000);
        unset($_COOKIE[self::COOKIE]);
    }

    /** «Android · Chrome», «iPhone · Safari»… para reconocerlo en Mi perfil. */
    private static function describir(): ?string
    {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $sistema = match (true) {
            str_contains($ua, 'iPhone')    => 'iPhone',
            str_contains($ua, 'iPad')      => 'iPad',
            str_contains($ua, 'Android')   => 'Android',
            str_contains($ua, 'Windows')   => 'Windows',
            str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'Linux')     => 'Linux',
            default                        => null,
        };
        $navegador = match (true) {
            str_contains($ua, 'Edg/')                                   => 'Edge',
            str_contains($ua, 'OPR/')                                   => 'Opera',
            str_contains($ua, 'SamsungBrowser')                         => 'Samsung Internet',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS') => 'Chrome',
            str_contains($ua, 'Safari/')                                => 'Safari',
            default                                                     => null,
        };
        $texto = implode(' · ', array_filter([$sistema, $navegador]));
        return $texto !== '' ? $texto : null;
    }
}
