<?php

declare(strict_types=1);

/**
 * EOA (T13), AABR (T14) y ASSR (T15) desde el informe que sube la app
 * (InformeEquiposTecnica): un informe al pie de la letra cumple todo; los
 * errores de los informes reales aparecen en su regla.
 */

require_once dirname(__DIR__) . '/src/EquiposTecnica.php';
require_once dirname(__DIR__) . '/src/AtencionTecnica.php';

function iet_regla(?array $s, string $frag): ?array
{
    foreach ($s['reglas'] ?? [] as $r) {
        if (strpos($r['texto'], $frag) === 0) {
            return $r;
        }
    }
    return null;
}

$bandas = array_map(static function ($hz) { return ['hz' => $hz, 'snr_db' => 9.0, 'pass' => true]; }, [1000, 1500, 2000, 3000, 4000]);
$teoae = ['nivel_click_db_spl' => 80, 'modo_click' => 'no_lineal', 'n_promedios' => 260, 'n_barridos' => 260, 'bandas' => $bandas,
    'n_pass' => 5, 'n_bandas' => 5, 'overall_pass' => true, 'reproducibilidad_pct' => 90, 'estabilidad_pct' => 88, 'parcial' => false];
$puntos = array_map(static function ($hz) { return ['f2_hz' => $hz, 'dp_db' => 5, 'nf_db' => -15, 'snr_db' => 20, 'pass' => true]; }, [1000, 1500, 2000, 3000, 4000, 6000, 8000]);
$dpoae = ['l1_db' => 65, 'l2_db' => 55, 'puntos' => $puntos, 'n_pass' => 7, 'n_total' => 7, 'veredicto' => 'PASS', 'parcial' => false];
$eoa = ['pruebas' => ['teoae' => ['OD' => $teoae, 'OI' => $teoae], 'dpoae' => ['OD' => $dpoae, 'OI' => $dpoae]],
    'hallazgos' => '', 'conclusion' => 'Función de células ciliadas externas conservada en ambos oídos.'];
$s = InformeEquiposTecnica::eoa($eoa);
foreach ($s['reglas'] as $r) {
    t_true($r['cumple'], 'EOA bien hecha: ' . $r['texto'] . ' — ' . $r['detalle']);
}
t_eq($s['resultado'][0]['anotar'], '5 de 5 bandas con SNR ≥ 6 dB; reproducibilidad 90 %, estabilidad 88 % → presentes.', 'EOA: lo que debería anotar');

$mal = $eoa;
$mal['pruebas']['teoae']['OD'] = ['modo_click' => 'lineal', 'nivel_click_db_spl' => 67] + $teoae;
$mal['pruebas']['teoae']['OI']['parcial'] = true;
$mal['pruebas']['dpoae']['OD']['l1_db'] = 60;
$mal['pruebas']['dpoae']['OD']['puntos'] = array_slice($puntos, 0, 4);
unset($mal['pruebas']['dpoae']['OI']);
$mal['conclusion'] = 'Audición normal.';
$s = InformeEquiposTecnica::eoa($mal);
t_eq(iet_regla($s, 'TEOAE: click no lineal')['detalle'], 'Otro estímulo en OD (lineal, 67 dB SPL).', 'EOA: click lineal y bajo');
t_eq(iet_regla($s, 'Emisiones: cada captura llega al final')['detalle'], 'Detenida antes de terminar en TEOAE OI.', 'EOA: captura detenida');
t_eq(iet_regla($s, 'Emisiones: cada prueba en los dos oídos')['detalle'], 'Faltó DPOAE OI.', 'EOA: falta un oído');
t_eq(iet_regla($s, 'DPOAE: L1/L2')['detalle'], 'Otros niveles en OD (60/55).', 'EOA: niveles del DPOAE');
t_eq(iet_regla($s, 'DPOAE: DP-grama')['detalle'], 'OD: 3 de 6 frecuencias.', 'EOA: DP-grama incompleto');
t_true(!iet_regla($s, 'Emisiones: la conclusión')['cumple'], 'EOA: "audición normal" no es una conclusión de emisiones');
// antes del 2026-10-15 el modo no se elegía: no se juzga
$viejo = $eoa;
unset($viejo['pruebas']['teoae']['OD']['modo_click'], $viejo['pruebas']['teoae']['OI']['modo_click']);
t_eq(iet_regla(InformeEquiposTecnica::eoa($viejo), 'TEOAE: click no lineal'), null, 'EOA: sin modo en el informe, no se juzga el click');
t_eq(InformeEquiposTecnica::eoa(['pruebas' => []]), null, 'EOA: sin capturas no hay sección');

