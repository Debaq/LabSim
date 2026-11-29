<?php

declare(strict_types=1);

/**
 * Polisomnografía y poligrafía (T16): PsgTecnica corrige el informe
 * POLISOMNOGRAFIA con la noche de verdad que manda la app (report_verdad).
 */

require_once dirname(__DIR__) . '/src/EquiposTecnica.php';

function psg_regla(?array $s, string $frag): ?array
{
    foreach ($s['reglas'] ?? [] as $r) {
        if (strpos($r['texto'], $frag) === 0) {
            return $r;
        }
    }
    return null;
}

$noche = [
    'estudio' => 'psg',
    'eventos' => [
        ['t' => 1000, 'dur' => 20, 'tipo' => 'ao'], ['t' => 2000, 'dur' => 15, 'tipo' => 'h'],
        ['t' => 3000, 'dur' => 25, 'tipo' => 'ac'], ['t' => 4000, 'dur' => 12, 'tipo' => 'rera'],
    ],
    'iah' => ['3' => 18.2, '4' => 14.0], 'gravedad' => 'moderada',
    'sensores' => ['eeg', 'eog', 'emg', 'termico', 'canula', 'torax', 'abd', 'spo2', 'ron', 'pos'],
    'biocal' => PsgTecnica::BIOCAL,
];
$bien = [
    'estudio' => 'psg', 'montaje' => $noche['sensores'], 'regla' => '3',
    'eventos' => [['t' => 1002, 'dur' => 18, 'tipo' => 'ao'], ['t' => 2001, 'dur' => 14, 'tipo' => 'h'], ['t' => 3003, 'dur' => 20, 'tipo' => 'ac']],
    'bio' => array_map(static function ($c) { return [60, $c]; }, PsgTecnica::BIOCAL),
    't_actual' => null, 'indices' => ['IAH' => 18.2], 'gravedad' => 'moderada',
    'hallazgos' => '', 'conclusion' => 'IAH 18,2 por hora de sueño (regla del 3 % o despertar), moderado.',
];
$s = PsgTecnica::evaluar($bien, $noche);
foreach ($s['reglas'] as $r) {
    t_true($r['cumple'], 'PSG bien hecha: ' . $r['texto'] . ' — ' . $r['detalle']);
}
t_eq($s['resultado'][0]['anotar'], 'Puntuó 3: 3 bien, 0 con otro tipo, 0 que no existen; se le pasaron 0.', 'PSG: los eventos');
t_eq($s['resultado'][1]['paciente'], 'Bien puntuada: 18,2 con 3 %, 14 con 4 % → moderada.', 'PSG: el IAH de verdad');

$mal = $bien;
$mal['montaje'] = array_values(array_diff($bien['montaje'], ['termico']));
$mal['eventos'] = [['t' => 1002, 'dur' => 18, 'tipo' => 'ac', 'auto' => true], ['t' => 5000, 'dur' => 10, 'tipo' => 'h', 'auto' => true]];
$mal['bio'] = [[60, 'ojos_abiertos']];
$mal['regla'] = '4';
$mal['gravedad'] = 'grave';
$mal['t_actual'] = 12000;
$mal['conclusion'] = 'Paciente con SAHOS moderado, necesita CPAP.';
$s = PsgTecnica::evaluar($mal, $noche);
t_eq(psg_regla($s, 'Estudio de sueño: el montaje')['detalle'], 'Faltó sensor térmico.', 'PSG: falta un sensor');
t_eq(psg_regla($s, 'Polisomnografía: biocalibraciones')['detalle'], 'Hizo 1 de 10 maniobras.', 'PSG: biocalibraciones');
t_eq(psg_regla($s, 'Estudio de sueño: cada evento')['detalle'], '0 de 2 bien; con otro tipo: AC (era AO) ×1; 1 que no existen (1 de la automática sin revisar).', 'PSG: tipo equivocado y sobra');
t_eq(psg_regla($s, 'Estudio de sueño: no se pasa')['detalle'], 'Se le pasaron 2 de 3 (1 H, 1 AC).', 'PSG: eventos que se le pasaron (sin RERA)');
t_true(!psg_regla($s, 'Estudio de sueño: hipopneas con la regla recomendada')['cumple'], 'PSG: regla del 4 %');
t_eq(psg_regla($s, 'Estudio de sueño: la gravedad')['detalle'], 'Eligió grave; con su IAH de 18,2 corresponde moderada.', 'PSG: gravedad que no calza');
t_true(strpos(psg_regla($s, 'Estudio de sueño: el informe describe')['detalle'], '"SAHOS"') !== false, 'PSG: el informe no diagnostica');
t_true(!psg_regla($s, 'Estudio de sueño: la noche se registra completa')['cumple'], 'PSG: cerrar con la noche corriendo');

