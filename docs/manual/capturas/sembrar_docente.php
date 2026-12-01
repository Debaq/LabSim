<?php

declare(strict_types=1);

/**
 * Siembra, sobre la base que dejó sembrar_portal.php, TODO lo que el panel del
 * docente necesita para sacar las capturas del manual del docente
 * (capturar_docente.py), con datos INVENTADOS:
 *
 *   php sembrar_docente.php <raíz de la copia> <casos_demo.json> <portal.json>
 *
 * NUNCA correr sobre la base de producción. Lo llama capturar_docente.sh,
 * dentro de un contenedor php:7.4-cli, sobre una COPIA de labsim_backend.
 *
 * Qué agrega: la docente con permiso de docente (555) y un segundo docente,
 * dos cursos más, ocho alumnos (los siete nuevos con técnica distinta),
 * los casos 33-42 completos más uno incompleto y uno archivado, carpetas de
 * fichas, citas pasadas y futuras (con duración y de hora fija), atenciones
 * cerradas con el registro del audiómetro (para que la técnica salga puntuada),
 * una abierta, una "no se presentó" y una con falta grave, informes con
 * versión anterior, comentarios por turno y por sección con respuestas del
 * alumno, mensajes de la bandeja, programa de la asignatura, parámetros por
 * curso, práctica libre con carpetas y tres OSCE (borrador, en curso y
 * publicado, con réplicas).
 *
 * El Examinador y ins() son copia de sembrar_portal.php (ese script corre
 * al incluirlo y no se puede reutilizar).
 * PHP 7.4: nada de match, str_contains ni enums.
 */

if ($argc < 4) {
    fwrite(STDERR, "uso: php sembrar_docente.php <raíz backend> <casos_demo.json> <portal.json>\n");
    exit(1);
}
$raiz = rtrim($argv[1], '/');
$casosDemo = json_decode((string) file_get_contents($argv[2]), true);
$base = json_decode((string) file_get_contents($argv[3]), true);

require_once $raiz . '/src/Clock.php';
Clock::pin();
require_once $raiz . '/src/Db.php';
require_once $raiz . '/src/AudiometriaPaciente.php';
foreach (['AppConfig', 'Courses', 'ProgramaCurso', 'Osce', 'OscePauta', 'OscePreguntas', 'Practica', 'CourseParams'] as $c) {
    require_once $raiz . '/src/' . $c . '.php';
}

$pdo = Db::get();

function ins(PDO $pdo, string $tabla, array $fila): int
{
    $cols = array_keys($fila);
    $pdo->prepare(
        "INSERT INTO {$tabla} (" . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')'
    )->execute(array_values($fila));
    return (int) $pdo->lastInsertId();
}


// --- Examinador simulado del audiómetro --------------------------------------
/**
 * Escribe las filas de action_logs de una audiometría (registro v2: foto
 * del equipo, mano del paciente, milisegundos), igual que la app. Copia de
 * AtExaminador (tests/test_audiometria_tecnica.php) con la cita, el caso y
 * la hora de inicio como parámetros, y algunos errores típicos a elección.
 */
final class Examinador
{
    public $logs = [];
    private $t;
    private $ap;
    private $caseId;
    private $paciente;
    private $estado;

    public function __construct(int $ap, string $caseId, array $caso, string $inicio)
    {
        $this->ap = $ap;
        $this->caseId = $caseId;
        $this->t = (float) strtotime($inicio);
        $this->paciente = new AudiometriaPaciente($caso);
        $this->estado = [
            'prueba' => 'Umbrales', 'freq' => '1000 Hz', 'step' => 5, 'instruccion' => null,
            'canales' => [
                ['on' => false, 'invertido' => false, 'intensity' => '20 dB HL', 'stim' => 'Tono', 'output' => 'Derecha', 'trans' => 'Aerea', 'contin' => 'Continuo'],
                ['on' => false, 'invertido' => false, 'intensity' => '20 dB HL', 'stim' => 'Narrow Band Noise', 'output' => 'Izquierda', 'trans' => 'Aerea', 'contin' => 'Continuo'],
            ],
        ];
        $this->log('audio_caso_cargado', []);
    }

    public function fin(): float
    {
        return $this->t;
    }

    private function log(string $accion, array $payload, float $dt = 0.5): void
    {
        $this->t += $dt;
        $payload['appointment_id'] = $this->ap;
        $payload['case_id'] = $this->caseId;
        $payload['v'] = 2;
        $ms = (int) floor(round($this->t, 3) * 1000);
        $ts = date('Y-m-d H:i:s', intdiv($ms, 1000)) . sprintf('.%03d', $ms % 1000);
        $this->logs[] = ['client_ts' => $ts, 'action' => $accion, 'payload' => $payload];
    }

    public function instruccion(string $cmd): void
    {
        $this->estado['instruccion'] = $cmd;
        $this->log('audio_talkback_press', ['command' => $cmd], 4.0);
    }

    public function transductor(string $trans): void
    {
        $this->estado['canales'][0]['trans'] = $trans;
        $this->log('audio_trans_select', ['ch' => 0, 'trans' => $trans], 2.0);
    }

    public function oido(int $o): void
    {
        $this->estado['canales'][0]['output'] = $o === 0 ? 'Derecha' : 'Izquierda';
        $this->log('audio_output_select', ['ch' => 0, 'output' => $this->estado['canales'][0]['output']], 1.5);
    }

    public function frecuencia(int $hz): void
    {
        $this->estado['freq'] = "{$hz} Hz";
        $this->log('audio_freq_change', ['freq' => $hz], 1.2);
    }

    /** Un estímulo de $dur segundos a $db. Devuelve si levantó la mano. */
    public function tono(int $db, float $dur = 1.5): bool
    {
        if ($this->estado['canales'][0]['intensity'] !== "{$db} dB HL") {
            $this->estado['canales'][0]['intensity'] = "{$db} dB HL";
            $this->log('audio_intensity_change', ['ch' => 0, 'intensity' => $db, 'freq' => (int) $this->estado['freq']], 0.8);
        }
        $c = $this->estado['canales'][0];
        $base = ['ch' => 0, 'freq' => $this->estado['freq'], 'intensity' => $c['intensity'], 'stim' => $c['stim'], 'output' => $c['output'], 'trans' => $c['trans']];
        $f = array_search((int) $this->estado['freq'], AudiometriaPaciente::FRECUENCIAS, true);
        $o = $c['output'] === 'Derecha' ? 0 : 1;
        $via = $c['trans'] === 'Aerea' ? 'aerea' : 'osea';
        $oye = $db >= $this->paciente->umbralSinRuido($via, (int) $f, $o);
        $this->log('audio_stim_button', $base + ['play' => true, 'estado' => $this->estado], 0.6);
        $this->estado['canales'][0]['on'] = true;
        if ($oye) {
            $this->log('audio_respuesta', ['mano' => true], 0.3);
        }
        $this->log('audio_stim_button', $base + ['play' => false, 'estado' => $this->estado], $dur - ($oye ? 0.3 : 0));
        $this->estado['canales'][0]['on'] = false;
        if ($oye) {
            $this->log('audio_respuesta', ['mano' => false], 0.05);
        }
        $this->t += 1.2;
        return $oye;
    }

