<?php

declare(strict_types=1);

require_once __DIR__ . '/AudiometriaTecnica.php';
require_once __DIR__ . '/AtencionTecnica.php';

/**
 * Cómo se muestran los indicadores de AudiometriaTecnica. Lo ven el docente
 * (admin/chat_detail.php) y el alumno (student/atencion.php) con el mismo
 * bloque; cambia el tono y qué se muestra:
 * - Docente: "Cumple / No cumple" y los umbrales del paciente al lado de
 *   los obtenidos.
 * - Alumno: "Para revisar" en vez de un error (mismo criterio que la OIRS)
 *   y sin los umbrales del paciente: ve si su umbral corresponde, no cuál
 *   era.
 * Solo pinta el contenido; la tarjeta la pone cada página. La atención
 * completa (todos los exámenes, AtencionTecnica) se pinta con atencion():
 * un plegable por examen, con la audiometría y sus secciones adentro.
 */
final class AudiometriaTecnicaVista
{
    private const ESTADOS = [
        'coincide' => ['Corresponde', 'ok'],
        'sombra' => ['Curva sombra', 'warn'],
        'difiere' => ['No corresponde', 'warn'],
        'sin verificar' => ['No verificó 2/3 ni 3/5', 'warn'],
        'sin dato' => ['—', ''],
    ];

    /** Título de cada sección, en el orden de AudiometriaTecnica::SECCIONES. */
    private const TITULOS = [
        'orden' => 'Orden de las pruebas',
        'pertinencia' => 'Pruebas que correspondían',
        'aereos' => 'Umbrales aéreos',
        'oseos' => 'Umbrales óseos',
        'enmascaramiento' => 'Enmascaramiento',
        'tinnitus' => 'Tinnitumetría',
        'logo' => 'Logoaudiometría',
        'ldl' => 'LDL (umbral de molestia)',
        'reclutamiento' => 'Reclutamiento (SISI, Fowler, Reger, IWA)',
        'deterioro' => 'Deterioro tonal',
        'stenger' => 'Stenger',
    ];

    /** Solo la audiometría: el puntaje grande y sus secciones. */
    public static function render(array $res, bool $docente): void
    {
        self::cabeza($res['puntaje'], 'Logro de la técnica, con cada paso según su peso y cuánto se cumplió');
        self::seccionesAudiometria($res, $docente);
    }

    /**
     * La técnica de la atención completa (AtencionTecnica::combinar): el
     * puntaje de todo junto, los chips de cada examen y un plegable por
     * examen en el orden de la atención. Cada plegable lleva id
     * "tec-<examen>" para que los chips y otras páginas salten a él.
     */
    public static function atencion(array $tec, bool $docente): void
    {
        self::cabeza($tec['puntaje'], 'Logro de la técnica de la atención, con todos los exámenes que se hicieron: cada paso según su peso y cuánto se cumplió');
        foreach ($tec['examenes'] as $k => $p) {
            $titulo = AtencionTecnica::EXAMENES[$k];
            if ($k !== 'audiometria') {
                self::seccion($titulo, $tec[$k], $docente, 'tec-' . $k);
                continue;
            }
            ?>
            <details id="tec-audiometria" style="margin:0.5rem 0; border-top:1px solid var(--color-border, #ddd); padding-top:0.4rem;">
                <summary style="cursor:pointer;"><?php self::resumen($titulo, $p, $docente, []); ?></summary>
                <div style="margin:0.2rem 0 0.4rem 1.1rem;"><?php self::seccionesAudiometria($tec['audiometria'], $docente); ?></div>
            </details>
            <?php
        }
    }

    /**
     * Un chip por examen con su porcentaje, que salta al plegable del
     * examen ($href + "#tec-<examen>"). Para la cabecera de la atención.
     */
    public static function chips(array $tec, string $href = ''): void
    {
        foreach ($tec['examenes'] as $k => $p) {
            ?><a class="tag" href="<?= htmlspecialchars($href) ?>#tec-<?= htmlspecialchars($k) ?>" title="<?= htmlspecialchars(AtencionTecnica::EXAMENES[$k]) ?>: <?= (int) $p['cumple'] ?> de <?= (int) $p['total'] ?> pasos"><?= htmlspecialchars(AtencionTecnica::CORTOS[$k]) ?> <strong style="color:<?= self::color($p['pct']) ?>;"><?= self::pct($p['pct']) ?></strong></a> <?php
        }
    }

