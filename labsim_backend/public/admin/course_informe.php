<?php

declare(strict_types=1);

/**
 * Informe de cierre del curso, para ver en pantalla y guardar como PDF desde
 * el navegador (docs/plan_informe_cierre.md). Dos versiones con el mismo
 * cálculo (InformeCierre):
 * - interna: con los nombres de los estudiantes y "a quién mirar", para el
 *   equipo docente;
 * - presentar: estudiantes con código (E01... por orden alfabético) y solo
 *   cifras del curso.
 * La ven el admin y los docentes del curso. Periodo: ?desde= y ?hasta=
 * (Y-m-d, fecha de la cita); por defecto todo lo cerrado del curso.
 *
 * El resumen y los hallazgos los redacta la IA desde las cifras
 * (InformeRedactor) o, si no está o falla, salen del texto fijo; el docente
 * puede editarlos o pedir otra redacción (POST, vuelve con GET).
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/_layout.php';
require_once __DIR__ . '/../../src/Courses.php';
require_once __DIR__ . '/../../src/InformeCierreDatos.php';
require_once __DIR__ . '/../../src/InformeCierreTexto.php';
require_once __DIR__ . '/../../src/InformeCierreVista.php';
require_once __DIR__ . '/../../src/InformeRedactor.php';

$me = Auth::requireAdminSession();
$courseId = (int) ($_GET['id'] ?? 0);
Courses::assertAdministers($courseId, $me);
$curso = InformeCierreDatos::curso($courseId);
if ($curso === null) {
    http_response_code(404);
    echo 'Curso no encontrado.';
    exit;
}
$interno = ($_GET['version'] ?? 'interna') !== 'presentar';
$fechaOk = static function ($v): ?string {
    return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
};
$desde = $fechaOk($_GET['desde'] ?? null);
$hasta = $fechaOk($_GET['hasta'] ?? null);

@set_time_limit(AnamnesisDraft::TIMEOUT_S * 2 + 60);   // la primera vez redacta la IA
$inf = InformeCierreDatos::cargar($courseId, $desde, $hasta);
$url = static function (array $cambios) use ($courseId, $interno, $desde, $hasta): string {
    $q = array_filter(array_merge(['id' => $courseId, 'version' => $interno ? 'interna' : 'presentar',
        'desde' => $desde, 'hasta' => $hasta], $cambios), static function ($v) { return $v !== null && $v !== ''; });
    return 'course_informe.php?' . http_build_query($q);
};
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::requireCsrf();
    if (($_POST['accion'] ?? '') === 'redactar') {
        InformeRedactor::texto($courseId, $desde ?? '', $hasta ?? '', $inf, $curso, (int) $me['id'], true);
    } elseif (($_POST['accion'] ?? '') === 'editar' && $inf['n'] > 0) {
        $hallazgos = [];
        foreach ((array) ($_POST['titulo'] ?? []) as $i => $t) {
            $t = trim((string) $t);
            $x = trim((string) ($_POST['hallazgo'][$i] ?? ''));
            if ($t !== '' || $x !== '') {
                $hallazgos[] = ['titulo' => mb_substr($t, 0, 200), 'texto' => mb_substr($x, 0, 2000)];
            }
        }
        $resumen = mb_substr(trim((string) ($_POST['resumen'] ?? '')), 0, 4000);
        try {
            InformeRedactor::editar($courseId, $desde ?? '', $hasta ?? '', $inf, $curso, ['resumen' => $resumen, 'hallazgos' => $hallazgos], (int) $me['id']);
        } catch (Throwable $e) {
            // sin la tabla: el aviso ya lo da la página
        }
    }
    header('Location: ' . $url([]));
    exit;
}
$redaccion = InformeRedactor::texto($courseId, $desde ?? '', $hasta ?? '', $inf, $curso, (int) $me['id']);
$texto = $redaccion['texto'];
$h = static function ($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$pct = static function ($v): string { return $v === null ? '—' : $v . ' %'; };
$fecha = [InformeCierre::class, 'fechaTxt'];
$quien = static function (array $f) use ($interno): string { return $interno ? $f['nombre'] : $f['codigo']; };

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h(InformeCierreTexto::titulo($inf) . ' · ' . $curso) ?></title>
<style>
    @page { size: A4; margin: 15mm 14mm; }
    body { font-family: "Inter", "Helvetica Neue", Arial, sans-serif; font-size: 9.4pt; color: #1d1d1f; line-height: 1.42;
        max-width: 190mm; margin: 1.5rem auto; padding: 0 1rem; background: #fff; }
    h1 { font-size: 17pt; margin: 0 0 3pt; line-height: 1.2; }
    h2 { font-size: 12pt; margin: 16pt 0 5pt; padding-bottom: 2pt; border-bottom: 1px solid #bbb; break-after: avoid; }
    h3 { font-size: 10pt; margin: 10pt 0 3pt; break-after: avoid; }
    p { margin: 3pt 0 5pt; }
    .sub { color: #555; margin: 0 0 4pt; }
    .version { display: inline-block; font-size: 8pt; color: #444; border: 1px solid #bbb; border-radius: 3pt; padding: 1pt 5pt; margin-bottom: 4pt; }
    .resumen { border-left: 3px solid #257de0; background: #f4f8fd; padding: 7pt 10pt; margin: 6pt 0 8pt; }
    .resumen ol { margin: 4pt 0 0; padding-left: 15pt; } .resumen li { margin: 3pt 0; }
    .cifras { display: flex; gap: 6pt; margin: 6pt 0; flex-wrap: wrap; }
    .cifra { flex: 1; min-width: 80pt; border: 1px solid #ddd; border-radius: 5pt; padding: 5pt 7pt; }
    .cifra b { display: block; font-size: 15pt; } .cifra span { color: #555; font-size: 8pt; }
    table { border-collapse: collapse; width: 100%; margin: 3pt 0 4pt; }
    tr { break-inside: avoid; }
    thead { display: table-header-group; }
    th { text-align: left; font-weight: 600; color: #444; border-bottom: 1px solid #999; padding: 2.5pt 4pt; font-size: 8.2pt; vertical-align: bottom; }
    td { border-bottom: 1px solid #e6e6e6; padding: 2.5pt 4pt; vertical-align: top; font-size: 8.6pt; }
    th.grupo { text-align: center; border-bottom: 1px solid #ccc; }
    td.n, th.n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    td.nom { white-space: nowrap; }
    .nota { color: #555; font-size: 8pt; }
    .avoid { break-inside: avoid; }
    .graf { max-width: 100%; height: auto; }
    .graf .grid { stroke: #e6e6e6; stroke-width: 1; }
    .graf .eje { font-size: 8px; fill: #555; } .graf .tot { font-size: 9px; font-weight: 600; fill: #1d1d1f; }
    .graf .lab { font-size: 8.5px; fill: #1d1d1f; }
    .ley { display: flex; flex-wrap: wrap; gap: 4pt 12pt; font-size: 8pt; color: #444; margin: 4pt 0 2pt; }
    .ley i { display: inline-block; width: 9px; height: 9px; border-radius: 2px; margin-right: 4px; vertical-align: -1px; }
    ol.rec { padding-left: 15pt; } ol.rec li { margin: 0 0 7pt; break-inside: avoid; }
    .rec-a, .rec-p, .rec-q { margin-top: 1.5pt; } .rec-q, .rec-p { color: #444; font-size: 8.6pt; }
    dl.glosario dt { font-weight: 600; float: left; clear: left; width: 105pt; } dl.glosario dd { margin: 0 0 3pt 110pt; }
    /* Barra del panel: solo en pantalla, no sale en el PDF */
    .barra { --vino: #641c34; --vino-h: #7f2743; --vino-s: #f6e9ec; --borde: #e5e5e5; --gris: #6b7280;
        font-family: system-ui, -apple-system, "Segoe UI", sans-serif; font-size: 10pt; color: #1a1a1a;
        background: #fff; border: 1px solid var(--borde); border-radius: 10px; margin: 0 0 1.4rem; box-sizing: border-box;
        width: min(64rem, calc(100vw - 2rem)); position: relative; left: 50%; transform: translateX(-50%);
        box-shadow: 0 1px 2px rgba(58,10,22,0.06), 0 1px 1px rgba(58,10,22,0.04); }
    .barra-fila { display: flex; flex-wrap: wrap; gap: 0.5rem 1rem; align-items: center; padding: 0.6rem 0.9rem; }
    .barra-fila + .barra-fila { border-top: 1px solid var(--borde); }
    .barra-cab { background: var(--vino); color: #fff; border-radius: 9px 9px 0 0; }
    .barra .barra-cab a { color: #fff; text-decoration: none; opacity: 0.9; } .barra .barra-cab a:hover { opacity: 1; text-decoration: underline; }
    .barra-cab .marca { font-weight: 700; letter-spacing: 0.02em; }
    .barra-cab .curso { opacity: 0.85; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .barra-cab { flex-wrap: nowrap; }
    .barra a { color: var(--vino); }
    .barra .der { margin-left: auto; display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap; }
    .barra .etq { color: var(--gris); font-size: 9pt; text-transform: uppercase; letter-spacing: 0.04em; font-weight: 600; }
    .barra .btn { display: inline-flex; align-items: center; gap: 0.3rem; font: inherit; font-weight: 600; padding: 0.35rem 0.9rem;
        border-radius: 6px; border: 1px solid var(--vino); background: var(--vino); color: #fff; cursor: pointer; text-decoration: none; }
    .barra .btn:hover { background: var(--vino-h); }
    .barra .btn:disabled { opacity: 0.5; cursor: wait; }
    .barra .btn-claro { background: #fff; color: var(--vino); border-color: #d8c3ca; }
    .barra .btn-claro:hover { background: var(--vino-s); }
    .barra-cab .btn { background: #fff; color: var(--vino); border-color: #fff; } .barra-cab .btn:hover { background: var(--vino-s); }
    .segm { display: inline-flex; border: 1px solid #d8c3ca; border-radius: 6px; overflow: hidden; }
    .segm a { padding: 0.3rem 0.8rem; color: var(--vino); text-decoration: none; font-weight: 600; }
    .segm a + a { border-left: 1px solid #d8c3ca; }
    .segm a.activa { background: var(--vino); color: #fff; }
    .segm a:not(.activa):hover { background: var(--vino-s); }
    .periodo { font-weight: 600; }
    .periodo small { font-weight: 400; color: var(--gris); }
    .barra details.cambiar summary { list-style: none; cursor: pointer; color: var(--vino); font-weight: 600; text-decoration: underline; }
    .barra details.cambiar summary::-webkit-details-marker { display: none; }
    .barra details.cambiar { display: contents; }
    .barra details.cambiar form { flex-basis: 100%; }
    .barra form { display: flex; gap: 0.5rem; align-items: center; margin: 0; flex-wrap: wrap; }
    .barra input[type=date] { font: inherit; padding: 0.25rem 0.4rem; border: 1px solid #ccc; border-radius: 4px; }
    .barra .origen { color: var(--gris); }
    .barra .aviso { flex-basis: 100%; margin: 0; padding: 0.4rem 0.6rem; border-radius: 6px; background: #fff3cd; color: #7a5b00; font-size: 9pt; }
    .editar { margin: 0 0 1rem; padding: 0.5rem 0.8rem; border: 1px solid #ddd; border-radius: 6px; background: #fafafa; }
    .editar summary { cursor: pointer; font-weight: 600; }
    .editar button { font: inherit; font-weight: 600; padding: 0.35rem 1rem; border-radius: 6px; border: 1px solid #641c34; background: #641c34; color: #fff; cursor: pointer; }
    .editar label, .editar fieldset { display: block; margin: 0.5rem 0; }
    .editar fieldset { border: 1px solid #e3e3e3; border-radius: 4px; }
    .editar textarea, .editar input[type=text] { display: block; width: 100%; box-sizing: border-box; font: inherit; margin-top: 2px; }
    @media screen { .pb { margin-top: 2rem; } }
    @media print {
        .barra, .editar { display: none; }
        body { margin: 0; max-width: none; padding: 0; }
        .pb { break-before: page; }
    }
</style>
</head>
<body>
<?php
$hayFiltro = $desde !== null || $hasta !== null;
$pDesde = $inf['desde'] ?? null;
$pHasta = $inf['hasta'] ?? null;
?>
<div class="barra">
    <div class="barra-fila barra-cab">
        <span class="marca">LabSim</span>
        <a href="courses.php?id=<?= $courseId ?>&amp;tab=avance">&larr; Volver al curso</a>
        <span class="curso"><?= $h($curso) ?> · Informe de cierre</span>
        <span class="der"><button type="button" class="btn" onclick="window.print()">Imprimir o guardar como PDF</button></span>
    </div>
    <div class="barra-fila">
        <span class="etq">Versión</span>
        <span class="segm">
            <a href="<?= $h($url(['version' => 'interna'])) ?>"<?= $interno ? ' class="activa"' : '' ?> title="Con los nombres de los estudiantes">Interna</a><a
               href="<?= $h($url(['version' => 'presentar'])) ?>"<?= $interno ? '' : ' class="activa"' ?> title="Estudiantes con código E01, E02…">Para presentar</a>
        </span>
        <span class="etq" style="margin-left:0.6rem">Periodo</span>
        <span class="periodo"><?php if ($pDesde !== null && $pHasta !== null): ?><?= $h($pDesde === $pHasta ? $fecha($pDesde) : $fecha($pDesde) . ' – ' . $fecha($pHasta)) ?> de <?= $h(substr($pHasta, 0, 4)) ?><?php else: ?>sin atenciones<?php endif; ?>
            <small><?= $hayFiltro ? '(periodo elegido)' : '(todo el curso)' ?></small></span>
        <details class="cambiar"<?= $hayFiltro ? ' open' : '' ?>>
            <summary>Cambiar periodo</summary>
            <form method="get" action="course_informe.php"<?= $hayFiltro ? '' : ' onsubmit="return [].some.call(this.querySelectorAll(\'input[type=date]\'), function (i) { return i.value !== i.defaultValue; })"' ?>>
                <input type="hidden" name="id" value="<?= $courseId ?>">
                <input type="hidden" name="version" value="<?= $interno ? 'interna' : 'presentar' ?>">
                <label>Desde <input type="date" name="desde" value="<?= $h($desde ?? $pDesde ?? '') ?>"></label>
                <label>hasta <input type="date" name="hasta" value="<?= $h($hasta ?? $pHasta ?? '') ?>"></label>
                <button type="submit" class="btn btn-claro">Ver ese periodo</button>
                <?php if ($hayFiltro): ?><a href="<?= $h($url(['desde' => null, 'hasta' => null])) ?>">volver a todo el curso</a><?php endif; ?>
            </form>
        </details>
    </div>
    <?php if ($inf['n'] > 0): ?>
    <div class="barra-fila">
        <span class="etq">Resumen y hallazgos</span>
        <span class="origen"><?= $h(['ia' => 'Redactados por la IA desde las cifras', 'fijo' => 'Texto fijo armado con las cifras',
            'docente' => 'Editados por el equipo docente'][$redaccion['origen']] ?? '') ?></span>
        <span class="der">
            <a class="btn btn-claro" href="#editar" onclick="document.getElementById('editar').open = true">Editar</a>
            <form method="post" action="<?= $h($url([])) ?>" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Redactando…'">
                <?= csrf_field() ?><input type="hidden" name="accion" value="redactar">
                <button type="submit" class="btn btn-claro" title="Pide una redacción nueva a la IA con las cifras de ahora">Volver a redactar</button>
            </form>
        </span>
        <?php if ($redaccion['aviso'] !== null): ?><p class="aviso"><?= $h($redaccion['aviso']) ?></p><?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($inf['n'] === 0): ?>
<h1><?= $h($curso) ?></h1>
<p>El curso no tiene atenciones cerradas de los prácticos<?= $desde !== null || $hasta !== null ? ' en ese periodo' : '' ?>. Las prácticas libres no cuentan.</p>
</body></html>
<?php exit; endif; ?>
<?php
$k = $inf['kpis'];
$ev = $inf['evolucion'];
$pacientes = $inf['pacientes'];
$ini = array_slice($pacientes, 0, InformeCierre::BORDE);
$fin = array_slice($pacientes, -InformeCierre::BORDE);
$nEst = $inf['n_estudiantes'];
$hechos = array_keys(array_filter($inf['examenes_n'], static function ($n) { return $n > 0; }));
$desdeCuando = InformeCierreTexto::desdeCuando($inf);
$estudiantes = $inf['estudiantes'];
usort($estudiantes, static function ($a, $b) use ($quien) { return strcoll($quien($a), $quien($b)); });
$exTabla = array_values(array_filter(array_diff(InformeCierre::EXAMENES, ['ficha']), static function ($x) use ($inf) {
    return $inf['examenes_n'][$x] > 0;
}));
// las cifras por examen, de la más alta a la más baja
$exCifras = $exTabla;
usort($exCifras, static function ($a, $b) use ($inf) { return ($inf['examenes'][$b] ?? -1) <=> ($inf['examenes'][$a] ?? -1); });
$lista = static function (array $xs): string {
    return count($xs) > 1 ? implode(', ', array_slice($xs, 0, -1)) . ' y ' . end($xs) : (string) ($xs[0] ?? '');
};
?>
<h1><?= $h(InformeCierreTexto::titulo($inf)) ?><br>Resultados de LabSim en <?= $h($curso) ?></h1>
<p class="sub"><?= $nEst ?> estudiantes · <?= $inf['n_pacientes'] ?> pacientes simulados · <?= $inf['n'] ?> atenciones ·
    <?= $inf['desde'] === $inf['hasta'] ? 'el ' . $h($fecha($inf['hasta'])) : 'del ' . $h($fecha($inf['desde'])) . ' al ' . $h($fecha($inf['hasta'])) ?> de <?= $h(substr($inf['hasta'], 0, 4)) ?></p>
<span class="version"><?= $interno ? 'Versión interna, con los nombres de los estudiantes' : $h(sprintf('Versión para presentar: estudiantes con código (E01 a E%02d)', $nEst)) ?></span>

<h2>Resumen</h2>
<div class="resumen">
    <p><?= $h($texto['resumen']) ?></p>
    <?php if ($texto['hallazgos']): ?>
    <p><b>Hallazgos principales</b></p>
    <ol>
        <?php foreach ($texto['hallazgos'] as $x): ?><li><b><?= $h($x['titulo']) ?></b> <?= $h($x['texto']) ?></li><?php endforeach; ?>
    </ol>
    <?php endif; ?>
</div>

<details id="editar" class="editar">
    <summary>Editar el resumen y los hallazgos</summary>
    <form method="post" action="<?= $h($url([])) ?>">
        <?= csrf_field() ?><input type="hidden" name="accion" value="editar">
        <label>Resumen<textarea name="resumen" rows="5"><?= $h($texto['resumen']) ?></textarea></label>
        <?php foreach (array_merge($texto['hallazgos'], [['titulo' => '', 'texto' => '']]) as $i => $x): ?>
        <fieldset><legend><?= $i < count($texto['hallazgos']) ? 'Hallazgo ' . ($i + 1) : 'Hallazgo nuevo (opcional)' ?></legend>
            <input type="text" name="titulo[<?= $i ?>]" value="<?= $h($x['titulo']) ?>" placeholder="Título: la conclusión en una frase">
            <textarea name="hallazgo[<?= $i ?>]" rows="3" placeholder="Las cifras que la respaldan"><?= $h($x['texto']) ?></textarea>
        </fieldset>
        <?php endforeach; ?>
        <p class="nota">Un hallazgo con título y texto vacíos se quita. Lo editado queda como texto del equipo docente hasta que se pida otra redacción.</p>
        <button type="submit">Guardar</button>
    </form>
</details>

<h2>1. Qué se hizo</h2>
<p><b>El simulador.</b> LabSim es un laboratorio de audiología en el computador. El estudiante atiende a un paciente simulado cuya
    audición está definida por el caso: lee su ficha clínica, lo entrevista por chat (el paciente responde como una persona, con lo que
    sabe y como lo diría), lo examina con equipos simulados y entrega un informe. En este periodo se evaluaron
    <?= $h($lista(array_map([InformeCierre::class, 'exMin'], $hechos))) ?>.
    El programa registra cada acción (cada tono que presenta, su intensidad y su duración, cada pregunta, cada cambio de oído) y la
    compara con la técnica que se enseña en el curso.</p>
<p><b>Cómo se puntúa.</b> Cada paso de la técnica vale según su importancia: los que cambian el resultado (confirmar el umbral,
    enmascarar cuando corresponde, medir lo que el caso pide) pesan el triple. Cada error se cuenta una sola vez y un examen que no se
    hizo no descuenta. 100 % es una atención con todos los pasos cumplidos.</p>

<h3>Los casos<?= count($pacientes) > 2 * InformeCierre::BORDE ? ' y cómo cambió la dificultad' : '' ?></h3>
<?php if (count($pacientes) > 2 * InformeCierre::BORDE): ?>
<p>Los tres primeros casos pedían en promedio <?= $h(InformeCierre::dec((float) $ev['n_examenes'][0])) ?> exámenes; los tres últimos,
    <?= $h(InformeCierre::dec((float) $ev['n_examenes'][1])) ?>.<?php
    $otos = $ev['desde_otoscopia'] !== null && $ev['desde_otoscopia'] !== $pacientes[0]['fecha'];
    if ($ev['pasos_audio'][0] && $ev['pasos_audio'][1]) {
        echo ' La audiometría sola pasó de ' . (int) $ev['pasos_audio'][0] . ' a ' . (int) $ev['pasos_audio'][1] . ' pasos'
            . ($otos ? ', y desde el ' . $h($fecha($ev['desde_otoscopia'])) . ' se sumó la otoscopía' : '') . '.';
    } elseif ($otos) {
        echo ' Desde el ' . $h($fecha($ev['desde_otoscopia'])) . ' se sumó la otoscopía.';
    }
    ?></p>
<?php endif; ?>
<div class="avoid"><p class="nota" style="margin-bottom:0">Pasos evaluados por atención en cada paciente (promedio del curso), por examen.
    Arriba de cada barra, el total.</p><?= InformeCierreVista::graficoPasos($pacientes) ?></div>
<table>
    <thead><tr><th>Fecha</th><th>Paciente</th><th>Audición (tipo y promedio tonal por oído)</th><th>Qué lo hacía más difícil</th></tr></thead>
    <?php foreach ($pacientes as $p): ?>
    <tr><td class="nom"><?= $h($fecha($p['fecha'])) ?></td><td class="nom"><?= $h($p['pac']) ?></td><td><?= $h(InformeCierre::cuadroTexto($p['cuadro'])) ?></td>
        <td><?php
            $dif = array_map($h, $p['rasgos']);
            if ($p['nuevo']) {
                array_unshift($dif, '<b>primera vez: ' . $h(implode(', ', $p['nuevo'])) . '</b>');
            }
            echo $dif ? implode('; ', $dif) : '—';
        ?></td></tr>
    <?php endforeach; ?>
</table>
<p class="nota">En negrita, lo que se pidió por primera vez en el periodo. Promedio tonal: 500, 1000 y 2000 Hz por vía aérea. El detalle
    por paciente está en el anexo A.</p>

<h2 class="pb">2. Qué mostró el periodo</h2>
<?php if (count($pacientes) >= 2): ?>
<h3>Paciente por paciente</h3>
<p><?= $inf['examenes_n']['audiometria'] > 0
    ? 'El gráfico sigue tres cifras en cada paciente: los umbrales de la audiometría que quedaron cerca del real, la confirmación con 2 de 3
    respuestas y la técnica en los pasos comunes a todos los pacientes'
    : 'El gráfico sigue en cada paciente la técnica en los pasos comunes a todos los pacientes' ?>, que es la comparación más pareja entre un caso y otro<?=
    $ev['mov'] !== null ? sprintf(' (%s: %d %% en los tres primeros, %d %% en los tres últimos)', $ev['mov'], $ev['mismos'][0], $ev['mismos'][1]) : '' ?>.</p>
<div class="avoid"><?= InformeCierreVista::graficoConductas($pacientes) ?></div>
<?php endif; ?>
<h3>Cómo le fue al curso en cada examen</h3>
<div class="cifras">
    <?php foreach ($exCifras as $x): ?>
    <div class="cifra"><b><?= $h($pct($inf['examenes'][$x])) ?></b><span><?= $h(InformeCierre::EX_T[$x]) ?> (<?= $inf['examenes_n'][$x] ?> atenciones)</span></div>
    <?php endforeach; ?>
</div>
<p class="nota">Promedio de las atenciones en que se hizo cada examen.<?php
    $pocas = $inf['examenes_n']['ficha'] > 0 && $inf['examenes_n']['ficha'] * 10 < $inf['n'];
    echo $pocas ? ' La revisión de la ficha clínica no se informa: quedó registrada en pocas atenciones (' . $inf['examenes_n']['ficha'] . ').' : '';
?></p>
<?php if ($k['logro'] !== null): ?>
<div class="avoid"><h3>En la audiometría</h3>
<table>
    <thead><tr><th>Conducta</th><th class="n">Curso</th></tr></thead>
    <?php foreach ([
        ['Umbrales a ±5 dB del real', $pct($k['a_5db'])],
        ['Frecuencias con el umbral confirmado (2 respuestas de 3 al subir)', $pct($k['verificacion'])],
        ['Duración típica del tono (debería ser de 1 a 2 s)', $k['duracion_mediana'] === null ? '—' : InformeCierre::dec((float) $k['duracion_mediana'], 2) . ' s'],
        ['Tonos de menos de 1 s', $pct($k['bajo_1s'])],
        ['Atenciones con la vía ósea medida, de las que la pedían', "{$k['oseos'][0]} de {$k['oseos'][1]}"],
        ['Umbrales con ruido de enmascaramiento, de los que lo necesitaban', $pct($k['enmascaramiento'])],
        ['Atenciones con logoaudiometría', "{$k['logo'][0]} de {$k['logo'][1]}"],
        ['Prueba de adaptación en pérdidas sensorioneurales asimétricas', "{$k['adaptacion'][0]} de {$k['adaptacion'][1]}"],
    ] as [$t, $v]): ?>
    <tr><td><?= $h($t) ?></td><td class="n"><?= $h($v) ?></td></tr>
    <?php endforeach; ?>
</table>
<p class="nota">El puntaje promedio de la audiometría, con todos sus pasos, fue <?= (int) $k['logro'] ?> %.</p></div>
<?php endif; ?>
<h3>Cada estudiante frente a sus compañeros</h3>
<p>Como los casos no pedían lo mismo, el puntaje de una atención no se puede leer como una curva en el tiempo: un 60 % en un paciente con
    cinco exámenes no es peor que un 70 % en uno con tres. Por eso cada estudiante se comparó con sus compañeros <b>en el mismo
    paciente</b>.<?= $inf['con_tendencia'] > 0 ? sprintf(' %d de %d estudiantes cambiaron su posición en %d puntos o menos durante el periodo.',
        $inf['estables'], $inf['con_tendencia'], InformeCierre::ESTABLE) : '' ?> El detalle por estudiante está en el anexo B.</p>

<?php
$nSec = 3;
$prog = $inf['programa'] ?? [];
if ($prog):
    $medidos = array_values(array_filter($prog, static function ($it) { return $it['cobertura'] !== null; }));
    $sinMedir = array_values(array_filter($prog, static function ($it) { return $it['evidencia'] === []; }));
    $sinDatos = array_values(array_filter($prog, static function ($it) { return $it['evidencia'] !== [] && $it['cobertura'] === null; }));
    $nombreItem = static function (array $it): string {
        return ($it['tipo'] === 'competencia' ? 'Competencia' : 'Resultado') . ($it['codigo'] !== '' ? ' ' . $it['codigo'] : '');
    };
?>
<h2 class="pb"><?= $nSec++ ?>. Resultados de aprendizaje del programa</h2>
<p>Cada competencia y resultado de aprendizaje del programa de la asignatura, con lo que LabSim midió que lo respalda. El logro es el de
    los pasos de la técnica de esos ámbitos en el periodo (si el ítem es de ciertos exámenes, solo los de esos exámenes), cada paso con su
    peso, como el puntaje de la atención; el rango es el promedio del estudiante más bajo y del más alto.</p>
<?php if ($medidos): ?>
<table>
    <tr><th>Del programa</th><th>Lo respalda en LabSim</th><th class="n">Logro del curso</th><th class="n">Por estudiante</th><th>Pasos más bajos</th></tr>
    <?php foreach ($medidos as $it): $c = $it['cobertura']; ?>
    <tr>
        <td><b><?= $h($nombreItem($it)) ?>.</b> <?= $h($it['texto']) ?></td>
        <td><?= $h(implode(', ', array_map(static function ($k) { return ProgramaCurso::AMBITOS[$k][0]; }, $it['evidencia']))) ?>
            <?php if (!empty($it['examenes'])): ?><div class="nota">Solo <?= $h(ProgramaCurso::nombreExamenes($it['examenes'])) ?></div><?php endif; ?></td>
        <td class="n"><?= (int) $c['pct'] ?> %<div class="nota"><?= (int) $c['atenciones'] ?> atenciones, <?= (int) $c['pasos'] ?> pasos</div></td>
        <td class="n"><?= $c['estudiantes'][2] > 1 ? (int) $c['estudiantes'][0] . '–' . (int) $c['estudiantes'][1] . ' %' : '—' ?></td>
        <td><?= $c['debiles'] ? $h(implode(' · ', array_map(static function ($d) { return $d['paso'] . ' (' . $d['pct'] . ' %)'; }, array_slice($c['debiles'], 0, 2)))) : '—' ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ($sinDatos): ?>
<p><b>Sin datos en el periodo:</b> <?= $h($lista(array_map($nombreItem, $sinDatos))) ?> (lo que los respalda no se midió en estas atenciones).</p>
<?php endif; ?>
<?php if ($sinMedir): ?>
<p><b>No se miden en LabSim:</b> <?= $h($lista(array_map(static function ($it) use ($nombreItem) {
    return $nombreItem($it) . ($it['codigo'] === '' ? ' («' . mb_substr($it['texto'], 0, 60) . (mb_strlen($it['texto']) > 60 ? '…' : '') . '»)' : '');
}, $sinMedir))) ?>. Para ellos el informe no afirma nada.</p>
<?php endif; ?>
<?php if (!empty($inf['ambitos'])): ?>
<div class="avoid"><h3>Lo que mide cada ámbito</h3>
<table>
    <tr><th>Ámbito</th><th>Qué entra</th><th class="n">Logro</th><th class="n">Atenciones</th></tr>
    <?php foreach ($inf['ambitos'] as $k => $c): ?>
    <tr><td><?= $h(ProgramaCurso::AMBITOS[$k][0]) ?></td><td class="nota"><?= $h(ProgramaCurso::AMBITOS[$k][1]) ?></td>
        <td class="n"><?= (int) $c['pct'] ?> %</td><td class="n"><?= (int) $c['atenciones'] ?></td></tr>
    <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php endif; ?>

<?php if ($inf['recomendaciones']): ?>
<h2 class="pb"><?= $nSec++ ?>. Qué se cambia el próximo periodo</h2>
<p>Cada recomendación sale de una cifra del curso que quedó bajo lo esperado<?= $prog ? ' y dice qué del programa de la asignatura refuerza' : '' ?>.</p>
<ol class="rec">
    <?php foreach ($inf['recomendaciones'] as $r): ?>
    <li><b><?= $h($r['titulo']) ?>.</b> <?= $h($r['evidencia']) ?>
        <div class="rec-a"><b>Qué hacer:</b> <?= $h($r['accion']) ?></div>
        <?php if (!empty($r['programa']) && ($r['paso'] ?? '') !== ''): ?>
        <div class="rec-p"><b>Del programa:</b> <?= $h(ucfirst(ProgramaCurso::listaItems($r['programa']))) ?>.</div>
        <?php endif; ?>
        <?php if ($interno && $r['alumnos']): ?>
        <div class="rec-q">Mirar en particular<?= $r['motivo'] !== '' ? ' (' . $h($r['motivo']) . ')' : '' ?>: <?= $h(implode('; ', $r['alumnos'])) ?>.</div>
        <?php endif; ?>
    </li>
    <?php endforeach; ?>
</ol>
<?php endif; ?>

<h2><?= $nSec ?>. Limitaciones</h2>
<ul>
    <li>Es un solo curso de <?= $nEst ?> estudiantes y <?= $inf['n_pacientes'] ?> pacientes: las cifras describen este grupo y no permiten generalizar.</li>
    <li>Los pacientes tenían dificultades distintas; por eso la evolución se mide frente al curso en el mismo paciente y en los pasos comunes a todos.</li>
    <?php if ($desdeCuando): ?>
    <li>Algunas partes se empezaron a medir durante el periodo: <?= $h($lista(array_map(static function ($que, $d) use ($fecha) {
        return $que . ' desde el ' . $fecha($d);
    }, array_keys($desdeCuando), $desdeCuando))) ?>.</li>
    <?php endif; ?>
    <?php if (!empty($inf['sin_puntaje'])): ?>
    <li>LabSim todavía no puntúa <?= $h($lista(array_keys($inf['sin_puntaje']))) ?>: los <?= array_sum($inf['sin_puntaje']) ?> informes de esos equipos en el periodo
        (<?= $h($lista(array_map(static function ($que, $n) { return $n . ' de ' . $que; }, array_keys($inf['sin_puntaje']), $inf['sin_puntaje']))) ?>) no entran en estas cifras.</li>
    <?php endif; ?>
    <li>La conclusión escrita se evalúa en los informes que LabSim guarda (otoscopía, potenciales evocados, emisiones, AABR, ASSR y
        polisomnografía). La audiometría y la impedanciometría no dejan un informe escrito en LabSim, así que su conclusión no se evalúa.</li>
    <li>Todas las cifras se calcularon con las reglas de evaluación vigentes al <?= $h($fecha(date('Y-m-d'))) ?>, aplicadas por igual a todo el periodo.</li>
</ul>

<h2 class="pb">Anexo A. Por paciente</h2>
<table>
    <thead><tr><th>Fecha</th><th>Paciente</th><th>Exigía</th><th class="n">Atenc.</th><th class="n">Pasos</th><th class="n">Técnica</th>
        <th class="n">Pasos comunes</th><th class="n">±5 dB</th><th class="n">2 de 3</th><th class="n">Tono</th></tr></thead>
    <?php foreach ($pacientes as $p): ?>
    <tr><td class="nom"><?= $h($fecha($p['fecha'])) ?></td><td class="nom"><?= $h($p['pac']) ?></td><td><?= $h(implode(', ', $p['exige']) ?: '—') ?></td>
        <td class="n"><?= $p['n'] ?></td><td class="n"><?= $p['pasos'] ?></td><td class="n"><?= $h($pct($p['pct'])) ?></td>
        <td class="n"><?= $h($pct($p['mismos'])) ?></td><td class="n"><?= $h($pct($p['ok5'])) ?></td><td class="n"><?= $h($pct($p['verif'])) ?></td>
        <td class="n"><?= $p['dur'] === null ? '—' : $h(InformeCierre::dec((float) $p['dur'], 2) . ' s') ?></td></tr>
    <?php endforeach; ?>
</table>
<p class="nota">Exigía: lo que pedía la audiometría de ese caso (vía ósea donde la aérea está alterada, enmascarar donde el otro oído puede
    responder, tinnitumetría con acúfeno). Pasos: promedio de pasos evaluados por atención. Técnica: puntaje de la atención completa. Pasos
    comunes: la técnica contando solo los <?= $inf['comunes'] ?> pasos evaluados en todos los pacientes. ±5 dB y 2 de 3: umbrales cerca del
    real y confirmados. Tono: duración típica de los tonos de umbral (mediana de las atenciones)<?= isset($desdeCuando['la duración de cada tono'])
        ? ', sin dato antes del ' . $h($fecha($desdeCuando['la duración de cada tono'])) : '' ?>.</p>

<h2>Anexo B. Por estudiante</h2>
<table>
    <thead>
    <tr><th rowspan="2"><?= $interno ? 'Estudiante' : 'Código' ?></th><th rowspan="2" class="n">Atenc.</th>
        <th colspan="3" class="grupo">Atención completa</th><th colspan="3" class="grupo">Solo audiometría</th>
        <th colspan="4" class="grupo">Conductas de la audiometría</th></tr>
    <tr><th class="n">Técnica</th><th class="n">Frente al curso</th><th class="n">Cambio</th>
        <th class="n">Técnica</th><th class="n">Frente al curso</th><th class="n">Cambio</th>
        <th class="n">2 de 3</th><th class="n">±5 dB</th><th class="n">Vía ósea</th><th class="n">Enmasc.</th></tr>
    </thead>
    <?php foreach ($estudiantes as $f): ?>
    <tr><td class="nom"><?= $h($quien($f)) ?></td><td class="n"><?= $f['n'] ?></td>
        <td class="n"><?= $h($pct($f['tec'])) ?></td><td class="n"><?= $h(InformeCierre::signo($f['tec_f'])) ?></td><td class="n"><?= $h(InformeCierre::signo($f['tec_t'])) ?></td>
        <td class="n"><?= $h($pct($f['au'])) ?></td><td class="n"><?= $h(InformeCierre::signo($f['au_f'])) ?></td><td class="n"><?= $h(InformeCierre::signo($f['au_t'])) ?></td>
        <td class="n"><?= $h($pct($f['verif'])) ?></td><td class="n"><?= $h($pct($f['ok5'])) ?></td>
        <td class="n"><?= $f['oseos'][0] ?> de <?= $f['oseos'][1] ?></td><td class="n"><?= $h($pct($f['mk'])) ?></td></tr>
    <?php endforeach; ?>
</table>
<p class="nota">Frente al curso: en cada atención, su puntaje menos el promedio de sus compañeros con el mismo paciente; aquí, el promedio
    del periodo (+5 = cinco puntos sobre el curso). Cambio: cuánto varió esa diferencia entre la primera y la segunda mitad de sus
    atenciones; no depende de que los casos del final fueran más difíciles. Atención completa: todos los exámenes juntos; solo
    audiometría: el audiómetro. Vía ósea: atenciones en que la midió, de las que la pedían. Enmasc.: parte de los umbrales que
    necesitaban ruido y lo tuvieron.</p>
<div class="avoid"><h3>Por estudiante y examen</h3>
<table>
    <thead><tr><th><?= $interno ? 'Estudiante' : 'Código' ?></th><?php foreach ($exTabla as $x): ?><th class="n"><?= $h(count($exTabla) > 5 ? AtencionTecnica::CORTOS[$x] : InformeCierre::EX_T[$x]) ?></th><?php endforeach; ?></tr></thead>
    <?php foreach ($estudiantes as $f): ?>
    <tr><td class="nom"><?= $h($quien($f)) ?></td><?php foreach ($exTabla as $x): ?>
        <td class="n"><?= $h($pct($f['ex'][$x][0])) ?> <span class="nota">(<?= $f['ex'][$x][1] ?>)</span></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
</table>
<p class="nota">Promedio de las atenciones en que hizo cada examen; entre paréntesis, cuántas.</p></div>

<?php if ($interno && $inf['mirar']): ?>
<div class="avoid"><h3>A quién mirar primero (solo versión interna)</h3>
<ul>
    <?php foreach ($inf['mirar'] as $m): ?><li><b><?= $h($m['nombre']) ?></b>: <?= $h(implode('; ', $m['motivos'])) ?>.</li><?php endforeach; ?>
</ul></div>
<?php endif; ?>

<?php if ($inf['pasos']): ?>
<h2>Anexo C. Pasos con menor logro</h2>
<table>
    <thead><tr><th>Examen</th><th>Paso</th><th class="n">Peso</th><th class="n">No se cumplió del todo</th><th class="n">Logro medio</th></tr></thead>
    <?php foreach (array_slice($inf['pasos'], 0, 16) as $p): ?>
    <tr><td class="nom"><?= $h($p['examen']) ?></td><td><?= $h($p['texto']) ?></td><td class="n">×<?= $p['peso'] ?></td>
        <td class="n"><?= $p['fallas'] ?> de <?= $p['n'] ?></td><td class="n"><?= (int) round(100 * $p['logro']) ?> %</td></tr>
    <?php endforeach; ?>
</table>
<p class="nota">Solo pasos evaluados en <?= InformeCierre::MIN_PASO ?> atenciones o más. Logro medio: cuánto del paso se cumplió en promedio
    (por ejemplo, confirmar el umbral en 6 de 18 frecuencias = 33 %). La vía ósea se cuenta sobre las atenciones que la pedían.</p>
<?php endif; ?>

<h2>Anexo D. Método y glosario</h2>
<ul class="nota">
    <li>Fuente: el registro de cada atención en LabSim (cada acción del estudiante con su hora) y el caso del paciente, que fija cuál es el
        resultado correcto. Se evaluaron todas las atenciones cerradas de los prácticos del curso entre el <?= $h($fecha($inf['desde'])) ?> y el
        <?= $h($fecha($inf['hasta'])) ?> de <?= $h(substr($inf['hasta'], 0, 4)) ?>, sin las prácticas libres.</li>
    <li>Técnicas de referencia: las del curso para cada examen (Bibliografía → Técnicas en el panel).</li>
    <li>Peso de cada paso: ×3 confirmar el umbral, que el umbral corresponda, enmascarar donde el tono cruza y medir lo que el caso pide;
        ×2 el nivel de ruido, los saltos de intensidad y las pruebas indicadas; ×1 el resto. Cada paso aporta la parte que se cumplió.</li>
</ul>
<dl class="glosario nota">
    <?php foreach ([
        ['Umbral', 'el nivel más bajo en que el paciente oye el tono.'],
        ['2 de 3', 'confirmar el umbral: el paciente responde al menos 2 de 3 veces al mismo nivel, subiendo.'],
        ['Vía aérea / ósea', 'tono por audífono / por vibrador sobre el hueso; la diferencia separa lo conductivo de lo sensorioneural.'],
        ['Enmascaramiento', 'ruido en el oído que no se examina, para que no responda por el otro.'],
        ['Promedio tonal', 'promedio de los umbrales aéreos en 500, 1000 y 2000 Hz.'],
        ['Logoaudiometría', 'audiometría con palabras.'],
        ['Supraliminares', 'pruebas sobre el umbral (LDL, Fowler, SISI, Carhart, Rosemberg, STAT, Stenger).'],
        ['Adaptación', 'pruebas que buscan si el tono se deja de oír con el tiempo (Carhart, Rosemberg, STAT).'],
        ['Tinnitumetría', 'medir el tono y la intensidad del acúfeno del paciente.'],
        ['Impedanciometría', 'timpanograma y reflejos del oído medio.'],
        ['Retrococlear', 'lesión en el nervio auditivo o la vía, más allá de la cóclea.'],
    ] as [$t, $d]): ?>
    <dt><?= $h($t) ?></dt><dd><?= $h($d) ?></dd>
    <?php endforeach; ?>
</dl>
<p class="nota">Generado el <?= $h(date('d-m-Y H:i')) ?>.</p>
</body>
</html>