    /**
     * Una frecuencia: familiarización +10 hasta responder, después -10 tras
     * responder y +5 tras no responder, cierra con 2 respuestas subiendo.
     * Errores: 'sube10' (sube 10 en vez de 5), 'corto' (tonos de 0,5 s),
     * 'una' (cierra con una sola respuesta subiendo).
     */
    public function umbral(int $inicio, array $errores = []): int
    {
        $dur = in_array('corto', $errores, true) ? 0.5 : 1.5;
        $necesarias = in_array('una', $errores, true) ? 1 : 2;
        $db = $inicio;
        while (!$this->tono($db, $dur)) {
            $db += 10;
            if ($db > 120) {
                return $db;
            }
        }
        $asc = [];
        for ($guard = 0; $guard < 40; $guard++) {
            $db -= 10;
            $vieneDeAbajo = false;
            while (true) {
                if ($this->tono($db, $dur)) {
                    if ($vieneDeAbajo) {
                        $asc[$db] = ($asc[$db] ?? 0) + 1;
                        if ($asc[$db] >= $necesarias) {
                            return $db;
                        }
                    }
                    break;
                }
                $db += in_array('sube10', $errores, true) ? 10 : 5;
                $vieneDeAbajo = true;
            }
        }
        return $db;
    }

    /** Un oído completo, en el orden $orden; repite 1 kHz si $repetir. */
    public function oidoCompleto(int $o, array $orden, int $inicio = 40, bool $repetir = true, array $errores = []): void
    {
        $this->oido($o);
        $previo = null;
        foreach ($orden as $hz) {
            $this->frecuencia($hz);
            $previo = $this->umbral($previo === null ? $inicio : $previo + 10, $errores);
        }
        if ($repetir) {
            $this->frecuencia(1000);
            $this->umbral($previo + 10, $errores);
        }
    }

    public function guardar(PDO $pdo, int $userId): void
    {
        $st = $pdo->prepare('INSERT INTO action_logs (user_id, client_ts, action, payload, received_at) VALUES (?, ?, ?, ?, ?)');
        foreach ($this->logs as $l) {
            $st->execute([$userId, $l['client_ts'], $l['action'], json_encode($l['payload'], JSON_UNESCAPED_UNICODE), substr($l['client_ts'], 0, 19)]);
        }
    }
}

$aereos = [1000, 2000, 3000, 4000, 6000, 8000, 500, 250, 125];
$oseos = [1000, 2000, 3000, 4000, 500, 250];

/** Conversación: [[rol, texto, hablante]], un turno cada ~40 s desde $desde. */
function chat(PDO $pdo, int $ap, int $alumna, string $caseId, string $desde, array $turnos): array
{
    $ids = [];
    $t = strtotime($desde);
    foreach ($turnos as $i => $tu) {
        $t += $tu[0] === 'user' ? 35 : 6;
        $ids[$i] = ins($pdo, 'llm_chat_logs', [
            'appointment_id' => $ap, 'student_id' => $alumna, 'case_id' => $caseId, 'role' => $tu[0],
            'content' => $tu[1], 'speaker_label' => $tu[0] === 'assistant' ? ($tu[2] ?? '') : '',
            'created_at' => date('Y-m-d H:i:s', $t),
        ]);
    }
    return $ids;
}

// =============================================================================
// 1) Docentes, cursos y alumnos
// =============================================================================
$curso = (int) $base['curso'];
$docente = (int) $base['docente'];
$valentina = (int) $base['alumna'];
$plataforma = (int) $pdo->query('SELECT id FROM lti_platforms LIMIT 1')->fetchColumn();
$zona = new DateTimeZone('America/Santiago');
$hoy = new DateTimeImmutable('today', $zona);

/** 'Y-m-d' de hoy + $off días. */
function dia(int $off): string
{
    global $hoy;
    return $hoy->modify(($off >= 0 ? '+' : '') . $off . ' days')->format('Y-m-d');
}

$pdo->exec('UPDATE users SET permission = 555 WHERE id = ' . $docente);
$docente2 = ins($pdo, 'users', [
    'role' => 'admin', 'username' => 'marcelo.diaz', 'display_name' => 'Marcelo Díaz Bustos', 'permission' => 555,
    'password_hash' => password_hash('demo', PASSWORD_DEFAULT),
]);
ins($pdo, 'course_teachers', ['course_id' => $curso, 'user_id' => $docente2]);
$curso2 = ins($pdo, 'courses', ['name' => 'Audiología Clínica II', 'created_at' => '2026-08-03 09:30:00']);
$curso3 = ins($pdo, 'courses', ['name' => 'Audiología Clínica I (2025)', 'active' => 0, 'created_at' => '2025-03-10 09:00:00']);
foreach ([$curso2, $curso3] as $c) {
    ins($pdo, 'course_teachers', ['course_id' => $c, 'user_id' => $docente]);
}

$cohorte = [
    // clave => [nombre, usuario, sub LTI, técnica en la audiometría]
    'matias' => ['Matías Orellana Pino', 'matias.orellana@alumnos.ejemplo.cl', 'moodle-1043'],
    'camila' => ['Camila Fuentes Araya', 'camila.fuentes@alumnos.ejemplo.cl', 'moodle-1044'],
    'sebastian' => ['Sebastián Vera Núñez', 'sebastian.vera@alumnos.ejemplo.cl', 'moodle-1045'],
    'daniela' => ['Daniela Cárdenas Mora', 'daniela.cardenas@alumnos.ejemplo.cl', 'moodle-1046'],
    'felipe' => ['Felipe Araya Lagos', 'felipe.araya@alumnos.ejemplo.cl', 'moodle-1047'],
    'francisca' => ['Francisca Bravo Tapia', 'francisca.bravo@alumnos.ejemplo.cl', 'moodle-1048'],
    'ignacio' => ['Ignacio Herrera Salas', 'ignacio.herrera@alumnos.ejemplo.cl', 'moodle-1049'],
];
$al = ['valentina' => $valentina];
foreach ($cohorte as $k => $f) {
    $al[$k] = ins($pdo, 'users', [
        'role' => 'student', 'username' => $f[1], 'display_name' => $f[0],
        'lti_platform_id' => $plataforma, 'lti_sub' => $f[2],
    ]);
    ins($pdo, 'course_students', ['course_id' => $curso, 'user_id' => $al[$k]]);
}
// Segundo curso: tres alumnos con matrícula (uno compartido con el primero).
ins($pdo, 'course_students', ['course_id' => $curso2, 'user_id' => $al['ignacio']]);
foreach ([['Paula Reyes Campos', 'paula.reyes'], ['Tomás Gallardo Rojas', 'tomas.gallardo']] as $i => $f) {
    $uid = ins($pdo, 'users', [
        'role' => 'student', 'username' => $f[1] . '@alumnos.ejemplo.cl', 'display_name' => $f[0],
        'lti_platform_id' => $plataforma, 'lti_sub' => 'moodle-11' . (50 + $i),
    ]);
    ins($pdo, 'course_students', ['course_id' => $curso2, 'user_id' => $uid]);
}
// Alumno de prueba del curso (Pruebas): lo crea la propia clase.
$pdo->exec('UPDATE users SET permission = 555 WHERE id IN (' . $docente . ',' . $docente2 . ')');

// =============================================================================
// 2) Fichas: casos 33-42 + uno incompleto + uno archivado, con carpetas
// =============================================================================
$carpetas = [];
foreach (['Prácticos 2026-2S', 'Práctica libre', 'Electrofisiología'] as $n) {
    $carpetas[$n] = ins($pdo, 'case_folders', ['name' => $n, 'created_by' => $docente]);
}
$enCarpeta = [
    '33' => 'Prácticos 2026-2S', '34' => 'Prácticos 2026-2S', '36' => 'Prácticos 2026-2S', '38' => 'Prácticos 2026-2S',
    '39' => 'Prácticos 2026-2S', '43' => 'Prácticos 2026-2S', '37' => 'Práctica libre', '40' => 'Práctica libre',
    '41' => 'Electrofisiología', '42' => 'Electrofisiología',
];