    /** El porcentaje grande con su barra. */
    private static function cabeza(array $p, string $que): void
    {
        ?>
        <div style="display:flex; align-items:center; gap:0.8rem; margin:0.3rem 0 0.5rem; flex-wrap:wrap;">
            <span style="font-size:1.8em; font-weight:700; color:<?= self::color($p['pct']) ?>;"><?= self::pct($p['pct']) ?></span>
            <span style="flex:1; min-width:8rem;">
                <?php self::barra($p['pct']); ?>
                <span style="font-size:0.85em; opacity:0.8;"><?= htmlspecialchars($que) ?>: <?= (int) $p['cumple'] ?> de <?= (int) $p['total'] ?> pasos completos.</span>
            </span>
        </div>
        <?php
    }

    /** Las secciones de la audiometría que tienen algo, con el aviso de reconstrucción. */
    private static function seccionesAudiometria(array $res, bool $docente): void
    {
        if (!empty($res['reconstruido'])): ?>
        <p class="help" style="opacity:0.8;">Atención registrada antes de la versión actual del audiómetro: lo que oyó el paciente se recalculó y la duración de los estímulos no se puede medir.</p>
        <?php endif;
        foreach (self::TITULOS as $k => $titulo) {
            $s = $res[$k] ?? null;
            if ($s === null) {
                continue;
            }
            $hay = $k === 'aereos' || $k === 'oseos' ? ($s['hecha'] || $s['reglas'])
                : ($s['reglas'] || $s['observaciones']);
            if ($hay) {
                self::seccion($titulo, $s, $docente);
            }
        }
    }

    /** Una sección plegada: el título trae el porcentaje; adentro, el detalle. */
    public static function seccion(string $titulo, array $s, bool $docente, string $id = ''): void
    {
        ?>
        <details<?= $id !== '' ? ' id="' . htmlspecialchars($id) . '"' : '' ?> style="margin:0.5rem 0; border-top:1px solid var(--color-border, #ddd); padding-top:0.4rem;">
            <summary style="cursor:pointer;"><?php self::resumen($titulo, $s['puntaje'], $docente, $s['puntaje_oidos'] ?? []); ?></summary>
            <ul style="list-style:none; margin:0.3rem 0 0; padding:0;">
                <?php foreach ($s['reglas'] as $r) { self::regla($r, $docente); } ?>
            </ul>
            <?php foreach ($s['oidos'] ?? [] as $oido => $lista): ?>
            <div style="margin:0.4rem 0 0 0.2rem; font-weight:600;"><?= htmlspecialchars((string) $oido) ?>
                <span style="font-weight:400; opacity:0.75;">· <?= self::pct($s['puntaje_oidos'][$oido]['pct'] ?? null) ?></span></div>
            <ul style="list-style:none; margin:0; padding:0;">
                <?php foreach ($lista as $r) { self::regla($r, $docente); } ?>
            </ul>
            <?php endforeach; ?>
            <?php if ($s['observaciones']): ?>
            <div style="margin-top:0.3rem; font-size:0.9em;"><strong>Advertencias</strong> <span style="opacity:0.75;">(no descuentan)</span>:
                <ul style="margin:0.1rem 0 0 1.2rem; padding:0;">
                    <?php foreach ($s['observaciones'] as $o): ?><li><?= htmlspecialchars($o) ?></li><?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <?php if (!empty($s['umbrales'])) { self::tabla($s['umbrales'], $docente); } ?>
            <?php if (!empty($s['resultado'])) { self::resultado($s['resultado'], $docente); } ?>
        </details>
        <?php
    }

