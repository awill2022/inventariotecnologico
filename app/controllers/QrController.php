<?php
/**
 * Página pública del QR de la etiqueta: /q/{qr_token}.
 *
 * - Sin sesión: ficha técnica del equipo (datos, estado, ubicación, especificaciones, responsable y
 *   último mantenimiento). Nunca muestra serie, valor, proveedor ni historial.
 * - «Reportar una falla» solo lo envía el docente que tiene el equipo a su cargo. Lo identifica la sesión
 *   o un dispositivo recordado (DispositivoQr), que solo sirve para reportar: no abre sesión.
 *   Sin ninguno de los dos pide iniciar sesión con el usuario del responsable ya puesto: solo falta la clave.
 * - Los roles del panel ven además el enlace a la ficha completa.
 */
final class QrController extends Controller
{
    /** El token es el qr_token del equipo: 32 caracteres hexadecimales (bin2hex de 16 bytes). */
    public static function tokenValido(string $token): bool
    {
        return (bool) preg_match('/^[a-f0-9]{32}$/', $token);
    }

    /** GET /q/{token} */
    public function ver(string $token): void
    {
        $e = $this->equipo($token);
        $id = (int) $e['id'];
        $mants = (new Mantenimiento())->deEquipos([$id])[$id] ?? [];

        $ultimo  = null;
        $abierto = null;
        foreach ($mants as $m) {
            if (!$abierto && in_array($m['estado'], ['programado', 'en_proceso'], true)) {
                $abierto = $m;
            }
            if (!$ultimo && $m['estado'] === 'finalizado') {
                $ultimo = $m;
            }
        }

        $quien = self::quien();
        $this->view('qr/ver', [
            'titulo'      => "{$e['codigo']} · {$e['nombre']}",
            'e'           => $e,
            'token'       => $token,
            'specs'       => (new Especificacion())->deEquipo($id),
            'ultimo'      => $ultimo,
            'abierto'     => $abierto,
            'acceso'      => self::acceso($e, $quien),
            'verFicha'    => Auth::check() && in_array(Auth::rol(), EquipoController::VER, true),
            'dispositivo' => self::porDispositivo($quien) ? $quien['nombre'] : null,
            'ok'          => Session::flash('reporte_ok'),
            'aviso'       => Session::flash('qr_aviso'),
            'csrf'        => Session::csrfToken(),
            'noindex'     => true,
            'estilos'     => ['qr.css'],
        ]);
    }

    /** GET /q/{token}/reportar — formulario de falla de este equipo (solo el docente a cargo). */
    public function reportar(string $token): void
    {
        $e     = $this->equipo($token);
        $quien = $this->exigirResponsable($e, $token);

        $this->view('qr/reportar', [
            'titulo'      => "Reportar falla de {$e['codigo']}",
            'e'           => $e,
            'token'       => $token,
            'reporte'     => DocenteController::datosFormulario(),
            'dispositivo' => self::porDispositivo($quien) ? $quien['nombre'] : null,
            'csrf'        => Session::csrfToken(),
            'noindex'     => true,
            'estilos'     => ['docente.css', 'archivos.css', 'qr.css'],
            'scripts'     => ['fotos.js', 'reporte.js'],
        ]);
    }

    /** POST /q/{token}/reportar — envía el reporte (sesión del docente a cargo o dispositivo recordado). */
    public function enviar(string $token): void
    {
        $this->requireCsrf();
        $e     = $this->equipo($token);
        $quien = $this->exigirResponsable($e, $token);

        // Fija el equipo del QR: el formulario no puede reportar otro
        $_POST['equipo'] = (string) $e['id'];
        (new DocenteController())->registrarReporte($quien, $token);
    }

    /** POST /q/{token}/olvidar — deja de recordar este dispositivo. */
    public function olvidar(string $token): void
    {
        $this->requireCsrf();
        $this->equipo($token);
        DispositivoQr::olvidarEste();
        Session::flash('qr_aviso', 'Este dispositivo ya no está recordado: para reportar se pedirá iniciar sesión.');
        $this->redirect("/q/$token");
    }

    /**
     * Quién reporta, si es el docente a cargo del equipo. Si no hay nadie identificado, pide iniciar sesión
     * (con el usuario del responsable ya puesto); si es otra persona, vuelve a la ficha con un aviso.
     */
    private function exigirResponsable(array $e, string $token): array
    {
        $quien = self::quien();

        if ($quien === null) {
            $cuenta = $e['estado_inventario'] !== 'de_baja' && $e['responsable_id']
                ? (new Persona())->cuentaDocente((int) $e['responsable_id'])
                : null;
            Session::set('login_sugerido', $cuenta);
            Auth::pedirLogin("Inicia sesión para reportar la falla de {$e['codigo']}.", "/q/$token/reportar");
        }
        if (!self::porDispositivo($quien)) {
            Auth::requireRole(['*']); // clave temporal → primero Mi perfil
        }

        $acceso = self::acceso($e, $quien);
        if ($acceso !== 'a_cargo') {
            Session::flash('qr_aviso', match ($acceso) {
                'baja'  => 'Este equipo fue dado de baja: ya no recibe reportes.',
                'panel' => 'Las fallas las reporta el docente a cargo. Desde el panel puedes programar un diagnóstico.',
                default => 'Este equipo está a cargo de otra persona: solo su responsable puede reportar fallas.',
            });
            $this->redirect("/q/$token");
        }
        return $quien;
    }

    /** Equipo del token o 404 (también si el token no tiene el formato esperado). */
    private function equipo(string $token): array
    {
        if (!self::tokenValido($token)) {
            $this->notFound();
        }
        return (new Equipo())->porToken($token) ?? $this->notFound();
    }

    /** Usuario de la sesión o, sin sesión, el docente del dispositivo recordado. */
    private static function quien(): ?array
    {
        return Auth::user() ?? DispositivoQr::identidad();
    }

    private static function porDispositivo(?array $quien): bool
    {
        return $quien !== null && isset($quien['dispositivo_id']);
    }

    /**
     * Qué puede hacer quien mira la página:
     * anonimo | a_cargo (docente responsable) | docente (otro docente) | panel (roles del panel) | baja (equipo de baja)
     */
    private static function acceso(array $e, ?array $u): string
    {
        if ($e['estado_inventario'] === 'de_baja') {
            return 'baja';
        }
        if (!$u) {
            return 'anonimo';
        }
        if ($u['rol'] === 'consulta') {
            return $u['persona_id'] && (int) $e['responsable_id'] === (int) $u['persona_id'] ? 'a_cargo' : 'docente';
        }
        return in_array($u['rol'], EquipoController::VER, true) ? 'panel' : 'docente';
    }
}
