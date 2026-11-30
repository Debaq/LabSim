<?php

declare(strict_types=1);

/**
 * La conclusión escrita de los potenciales (ConclusionTecnica) y el cruce
 * del programa de la asignatura con lo medido (ProgramaCurso). Las frases
 * son de informes reales de prod (2026-11-29).
 */

require_once dirname(__DIR__) . '/src/ConclusionTecnica.php';
require_once dirname(__DIR__) . '/src/ProgramaCurso.php';

$lee = static function (string $t): array {
    $out = [];
    foreach (ConclusionTecnica::leer($t) as $lado => $ls) {
        $out[$lado] = array_map(static function ($l) { return ($l['estado'] ?? '-') . '/' . ($l['tipo'] ?? '-'); }, $ls);
    }
    return $out;
};
t_eq($lee('Examen sugiere audición normal en OD e hipoacusia sensorioneural en OI en estimulo click.'),
    ['OD' => ['normal/-'], 'OI' => ['alterada/coclear'], 'sin_oido' => []], 'Conclusión: un oído normal y el otro coclear');
t_eq($lee('Examen sugiere neuropatía bilateral.'), ['OD' => ['alterada/neural'], 'OI' => ['alterada/neural'], 'sin_oido' => []], 'Conclusión: bilateral vale para los dos');
t_eq($lee('examen sugiere hipoacusia bilateral sensorial/neural en frecuencias de 2.0 y 4 kHZ.')['OD'], ['alterada/coclear'], 'Conclusión: sensorial/neural es sensorioneural');
t_eq($lee('Examen sugiere hipoacusia sensorial severa retrocolear en OI.')['OI'], ['alterada/neural'], 'Conclusión: "retrocolear" con la falta de ortografía');
t_eq($lee('Valor de PS/PA en OD  de 0.40 (dentro de los valores de normalidad) y en OI de 0,40 (dentro de los valorers de normalidad).'),
    ['OD' => ['normal/-'], 'OI' => ['normal/-'], 'sin_oido' => []], 'Conclusión: los decimales no cortan la frase');
t_eq($lee('Examen sugiere audición normal en OD y OI de 20 dB nHL.')['OI'], ['normal/-'], 'Conclusión: "en OD y OI" comparte la lectura');
t_eq($lee('Exámen sugiere audición normal en OD. En OI no se observa respuesta.')['OI'], ['alterada/-'], 'Conclusión: sin respuesta es alterado');
t_eq($lee('Examen sugiere audición normal')['sin_oido'], ['normal/-'], 'Conclusión: sin oídos');

// el PEATC contra el ABR del caso: OD normal, OI retrococlear
$caso = ['ABR' => ['OD' => ['type' => 'normal', 'umbral_por_estimulo' => ['click' => 10]],
    'OI' => ['type' => 'neural', 'umbral_por_estimulo' => ['click' => 50]]]];
$reglas = static function (string $t) use ($caso): array {
    $out = [];
    foreach (ConclusionTecnica::reglas('peatc', ['conclusion' => $t], $caso) as $r) {
        $out[mb_substr($r["texto"], 0, 24)] = round($r['logro'], 2);
    }
    return $out;
};
t_eq($reglas('Examen sugiere audición normal en OD e hipoacusia retrococlear en OI.'),
    ['La conclusión dice el re' => 1.0, 'La conclusión de cada oí' => 1.0], 'PEATC: al pie de la letra');
t_eq($reglas('Examen sugiere audición normal en OD e hipoacusia sensorioneural en OI.')['La conclusión de cada oí'], 0.75,
    'PEATC: retrococlear informado como sensorioneural pierde el tipo');
t_eq($reglas('Examen sugiere hipoacusia retrococlear en OI.'), ['La conclusión dice el re' => 0.5, 'La conclusión de cada oí' => 1.0],
    'PEATC: el oído que calla descuenta una sola vez');