    /** "Otoscopía · 62 % (5 de 8 · 3 sin cumplir) · OD 60 %": la línea de un plegable. */
    private static function resumen(string $titulo, array $p, bool $docente, array $oidos): void
    {
        $pendientes = $p['total'] - $p['cumple'];
        ?>
                <strong><?= htmlspecialchars($titulo) ?></strong>
                · <span style="color:<?= self::color($p['pct']) ?>; font-weight:700;"><?= self::pct($p['pct']) ?></span>
                <span style="opacity:0.75; font-size:0.9em;">(<?= (int) $p['cumple'] ?> de <?= (int) $p['total'] ?><?= $pendientes > 0 ? ' · ' . $pendientes . ($docente ? ' sin cumplir' : ' para revisar') : '' ?>)</span>
                <?php foreach ($oidos as $oido => $po): ?>
                <span style="opacity:0.75; font-size:0.9em;"> · <?= htmlspecialchars((string) $oido) ?> <?= self::pct($po['pct']) ?></span>
                <?php endforeach; ?>
        <?php
    }

    /** "82 %", o una raya si no hubo nada evaluable. */
    public static function pct(?int $pct): string
    {
        return $pct === null ? '—' : $pct . ' %';
    }

    /** Verde desde 85 %, ámbar desde 60 %, rojo debajo. */
    public static function color(?int $pct): string
    {
        if ($pct === null) {
            return '#888';
        }
        return $pct >= 85 ? '#2e7d32' : ($pct >= 60 ? '#b26a00' : '#c0392b');
    }

    private static function barra(?int $pct): void
    {
        ?>
        <span style="display:block; height:0.5rem; border-radius:0.25rem; background:var(--color-border, #ddd); overflow:hidden; margin-bottom:0.2rem;">
            <span style="display:block; height:100%; width:<?= (int) ($pct ?? 0) ?>%; background:<?= self::color($pct) ?>;"></span>
        </span>
        <?php
    }

    private static function regla(array $r, bool $docente): void
    {
        if ($r['cumple'] === true) {
            $marca = '✓';
            $etiqueta = $docente ? 'Cumple' : 'Bien';
            $color = '#2e7d32';
        } elseif ($r['cumple'] === false) {
            $marca = '!';
            $etiqueta = $docente ? 'No cumple' : 'Para revisar';
            $color = '#c0392b';
        } else {
            $marca = '–';
            $etiqueta = 'No evaluable';
            $color = '#888';
        }
        ?>
        <li style="margin:0.25rem 0; font-size:0.9em; display:flex; gap:0.5rem; align-items:baseline;">
            <span title="<?= htmlspecialchars($etiqueta) ?>" style="color:<?= $color ?>; font-weight:700; min-width:1rem; text-align:center;"><?= $marca ?></span>
            <span><?= htmlspecialchars($r['texto']) ?>
                <?php if (($r['peso'] ?? 1) > 1): ?><span title="Pesa <?= (int) $r['peso'] ?> veces lo que un paso común" style="font-size:0.8em; font-weight:600; opacity:0.7;">×<?= (int) $r['peso'] ?></span><?php endif; ?>
                <?php if (isset($r['logro']) && $r['logro'] !== null && $r['logro'] > 0 && $r['logro'] < 1): ?><span style="font-size:0.85em; color:<?= self::color((int) round(100 * $r['logro'])) ?>; font-weight:600;"><?= (int) round(100 * $r['logro']) ?> %</span><?php endif; ?>
                <span style="opacity:0.75;"><?= htmlspecialchars($r['detalle']) ?></span>
                <?php if ($docente && !empty($r['detalle_docente'])): ?>
                <span style="opacity:0.6; font-size:0.9em;">(<?= htmlspecialchars($r['detalle_docente']) ?>)</span>
                <?php endif; ?></span>
        </li>
        <?php
    }

