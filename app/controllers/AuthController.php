<?php
/**
 * Inicio y cierre de sesión.
 */
final class AuthController extends Controller
{
    private const USUARIO_MIN = 3;
    private const USUARIO_MAX = 80;
    private const CLAVE_MAX   = 255;

    /** GET / → envía al inicio del rol o al login. */
    public function home(): void
    {
        $this->redirect(Auth::check() && Auth::home() ? Auth::home() : '/login');
    }

    /** GET /login */
    public function showLogin(): void
    {
        if (Auth::check() && Auth::home()) {
            $this->redirect(Auth::home());
        }

        // «Usar otra cuenta»: descarta el usuario propuesto desde el QR
        if (isset($_GET['otra'])) {
            Session::pull('login_sugerido');
            $this->redirect('/login');
        }

        $espera   = LoginThrottle::segundosRestantes();
        $desdeQr  = self::vieneDelQr();
        $sugerido = $desdeQr ? Session::get('login_sugerido') : null;

        $this->view('auth/login', [
            'titulo'    => 'Iniciar sesión',
            'error'     => $espera ? self::mensajeBloqueo($espera) : Session::flash('error'),
            'bloqueado' => $espera > 0,
            'errores'   => Session::flash('errores') ?? [],
            'usuario'   => $sugerido['usuario'] ?? Session::flash('old_usuario') ?? '',
            'sugerido'  => $sugerido,
            'recordar'  => $desdeQr,
            'dias'      => DispositivoQr::dias(),
            'csrf'      => Session::csrfToken(),
        ], 'auth');
    }

    /** El login lo pidió el reporte de falla de un QR (Auth::pedirLogin guardó /q/...). */
    private static function vieneDelQr(): bool
    {
        $destino = Session::get('tras_login');
        return is_string($destino) && str_starts_with($destino, '/q/');
    }

    /** POST /login */
    public function login(): void
    {
        $this->requireCsrf();

        if ($espera = LoginThrottle::segundosRestantes()) {
            $this->volverAlLogin(self::mensajeBloqueo($espera));
        }

        $usuario = trim((string) ($_POST['usuario'] ?? ''));
        $clave   = (string) ($_POST['clave'] ?? '');

        $errores = $this->validar($usuario, $clave);
        if ($errores) {
            $this->volverAlLogin(null, $errores, $usuario);
        }

        try {
            $modelo = new Usuario();
            $cuenta = $modelo->buscarActivo($usuario);

            if (!$cuenta || !$modelo->verificarClave($cuenta, $clave)) {
                $quedan  = LoginThrottle::registrarFallo();
                $mensaje = 'Usuario o contraseña incorrectos.';
                if ($quedan === 0) {
                    $mensaje = self::mensajeBloqueo(LoginThrottle::BLOQUEO_SEG);
                } elseif ($quedan <= 2) {
                    $mensaje .= ' ' . ($quedan === 1 ? 'Te queda 1 intento' : "Te quedan $quedan intentos")
                              . ' antes de un bloqueo temporal.';
                }
                $this->volverAlLogin($mensaje, [], $usuario);
            }

            $modelo->registrarAcceso((int) $cuenta['id']);
            (new Auditoria())->registrar((int) $cuenta['id'], 'usuarios', (int) $cuenta['id'], 'acceder');
        } catch (PDOException $e) {
            error_log('[login] ' . $e->getMessage());
            $this->volverAlLogin('No pudimos conectar con la base de datos. Inténtalo en unos minutos.', [], $usuario);
        }

        LoginThrottle::reiniciar();
        $recordar = ($_POST['recordar'] ?? '') === '1' && self::vieneDelQr();
        Session::pull('login_sugerido');
        Auth::login($cuenta);

        // Recordar el dispositivo para reportar por QR: solo docentes con clave propia
        // (con clave temporal no tendría sentido: al cambiarla se olvidan los dispositivos)
        if ($recordar && $cuenta['rol'] === 'consulta' && !Auth::debeCambiarClave()) {
            try {
                DispositivoQr::recordar($cuenta);
            } catch (PDOException $e) {
                error_log('[login.recordar] ' . $e->getMessage());
            }
        }

        $destino = Auth::home();
        if ($destino === null) {
            Auth::logout();
            Session::start(App::config('session', []));
            $this->volverAlLogin('Tu rol aún no tiene una página asignada en el sistema.');
        }
        // Con clave temporal, primero tiene que cambiarla; si no, vuelve a la página que pidió (p. ej. el QR)
        $pedida = Auth::tomarDestino();
        $this->redirect(Auth::debeCambiarClave() ? '/perfil' : ($pedida ?? $destino));
    }

    /** POST /logout */
    public function logout(): void
    {
        $this->requireCsrf();
        Auth::logout();
        $this->redirect('/login');
    }

    /** Reglas de formato de los campos; devuelve [campo => mensaje]. */
    private function validar(string $usuario, string $clave): array
    {
        $errores = [];

        if ($usuario === '') {
            $errores['usuario'] = 'Escribe tu usuario.';
        } elseif (mb_strlen($usuario) < self::USUARIO_MIN || mb_strlen($usuario) > self::USUARIO_MAX) {
            $errores['usuario'] = 'El usuario debe tener entre ' . self::USUARIO_MIN . ' y ' . self::USUARIO_MAX . ' caracteres.';
        } elseif (!preg_match('/^[A-Za-z0-9._@-]+$/', $usuario)) {
            $errores['usuario'] = 'El usuario solo admite letras, números y . _ - @ (sin espacios).';
        }

        if ($clave === '') {
            $errores['clave'] = 'Escribe tu contraseña.';
        } elseif (strlen($clave) > self::CLAVE_MAX) {
            $errores['clave'] = 'La contraseña es demasiado larga.';
        }

        return $errores;
    }

    private function volverAlLogin(?string $error, array $errores = [], string $usuario = ''): never
    {
        if ($error !== null) {
            Session::flash('error', $error);
        }
        if ($errores) {
            Session::flash('errores', $errores);
        }
        if ($usuario !== '') {
            Session::flash('old_usuario', $usuario);
        }
        $this->redirect('/login');
    }

    private static function mensajeBloqueo(int $segundos): string
    {
        $min = (int) ceil($segundos / 60);
        return 'Demasiados intentos fallidos. Por seguridad, espera '
             . Formato::plural($min, 'minuto', 'minutos') . ' antes de volver a intentarlo.';
    }
}