// Los casos 33, 34, 36 y 37 ya los sembró sembrar_portal.php; se completan:
// hallazgos de otoscopía descritos (menos el 33: queda "otoscopía sin
// describir") y el oído derecho del caso 39 no realizable.
$pacientes = [];
foreach ($casosDemo as $cid => $caso) {
    $snap = $caso['paciente_snapshot'];
    if ($cid === '33') {
        // sin hallazgos descritos a propósito
    } elseif ($cid === '34') {
        $caso['Otoscopia']['hallazgos'] = ['od' => ['normal' => true], 'oi' => ['normal' => true]];
    } else {
        $caso['Otoscopia']['hallazgos'] = ['od' => ['normal' => true], 'oi' => ['normal' => true]];
    }
    unset($caso['paciente_snapshot']['cita_eliminada_en']);
    $snap = $caso['paciente_snapshot'];
    if ($cid === '37') {
        $caso['examenes_previos'] = [['dias' => -700, 'prueba' => 'Audiometría ocupacional', 'OD' => 'Normal', 'OI' => 'Alterado']];
    }
    if ($cid === '39') {
        $caso['Z_OD'] = 'NR';
        $caso['Otoscopia']['hallazgos']['od'] = ['normal' => false, 'cae' => ['cae_normal'], 'texto' => 'Otorrea activa en el conducto derecho; no se logra ver la membrana.'];
    }
    $casosDemo[$cid] = $caso;
    $existe = $pdo->prepare('SELECT patient_id FROM cases WHERE id = ?');
    $existe->execute([$cid]);
    $pid = $existe->fetchColumn();
    if ($pid === false) {
        $pid = ins($pdo, 'patients', [
            'rut' => (string) $snap['rut'], 'nombre' => (string) $snap['nombre'], 'apellido' => (string) $snap['apellido'],
            'fecha_nac' => (string) $snap['fecha_nac'], 'historia_clinica' => (string) ($caso['historia_clinica'] ?? ''),
        ]);
        ins($pdo, 'cases', [
            'id' => $cid, 'data' => json_encode($caso, JSON_UNESCAPED_UNICODE), 'patient_id' => $pid,
            'created_by' => $docente, 'updated_by' => $docente, 'updated_at' => '2026-08-20 12:00:00',
        ]);
    } else {
        $pdo->prepare('UPDATE cases SET data = ? WHERE id = ?')->execute([json_encode($caso, JSON_UNESCAPED_UNICODE), $cid]);
    }
    $pacientes[$cid] = ['id' => (int) $pid, 'snap' => $snap, 'caso' => $caso];
}
// Caso incompleto: copia del 34 (conductivo en OD) con la curva en A (el perfil no la deriva).
$inc = $casosDemo['34'];
$inc['id'] = 43;
$inc['Z_OD'] = 'A';
$inc['paciente_snapshot'] = array_merge($inc['paciente_snapshot'], ['nombre' => 'Marcela Paz', 'apellido' => 'Ibáñez Duarte', 'rut' => '14.882.305-6', 'fecha_nac' => '02-04-1988']);
unset($inc['Otoscopia']['hallazgos']);
$inc['Revision']['tabs']['timpanometria'] = false;
$inc['Revision']['tabs']['otoscopia'] = false;
unset($inc['paciente_snapshot']['cita_eliminada_en']);
$pid = ins($pdo, 'patients', ['rut' => '14.882.305-6', 'nombre' => 'Marcela Paz', 'apellido' => 'Ibáñez Duarte', 'fecha_nac' => '02-04-1988', 'historia_clinica' => '']);
ins($pdo, 'cases', ['id' => '43', 'data' => json_encode($inc, JSON_UNESCAPED_UNICODE), 'patient_id' => $pid, 'created_by' => $docente2, 'updated_by' => $docente2, 'updated_at' => '2026-11-20 16:10:00']);
$pacientes['43'] = ['id' => $pid, 'snap' => $inc['paciente_snapshot'], 'caso' => $inc];
// Caso archivado: copia del 33.
$arch = $casosDemo['33'];
$arch['id'] = 44;
$arch['paciente_snapshot'] = array_merge($arch['paciente_snapshot'], ['nombre' => 'Ricardo', 'apellido' => 'Salinas Ortega', 'rut' => '17.205.114-K', 'fecha_nac' => '19-01-1995']);
$pid = ins($pdo, 'patients', ['rut' => '17.205.114-K', 'nombre' => 'Ricardo', 'apellido' => 'Salinas Ortega', 'fecha_nac' => '19-01-1995', 'historia_clinica' => '']);
ins($pdo, 'cases', ['id' => '44', 'data' => json_encode($arch, JSON_UNESCAPED_UNICODE), 'patient_id' => $pid, 'created_by' => $docente, 'updated_by' => $docente,
    'updated_at' => '2026-05-12 10:00:00', 'archived_at' => '2026-10-30 12:00:00']);
foreach ($enCarpeta as $cid => $nombre) {
    $pdo->prepare('UPDATE cases SET folder_id = ? WHERE id = ?')->execute([$carpetas[$nombre], $cid]);
}
$pdo->prepare("UPDATE patients SET comentario_docente = ? WHERE id = ?")->execute([
    'Caso para la unidad de ruido: pedir a los alumnos que expliquen cómo se protege la audición de un trabajador de faena.', $pacientes['37']['id'],
]);

// =============================================================================
// 3) Citas y atenciones
// =============================================================================

/** Cita nueva. $o: fecha 'Y-m-d', hora, curso, alumno (asignado) o null, dur (min) o null, proc. */
function cita(PDO $pdo, array $p, array $o): int
{
    return ins($pdo, 'appointments', [
        'fecha' => date('d-m-y', strtotime($o['fecha'])), 'hora' => $o['hora'],
        'rut' => $p['snap']['rut'], 'nombre' => $p['snap']['nombre'], 'apellido' => $p['snap']['apellido'],
        'fecha_nac' => $p['snap']['fecha_nac'], 'procedimiento' => $o['proc'] ?? 'Audiometría',
        'case_id' => (string) $p['caso']['id'], 'course_id' => $o['curso'] ?? $GLOBALS['curso'], 'patient_id' => $p['id'],
        'assigned_student_id' => $o['alumno'] ?? null, 'duracion_min' => $o['dur'] ?? null,
        'nota_admin' => $o['nota'] ?? '',
    ]);
}

/** Perfiles de técnica de cada alumno en la audiometría (ver Examinador::umbral). */
$perfiles = [
    'excelente' => ['temas' => 13, 'instr' => true, 'inicio' => 40, 'err' => [], 'repetir' => true, 'oseo' => true],
    'buena' => ['temas' => 10, 'instr' => true, 'inicio' => 40, 'err' => [], 'repetir' => true, 'oseo' => false],
    'media' => ['temas' => 7, 'instr' => true, 'inicio' => 40, 'err' => ['corto'], 'repetir' => true, 'oseo' => false],
    'media2' => ['temas' => 6, 'instr' => true, 'inicio' => 40, 'err' => ['una'], 'repetir' => false, 'oseo' => false],
    'media3' => ['temas' => 8, 'instr' => true, 'inicio' => 40, 'err' => ['sube10'], 'repetir' => true, 'oseo' => false],
    'floja' => ['temas' => 2, 'instr' => false, 'inicio' => 50, 'err' => ['sube10', 'corto', 'una'], 'repetir' => false, 'oseo' => false],
];

