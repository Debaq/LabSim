<?php
/**
 * Técnica de audiometría en el tiempo y pasos que más cuestan: lo mismo en
 * la ficha del docente (admin/student.php) y en la del alumno
 * (student/mis_pacientes.php). Estilos en css/indicadores.css.
 */

require_once __DIR__ . '/../../src/AudiometriaTecnicaVista.php';
require_once __DIR__ . '/../../src/AlumnoIndicadores.php';

/**
 * Un punto por audiometría sobre las bandas 85/60 %.
 *
 * @param array<int,array{pct:int, fecha:string, paciente:string, practica:bool, href:string}> $serie
 *        en orden cronológico (la más vieja primero)
 */
function indicadores_tecnica_grafico(array $serie): void
{
    // x = orden de la atención, y = % de logro. El SVG se estira a lo ancho;
    // los puntos van en HTML encima para que sean redondos y tengan enlace.
    $n = count($serie);
    $ancho = 600;
    $alto = 140;
    $margen = 14;
    $x = static fn(int $i): float => $n === 1 ? $ancho / 2 : $margen + $i * ($ancho - 2 * $margen) / ($n - 1);
    $y = static fn(int $pct): float => $margen + (100 - $pct) * ($alto - 2 * $margen) / 100;
    $puntos = [];
    foreach ($serie as $i => $p) {
        $puntos[] = round($x($i), 1) . ',' . round($y($p['pct']), 1);
    }
    ?>
    <svg class="tec-grafico" viewBox="0 0 <?= $ancho ?> <?= $alto ?>" preserveAspectRatio="none" role="img"
         aria-label="Logro de la técnica en cada audiometría, de la primera a la última">
        <rect x="0" y="<?= $y(100) ?>" width="<?= $ancho ?>" height="<?= $y(85) - $y(100) ?>" class="tec-banda tec-banda--bien"/>
        <rect x="0" y="<?= $y(85) ?>" width="<?= $ancho ?>" height="<?= $y(60) - $y(85) ?>" class="tec-banda tec-banda--medio"/>
        <rect x="0" y="<?= $y(60) ?>" width="<?= $ancho ?>" height="<?= $y(0) - $y(60) ?>" class="tec-banda tec-banda--bajo"/>
        <?php if ($n > 1): ?><polyline points="<?= implode(' ', $puntos) ?>" class="tec-linea" vector-effect="non-scaling-stroke"/><?php endif; ?>
    </svg>
    <div class="tec-puntos">
        <?php foreach ($serie as $i => $p): ?>
        <a class="tec-punto<?= $p['practica'] ? ' tec-punto--practica' : '' ?>"
           style="left:<?= round($x($i) / $ancho * 100, 2) ?>%; top:<?= round($y($p['pct']) / $alto * 100, 2) ?>%; --c:<?= AudiometriaTecnicaVista::color($p['pct']) ?>;"
           href="<?= htmlspecialchars($p['href']) ?>"
           title="<?= htmlspecialchars($p['fecha'] . ' · ' . ($p['paciente'] ?: 'sin nombre') . ' · ' . $p['pct'] . ' %' . ($p['practica'] ? ' (práctica libre)' : '')) ?>"></a>
        <?php endforeach; ?>
    </div>
    <?php
}

/**
 * Los pasos que no cumplió, con la barra de cuántas veces.
 *
 * @param array<int,array{seccion:string, texto:string, fallos:int, evaluadas:int}> $pasos
 *        de AlumnoIndicadores::pasosDificiles
 */