t_eq($reglas(''), ['La conclusión dice el re' => 0.0], 'PEATC: sin conclusión');
t_eq(ConclusionTecnica::reglas('eoa', ['conclusion' => 'x'], $caso), [], 'Las EOA tienen su propia regla de conclusión');
// sin respuesta al máximo no hay topodiagnóstico que pedir
$sorda = ['ABR' => ['OD' => ['type' => 'coclear', 'umbral_por_estimulo' => ['click' => 100]], 'OI' => ['type' => 'coclear', 'umbral_por_estimulo' => ['click' => 100]]]];
t_eq(round(ConclusionTecnica::reglas('peatc', ['conclusion' => 'Hipoacusia profunda bilateral.'], $sorda)[1]['logro'], 2), 1.0,
    'PEATC: sin respuesta basta con decir que está alterado');

// ---- ámbitos y cobertura ---------------------------------------------------
t_eq(ProgramaCurso::ambito('aereos|Se verifica el umbral con 2 de 3 o 3 de 5 respuestas subiendo antes de cambiar de frecuencia.'), 'calidad', 'Ámbito: verificar el umbral');
t_eq(ProgramaCurso::ambito('entrevista|Motivo de consulta: qué lo trae.'), 'informacion', 'Ámbito: entrevista');
t_eq(ProgramaCurso::ambito('pertinencia|Toda audiometría lleva LDL.'), 'identificacion', 'Ámbito: elegir las pruebas');
t_eq(ProgramaCurso::ambito('peatc|La conclusión dice el resultado de cada oído (OD y OI).'), 'informe', 'Ámbito: la conclusión');
t_eq(ProgramaCurso::ambito('otoscopia|Se deja el informe de otoscopía.'), 'registro', 'Ámbito: dejar el informe');
t_eq(ProgramaCurso::ambito('aereos|Se parte por el oído mejor.'), 'procedimiento', 'Ámbito: lo demás es técnica');

$reg = static function (int $uid, array $reglas): array { return ['uid' => $uid, 'reglas' => $reglas]; };
$registros = [
    $reg(1, ['entrevista|Motivo de consulta: qué lo trae.' => [true, 1.0, 1], 'aereos|Se parte por el oído mejor.' => [false, 0.0, 2]]),
    $reg(2, ['entrevista|Motivo de consulta: qué lo trae.' => [false, 0.5, 1], 'aereos|Se parte por el oído mejor.' => [true, 1.0, 2]]),
];
$c = ProgramaCurso::cobertura($registros, ['informacion'], 2);
t_eq([$c['pct'], $c['atenciones'], $c['pasos'], $c['estudiantes']], [75, 2, 1, [50, 100, 2]], 'Cobertura: entrevista del curso y rango por estudiante');
t_eq(ProgramaCurso::cobertura($registros, ['informacion', 'procedimiento'], 2)['pct'], 58, 'Cobertura: dos ámbitos ponderados juntos (7/12)');
t_eq(ProgramaCurso::cobertura($registros, ['calidad'], 2), null, 'Cobertura: ámbito sin pasos');
t_eq(ProgramaCurso::cobertura($registros, [], 2), null, 'Cobertura: ítem sin ámbitos');
t_eq(array_keys(ProgramaCurso::porAmbito($registros, 2)), ['informacion', 'procedimiento'], 'Cobertura: solo los ámbitos medidos');
$x = ProgramaCurso::cruzar([['texto' => 'a', 'evidencia' => ['informacion']], ['texto' => 'b', 'evidencia' => []]], $registros, 2);
t_eq([$x[0]['cobertura']['pct'], $x[1]['cobertura']], [75, null], 'Cruce: cada ítem con su cobertura');

// pegar del programa
t_eq(ProgramaCurso::lineas("C4: Realizar procedimientos.\n\n- Informar de forma guiada.\n2) Identificar alteraciones"),
    [['C4', 'Realizar procedimientos.'], ['', 'Informar de forma guiada.'], ['', 'Identificar alteraciones']], 'Pegar: código y viñetas');