/** Nota de evolución del alumno: breve y distinta según quién la escribe. */
function evolucion(array $p, string $perfil): string
{
    $s = $p['snap'];
    $n = trim($s['nombre'] . ' ' . $s['apellido']);
    $base = "Se atiende a {$n}. Se revisa la ficha, se hace la entrevista y se realiza la audiometría tonal por vía aérea en ambos oídos, partiendo por el oído de mejor audición.";
    if ($perfil === 'excelente') {
        return $base . "\nSe confirma el umbral con dos de tres respuestas subiendo y se repite 1 kHz al final. Se completa la vía ósea con enmascaramiento donde corresponde. Se sugiere control según el resultado.";
    }
    if ($perfil === 'floja') {
        return $base . ' No alcancé a repetir 1 kHz.';
    }
    return $base . "\nUmbrales según registro del audiómetro. Se sugiere control.";
}

/** Hora local ('Y-m-d H:i:s' de Santiago) pasada a UTC, como la guarda la base. */
function utc(string $local): string
{
    return gmdate('Y-m-d H:i:s', strtotime($local));
}

/** Preguntas de la entrevista por tema (EntrevistaTecnica::TEMAS) con la respuesta del paciente. */
function entrevista(PDO $pdo, int $ap, int $uid, string $caseId, string $inicio, string $nombre, int $temas): void
{
    $banco = [
        ['¿Qué lo trae hoy por acá?', 'Vengo porque me pidieron un examen de audición.'],
        ['¿Desde cuándo nota que escucha peor?', 'Hace un par de años, de a poco.'],
        ['¿Le pasa en un oído o en los dos?', 'En los dos, aunque a veces siento peor el izquierdo.'],
        ['¿Escucha algún zumbido o pito en los oídos?', 'Sí, un zumbido leve cuando está todo en silencio.'],
        ['¿Ha tenido mareos o sensación de vértigo?', 'No, mareos no he tenido.'],
        ['¿Le duele o le ha dolido algún oído?', 'No, dolor no.'],
        ['¿Ha notado secreción o salida de líquido por el oído?', 'No, nunca.'],
        ['¿Siente el oído tapado o con presión?', 'A veces, después de resfriarme.'],
        ['¿Ha tenido otitis o alguna cirugía de oídos?', 'De niño tuve una otitis, nada más.'],
        ['¿Tiene alguna enfermedad de base, como diabetes o hipertensión?', 'Presión alta, controlada.'],
        ['¿Toma algún medicamento actualmente?', 'Solo el remedio de la presión.'],
        ['¿Ha estado expuesto a ruido en su trabajo?', 'Sí, en el trabajo hay bastante ruido.'],
        ['¿Alguien en su familia tiene problemas de audición?', 'Mi papá usaba audífonos.'],
    ];
    $turnos = [['user', "Buenos días, soy estudiante de fonoaudiología y voy a hacerle la evaluación. ¿Cómo está, {$nombre}?"],
        ['assistant', 'Buenos días. Un poco nervioso, pero bien.', $nombre . ' (Paciente)']];
    foreach (array_slice($banco, 0, $temas) as [$q, $r]) {
        $turnos[] = ['user', $q];
        $turnos[] = ['assistant', $r, $nombre . ' (Paciente)'];
    }
    chat($pdo, $ap, $uid, $caseId, $inicio, $turnos);
}

/** Una atención sobre una cita ya creada: fila + registro del audiómetro + conversación breve. */
function atender(PDO $pdo, int $ap, int $uid, array $p, string $inicio, int $durMin, array $perfil, string $nombrePerfil, string $estado = 'atendido'): int
{
    $cierre = date('Y-m-d H:i:s', strtotime($inicio) + $durMin * 60);
    $att = ins($pdo, 'attendances', [
        'appointment_id' => $ap, 'student_id' => $uid, 'estado' => $estado,
        'nota' => $estado === 'atendido' ? evolucion($p, $nombrePerfil) : '', 'hora_real' => substr(utc($inicio), 11, 5),
        'updated_at' => utc($estado === 'atendido' ? $cierre : date('Y-m-d H:i:s', strtotime($inicio) + 900)),
    ]);
    if ($estado === 'no_show') {
        return $att;
    }
    $caseId = (string) $p['caso']['id'];
    $ex = new Examinador($ap, $caseId, $p['caso'], date('Y-m-d H:i:s', strtotime($inicio) + 6 * 60));
    global $aereos, $oseos;
    if ($perfil['instr']) {
        $ex->instruccion('colocar_fonos');
    }
    $ex->oidoCompleto(0, $aereos, $perfil['inicio'], $perfil['repetir'], $perfil['err']);
    $ex->oidoCompleto(1, $aereos, $perfil['inicio'], $perfil['repetir'], $perfil['err']);
    if ($perfil['oseo']) {
        $ex->instruccion('colocar_vibrador');
        $ex->transductor('Oséa');
        $ex->oidoCompleto(0, $oseos, 40, false);
    }
    $ex->guardar($pdo, $uid);
    entrevista($pdo, $ap, $uid, $caseId, $inicio, $p['snap']['nombre'], $perfil['temas']);
    return $att;
}

$pv = $pacientes;
// --- Ronda 1 (septiembre): las citas de sembrar_portal.php ganan compañeros ---
$cita = $base['citas'];
$att = [];   // [clave] => id de attendance
$resu = function ($ap, $alumno) use ($pdo) {
    $s = $pdo->prepare('SELECT id FROM attendances WHERE appointment_id = ? AND student_id = ?');
    $s->execute([$ap, $alumno]);
    return (int) $s->fetchColumn();
};
$att['v_hernan'] = $resu($cita['hernan'], $valentina);
$att['v_tomas'] = $resu($cita['tomas'], $valentina);
$att['v_carolina'] = $resu($cita['carolina'], $valentina);

$att['m_hernan'] = atender($pdo, $cita['hernan'], $al['matias'], $pv['36'], '2026-09-08 09:40:00', 47, $perfiles['excelente'], 'excelente');
$att['c_hernan'] = atender($pdo, $cita['hernan'], $al['camila'], $pv['36'], '2026-09-08 09:52:00', 44, $perfiles['media'], 'media');
$att['f_hernan'] = atender($pdo, $cita['hernan'], $al['felipe'], $pv['36'], '2026-09-08 10:03:00', 41, $perfiles['floja'], 'floja');
$att['s_tomas'] = atender($pdo, $cita['tomas'], $al['sebastian'], $pv['33'], '2026-09-22 10:05:00', 38, $perfiles['media2'], 'media2');
$att['d_tomas'] = atender($pdo, $cita['tomas'], $al['daniela'], $pv['33'], '2026-09-22 10:10:00', 36, $perfiles['excelente'], 'excelente');
$att['m_tomas'] = atender($pdo, $cita['tomas'], $al['matias'], $pv['33'], '2026-09-22 10:20:00', 35, $perfiles['buena'], 'buena');
$att['c_carolina'] = atender($pdo, $cita['carolina'], $al['camila'], $pv['34'], '2026-10-01 11:08:00', 50, $perfiles['media3'], 'media3');
$att['d_carolina'] = atender($pdo, $cita['carolina'], $al['daniela'], $pv['34'], '2026-10-01 11:12:00', 46, $perfiles['excelente'], 'excelente');
$att['fr_carolina'] = atender($pdo, $cita['carolina'], $al['francisca'], $pv['34'], '2026-10-01 11:20:00', 49, $perfiles['media3'], 'media3');
$att['f_carolina'] = atender($pdo, $cita['carolina'], $al['felipe'], $pv['34'], '2026-10-01 11:25:00', 44, $perfiles['floja'], 'floja');

// --- Hernán, ronda 2 (hace dos semanas): para el Historial del caso 36 ---
$r2 = cita($pdo, $pv['36'], ['fecha' => dia(-14), 'hora' => '09:30', 'proc' => 'Audiometría']);
$t = dia(-14);
$att['v_r2'] = atender($pdo, $r2, $valentina, $pv['36'], "$t 09:36:00", 45, $perfiles['media3'], 'media3');
$att['m_r2'] = atender($pdo, $r2, $al['matias'], $pv['36'], "$t 09:41:00", 40, $perfiles['excelente'], 'excelente');
$att['s_r2'] = atender($pdo, $r2, $al['sebastian'], $pv['36'], "$t 09:50:00", 43, $perfiles['media'], 'media');

