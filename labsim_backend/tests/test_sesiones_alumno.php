<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/SesionesAlumno.php';

/**
 * SesionesAlumno da lo mismo que Metrics sobre el historial completo
 * (buildSessions + summarizeSessions, countAttentions y la última atención
 * de lti/launch.php), aunque los registros lleguen de a trozos y el estado
 * pase por JSON entre uno y otro (como queda guardado en la base).
 */

/** Lo que calculaban my_attendances.php y lti/launch.php con todos los registros. */
function ses_metrics(array $logs, array $citasPractica): array
{
    $sesiones = Metrics::buildSessions($logs);
    $porCita = [];
    foreach ($sesiones as $s) {
        if ($s['appointment_id'] !== null) {
            $porCita[(int) $s['appointment_id']][] = $s;
        }
    }
    $porCita = array_map([Metrics::class, 'summarizeSessions'], $porCita);
    ksort($porCita);
    $esPractica = static function (array $l) use ($citasPractica): bool {
        return isset($citasPractica[(int) ($l['appointment_id'] ?? 0)]);
    };
    $ultima = null;
    $fin = null;
    foreach ($sesiones as $s) {
        if ($s['con_paciente'] && ($fin === null || $s['end'] > $fin)) {
            $fin = $s['end'];
            $ultima = ['appointment_id' => $s['appointment_id'], 'case_id' => $s['case_id']];
        }
    }
    return [
        'por_cita' => $porCita,
        'resumen' => Metrics::summarizeSessions($sesiones),
        'atenciones' => [Metrics::countAttentions(array_filter($logs, static function ($l) use ($esPractica) { return !$esPractica($l); })),
                         Metrics::countAttentions(array_filter($logs, $esPractica))],
        'ultima' => $ultima,
    ];
}

function ses_nuevo(array $e, array $citasPractica): array
{
    $porCita = SesionesAlumno::porCita($e);
    ksort($porCita);
    return [
        'por_cita' => $porCita,
        'resumen' => SesionesAlumno::resumen($e),
        'atenciones' => SesionesAlumno::atenciones($e, $citasPractica),
        'ultima' => SesionesAlumno::ultimaAtencion($e),
    ];
}

/** Un historial al azar: citas como número y como texto, modo libre, pausas largas, registros del paciente, relojes desordenados. */
function ses_historial(int $semilla, int $n): array
{
    mt_srand($semilla);
    $acciones = ['audio_stim_button', 'audio_freq_change', 'z_dial_change', 'ficha_ver', 'audio_respuesta', 'audio_caso_cargado', 'session_login'];
    $t = strtotime('2026-09-01 10:00:00');
    $cita = null;
    $caso = null;
    $logs = [];
    for ($i = 1; $i <= $n; $i++) {
        $r = mt_rand(0, 99);
        if ($r < 4) {
            $cita = null;
            $caso = null;                                   // modo libre
        } elseif ($r < 10) {
            $c = mt_rand(1, 6);
            $cita = mt_rand(0, 1) ? $c : (string) $c;       // el cliente manda los dos
            $caso = $c + 100;
        }
        $salto = [0, 0, 1, 2, 5, 12, 31, 45, 200, 301, 4000][mt_rand(0, 10)];
        $t += mt_rand(0, 30) === 0 ? -mt_rand(1, 60) : $salto;   // a veces el reloj del cliente va atrás
        $payload = [];
        if ($cita !== null) {
            $payload['appointment_id'] = $cita;
            $payload['case_id'] = $caso;
        }
        if (mt_rand(0, 15) === 0) {
            $payload['con_paciente'] = (bool) mt_rand(0, 1);
        }
        $logs[] = Metrics::decodeLog([
            'id' => $i * 3,                                  // los id no son seguidos
            'user_id' => 7,
            'client_ts' => date('Y-m-d H:i:s', $t),
            'action' => $acciones[mt_rand(0, count($acciones) - 1)],
            'payload' => $payload ? json_encode($payload) : null,
        ]);
    }
    return $logs;
}

$practica = [2 => true, 5 => true];
foreach ([1, 2, 3, 4, 5, 6] as $semilla) {
    $logs = ses_historial($semilla, 700);
    $esperado = ses_metrics($logs, $practica);
    $completo = SesionesAlumno::avanzar(SesionesAlumno::vacio(), $logs);
    t_eq(ses_nuevo($completo, $practica), $esperado, "Sesiones de una vez = Metrics (historial {$semilla})");

    // de a trozos al azar, guardado como JSON entre uno y otro
    mt_srand($semilla * 7);
    $e = SesionesAlumno::vacio();
    for ($i = 0; $i < count($logs);) {
        $k = mt_rand(1, 90);
        $e = json_decode(json_encode(SesionesAlumno::avanzar($e, array_slice($logs, $i, $k))), true);
        $i += $k;
        t_eq(ses_nuevo($e, $practica), ses_metrics(array_slice($logs, 0, $i), $practica), "Sesiones de a trozos = Metrics (historial {$semilla}, hasta {$i})");
        if ($i > 200) {
            break;   // basta con algunos cortes intermedios por historial
        }
    }
    $e = json_decode(json_encode(SesionesAlumno::avanzar($e, array_slice($logs, $i))), true);
    t_eq(ses_nuevo($e, $practica), $esperado, "Sesiones de a trozos, al final = Metrics (historial {$semilla})");
    t_eq($e['ultimo_id'], 700 * 3, "Anota hasta qué registro llegó (historial {$semilla})");
}
t_eq(ses_nuevo(SesionesAlumno::vacio(), []), ses_metrics([], []), 'Sin registros: lo mismo que Metrics');

