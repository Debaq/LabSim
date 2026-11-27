<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../src/Backups.php';
require_once __DIR__ . '/../../src/Consola.php';

/**
 * Consola remota (ver src/Consola.php). POST JSON con
 * Authorization: Bearer lsc_... (token generado en admin/consola.php).
 *
 *   {"sql": "SELECT ...", "params": [..] o {..}}   una sentencia, con filas
 *   {"script": "UPDATE ...; DELETE ...;"}          varias, en una transacción
 *   {"accion": "esquema"}                          CREATE de toda la base
 *   {"accion": "backup"}                           copia de la base (data/backups/)
 *   {"accion": "archivos", "ruta": "tickets"}      listado dentro de data/
 *   {"accion": "leer", "ruta": "tickets/x.log.gz"} un archivo de data/
 *   {"accion": "foto", "tipo": "biblioteca", "nombre": .., "clase": .., "notas": .., "imagen": base64}
 *   {"accion": "foto", "tipo": "otoscopia"|"rostro", "case_id": .., "imagen": base64,
 *    "side": "od"|"oi", "fase": 0, "persona": "", "recorte": [x, y, lado]}
 *                                                  una otoscopía o una cara (Consola::subirFoto)
 *   {"accion": "pagina", "ruta": "admin/x.php?a=1", "alumno": 15}
 *                                                  una página del panel (admin/) o del
 *                                                  portal del alumno (student/, como "alumno"),
 *                                                  armada en el servidor; devuelve el HTML
 *   {"accion": "ping"}                             datos del token
 *   {"accion": "revocar"}                          corta este mismo token
 */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    Response::error('Usar POST con JSON', 405);
}

$header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!preg_match('/^Bearer\s+(\S+)$/', $header, $m)) {
    Response::error('Falta token de autorización', 401);
}
try {
    $token = Consola::tokenVigente($m[1]);
} catch (PDOException $e) {
    // Sin la tabla todavía: no se crea acá (una migración desde un endpoint
    // ya tumbó los informes en producción, ver docs/decisiones.md).
    Response::error('Falta aplicar schema.sql (admin → Base de datos)', 503);
}
if ($token === null) {
    Response::error('Token inválido, vencido o revocado', 401);
}

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    Response::error('El cuerpo tiene que ser un objeto JSON', 400);
}

$tokenId = (int) $token['id'];
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
@set_time_limit(120);

$tipo = 'ping';
$texto = '';
$resultado = null;
try {
    if (isset($body['sql'])) {
        $tipo = 'sql';
        $texto = (string) $body['sql'];
        $params = $body['params'] ?? [];
        if (!is_array($params)) {
            throw new InvalidArgumentException('"params" tiene que ser lista u objeto');
        }
        $resultado = Consola::ejecutar($texto, $params);
    } elseif (isset($body['script'])) {
        $tipo = 'script';
        $texto = (string) $body['script'];
        $resultado = Consola::script($texto);
    } else {
        $tipo = (string) ($body['accion'] ?? 'ping');
        $texto = (string) ($body['ruta'] ?? '');
        if ($tipo === 'esquema') {
            $resultado = ['objetos' => Consola::esquema()];
        } elseif ($tipo === 'backup') {
            $resultado = ['archivo' => Backups::create()];
        } elseif ($tipo === 'archivos') {
            $resultado = ['ruta' => $texto, 'entradas' => Consola::listarArchivos($texto)];
        } elseif ($tipo === 'leer') {
            $resultado = Consola::leerArchivo($texto);
        } elseif ($tipo === 'foto') {
            $resultado = Consola::subirFoto($body);
            // Al registro va qué foto fue, no la imagen
            $texto = implode(' ', array_filter([
                (string) ($body['tipo'] ?? ''), (string) ($body['case_id'] ?? ''),
                (string) ($body['side'] ?? ''), isset($body['fase']) ? 'fase ' . (int) $body['fase'] : '',
                (string) ($body['persona'] ?? ''), (string) ($body['nombre'] ?? ''),
            ], 'strlen'));
        } elseif ($tipo === 'pagina') {
            consola_pagina($texto, (int) ($body['alumno'] ?? 0), $token, $tokenId, $ip);  // no vuelve
        } elseif ($tipo === 'revocar') {
            Consola::revocar($tokenId);
            $resultado = ['revocado' => true];
        } elseif ($tipo === 'ping') {
            $resultado = [
                'etiqueta' => $token['etiqueta'],
                'creado_por' => $token['created_by_username'],
                // Las fechas de la base son UTC (CURRENT_TIMESTAMP); la del
                // servidor, en la zona de Clock.
                'vence_utc' => $token['expires_at'],
                'ahora_utc' => Db::get()->query("SELECT datetime('now')")->fetchColumn(),
                'hora_servidor' => (new DateTime())->format('Y-m-d H:i:s'),
                'php' => PHP_VERSION,
                'sqlite' => Db::get()->query('SELECT sqlite_version()')->fetchColumn(),
            ];
        } else {
            throw new InvalidArgumentException("Acción desconocida: {$tipo}");
        }
    }
} catch (Throwable $e) {
    Consola::registrar($tokenId, $tipo, $texto, null, $e->getMessage(), $ip);
    Response::error($e->getMessage(), $e instanceof InvalidArgumentException ? 400 : 422);
}