// ---- recomendaciones y texto atados al programa ---------------------------
$cob = static function (int $pct, array $debiles = [], array $est = [40, 80, 5]): array {
    return ['pct' => $pct, 'atenciones' => 20, 'pasos' => 3, 'estudiantes' => $est, 'debiles' => $debiles];
};
$d = static function (string $sec, string $paso, int $pct): array { return ['seccion' => $sec, 'paso' => $paso, 'pct' => $pct, 'n' => 20]; };
$it = static function (string $tipo, string $codigo, string $texto, array $ev, ?array $c): array {
    return ['tipo' => $tipo, 'codigo' => $codigo, 'texto' => $texto, 'evidencia' => $ev, 'cobertura' => $c];
};
$calidad = $cob(29, [$d('aereos', 'Se verifica el umbral con 2 de 3 o 3 de 5 respuestas subiendo antes de cambiar de frecuencia.', 33),
    $d('aereos', 'Se repite 1 kHz al final.', 2), $d('ldl', 'Antes de anotar el LDL se confirma que molesta.', 4)]);
$prog = [
    $it('competencia', 'C5', 'Asegurar la calidad.', ['calidad', 'registro'], $calidad),
    $it('resultado', '', 'Ejecutar de forma guiada acciones de control de calidad en el área de la audiología, interpretando y registrando', ['calidad', 'registro'], $calidad),
    $it('competencia', 'C4', 'Realizar procedimientos.', ['procedimiento'], $cob(67, [$d('oseos', 'Se toman los umbrales óseos en los oídos con la vía aérea alterada.', 0)])),
    $it('resultado', '', 'Registrar las atenciones.', ['registro'], $cob(77)),
    $it('competencia', 'C1 sello', 'Compromiso.', [], null),
];
t_eq(ProgramaCurso::etiqueta($prog[1]), 'el resultado «Ejecutar de forma guiada acciones de control de calidad en…»', 'Programa: etiqueta corta al espacio');
t_eq(array_map(static function ($g) { return $g['cobertura']['pct']; }, ProgramaCurso::grupos($prog)), [29, 67, 77], 'Programa: ítems con los mismos ámbitos van juntos');
$fijas = [['titulo' => 'Verificar el umbral con 2 de 3', 'evidencia' => '', 'accion' => '', 'alumnos' => [], 'motivo' => '', 'paso' => '|Se verifica el umbral con 2 de 3'],
    ['titulo' => 'Tomar los umbrales óseos', 'evidencia' => '', 'accion' => '', 'alumnos' => [], 'motivo' => '', 'paso' => '|Se toman los umbrales óseos']];
$rs = ProgramaCurso::recomendaciones($fijas, $prog, []);
t_eq(array_map(static function ($r) { return array_column($r['programa'], 'codigo'); }, $rs), [['C5', ''], ['C4'], ['C5', '']],
    'Recomendaciones: cada una con los ítems que su paso respalda en este curso');
t_eq($rs[2]['titulo'], 'Reforzar control de calidad y registro en la ficha', 'Recomendaciones: la del programa bajo');
t_true(strpos($rs[2]['evidencia'], '«Se repite 1 kHz al final» (2 %) y «Antes de anotar el LDL se confirma que molesta» (4 %)') !== false
    && strpos($rs[2]['evidencia'], 'Se verifica') === false, 'Recomendaciones: sin repetir el paso que ya tiene la suya');