// ---- AABR --------------------------------------------------------------------
$aabr = ['resultados' => ['OD' => ['veredicto' => 'PASA', 'nivel' => 35, 'barridos' => 1800, 'fsp' => 3.4],
    'OI' => ['veredicto' => 'REFIERE', 'nivel' => 35, 'barridos' => 6000, 'fsp' => 1.2]],
    'tecnica' => ['criterio_fsp' => 3.1, 'barridos_maximos' => 6000, 'sello_sonda_ok' => true],
    'conclusion' => 'OD pasa. OI refiere: se indica rescreening en un mes.'];
$s = InformeEquiposTecnica::aabr($aabr);
foreach ($s['reglas'] as $r) {
    t_true($r['cumple'], 'AABR bien hecho: ' . $r['texto'] . ' — ' . $r['detalle']);
}
$aabr['resultados']['OI'] = ['veredicto' => 'REFIERE', 'nivel' => 45, 'barridos' => 2000, 'fsp' => 1.2];
$aabr['conclusion'] = 'OI refiere, hipoacusia.';
$s = InformeEquiposTecnica::aabr($aabr);
t_eq(iet_regla($s, 'AABR: nivel fijo')['detalle'], 'Otro nivel en OI (45 dB nHL).', 'AABR: nivel subido');
t_true(strpos(iet_regla($s, 'AABR: se deja terminar')['detalle'], 'OI (2000 barridos') !== false, 'AABR: registro cortado');
t_true(strpos(iet_regla($s, 'AABR: la conclusión')['detalle'], 'hipoacusia') !== false, 'AABR: no se habla de hipoacusia');

// ---- ASSR --------------------------------------------------------------------
$canales = [];
foreach (['OD', 'OI'] as $o) {
    foreach ([500, 1000, 2000, 4000] as $hz) {
        $canales["{$o}:{$hz}"] = ['nivel' => 40, 'stats' => ['estado' => 'respuesta', 'conclusive' => true]];
    }
}
$assr = ['assr' => ['canales' => $canales, 'correccion' => ['500' => 15, '1000' => 12, '2000' => 10, '4000' => 10]],
    'tecnica' => ['electrodos' => ['vertex' => 'Cz', 'right' => 'M2', 'left' => 'M1', 'ground' => 'Fpz'],
        'impedancia_en_norma' => true, 'rechazo_artefacto_uv' => 25],
    'preparacion_errores' => [['ida_y_vuelta', 'AF7']],
    'conclusion' => 'Umbrales de 40 dB nHL (25 a 30 dB eHL) en ambos oídos.'];
$s = InformeEquiposTecnica::assr($assr);
foreach ($s['reglas'] as $r) {
    t_true($r['cumple'], 'ASSR bien hecho: ' . $r['texto'] . ' — ' . $r['detalle']);
}
t_eq($s['resultado'][0]['anotar'], 'respuesta a 40 dB nHL (25 dB eHL con la corrección de 15).', 'ASSR: lo que debería anotar');
$assr['tecnica']['electrodos'] = ['vertex' => 'Fpz', 'right' => 'M2', 'left' => 'cae_izq', 'ground' => 'Fpz'];
$assr['preparacion_errores'] = [['ida_y_vuelta', 'Fpz'], ['piel_irritada', 'Fpz']];
$assr['assr']['canales']['OI:4000']['stats'] = ['estado' => 'en curso', 'conclusive' => false];
unset($assr['assr']['canales']['OI:500']);
$assr['conclusion'] = 'Umbrales de 40 dB en ambos oídos.';
$s = InformeEquiposTecnica::assr($assr);
t_eq(iet_regla($s, 'ASSR: activo en Cz')['detalle'], 'Activo en Fpz (va en Cz), referencia izquierda en cae_izq y tierra en Fpz.', 'ASSR: montaje');
t_eq(iet_regla($s, 'ASSR: la piel')['detalle'], 'Fpz: frotar de ida y vuelta, piel irritada.', 'ASSR: preparación de la piel');
t_eq(iet_regla($s, 'ASSR: 500 Hz')['detalle'], 'Faltó OI 500 Hz.', 'ASSR: portadora que falta');
t_eq(iet_regla($s, 'ASSR: cada nivel')['detalle'], 'No concluyente en OI 4 kHz.', 'ASSR: nivel no concluyente');
t_eq(iet_regla($s, 'ASSR: el informe da')['detalle'], 'Falta dB nHL y dB eHL.', 'ASSR: unidades del informe');

// en la atención: los tres son exámenes de EquiposTecnica
$eq = EquiposTecnica::evaluar([], ['Aerea_mkg' => array_fill(0, 9, [10, 10])], ['informes_equipos' => ['EOA' => $eoa, 'AABR' => $aabr]]);
t_true($eq['eoa'] !== null && $eq['aabr'] !== null && $eq['assr'] === null, 'Equipos: EOA y AABR desde su informe');
t_true(isset(AtencionTecnica::EXAMENES['eoa'], AtencionTecnica::EXAMENES['aabr'], AtencionTecnica::EXAMENES['assr']), 'Atención: EOA, AABR y ASSR son exámenes');
