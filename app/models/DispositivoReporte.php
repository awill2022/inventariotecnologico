<?php
/**
 * Tabla `dispositivos_reporte`: dispositivos recordados para reportar fallas desde el QR.
 * Guarda el selector y el SHA-256 del validador; la cookie completa solo la tiene el navegador.
 * La cookie la maneja DispositivoQr.
 */
final class DispositivoReporte extends Model
{
    /**
     * Registra un dispositivo y devuelve el valor de la cookie (selector:validador).
     * De paso borra los vencidos.
     */
    public function crear(int $usuarioId, ?string $descripcion, int $dias): string
    {
        $this->execute('DELETE FROM dispositivos_reporte WHERE expira_en < NOW()');

        $selector  = bin2hex(random_bytes(12));
        $validador = bin2hex(random_bytes(32));
        $this->execute(
            'INSERT INTO dispositivos_reporte (usuario_id, selector, validador_hash, descripcion, expira_en)
             VALUES (:usuario, :selector, :hash, :descripcion, NOW() + INTERVAL :dias DAY)',
            [
                ':usuario'     => $usuarioId,
                ':selector'    => $selector,
                ':hash'        => hash('sha256', $validador),
                ':descripcion' => $descripcion,
                ':dias'        => $dias,
            ]
        );
        return "$selector:$validador";
    }

    /**
     * Docente dueño del dispositivo, si la cookie es válida, no venció, la cuenta y la persona están
     * activas, el rol es consulta y la clave no es temporal. Anota el último uso.
     */
    public function validar(string $selector, string $validador): ?array
    {
        $fila = $this->fetchOne(
            "SELECT d.id AS dispositivo_id, d.validador_hash, u.id, u.usuario, u.rol, u.persona_id,
                    CONCAT(p.nombres, ' ', p.apellidos) AS nombre
               FROM dispositivos_reporte d
               JOIN usuarios u ON u.id = d.usuario_id
               JOIN personas p ON p.id = u.persona_id
              WHERE d.selector = :selector
                AND d.expira_en > NOW()
                AND u.activo = 1 AND p.activo = 1
                AND u.rol = 'consulta' AND u.debe_cambiar_clave = 0",
            [':selector' => $selector]
        );
        if (!$fila || !hash_equals($fila['validador_hash'], hash('sha256', $validador))) {
            return null;
        }

        $this->execute(
            'UPDATE dispositivos_reporte SET ultimo_uso = NOW() WHERE id = :id',
            [':id' => $fila['dispositivo_id']]
        );
        unset($fila['validador_hash']);
        $fila['id']         = (int) $fila['id'];
        $fila['persona_id'] = (int) $fila['persona_id'];
        return $fila;
    }

    /** Dispositivos vigentes de la cuenta, del más reciente al más antiguo. */
    public function deUsuario(int $usuarioId): array
    {
        return $this->fetchAll(
            'SELECT id, descripcion, creado_en, ultimo_uso, expira_en
               FROM dispositivos_reporte
              WHERE usuario_id = :usuario AND expira_en > NOW()
           ORDER BY COALESCE(ultimo_uso, creado_en) DESC',
            [':usuario' => $usuarioId]
        );
    }

    /** Olvida todos los dispositivos de la cuenta; devuelve cuántos había vigentes. */
    public function olvidarDeUsuario(int $usuarioId): int
    {
        $vigentes = count($this->deUsuario($usuarioId));
        $this->execute('DELETE FROM dispositivos_reporte WHERE usuario_id = :usuario', [':usuario' => $usuarioId]);
        return $vigentes;
    }

    /** Olvida los dispositivos de la cuenta de una persona (al desactivarla). */
    public function olvidarDePersona(int $personaId): void
    {
        $this->execute(
            'DELETE d FROM dispositivos_reporte d JOIN usuarios u ON u.id = d.usuario_id WHERE u.persona_id = :persona',
            [':persona' => $personaId]
        );
    }

    public function olvidarSelector(string $selector): void
    {
        $this->execute('DELETE FROM dispositivos_reporte WHERE selector = :selector', [':selector' => $selector]);
    }
}