// --- Patricia (caso 38), práctico de la semana pasada, con duración ---
$w1 = cita($pdo, $pv['38'], ['fecha' => dia(-5), 'hora' => '10:00', 'dur' => 45, 'proc' => 'Audiometría']);
$t = dia(-5);
$att['v_w1'] = atender($pdo, $w1, $valentina, $pv['38'], "$t 10:04:00", 43, $perfiles['buena'], 'buena');
$att['c_w1'] = atender($pdo, $w1, $al['camila'], $pv['38'], "$t 10:09:00", 47, $perfiles['media'], 'media');
$att['d_w1'] = atender($pdo, $w1, $al['daniela'], $pv['38'], "$t 10:02:00", 41, $perfiles['excelente'], 'excelente');
$att['fr_w1'] = atender($pdo, $w1, $al['francisca'], $pv['38'], "$t 10:15:00", 52, $perfiles['media2'], 'media2');
$att['f_w1'] = atender($pdo, $w1, $al['felipe'], $pv['38'], "$t 10:20:00", 5, $perfiles['floja'], 'floja', 'no_show');

// --- Raúl (caso 39): ayer, con la falta grave de Valentina ---
$w2 = cita($pdo, $pv['39'], ['fecha' => dia(-1), 'hora' => '11:00', 'dur' => 40, 'proc' => 'Impedanciometría y audiometría']);
$t = dia(-1);
$att['v_w2'] = atender($pdo, $w2, $valentina, $pv['39'], "$t 11:03:00", 42, $perfiles['buena'], 'buena');
$att['m_w2'] = atender($pdo, $w2, $al['matias'], $pv['39'], "$t 11:05:00", 38, $perfiles['excelente'], 'excelente');
$att['f_w2'] = atender($pdo, $w2, $al['felipe'], $pv['39'], "$t 11:12:00", 46, $perfiles['floja'], 'floja');
ins($pdo, 'action_logs', [
    'user_id' => $valentina, 'client_ts' => "$t 11:12:10.000", 'received_at' => "$t 11:12:10", 'action' => 'z_no_realizable',
    'payload' => json_encode(['appointment_id' => $w2, 'case_id' => '39', 'screen' => 'tymp', 'side' => 'OD', 'oido_nr' => 'OD', 'v' => 2]),
]);

// --- Hoy: Luis (caso 41), una atención cerrada y una abierta ---
$t0 = cita($pdo, $pv['41'], ['fecha' => dia(0), 'hora' => '10:00', 'dur' => 45, 'proc' => 'Audiometría']);
$td = dia(0);
$att['d_hoy'] = atender($pdo, $t0, $al['daniela'], $pv['41'], "$td 10:03:00", 38, $perfiles['excelente'], 'excelente');
// Abierta (Camila): empezó hace poco; sin cierre.
$ahora = new DateTimeImmutable('now', $zona);
$ini = $ahora->modify('-18 minutes')->format('Y-m-d H:i:s');
$att['c_hoy'] = ins($pdo, 'attendances', [
    'appointment_id' => $t0, 'student_id' => $al['camila'], 'estado' => 'atendiendo', 'nota' => '',
    'hora_real' => gmdate('H:i', $ahora->modify('-18 minutes')->getTimestamp()), 'updated_at' => gmdate('Y-m-d H:i:s', $ahora->modify('-2 minutes')->getTimestamp()),
]);
$ex = new Examinador($t0, '41', $pv['41']['caso'], $ini);
$ex->instruccion('colocar_fonos');
$ex->oidoCompleto(0, $aereos, 40, true);
$ex->guardar($pdo, $al['camila']);

// --- Turnos registrados por la app (atraso y box), de los dos días con duración ---
foreach ([[-5, $w1, '10:00', '10:45', ['valentina' => 4, 'camila' => 9, 'daniela' => 2, 'francisca' => 15]],
          [-1, $w2, '11:00', '11:40', ['valentina' => 3, 'matias' => 5, 'felipe' => 12]]] as [$off, $apx, $ini1, $fin1, $quienes]) {
    foreach ($quienes as $k => $m) {
        $f = date('d-m-y', strtotime(dia($off)));
        ins($pdo, 'action_logs', [
            'user_id' => $al[$k], 'client_ts' => dia($off) . ' 09:55:00.000', 'received_at' => dia($off) . ' 09:55:00', 'action' => 'agenda_turnos',
            'payload' => json_encode(['fecha' => $f, 'turnos' => [['appointment_id' => $apx, 'inicio' => $ini1, 'fin' => $fin1]]]),
        ]);
    }
}

// =============================================================================
// 4) Informes, comentarios, respuestas del alumno
// =============================================================================
$otos = static function (string $conclusion, string $obs = '') {
    return json_encode([
        'od' => ['cuadrantes' => [], 'cae' => ['cae_normal'], 'observaciones' => $obs ?: 'Membrana timpánica íntegra y translúcida.'],
        'oi' => ['cuadrantes' => [], 'cae' => ['cae_normal'], 'observaciones' => ''],
        'conclusion' => $conclusion,
    ], JSON_UNESCAPED_UNICODE);
};
foreach (['m_tomas' => 'tomas', 'd_tomas' => 'tomas', 'd_carolina' => 'carolina', 'c_carolina' => 'carolina', 'fr_carolina' => 'carolina'] as $k => $_) {
    $a = $att[$k];
    ins($pdo, 'reports', ['attendance_id' => $a, 'tipo' => 'OTOSCOPIA', 'data' => $otos('Otoscopia bilateral sin hallazgos.'),
        'created_at' => '2026-10-01 11:30:00', 'updated_at' => '2026-10-01 11:30:00']);
}
$curva = static function (string $lado, int $int, array $lat): array {
    return [
        'side' => $lado, 'int' => $int, 'average' => 2000, 'stim' => 'Click', 'pol' => 'Rarefacción', 'rate' => 21.1,
        'filter_passhigh' => 100, 'filter_down' => 3000, 'transductor' => 'Inserto',
        'LatAmp' => ['I' => [$lat[0], 0.22], 'III' => [$lat[1], 0.24], 'V' => [$lat[2], 0.46]],
        'tecnica' => ['barridos_aceptados' => 2000, 'barridos_rechazados' => 41, 'impedancia_max_kohm' => 3.4],
    ];
};
$abr = static function (string $hallazgos, string $conclusion) use ($curva) {
    return json_encode([
        'curvas' => ['1' => $curva('OI', 80, [1.6, 3.7, 5.6]), '2' => $curva('OD', 80, [1.7, 3.8, 5.7]), '3' => $curva('OD', 40, [0, 0, 7.9])],
        'umbral_informado' => ['OD' => 30, 'OI' => 25],
        'tecnica' => [
            'transductor' => 'Inserto', 'montaje' => 'Ipsilateral', 'ventana_ms' => 12,
            'electrodos' => ['vertex' => 'Cz', 'right' => 'A2', 'left' => 'A1', 'ground' => 'Fpz'],
            'impedancias_kohm' => ['vertex' => 2.8, 'right' => 3.4, 'left' => 3.0, 'ground' => 2.5],
            'impedancia_max_kohm' => 3.4, 'impedancia_desbalance_kohm' => 0.6, 'impedancia_en_norma' => true, 'rechazo_artefacto_uv' => 25,
        ],
        'hallazgos' => $hallazgos, 'conclusion' => $conclusion,
    ], JSON_UNESCAPED_UNICODE);
};
ins($pdo, 'reports', ['attendance_id' => $att['d_carolina'], 'tipo' => 'ABR', 'created_at' => '2026-10-01 11:50:00', 'updated_at' => '2026-10-01 11:55:00',
    'data' => $abr('Ondas I, III y V presentes en ambos oídos con latencias dentro de lo esperado.', 'Respuesta de tronco cerebral normal bilateral.')]);