    private static function tabla(array $umbrales, bool $docente): void
    {
        ?>
        <table style="margin-top:0.4rem; font-size:0.85em; border-collapse:collapse;">
            <tr>
                <th style="text-align:left; padding:0.2rem 0.6rem 0.2rem 0;" title="Orden en que tomó los umbrales">#</th>
                <th style="text-align:left; padding:0.2rem 0.6rem 0.2rem 0;">Oído</th>
                <th style="text-align:left; padding:0.2rem 0.6rem 0.2rem 0;">Frecuencia</th>
                <th style="text-align:left; padding:0.2rem 0.6rem 0.2rem 0;">Obtenido</th>
                <?php if ($docente): ?>
                <th style="text-align:left; padding:0.2rem 0.6rem 0.2rem 0;">Paciente</th>
                <th style="text-align:left; padding:0.2rem 0.6rem 0.2rem 0;">Sombra</th>
                <?php endif; ?>
                <th style="text-align:left; padding:0.2rem 0;"></th>
            </tr>
            <?php $n = 0; ?>
            <?php foreach ($umbrales as $oido => $filas): ?>
            <?php foreach ($filas as $f): ?>
            <?php $n++; ?>
            <?php [$label, $tipo] = self::ESTADOS[$f['estado']] ?? [$f['estado'], '']; ?>
            <tr style="border-top:1px solid var(--color-border, #ddd);">
                <td style="padding:0.2rem 0.6rem 0.2rem 0; opacity:0.7;"><?= $n ?></td>
                <td style="padding:0.2rem 0.6rem 0.2rem 0;"><?= htmlspecialchars((string) $oido) ?></td>
                <td style="padding:0.2rem 0.6rem 0.2rem 0;"><?= htmlspecialchars(AudiometriaTecnica::hz($f['freq'])) ?><?= $f['repeticion'] ? ' <span style="opacity:0.7;">(' . (($f['innecesaria'] ?? false) ? 'repetición sin necesidad' : 'repetición') . ')</span>' : '' ?></td>
                <td style="padding:0.2rem 0.6rem 0.2rem 0;"><?= $f['sin_respuesta'] ?? false ? 'sin respuesta' : self::db($f['estimado'], $f['aprox']) ?><?= $f['con_ruido'] ? ' <span style="opacity:0.7;">(con ruido)</span>' : '' ?></td>
                <?php if ($docente): ?>
                <td style="padding:0.2rem 0.6rem 0.2rem 0;"><?= self::db($f['real'], null) ?></td>
                <td style="padding:0.2rem 0.6rem 0.2rem 0;"><?= $f['sombra'] !== null && $f['sombra'] !== $f['real'] ? self::db($f['sombra'], null) : '—' ?></td>
                <?php endif; ?>
                <td style="padding:0.2rem 0;"><span class="<?= $tipo === 'warn' ? 'badge-warn' : '' ?>"><?= htmlspecialchars($label) ?></span></td>
            </tr>
            <?php endforeach; ?>
            <?php endforeach; ?>
        </table>
        <?php
    }

    /**
     * Tinnitumetría: lo que debería haber anotado según lo que contestó el
     * paciente (el alumno la informa por escrito y no llega al registro);
     * el docente ve al lado lo que tenía el paciente.
     */
    private static function resultado(array $filas, bool $docente): void
    {
        ?>
        <div style="margin-top:0.5rem; font-size:0.9em;"><strong>Lo que debería anotar</strong>
            <span style="opacity:0.75;">(según lo que contestó el paciente<?= $docente ? '; compárelo con lo que escribió el alumno' : '' ?>)</span></div>
        <table style="margin-top:0.2rem; font-size:0.85em; border-collapse:collapse;">
            <tr>
                <th style="text-align:left; padding:0.2rem 0.6rem 0.2rem 0;">Parte</th>
                <th style="text-align:left; padding:0.2rem 0.6rem 0.2rem 0;">Según sus respuestas</th>
                <?php if ($docente): ?>
                <th style="text-align:left; padding:0.2rem 0;">Paciente</th>
                <?php endif; ?>
            </tr>
            <?php foreach ($filas as $f): ?>
            <tr style="border-top:1px solid var(--color-border, #ddd);">
                <td style="padding:0.2rem 0.6rem 0.2rem 0; white-space:nowrap;"><?= htmlspecialchars($f['parte']) ?></td>
                <td style="padding:0.2rem 0.6rem 0.2rem 0;"><?= htmlspecialchars($f['anotar']) ?></td>
                <?php if ($docente): ?>
                <td style="padding:0.2rem 0;"><?= htmlspecialchars($f['paciente']) ?></td>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php
    }

    private static function db(?int $valor, ?int $aprox): string
    {
        if ($valor === null) {
            return $aprox !== null ? '~' . $aprox . ' dB' : '—';
        }
        return $valor >= 130 ? 'sin respuesta' : $valor . ' dB';
    }
}