Consola::registrar($tokenId, $tipo, $texto, $resultado, null, $ip);
Response::json($resultado);

/**
 * Arma una página del panel o del portal del alumno en el servidor y
 * devuelve su HTML en JSON, para revisar lo que ven el docente y el alumno
 * sin abrir sesión en un navegador. Solo lectura: método GET, sin POST, con
 * la sesión del admin dueño del token (o del alumno pedido en student/) que
 * vive lo que dura este pedido: no se manda cookie y se destruye al
 * terminar. El token ya da SQL libre sobre la misma base: ver una página no
 * da más acceso que eso. Queda en consola_consultas como cualquier otra
 * llamada.
 */
function consola_pagina(string $ruta, int $alumno, array $token, int $tokenId, string $ip): void
{
    if (!preg_match('#^(admin|student)/([a-z_]+)\.php(?:\?(.*))?$#', $ruta, $m)) {
        throw new InvalidArgumentException('Ruta: admin/<pagina>.php o student/<pagina>.php, con ?parametros si hace falta');
    }
    $archivo = realpath(__DIR__ . '/../' . $m[1] . '/' . $m[2] . '.php');
    if ($archivo === false || strpos($archivo, realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR) !== 0) {
        throw new InvalidArgumentException("No existe {$m[1]}/{$m[2]}.php");
    }
    $pdo = Db::get();
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'admin' AND active = 1");
    $stmt->execute([(int) $token['created_by']]);
    $adminId = $stmt->fetchColumn();
    if ($adminId === false) {
        throw new InvalidArgumentException('El admin dueño del token ya no está activo');
    }
    if ($m[1] === 'student') {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'student'");
        $stmt->execute([$alumno]);
        if ($stmt->fetchColumn() === false) {
            throw new InvalidArgumentException('Para student/ hace falta "alumno": el id de un alumno');
        }
    }

    // Un pedido GET de mentira, con una sesión que no sale de acá.
    $query = $m[3] ?? '';
    parse_str($query, $get);
    $_GET = $get;
    $_POST = [];
    $_REQUEST = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['QUERY_STRING'] = $query;
    $_SERVER['SCRIPT_NAME'] = dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/api/consola.php'), 2) . "/{$m[1]}/{$m[2]}.php";
    $_SERVER['REQUEST_URI'] = $_SERVER['SCRIPT_NAME'] . ($query !== '' ? '?' . $query : '');
    $_SERVER['HTTP_ACCEPT'] = 'text/html';
    @ini_set('session.use_cookies', '0');
    @ini_set('session.use_only_cookies', '0');
    session_id('consola' . bin2hex(random_bytes(12)));
    Auth::startSession();
    if ($m[1] === 'admin') {
        $_SESSION['admin_user_id'] = (int) $adminId;
    } else {
        $_SESSION['student_user_id'] = $alumno;
    }

    $t0 = microtime(true);
    ob_start();
    register_shutdown_function(static function () use ($ruta, $tokenId, $ip, $t0): void {
        $html = '';
        while (ob_get_level() > 0) {
            $html = ob_get_clean() . $html;
        }
        $error = error_get_last();
        $fatal = $error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true);
        $redirige = null;
        foreach (headers_list() as $h) {
            if (stripos($h, 'Location:') === 0) {
                $redirige = trim(substr($h, 9));
            }
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        header_remove();
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        $resultado = ['ruta' => $ruta, 'bytes' => strlen($html), 'ms' => (int) round(1000 * (microtime(true) - $t0)),
            'redirige' => $redirige, 'error_php' => $fatal ? $error['message'] . ' en ' . $error['file'] . ':' . $error['line'] : null,
            'html' => $html];
        Consola::registrar($tokenId, 'pagina', $ruta, ['bytes' => strlen($html)], $fatal ? $error['message'] : null, $ip);
        echo json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    });
    chdir(dirname($archivo));
    require $archivo;
    exit;
}