t_eq(count($rs), 3, 'Recomendaciones: C4 (67 %) no suma otra, su paso bajo ya tiene la suya');
$sinProg = ProgramaCurso::recomendaciones([], [], ['informacion' => $cob(50, [$d('entrevista', 'Vértigo o mareo.', 22)])]);
t_eq([$sinProg[0]['titulo'], $sinProg[0]['programa']], ['Reforzar entrevista y ficha', []], 'Recomendaciones: sin programa, desde los ámbitos del curso');
t_eq(ProgramaCurso::recomendaciones([], [], ['informacion' => $cob(85, [$d('entrevista', 'Vértigo o mareo.', 22)])]), [], 'Recomendaciones: sobre el corte no hay');
$ext = ProgramaCurso::extremos($prog);
t_eq([$ext['bajo']['cobertura']['pct'], $ext['alto']['cobertura']['pct']], [29, 77], 'Programa: lo más bajo y lo más alto');
t_eq(ProgramaCurso::extremos([]), null, 'Programa: sin programa no hay extremos');

// ---- ítems acotados a sus exámenes (ETMP196: un resultado por unidad) -----
t_eq([ProgramaCurso::examen('aereos|Se parte por el oído mejor.'), ProgramaCurso::examen('pertinencia|Toda audiometría lleva LDL.'),
    ProgramaCurso::examen('cvemp|Marcaje: P13.'), ProgramaCurso::examen('entrevista|Vértigo o mareo.')],
    ['audiometria', 'audiometria', 'cvemp', ''], 'Examen: el audiómetro, un equipo y la entrevista (de toda atención)');
t_true(!isset(ProgramaCurso::examenes()['ficha']) && isset(ProgramaCurso::examenes()['peatc']), 'Examen: se acota a exámenes, no a la ficha');
$pot = [
    $reg(1, ['entrevista|Motivo de consulta: qué lo trae.' => [true, 1.0, 1], 'peatc|Replica la curva.' => [true, 1.0, 1],
        'cvemp|Rechazo de artefacto activo.' => [false, 0.0, 1], 'aereos|Se verifica el umbral con 2 de 3.' => [false, 0.0, 1]]),
];
t_eq(ProgramaCurso::cobertura($pot, ['calidad'], 1)['pct'], 33, 'Exámenes: sin acotar entra todo el control de calidad');
t_eq(ProgramaCurso::cobertura($pot, ['calidad'], 1, ['peatc'])['pct'], 100, 'Exámenes: el resultado del PEATC, solo con el PEATC');
t_eq(ProgramaCurso::cobertura($pot, ['calidad'], 1, ['cvemp', 'ovemp'])['pct'], 0, 'Exámenes: el de los VEMP, solo con los VEMP');
t_eq(ProgramaCurso::cobertura($pot, ['informacion', 'calidad'], 1, ['peatc'])['pct'], 100, 'Exámenes: la entrevista entra siempre');
t_eq(ProgramaCurso::cobertura($pot, ['calidad'], 1, ['assr']), null, 'Exámenes: sin ese examen no hay datos');
$porEx = [
    $it('resultado', '', 'PEATC.', ['calidad'], $cob(80)) + ['examenes' => ['peatc']],
    $it('resultado', '', 'VEMP.', ['calidad'], $cob(40)) + ['examenes' => ['cvemp', 'ovemp']],
];
$gs = ProgramaCurso::grupos($porEx);
t_eq(array_map(static function ($g) { return [$g['cobertura']['pct'], $g['examenes']]; }, $gs), [[40, ['cvemp', 'ovemp']], [80, ['peatc']]],
    'Exámenes: mismos ámbitos en distintos exámenes no se juntan');
t_eq(ProgramaCurso::nombreAmbitos(['calidad'], ['cvemp', 'ovemp']), 'control de calidad (cVEMP y oVEMP)', 'Exámenes: el nombre los dice');
$fija = [['titulo' => 'Verificar el umbral con 2 de 3', 'evidencia' => '', 'accion' => '', 'alumnos' => [], 'motivo' => '', 'paso' => '|Se verifica el umbral con 2 de 3']];
t_eq(ProgramaCurso::recomendaciones($fija, $porEx, [])[0]['programa'], [], 'Exámenes: la recomendación del audiómetro no cae en los ítems de potenciales');