// decir que no se diagnostica no es diagnosticar
$neg = $bien;
$neg['conclusion'] = 'IAH 18,2 (regla del 3 %), moderado. No incluye diagnóstico ni indicación terapéutica.';
t_true(psg_regla(PsgTecnica::evaluar($neg, $noche), 'Estudio de sueño: el informe describe')['cumple'], 'PSG: "no incluye diagnóstico" no es un diagnóstico');
$neg['conclusion'] = 'Sin diagnóstico. Necesita CPAP.';
t_true(!psg_regla(PsgTecnica::evaluar($neg, $noche), 'Estudio de sueño: el informe describe')['cumple'], 'PSG: la indicación de CPAP sí cuenta');
// antes de la intercomunicación (2026-11-16) el informe no trae 'bio': no se exigen
$viejo = $bien;
unset($viejo['bio']);
t_eq(psg_regla(PsgTecnica::evaluar($viejo, $noche), 'Polisomnografía: biocalibraciones'), null, 'PSG: sin biocalibraciones en la app, no se exigen');

// sin la noche de verdad: todo lo demás, y el aviso
$s = PsgTecnica::evaluar($bien, null);
t_eq(psg_regla($s, 'Estudio de sueño: cada evento'), null, 'PSG sin verdad: los eventos no se corrigen');
t_eq($s['observaciones'], ['Sin la noche de verdad: la puntuación de los eventos no se corrige.'], 'PSG sin verdad: el aviso');
// poligrafía: sus sensores y las 4 h
$pg = ['estudio' => 'pg', 'montaje' => ['canula', 'torax', 'abd', 'spo2', 'ron', 'pos'], 'indices' => ['IAH' => 9, 'min validos' => 200],
    'gravedad' => 'leve', 'conclusion' => 'REI 9 con la regla del 3 %.'];
$s = PsgTecnica::evaluar($pg, null);
t_true(psg_regla($s, 'Estudio de sueño: el montaje')['cumple'], 'Poligrafía: sin EEG no falta nada');
t_eq(psg_regla($s, 'Poligrafía: al menos 4 h')['detalle'], '3,3 h válidas.', 'Poligrafía: menos de 4 h');
t_eq(PsgTecnica::evaluar(['montaje' => []], null), null, 'PSG: sin estudio no hay sección');

// las listas son las de la app (nasal/sueno.py)
$py = (string) @file_get_contents(dirname(__DIR__, 2) . '/src/nasal/sueno.py');
if ($py !== '') {
    preg_match_all("/\\('(\\w+)', '[^']*', (True|False)\\),/", $py, $m, PREG_SET_ORDER);
    $sens = [];
    foreach ($m as $x) {
        $sens[$x[1]] = $x[2] === 'True';
    }
    t_eq($sens, PsgTecnica::SENSORES, 'PSG: los sensores son los de sueno.SENSORES');
    preg_match('/BIOCAL = \{(.*?)\}/s', $py, $b);
    preg_match_all("/'(\\w+)': \\(/", $b[1] ?? '', $bk);
    t_eq($bk[1], PsgTecnica::BIOCAL, 'PSG: las biocalibraciones son las de sueno.BIOCAL');
}

// en la atención
$eq = EquiposTecnica::evaluar([], ['Aerea_mkg' => array_fill(0, 9, [10, 10])], ['informes_equipos' => ['POLISOMNOGRAFIA' => $bien], 'verdad_psg' => $noche]);
t_true($eq['psg'] !== null && $eq['psg']['puntaje']['pct'] === 100, 'Equipos: la PSG es un examen de la atención');