// El informe ABR de Valentina (Carolina) tiene una versión anterior: la que escribió antes de corregirlo.
$pdo->exec("UPDATE reports SET version = 2, updated_at = '2026-10-01 12:05:00' WHERE id = " . (int) $base['informes']['abr_carolina']);
$antes = json_decode((string) $pdo->query('SELECT data FROM reports WHERE id = ' . (int) $base['informes']['abr_carolina'])->fetchColumn(), true);
$antes['conclusion'] = 'Latencias prolongadas en OD.';
$antes['hallazgos'] = 'OD con latencias prolongadas.';
ins($pdo, 'report_versions', ['report_id' => (int) $base['informes']['abr_carolina'], 'version' => 1,
    'data' => json_encode($antes, JSON_UNESCAPED_UNICODE), 'guardado_at' => '2026-10-01 11:55:00', 'reemplazado_at' => '2026-10-01 12:05:00']);
ins($pdo, 'reports', ['attendance_id' => $att['m_w2'], 'tipo' => 'OTOSCOPIA', 'data' => $otos('Otoscopia con otorrea derecha.'),
    'created_at' => dia(-1) . ' 11:20:00', 'updated_at' => dia(-1) . ' 11:20:00']);

// Comentarios de la docente por sección, con la respuesta del alumno.
$com = function (int $attId, string $seccion, string $texto, string $cuando, int $teacher) use ($pdo) {
    return ins($pdo, 'attendance_comments', ['attendance_id' => $attId, 'section' => $seccion, 'teacher_id' => $teacher, 'comment' => $texto, 'created_at' => $cuando]);
};
$cProc = (int) $pdo->query("SELECT id FROM attendance_comments WHERE attendance_id = " . $att['v_hernan'] . " AND section = 'procedimiento'")->fetchColumn();
$cEvo = $com($att['v_hernan'], 'evolucion', 'Falta el resultado en la evolución: escribe qué encontraste en cada oído, con los umbrales o el promedio tonal, antes de sugerir audífonos.', '2026-09-10 18:20:00', $docente);
ins($pdo, 'attendance_comment_replies', ['comment_id' => $cProc, 'author_id' => $docente, 'autor' => 'docente', 'texto' => '¿Pudiste revisar el paso de subir de a 5 dB? Cualquier duda la vemos en la próxima clase.', 'leido' => 1, 'created_at' => '2026-09-12 09:10:00']);
ins($pdo, 'attendance_comment_replies', ['comment_id' => $cProc, 'author_id' => $valentina, 'autor' => 'alumno', 'texto' => 'Sí, profe. Lo repasé con el apunte y ahora entiendo por qué hay que subir de a 5 dB después de no responder. En el próximo práctico lo aplico.', 'leido' => 0, 'created_at' => '2026-09-12 20:31:00']);
ins($pdo, 'attendance_comment_replies', ['comment_id' => $cEvo, 'author_id' => $valentina, 'autor' => 'alumno', 'texto' => 'Anotado, la próxima vez dejo los umbrales por oído en la evolución.', 'leido' => 1, 'created_at' => '2026-09-11 08:02:00']);
$cEvoC = (int) $pdo->query("SELECT id FROM attendance_comments WHERE attendance_id = " . $att['v_carolina'] . " AND section = 'evolucion'")->fetchColumn();
ins($pdo, 'attendance_comment_replies', ['comment_id' => $cEvoC, 'author_id' => $valentina, 'autor' => 'alumno', 'texto' => 'Gracias por la observación. Agrego el grado de la pérdida con el promedio tonal y la derivación a otorrino.', 'leido' => 0, 'created_at' => '2026-10-04 19:10:00']);
$com($att['f_hernan'], 'procedimiento', 'No le diste la instrucción al paciente antes de partir y subiste siempre de a 10 dB. Revisa el apunte de la técnica ascendente y vuelve a intentarlo en el práctico de práctica libre.', '2026-09-10 18:30:00', $docente);
$com($att['m_hernan'], 'evolucion', 'Muy buena evolución: ordenada, con el resultado por oído y la sugerencia.', '2026-09-10 18:35:00', $docente);
// Comentarios por turno de la conversación de Hernán (el de la señora Gladys).
$turnoGladys = (int) $pdo->query("SELECT id FROM llm_chat_logs WHERE appointment_id = {$cita['hernan']} AND student_id = {$valentina} AND speaker_label LIKE 'Gladys%'")->fetchColumn();
ins($pdo, 'chat_comments', ['chat_log_id' => $turnoGladys, 'teacher_id' => $docente, 'created_at' => '2026-09-10 18:15:00',
    'comment' => 'La acompañante aportó un dato importante (dice que el paciente asiente sin entender) y no la tomaste en cuenta. Pregúntale a ella también.']);

// =============================================================================
// 5) Bandeja: mensajes de la docente, de otro docente y de la OIRS
// =============================================================================
foreach ($al as $k => $uid) {
    ins($pdo, 'inbox_messages', ['student_id' => $uid, 'tipo' => 'mensaje', 'remitente' => 'Andrea Soto Vidal', 'sender_admin_id' => $docente,
        'asunto' => 'Práctico del jueves: ficha del paciente', 'created_at' => dia(-3) . ' 18:00:00', 'leido' => $k === 'valentina' ? 0 : 1,
        'cuerpo' => 'Revisen la ficha del paciente antes de llegar al box. Recuerden darle la instrucción antes de empezar los tonos y repetir 1 kHz al final.']);
}
ins($pdo, 'inbox_messages', ['student_id' => $valentina, 'tipo' => 'mensaje', 'remitente' => 'Andrea Soto Vidal', 'sender_admin_id' => $docente,
    'asunto' => 'Tu informe de ABR', 'created_at' => dia(-6) . ' 12:40:00',
    'cuerpo' => 'Valentina: revisé tu informe de ABR del caso de Carolina. La conclusión mejoró mucho respecto de la primera versión.']);
ins($pdo, 'inbox_messages', ['student_id' => $docente, 'tipo' => 'mensaje', 'remitente' => 'Marcelo Díaz Bustos', 'sender_admin_id' => $docente2,
    'asunto' => 'Pauta del OSCE de electrofisiología', 'created_at' => dia(-2) . ' 16:20:00',
    'cuerpo' => 'Andrea, dejé cargada la pauta de la estación de limpieza de electrodos. Cuando puedas revísala y me dices si cambiamos algún ítem crítico.']);
ins($pdo, 'inbox_messages', ['student_id' => $al['daniela'], 'tipo' => 'merito', 'remitente' => 'OIRS (simulada)', 'asunto' => 'Felicitación por tu atención',
    'cuerpo' => 'El paciente dice que fue muy claro lo que había que hacer en cada etapa del examen y que se sintió acompañado.',
    'appointment_id' => $cita['tomas'], 'patient_id' => $pv['33']['id'], 'created_at' => '2026-09-22 10:50:00']);
ins($pdo, 'inbox_messages', ['student_id' => $al['felipe'], 'tipo' => 'reclamo', 'remitente' => 'OIRS (simulada)', 'asunto' => 'Sugerencia de mejora sobre tu atención',
    'cuerpo' => 'El paciente sintió que el examen empezó sin explicarle nada: no supo cuándo tenía que levantar la mano.',
    'appointment_id' => $cita['hernan'], 'patient_id' => $pv['36']['id'], 'created_at' => '2026-09-08 10:50:00']);
