<?php
/**
 * Recalcula equipos.cpu_sin_win11 de todos los equipos a partir del procesador registrado en sus
 * especificaciones (ver app/helpers/Antiguedad.php). El sistema lo hace solo al guardar las
 * especificaciones; este script es para los equipos que ya existían al aplicar la migración 006.
 *
 * Uso, desde la raíz del proyecto:   php database/recalcular_cpu.php
 * Se puede ejecutar varias veces: solo cambia los equipos cuyo valor no coincide.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_PATH', dirname(__DIR__) . '/app');
require APP_PATH . '/core/App.php';
App::consola();

$db    = Database::connection();
$specs = new Especificacion();
$modelo = new Equipo();

$cambiados = 0;
$equipos   = $db->query('SELECT id, codigo, cpu_sin_win11 FROM equipos ORDER BY codigo')->fetchAll();

foreach ($equipos as $e) {
    $cpu      = Antiguedad::procesadorDe($specs->deEquipo((int) $e['id']));
    $sinWin11 = (bool) ($cpu['sin_win11'] ?? false);
    if ($sinWin11 === (bool) $e['cpu_sin_win11']) {
        continue;
    }
    $modelo->fijarCpuSinWin11((int) $e['id'], $sinWin11);
    $cambiados++;
    echo $e['codigo'] . ': ' . ($sinWin11 ? 'sin soporte para Windows 11' : 'admite Windows 11')
       . ($cpu ? " ({$cpu['valor']})" : '') . PHP_EOL;
}

echo "Revisados " . count($equipos) . " equipos; actualizados $cambiados." . PHP_EOL;