if (!extension_loaded('pdo_sqlite')) {
    echo "  (sin pdo_sqlite: se saltan las pruebas de SesionesAlumno con base)\n";
    return;
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE action_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, client_ts TEXT NOT NULL, action TEXT NOT NULL, payload TEXT, received_at TEXT)');
$ins = $pdo->prepare('INSERT INTO action_logs (user_id, client_ts, action, payload) VALUES (?, ?, ?, ?)');
$crudos = array_map(static function (array $l): array {
    return [$l['client_ts'], $l['action'], $l['payload']];
}, ses_historial(9, 400));
foreach (array_slice($crudos, 0, 250) as $c) {
    $ins->execute([7, $c[0], $c[1], $c[2]]);
    $ins->execute([8, $c[0], 'otro_alumno', null]);
}
$todos = static function (PDO $pdo): array {
    return Metrics::decodeLogs($pdo->query('SELECT id, user_id, client_ts, action, payload FROM action_logs WHERE user_id = 7 ORDER BY id')->fetchAll());
};

// sin la tabla: se arma igual, sin guardar
t_eq(ses_nuevo(SesionesAlumno::deAlumno(7, $pdo), []), ses_metrics($todos($pdo), []), 'Sin alumno_sesiones: lo mismo que Metrics');

$pdo->exec('CREATE TABLE alumno_sesiones (user_id INTEGER PRIMARY KEY, version INTEGER NOT NULL, estado TEXT NOT NULL, updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)');
$e = SesionesAlumno::deAlumno(7, $pdo);
t_eq(ses_nuevo($e, []), ses_metrics($todos($pdo), []), 'Primera visita: lo mismo que Metrics');
t_eq((int) $pdo->query('SELECT COUNT(*) FROM alumno_sesiones')->fetchColumn(), 1, 'Queda guardado');
t_eq($e['n_logs'], 250, 'Cuenta solo los registros del alumno');

foreach (array_slice($crudos, 250) as $c) {
    $ins->execute([7, $c[0], $c[1], $c[2]]);
}
$guardado = json_decode((string) $pdo->query('SELECT estado FROM alumno_sesiones WHERE user_id = 7')->fetchColumn(), true);
t_eq($guardado['n_logs'], 250, 'Lo guardado va hasta la visita anterior');
t_eq(ses_nuevo(SesionesAlumno::deAlumno(7, $pdo), []), ses_metrics($todos($pdo), []), 'Con registros nuevos: suma solo esos y da lo mismo que Metrics');
$guardado = json_decode((string) $pdo->query('SELECT estado FROM alumno_sesiones WHERE user_id = 7')->fetchColumn(), true);
t_eq($guardado['n_logs'], 400, 'Guarda lo nuevo');

// se borraron registros ya contados (un intento borrado desde el dashboard)
$pdo->exec('DELETE FROM action_logs WHERE user_id = 7 AND id IN (SELECT id FROM action_logs WHERE user_id = 7 ORDER BY id LIMIT 30 OFFSET 100)');
t_eq(ses_nuevo(SesionesAlumno::deAlumno(7, $pdo), []), ses_metrics($todos($pdo), []), 'Con registros borrados: se rehace y da lo mismo que Metrics');
t_eq(json_decode((string) $pdo->query('SELECT estado FROM alumno_sesiones WHERE user_id = 7')->fetchColumn(), true)['n_logs'], 370, 'Lo rehecho queda guardado');

// otra versión del cálculo: se rehace
$pdo->exec("UPDATE alumno_sesiones SET version = 0, estado = '{\"ultimo_id\":0,\"n_logs\":0}'");
t_eq(ses_nuevo(SesionesAlumno::deAlumno(7, $pdo), []), ses_metrics($todos($pdo), []), 'Con otra VERSION: se rehace');
t_eq((int) $pdo->query('SELECT version FROM alumno_sesiones WHERE user_id = 7')->fetchColumn(), SesionesAlumno::VERSION, 'Y queda con la VERSION actual');

// un alumno sin registros
t_eq(ses_nuevo(SesionesAlumno::deAlumno(99, $pdo), []), ses_metrics([], []), 'Alumno sin registros');

// las páginas ya no releen todo action_logs
foreach (['public/api/my_attendances.php', 'public/lti/launch.php'] as $f) {
    $src = (string) file_get_contents(__DIR__ . '/../' . $f);
    t_true(strpos($src, 'FROM action_logs') === false && strpos($src, 'SesionesAlumno::deAlumno') !== false, "{$f} usa SesionesAlumno");
}