ins($pdo, 'inbox_messages', ['student_id' => $al['matias'], 'tipo' => 'merito', 'remitente' => 'OIRS (simulada)', 'asunto' => 'Felicitación por tu atención',
    'cuerpo' => 'Don Hernán quedó contento: le explicaste con calma y conversaste también con su esposa.',
    'appointment_id' => $cita['hernan'], 'patient_id' => $pv['36']['id'], 'created_at' => '2026-09-08 10:30:00']);

// =============================================================================
// 6) Programa de la asignatura y parámetros del curso
// =============================================================================
$programa = [
    ['competencia', 'C1', 'Unidad I', 'Realiza evaluaciones audiológicas básicas con criterios técnicos y éticos.', ['informacion', 'procedimiento', 'calidad'], []],
    ['resultado', 'RA 1.1', 'Unidad I', 'Aplica la técnica de la audiometría tonal liminar según el protocolo.', ['procedimiento', 'calidad'], ['audiometria']],
    ['resultado', 'RA 1.2', 'Unidad I', 'Registra e interpreta los umbrales obtenidos y los comunica por escrito.', ['identificacion', 'informe', 'registro'], ['audiometria', 'otoscopia']],
    ['resultado', 'RA 2.1', 'Unidad II', 'Ejecuta la impedanciometría y reconoce sus patrones.', ['procedimiento', 'identificacion'], ['impedanciometria']],
    ['resultado', 'RA 2.2', 'Unidad II', 'Realiza el PEATC con control de calidad del registro.', ['procedimiento', 'calidad'], ['peatc']],
    ['resultado', 'RA 3.1', 'Unidad III', 'Colabora con otros profesionales en el equipo de salud.', [], []],
];
foreach ($programa as $i => [$tipo, $cod, $uni, $txt, $evid, $exs]) {
    ProgramaCurso::guardar($curso, 0, $tipo, $cod, $uni, $txt, $evid, $exs);
}
$vemp = CourseParams::all()['normative_data.vemp']['defaults'];
$vemp['CVEMP']['p13']['lat'] = 13.4;
AppConfig::set('normative_data.vemp', $vemp, $curso);

// =============================================================================
// 7) Práctica libre con carpetas
// =============================================================================
$pf1 = ins($pdo, 'practice_folders', ['nombre' => 'Capítulo 1: Audiometría tonal', 'orden' => 1, 'created_by' => $docente]);
$pf2 = ins($pdo, 'practice_folders', ['nombre' => 'Capítulo 4: Electrofisiología', 'orden' => 2, 'created_by' => $docente]);
foreach ([[$pf1, '37', 'Audiometría', 1], [$pf1, '40', 'Audiometría', 0], [$pf2, '41', 'PEATC', 0], [$pf2, '42', 'VEMP', 0]] as $i => [$f, $c, $pr, $est]) {
    ins($pdo, 'practice_items', ['folder_id' => $f, 'case_id' => $c, 'procedimiento' => $pr, 'show_study_sheet' => $est, 'orden' => $i, 'created_by' => $docente]);
}

// =============================================================================
// 8) Citas futuras: próximos 7 y 30 días (hora fija y con duración, todo el curso y un alumno)
// =============================================================================
cita($pdo, $pv['40'], ['fecha' => dia(2), 'hora' => '10:00', 'dur' => 45, 'proc' => 'Audiometría']);
cita($pdo, $pv['41'], ['fecha' => dia(3), 'hora' => '15:00', 'alumno' => $al['ignacio'], 'proc' => 'PEATC', 'nota' => 'Recuperación del práctico.']);
cita($pdo, $pv['35'], ['fecha' => dia(6), 'hora' => '09:30', 'dur' => 40, 'proc' => 'Audiometría infantil']);
cita($pdo, $pv['42'], ['fecha' => dia(9), 'hora' => '11:00', 'proc' => 'VEMP']);
cita($pdo, $pv['34'], ['fecha' => dia(15), 'hora' => '10:00', 'dur' => 45, 'proc' => 'Otoscopia, audiometría y PEATC']);
cita($pdo, $pv['36'], ['fecha' => dia(22), 'hora' => '09:30', 'dur' => 45, 'proc' => 'Audiometría']);
// Un caso con cita fija para Valentina (para provocar el choque de horario al agendar otro a la misma hora).
cita($pdo, $pv['38'], ['fecha' => dia(7), 'hora' => '16:00', 'alumno' => $valentina, 'proc' => 'Audiometría']);

// =============================================================================
// 9) LTI: clave del curso, contexto vinculado y la docente con su identidad Moodle
// =============================================================================
// Segunda clave LTI, sin curso por defecto: con ella el launch de la docente trae un curso de Moodle sin vincular.
$plataforma2 = ins($pdo, 'lti_platforms', ['version' => '1.1', 'consumer_key' => 'labsim-docentes', 'shared_secret' => 'secreto-docentes']);
$pdo->exec("UPDATE users SET lti_platform_id = {$plataforma2}, lti_sub = 'moodle-9001' WHERE id = {$docente}");
ins($pdo, 'course_lti_contexts', ['lti_platform_id' => $plataforma, 'context_id' => 'AUD301', 'course_id' => $curso]);
ins($pdo, 'user_lti_contexts', ['user_id' => $docente, 'lti_platform_id' => $plataforma2, 'context_id' => 'AUD302', 'context_label' => 'Audiología Clínica II (Moodle)']);

// Referencia profesional del caso 36 (la marca el administrador; acá se siembra para ver la insignia).
$pdo->prepare("INSERT INTO app_config (k, course_id, v) VALUES (?, NULL, ?)")->execute(['reference_appointment:36', json_encode(['appointment_id' => $cita['hernan'], 'user_id' => $al['matias']])]);

// Base de otoscopías (para "Elegir de la base"): seis fotos clasificadas; los archivos los copia el script de capturas.
$tiposBase = ['normal', 'cerumen', 'perforacion', 'ome', 'timpanoesclerosis', 'retraccion'];
foreach ($tiposBase as $i => $tipo) {
    ins($pdo, 'otoscopia_biblioteca', ['ancho' => 640, 'alto' => 640, 'rotacion' => 0, 'centro_x' => 320, 'centro_y' => 320, 'lado' => 600,
        'anterior' => $i % 2 ? 'izq' : 'der', 'tipo' => $tipo, 'notas' => '', 'nombre_archivo' => 'ejemplo_' . ($i + 1) . '.jpg', 'created_by' => $docente]);
}

