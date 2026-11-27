<?php

declare(strict_types=1);

/**
 * Informe de seguimiento de un alumno, para imprimir o guardar como PDF
 * desde el navegador (fase 4 de docs/roadmap_seguimiento.md): lo mismo que
 * su ficha (student.php) en una hoja, para conversarlo con él o para la
 * evaluación. Solo prácticos cerrados; la práctica libre va aparte en la
 * ficha. Mismo acceso que la ficha: el docente, solo alumnos de sus cursos.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../../src/Courses.php';
require_once __DIR__ . '/../../src/Metrics.php';
require_once __DIR__ . '/../../src/AtencionTecnica.php';
require_once __DIR__ . '/../../src/TecnicaComparada.php';
require_once __DIR__ . '/../../src/AlumnoIndicadores.php';
require_once __DIR__ . '/../../src/AudiometriaTecnicaVista.php';
require_once __DIR__ . '/../../src/CourseAvance.php';
require_once __DIR__ . '/../../views/indicadores/tecnica.php';

$me = Auth::requireAdminSession();
$pdo = Db::get();
$studentId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
$stmt->execute([$studentId]);
$student = $stmt->fetch();
$stmt->closeCursor();
if ($student && (int) $me['permission'] !== Auth::PERMISSION_ADMIN) {
    $roster = Courses::rosterUserIds(Courses::teacherCourseIds((int) $me['id']));
    if (!in_array($studentId, $roster, true)) {
        $student = null;
    }
}
if (!$student) {
    http_response_code(404);
    echo 'Alumno no encontrado.';
    exit;
}

$stmt = $pdo->prepare(
    "SELECT att.hora_real, att.updated_at, a.id AS appointment_id, a.fecha, a.nombre, a.apellido, a.procedimiento
       FROM attendances att JOIN appointments a ON a.id = att.appointment_id
      WHERE att.student_id = ? AND att.estado = 'atendido' AND " . Practica::sinPractica('a') . '
      ORDER BY att.updated_at'
);
$stmt->execute([$studentId]);
$atenciones = $stmt->fetchAll();   // de la más vieja a la más nueva

$tecnicas = AtencionTecnica::deAtenciones($studentId, array_map('intval', array_column($atenciones, 'appointment_id')));
$cronologicas = [];
$serie = [];
foreach ($atenciones as $a) {
    $t = $tecnicas[(int) $a['appointment_id']] ?? null;
    if ($t !== null && $t['puntaje']['pct'] !== null) {
        $cronologicas[] = $t;
        $serie[] = (int) $t['puntaje']['pct'];
    }
}
$promedio = AlumnoIndicadores::promedio($serie);
// Frente al curso en los mismos pacientes (TecnicaComparada): el crudo
// baja cuando los casos piden más.
$frenteCurso = TecnicaComparada::porAlumno([$studentId => array_map('intval', array_column($atenciones, 'appointment_id'))])[$studentId];
$tendencia = $frenteCurso['tendencia'];
$seriesExamen = AlumnoIndicadores::seriesPorExamen($cronologicas);
$pasos = array_slice(AlumnoIndicadores::pasosDificiles($cronologicas), 0, 10);
$avisos = AlumnoIndicadores::avisos($cronologicas, AtencionTecnica::CORTOS, true, $frenteCurso['series']['examenes']);
$duraciones = [];
foreach ($atenciones as $a) {
    $d = Metrics::attendanceDurationSeconds($a['hora_real'], $a['updated_at']);
    if ($d !== null && $d <= CourseAvance::DURACION_MAX_S) {
        $duraciones[] = $d;
    }
}
$stmt = $pdo->prepare('SELECT c.name FROM courses c JOIN course_students cs ON cs.course_id = c.id WHERE cs.user_id = ? ORDER BY c.name');
$stmt->execute([$studentId]);
$cursos = $stmt->fetchAll(PDO::FETCH_COLUMN);
$fecha = static fn(array $a): string => (string) ($a['fecha'] ?: substr((string) $a['updated_at'], 0, 10));
$css = static fn(string $f): string => '../css/' . $f . '?v=' . admin_asset_version(__DIR__ . '/../css/' . $f);

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Seguimiento · <?= htmlspecialchars($student['display_name']) ?></title>
<link rel="stylesheet" href="<?= $css('tokens.css') ?>">
<link rel="stylesheet" href="<?= $css('base.css') ?>">
<link rel="stylesheet" href="<?= $css('indicadores.css') ?>">
<style>
    body { max-width: 52rem; margin: 2rem auto; padding: 0 1.5rem; }
    h1 { font-size: 1.4rem; margin: 0 0 0.2rem; }
    h2 { font-size: 1.05rem; margin: 1.6rem 0 0.4rem; border-bottom: 1px solid var(--color-border); padding-bottom: 0.2rem; }
    .sub { color: var(--color-muted); font-size: 0.85rem; margin: 0 0 1rem; }
    .cifras { display: flex; gap: 0.8rem; flex-wrap: wrap; }
    .cifra { border: 1px solid var(--color-border); border-radius: 6px; padding: 0.4rem 0.8rem; min-width: 8rem; }
    .cifra b { display: block; font-size: 1.3rem; }
    .cifra span { font-size: 0.78rem; color: var(--color-muted); }
    table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
    th, td { text-align: left; padding: 0.25rem 0.4rem; border-bottom: 1px solid var(--color-border); vertical-align: top; }
    .acciones { margin: 1rem 0; }
    @media print {
        .acciones { display: none; }
        body { margin: 0; max-width: none; }
        h2 { break-after: avoid; }
        .examen, .paso, tr { break-inside: avoid; }
    }
</style>
</head>
<body>
<div class="acciones">
    <a href="student.php?id=<?= (int) $studentId ?>">&larr; Volver a la ficha</a>
    &nbsp; <button type="button" class="btn btn--sm" onclick="window.print()">Imprimir o guardar como PDF</button>
</div>

<h1>Seguimiento de <?= htmlspecialchars($student['display_name']) ?></h1>
<p class="sub">
    <?= htmlspecialchars(implode(', ', $cursos) ?: 'sin curso') ?>
    <?php if ($atenciones): ?> · prácticos del <?= htmlspecialchars($fecha($atenciones[0])) ?> al <?= htmlspecialchars($fecha(end($atenciones))) ?><?php endif; ?>
    · generado el <?= htmlspecialchars(date('d-m-Y')) ?>
</p>

<div class="cifras">
    <div class="cifra"><b><?= count($atenciones) ?></b><span>atenciones cerradas</span></div>
    <div class="cifra"><b style="color:<?= AudiometriaTecnicaVista::color($promedio) ?>;"><?= htmlspecialchars(AudiometriaTecnicaVista::pct($promedio)) ?></b>
        <span>técnica promedio<?= $tendencia !== null ? ' · ' . ($tendencia > 0 ? '+' : '') . $tendencia . ' pts frente al curso en los mismos pacientes' : '' ?></span></div>
    <div class="cifra"><b><?= htmlspecialchars(AlumnoIndicadores::minutos(AlumnoIndicadores::mediana($duraciones))) ?></b><span>duración típica de una atención</span></div>
</div>

<?php if ($avisos): ?>
<h2>Para mirar</h2>
<ul>
    <?php foreach ($avisos as $av): ?><li><?= htmlspecialchars($av) ?></li><?php endforeach; ?>
</ul>
<?php endif; ?>

<?php if ($seriesExamen): ?>
<h2>Por examen</h2>
<?php indicadores_examenes($seriesExamen, AtencionTecnica::EXAMENES); ?>
<?php endif; ?>

<?php if ($pasos): ?>
<h2>Lo que más le cuesta</h2>
<p class="sub">Pasos que no cumplió, sobre las atenciones donde se evaluaron. «Se repite»: no lo cumplió en las <?= AlumnoIndicadores::REPITE ?> últimas; «mejoró»: lo falló antes y lo cumplió en las 2 últimas.</p>
<?php indicadores_pasos($pasos); ?>
<?php endif; ?>

<h2>Atenciones</h2>
<table>
    <tr><th>Fecha</th><th>Paciente</th><th>Procedimiento</th><th>Técnica</th><th>Por examen</th></tr>
    <?php foreach (array_reverse($atenciones) as $a): ?>
    <?php $t = $tecnicas[(int) $a['appointment_id']] ?? null; $p = $t['puntaje']['pct'] ?? null; ?>
    <tr>
        <td><?= htmlspecialchars($fecha($a)) ?></td>
        <td><?= htmlspecialchars(trim("{$a['nombre']} {$a['apellido']}")) ?></td>
        <td><?= htmlspecialchars((string) $a['procedimiento']) ?></td>
        <td style="color:<?= AudiometriaTecnicaVista::color($p) ?>; font-weight:600;"><?= htmlspecialchars(AudiometriaTecnicaVista::pct($p)) ?></td>
        <td class="help"><?= htmlspecialchars(AtencionTecnica::desglose($t)) ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$atenciones): ?><tr><td colspan="5">Sin atenciones cerradas.</td></tr><?php endif; ?>
</table>
<p class="sub" style="margin-top:1rem;">Técnica: un puntaje por atención con todos los exámenes que hizo con el paciente, cada paso con su peso (Bibliografía → Técnicas).</p>
</body>
</html>
