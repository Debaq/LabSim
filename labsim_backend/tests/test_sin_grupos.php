<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/SinGrupos.php';

/**
 * SinGrupos::migrar reparte cada cita de grupo en una cita por alumno y le
 * lleva a cada uno lo suyo (atención, chat, mensajes, registros), sobre el
 * schema real.
 */

if (!extension_loaded('pdo_sqlite')) {
    echo "  (sin pdo_sqlite: se saltan las pruebas con base)\n";
    return;
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->exec((string) file_get_contents(__DIR__ . '/../sql/schema.sql'));

$pdo->exec("INSERT INTO users (id, username, display_name, password_hash, role) VALUES
    (1, 'ana', 'Ana', '', 'student'), (2, 'beto', 'Beto', '', 'student'), (3, 'caro', 'Caro', '', 'student'),
    (4, 'dani', 'Dani', '', 'student')");
$pdo->exec("INSERT INTO courses (id, name) VALUES (1, 'Curso')");
$pdo->exec("INSERT INTO cases (id, data) VALUES ('c1', '{}')");
$pdo->exec("INSERT INTO student_groups (id, course_id, name) VALUES (10, 1, 'Grupo 1'), (11, 1, 'Grupo 2'), (12, 1, 'Grupo 3')");
// Grupo 1 sin miembros (como ETMP176 hoy); grupo 2 con Caro y Dani, que no vino.
$pdo->exec("INSERT INTO group_members (group_id, user_id) VALUES (11, 3), (11, 4)");
$pdo->exec("INSERT INTO appointments (id, fecha, hora, nombre, apellido, procedimiento, case_id, course_id, assigned_group_id) VALUES
    (100, '04-09-26', '09:00', 'Pepe', 'Paz', 'Audiometría', NULL, 1, 10),
    (101, '04-09-26', '10:00', 'Lola', 'Luz', 'Audiometría', NULL, 1, 11),
    (102, '04-09-26', '11:00', 'Nadie', 'Vino', 'Audiometría', NULL, 1, 12),
    (103, '04-09-26', '12:00', 'Todo', 'Curso', 'Audiometría', NULL, 1, NULL)");
$pdo->exec("INSERT INTO attendances (id, appointment_id, student_id, estado) VALUES
    (1, 100, 2, 'atendido'), (2, 100, 1, 'atendido'), (3, 101, 3, 'atendido'), (4, 103, 1, 'atendido')");
$pdo->exec("INSERT INTO llm_chat_logs (appointment_id, student_id, case_id, role, content) VALUES (100, 1, 'c1', 'user', 'hola'), (100, 2, 'c1', 'user', 'buenas')");
$pdo->exec("INSERT INTO inbox_messages (student_id, tipo, remitente, asunto, cuerpo, appointment_id) VALUES (1, 'oirs', 'x', 'a', 'b', 100)");
$pdo->exec("INSERT INTO action_logs (user_id, client_ts, action, payload) VALUES
    (1, '2026-09-04 09:01', 'audio_tono', '{\"appointment_id\":100,\"db\":40}'),
    (1, '2026-09-04 09:02', 'z_click', '{\"appointment_id\":\"100\"}'),
    (2, '2026-09-04 09:03', 'audio_tono', '{\"appointment_id\":100}'),
    (1, '2026-09-04 12:00', 'audio_tono', '{\"appointment_id\":103}'),
    (1, '2026-09-04 12:01', 'roto', 'no es json')");
$pdo->exec("INSERT INTO alumno_sesiones (user_id, version, estado) VALUES (1, 1, '{}'), (4, 1, '{}')");

// Como en producción (Db::get): con las claves foráneas encendidas.
$pdo->exec('PRAGMA foreign_keys = ON');
$r = SinGrupos::migrar($pdo);
t_eq($r, ['citas' => 3, 'nuevas' => 2, 'borradas' => 1, 'logs' => 2], 'Sin grupos: 3 citas de grupo, 2 copias, 1 borrada, 2 registros movidos');

$citas = $pdo->query('SELECT id, assigned_student_id AS a, assigned_group_id AS g, nombre FROM appointments ORDER BY id')->fetchAll();
t_eq(array_map(static function ($c) { return [$c['nombre'], $c['a'] === null ? null : (int) $c['a'], $c['g']]; }, $citas), [
    ['Pepe', 2, null],      // la original queda con el primero que la atendió
    ['Lola', 3, null],
    ['Todo', null, null],   // la de todo el curso no se toca
    ['Pepe', 1, null],      // copia para Ana
    ['Lola', 4, null],      // Dani seguía en el grupo: su cita, sin atención
], 'Sin grupos: una cita por alumno; la de un grupo sin nadie se borra');
$ana = (int) $pdo->query("SELECT id FROM appointments WHERE nombre = 'Pepe' AND assigned_student_id = 1")->fetchColumn();
t_eq((int) $pdo->query('SELECT appointment_id FROM attendances WHERE id = 2')->fetchColumn(), $ana, 'Sin grupos: la atención de Ana va a su cita');
t_eq((int) $pdo->query('SELECT appointment_id FROM attendances WHERE id = 1')->fetchColumn(), 100, 'Sin grupos: la de Beto queda en la original');
t_eq($pdo->query('SELECT student_id, appointment_id FROM llm_chat_logs ORDER BY student_id')->fetchAll(PDO::FETCH_NUM),
    [[1, $ana], [2, 100]], 'Sin grupos: el chat sigue a cada alumno');
t_eq((int) $pdo->query('SELECT appointment_id FROM inbox_messages')->fetchColumn(), $ana, 'Sin grupos: el aviso de OIRS sigue a Ana');
t_eq($pdo->query('SELECT user_id, payload FROM action_logs ORDER BY id')->fetchAll(PDO::FETCH_NUM), [
    [1, '{"appointment_id":' . $ana . ',"db":40}'],
    [1, '{"appointment_id":"' . $ana . '"}'],
    [2, '{"appointment_id":100}'],
    [1, '{"appointment_id":103}'],
    [1, 'no es json'],
], 'Sin grupos: el appointment_id del payload cambia con el mismo tipo, y solo el de esa cita');
t_eq((int) $pdo->query('SELECT COUNT(*) FROM alumno_sesiones')->fetchColumn(), 0, 'Sin grupos: las sesiones guardadas de los alumnos tocados se rehacen');
t_eq((int) $pdo->query('SELECT COUNT(*) FROM student_groups')->fetchColumn() + (int) $pdo->query('SELECT COUNT(*) FROM group_members')->fetchColumn(), 0,
    'Sin grupos: grupos y miembros quedan vacíos');
t_eq(SinGrupos::migrar($pdo), ['citas' => 0, 'nuevas' => 0, 'borradas' => 0, 'logs' => 0], 'Sin grupos: la segunda vez no hace nada');
// Las tablas siguen ahí porque el FK de las citas las necesita para insertar.
$pdo->exec("INSERT INTO appointments (fecha, hora, nombre, apellido, procedimiento, course_id) VALUES ('05-09-26', '09:00', 'X', 'Y', 'Z', 1)");
t_true(true, 'Sin grupos: se siguen pudiendo crear citas con foreign_keys=ON');