function indicadores_pasos(array $pasos): void
{
    ?>
    <div class="pasos">
        <?php foreach ($pasos as $paso): ?>
        <?php $pctFallo = (int) round(100 * $paso['fallos'] / $paso['evaluadas']); ?>
        <div class="paso">
            <span class="tag tag--muted"><?= htmlspecialchars($paso['seccion']) ?></span>
            <span class="paso-texto"><?= htmlspecialchars($paso['texto']) ?>
                <?php if (($paso['estado'] ?? null) === 'se_repite'): ?><span class="tag tag--warn" title="No lo cumplió en las <?= AlumnoIndicadores::REPITE ?> últimas atenciones donde se evaluó">se repite</span><?php endif; ?>
                <?php if (($paso['estado'] ?? null) === 'mejora'): ?><span class="tag tag--success" title="Lo falló antes y lo cumplió en las 2 últimas">mejoró</span><?php endif; ?></span>
            <span class="paso-barra" title="<?= $pctFallo ?> %"><span style="width:<?= $pctFallo ?>%;"></span></span>
            <span class="paso-cuenta"><?= $paso['fallos'] ?> de <?= $paso['evaluadas'] ?></span>
        </div>
        <?php endforeach; ?>
    </div>
    <?php
}

/**
 * Una tarjeta por examen: su curva (un punto por atención, de la primera a
 * la última), el último porcentaje y cuánto cambió desde la atención
 * anterior con ese examen.
 *
 * @param array<string,array<int,int>> $series examen => pcts en orden (AlumnoIndicadores::seriesPorExamen)
 * @param array<string,string> $nombres examen => nombre
 * @param bool $alumno el texto le habla al alumno ("tu última")
 */
function indicadores_examenes(array $series, array $nombres, bool $alumno = false): void
{
    ?>
    <div class="examenes">
        <?php foreach ($series as $k => $pcts): ?>
        <?php $ultimo = end($pcts); $antes = count($pcts) > 1 ? $pcts[count($pcts) - 2] : null; ?>
        <div class="examen">
            <div class="examen-cabeza">
                <span class="examen-nombre"><?= htmlspecialchars($nombres[$k] ?? $k) ?></span>
                <span class="examen-pct" style="color:<?= AudiometriaTecnicaVista::color($ultimo) ?>;"><?= (int) $ultimo ?> %</span>
            </div>
            <?php indicadores_mini_serie($pcts); ?>
            <div class="examen-pie">
                <?= $alumno ? 'tu última' : 'la última' ?> de <?= count($pcts) ?>
                <?php if ($antes !== null && $ultimo !== $antes): ?>
                · <span class="<?= $ultimo > $antes ? 'kpi-sube' : 'kpi-baja' ?>"><?= $ultimo > $antes ? '▲ +' : '▼ ' ?><?= $ultimo - $antes ?></span> desde la anterior
                <?php elseif ($antes !== null): ?>
                · igual que la anterior
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php
}

/** Curva chica sobre las bandas 85/60 %, un punto por atención. */
function indicadores_mini_serie(array $pcts): void
{
    $n = count($pcts);
    $w = 160;
    $h = 40;
    $x = static fn(int $i): float => $n === 1 ? $w / 2 : 4 + $i * ($w - 8) / ($n - 1);
    $y = static fn(int $p): float => 3 + (100 - $p) * ($h - 6) / 100;
    $pts = [];
    foreach (array_values($pcts) as $i => $p) {
        $pts[] = round($x($i), 1) . ',' . round($y((int) $p), 1);
    }
    ?>
    <svg class="mini-serie" viewBox="0 0 <?= $w ?> <?= $h ?>" preserveAspectRatio="none" role="img" aria-label="Logro en cada atención">
        <rect x="0" y="<?= $y(100) ?>" width="<?= $w ?>" height="<?= $y(85) - $y(100) ?>" class="tec-banda--bien"/>
        <rect x="0" y="<?= $y(85) ?>" width="<?= $w ?>" height="<?= $y(60) - $y(85) ?>" class="tec-banda--medio"/>
        <rect x="0" y="<?= $y(60) ?>" width="<?= $w ?>" height="<?= $y(0) - $y(60) ?>" class="tec-banda--bajo"/>
        <?php if ($n > 1): ?><polyline points="<?= implode(' ', $pts) ?>" class="tec-linea" vector-effect="non-scaling-stroke"/><?php endif; ?>
        <?php foreach (array_values($pcts) as $i => $p): ?><circle cx="<?= round($x($i), 1) ?>" cy="<?= round($y((int) $p), 1) ?>" r="2.4" fill="<?= AudiometriaTecnicaVista::color((int) $p) ?>"/><?php endforeach; ?>
    </svg>
    <?php
}
