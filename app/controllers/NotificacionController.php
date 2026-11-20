<?php
/**
 * Notificaciones de la campana del panel (administrador y técnico).
 */
final class NotificacionController extends Controller
{
    /** POST /notificaciones/leer — marca como leídas las del usuario. Responde JSON. */
    public function leer(): void
    {
        $this->requireCsrf();
        (new Notificacion())->marcarLeidas(Auth::user()['id']);
        $this->json(['ok' => true]);
    }
}