// =============================================================================
// 10) OSCE: borrador, en curso y publicado (con réplicas)
// =============================================================================
$cfgOsce = static function (string $nombre, array $extra = []): array {
    return Osce::limpiarConfig(array_merge([
        'nombre' => $nombre, 'inicio_programado' => dia(14) . ' 09:00', 'duracion_min' => 8, 'pausa_min' => 2,
        'pausa_vueltas_min' => 10, 'circuitos' => 1, 'exigencia' => 60, 'nota_aprobacion' => '4,0', 'rotacion' => 'cadena', 'por_turno' => 2,
    ], $extra));
};
$pautaValores = static function (int $estId, int $nivel) {
    // nivel 0 = todo bien; mayor = más fallas. Devuelve [item_id => ['valor' => ...]].
    $out = [];
    foreach (OscePauta::items($estId) as $i => $it) {
        if ($it['tipo'] === 'impedancias') {
            $n = count(($it['cfg']['electrodos'] ?? []));
            $out[(int) $it['id']] = ['valor' => array_slice([2.1, 2.8, 3.0, 2.4, 2.2, 2.6], 0, $n)];
            continue;
        }
        $ops = OscePauta::opciones($it);
        $k = ($i % 5 < $nivel) ? count($ops) - 1 - ($i % 2) : 0;
        $out[(int) $it['id']] = ['valor' => $ops[max(0, min($k, count($ops) - 1))]['v']];
    }
    return $out;
};
$preguntasBase = static function (int $estId) {
    OscePreguntas::agregar($estId, OscePreguntas::limpiar(['tipo' => 'alternativa', 'puntaje' => 1,
        'enunciado' => '¿Qué impedancia máxima por electrodo se acepta antes de registrar un PEATC?',
        'opciones' => "*Hasta 5 kΩ y con diferencia entre electrodos menor de 2 kΩ\nHasta 15 kΩ sin importar la diferencia\nNo importa si se usa gel conductor\nSolo se mide el electrodo de tierra"]));
    OscePreguntas::agregar($estId, OscePreguntas::limpiar(['tipo' => 'alternativa', 'puntaje' => 1,
        'enunciado' => '¿Qué onda del PEATC es la más estable y se usa para buscar el umbral?',
        'opciones' => "Onda I\nOnda III\n*Onda V\nOnda VII"]));
    OscePreguntas::agregar($estId, OscePreguntas::limpiar(['tipo' => 'desarrollo', 'puntaje' => 3,
        'enunciado' => 'Explica por qué se repite la curva a una misma intensidad y qué se espera encontrar.',
        'pauta' => "Replicar confirma que la onda es reproducible y no ruido (1 punto).\nSe espera que las ondas coincidan en latencia entre una y otra curva (1 punto).\nSi no se replica, se sigue promediando o se revisa el montaje (1 punto)."]));
    OscePreguntas::agregar($estId, OscePreguntas::limpiar(['tipo' => 'desarrollo', 'puntaje' => 3,
        'enunciado' => 'Describe cómo se obtiene el umbral electrofisiológico en un PEATC con click.',
        'pauta' => "Se parte de una intensidad alta y se baja de a 10-20 dB (1 punto).\nSe busca la mínima intensidad con onda V replicable (1 punto).\nSe informa en dB nHL y se distingue del umbral conductual (1 punto)."]));
};
$osce = [];

// --- A: borrador -----------------------------------------------------------
$oa = Osce::crear($curso, $cfgOsce('Prueba práctica electrofisiología'), $docente, true);
Osce::sincronizarAlumnos($oa);
$estA = Osce::estaciones($oa);
OscePauta::cargarBase((int) $estA[0]['id'], 'peatc');
$preguntasBase((int) $estA[1]['id']);
foreach (array_slice(Osce::participantes($oa), 0, 5) as $i => $p) {
    $uid = array_values($al)[$i];
    Osce::asignarTarjeta($oa, (int) $p['id'], $uid);
}
$osce['borrador'] = $oa;

// --- B: en curso (ensayo de la semana pasada, con un ausente) --------------------
$ob = Osce::crear($curso, $cfgOsce('Ensayo OSCE: PEATC y AABR', ['inicio_programado' => dia(0) . ' 09:00']), $docente, true);
Osce::sincronizarAlumnos($ob);
$estB = Osce::estaciones($ob);
OscePauta::cargarBase((int) $estB[0]['id'], 'peatc');
$preguntasBase((int) $estB[1]['id']);
$partsB = Osce::participantes($ob);
foreach ($partsB as $i => $p) {
    Osce::asignarTarjeta($ob, (int) $p['id'], array_values($al)[$i]);
}
Osce::iniciar($ob);
Osce::marcarAusente($ob, 8, true);
// Dos alumnos ya empezaron la estación de limpieza de electrodos (la evalúa el docente en la tablet).
foreach (array_slice($partsB, 0, 2) as $k => $p) {
    Osce::iniciarReloj(Osce::obtener($ob), (int) $p['id'], (int) $estB[0]['id']);
    OscePauta::guardar((int) $estB[0]['id'], (int) $p['id'], $pautaValores((int) $estB[0]['id'], $k), '', $k === 1, $docente);
}
$osce['en_curso'] = $ob;

// --- C: publicado, con resultados y réplicas ---------------------------------
$oc = Osce::crear($curso, $cfgOsce('Prueba práctica ABR', ['inicio_programado' => dia(-20) . ' 09:00']), $docente, true);
Osce::sincronizarAlumnos($oc);
$estC = Osce::estaciones($oc);
OscePauta::cargarBase((int) $estC[0]['id'], 'peatc');
$preguntasBase((int) $estC[1]['id']);
$partsC = Osce::participantes($oc);
foreach ($partsC as $i => $p) {
    Osce::asignarTarjeta($oc, (int) $p['id'], array_values($al)[$i]);
}
Osce::iniciar($oc);
foreach ($partsC as $i => $p) {
    OscePauta::guardar((int) $estC[0]['id'], (int) $p['id'], $pautaValores((int) $estC[0]['id'], $i % 4),
        $i === 2 ? 'Cuida el orden: limpió la zona de Fpz antes que la de Cz.' : '', true, $docente);
    $resp = [];
    foreach (OscePreguntas::preguntas((int) $estC[1]['id']) as $q) {
        $resp[(int) $q['id']] = $q['tipo'] === 'alternativa'
            ? [($i % 3 === 0 && $q['id'] % 2) ? 0 : $q['correctas'][0]]
            : 'La curva se repite para confirmar que la onda V aparece siempre en la misma latencia; si no coincide se sigue promediando.';
    }
    OscePreguntas::guardarRespuestas((int) $estC[1]['id'], (int) $p['id'], $resp, true);
}
// Corrección de las respuestas de desarrollo a mano (la IA no corre en la copia): la mitad corregida, la otra pendiente.
$res = $pdo->query("SELECT r.id, r.entrega_id, e.participante_id FROM osce_resultado r JOIN osce_entrega e ON e.id = r.entrega_id
    JOIN osce_pregunta q ON q.id = r.pregunta_id WHERE q.estacion_id = " . (int) $estC[1]['id'] . " AND q.tipo = 'desarrollo' ORDER BY r.id")->fetchAll();
foreach ($res as $j => $r) {
    if ($j % 4 < 2) {
        $pdo->prepare("UPDATE osce_resultado SET puntaje = ?, fuente = 'docente', comentario = ?, evaluador_id = ? WHERE id = ?")
            ->execute([2.0, 'Falta decir qué se hace si la curva no se replica.', $docente, $r['id']]);
    }
}
foreach (array_unique(array_column($res, 'participante_id')) as $pid) {
    OscePreguntas::recalcular((int) $estC[1]['id'], (int) $pid);
}
Osce::cerrar($oc);
Osce::publicar($oc, true);
// Réplicas: dos alumnos discuten una respuesta ya corregida.
$rep = 0;
foreach ($res as $j => $r) {
    if ($j % 4 < 2 && $rep < 2) {
        OscePreguntas::replicar((int) $r['participante_id'], (int) $r['id'],
            $rep === 0 ? 'Yo expliqué que se sigue promediando si no coincide; creo que esa parte estaba bien.' : 'Mencioné que la onda V es reproducible, ¿puede revisarse el puntaje?');
        $rep++;
    }
}
$osce['publicado'] = $oc;

echo json_encode([
    'curso' => $curso, 'curso2' => $curso2, 'curso3' => $curso3, 'docente' => $docente, 'docente2' => $docente2,
    'plataforma' => $plataforma, 'plataforma2' => $plataforma2, 'alumnos' => $al, 'citas' => $cita + ['ronda2' => $r2, 'w1' => $w1, 'w2' => $w2, 'hoy' => $t0],
    'att' => $att, 'fecha_choque' => dia(7), 'informes' => $base['informes'],
] + (isset($osce) ? ['osce' => $osce] : [])) . "\n";
