<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/InformeCierre.php';

/**
 * Las cifras del informe de cierre (InformeCierre) contra el PDF de ETMP176
 * del 27-11-2026. El fixture son las 143 atenciones de ese curso ya
 * evaluadas (InformeCierre::registro), con los estudiantes cambiados por
 * seudónimos en el mismo orden alfabético; se armó desde
 * ~/Escritorio/indicadores_etmp176/datos con las reglas de ese día, así que
 * no cambia si cambian las reglas de evaluación.
 */

$fx = json_decode((string) gzdecode((string) file_get_contents(__DIR__ . '/fixtures/informe_etmp176.json.gz')), true);
foreach ($fx['registros'] as &$r) {
    $rr = [];
    foreach ($r['reglas'] as [$i, $c, $l, $p]) {
        $rr[$fx['textos'][$i]] = [(bool) $c, (float) $l, (int) $p];
    }
    $r['reglas'] = $rr;
}
unset($r);
$inf = InformeCierre::calcular($fx['registros'], $fx['cuadros'], array_map('strval', $fx['nombres']));
$k = $inf['kpis'];

t_eq([$inf['n'], $inf['n_estudiantes'], $inf['n_pacientes']], [143, 14, 11], 'Informe: 143 atenciones, 14 estudiantes, 11 pacientes');
t_eq([$inf['desde'], $inf['hasta']], ['2026-09-04', '2026-11-27'], 'Informe: del 4 sep al 27 nov');
t_eq($inf['evolucion']['pasos'], [39, 61], 'Informe: de 39 a 61 pasos por atención');
t_eq($inf['evolucion']['pasos_audio'], [20, 30], 'Informe: la audiometría de 20 a 30 pasos');
t_eq([$k['logro'], $k['verificacion'], $k['a_5db']], [52, 32, 89], 'Informe: audiometría 52 %, 2 de 3 en 32 %, ±5 dB en 89 %');
t_eq($k['oseos'], [93, 142], 'Informe: vía ósea en 93 de 142');
t_eq($inf['evolucion']['mismos'], [67, 61], 'Informe: pasos comunes de 67 a 61 %');
t_eq($inf['evolucion']['mov'], 'bajó', 'Informe: los pasos comunes bajaron');
t_eq($inf['evolucion']['verif'], [37, 29], 'Informe: confirmar el umbral 37 % al inicio, 29 % al final');
t_eq($inf['comunes'], 35, 'Informe: 35 pasos comunes a todos los pacientes');
t_eq([$inf['estables'], $inf['con_tendencia']], [12, 14], 'Informe: 12 de 14 estables frente al curso');
t_eq(array_map([InformeCierre::class, 'exMin'], ['otoscopia', 'ficha', 'peatc', 'ecochg', 'latencia_media', 'cvemp', 'p300']),
    ['otoscopía', 'ficha del paciente', 'PEATC (ABR)', 'ECochG', 'latencia media (MLR)', 'cVEMP', 'P300'], 'Informe: nombres de examen dentro de una frase');
// con 6 pacientes o menos, inicio y final se pisan: sin evolución ni tendencias
$casos6 = array_slice(array_values(array_unique(array_column($fx['registros'], 'case_id'))), 0, 2 * InformeCierre::BORDE);
$poco = InformeCierre::calcular(array_values(array_filter($fx['registros'], static function ($r) use ($casos6) {
    return in_array($r['case_id'], $casos6, true);
})), $fx['cuadros'], array_map('strval', $fx['nombres']));
t_eq([$poco['n_pacientes'], $poco['evolucion']['mov'], $poco['con_tendencia']], [6, null, 0], 'Informe: con 6 pacientes no se mide evolución ni tendencia');
t_eq([$inf['examenes']['impedanciometria'], $inf['examenes']['otoscopia'], $inf['examenes']['acumetria'], $inf['examenes']['entrevista']],
    [91, 90, 89, 65], 'Informe: los exámenes fuera del audiómetro');
t_eq($inf['evolucion']['desde_otoscopia'], '2026-11-13', 'Informe: otoscopía desde el 13 nov');

$p = $inf['pacientes'];
t_eq(array_column($p, 'pac'), ['Julia Valdez', 'Rosa Moreno', 'Sara Vargas', 'Eva Gómez', 'Raquel Arias', 'Patricia Rivas',
    'Samuel Arias', 'Víctor Cruz', 'Héctor Riquelme', 'Jorge Pizarro', 'Samuel Guzmán'], 'Informe: pacientes en el orden en que se atendieron');
t_eq($p[8]['nuevo'], ['Otoscopía', 'Diapasones', 'tinnitumetría'], 'Informe: lo que se pidió por primera vez');
t_eq($p[0]['nuevo'], [], 'Informe: el primer paciente no tiene "primera vez"');
t_eq($p[8]['exige'], ['vía ósea', 'enmascarar', 'tinnitumetría'], 'Informe: lo que exigía la audiometría');
t_eq(InformeCierre::cuadroTexto($p[10]['cuadro']), 'OD mixta 58 dB · OI mixta 75 dB', 'Informe: cuadro mixto');
t_eq($p[10]['rasgos'], ['pérdida severa (OI 75 dB)', 'mixta'], 'Informe: rasgos del cuadro');
t_eq($p[9]['rasgos'], ['pérdida solo en agudos'], 'Informe: pérdida solo en agudos');
t_eq([$p[0]['n'], $p[0]['pasos'], $p[0]['pct'], $p[0]['mismos'], $p[0]['ok5'], $p[0]['verif']], [14, 41, 69, 66, 97, 37],
    'Informe: anexo A, primer paciente');
t_eq($p[0]['dur'], null, 'Informe: sin duración del tono antes del 9 oct');

$e = $inf['estudiantes'];
t_eq(array_column($e, 'codigo'), array_map(static function ($i) { return sprintf('E%02d', $i); }, range(1, 14)), 'Informe: códigos E01-E14');
t_eq(array_column($e, 'nombre')[0], 'Abarca P., Estudiante', 'Informe: códigos por orden alfabético del nombre');
t_eq([$e[0]['n'], $e[0]['tec'], $e[0]['tec_f'], $e[0]['au'], $e[0]['au_f'], $e[0]['verif'], $e[0]['oseos']],
    [10, 74, 8, 64, 12, 70, [6, 10]], 'Informe: anexo B, E01');
t_eq(array_sum(array_map(static function ($f) { return $f['oseos'][1]; }, $e)), 142, 'Informe: la vía ósea por estudiante suma la del curso');

$pasos = $inf['pasos'];
t_true(count($pasos) >= 16, 'Informe: anexo C con 16 pasos o más');
$oseo = array_values(array_filter($pasos, static function ($x) { return strpos($x['texto'], 'Se toman los umbrales óseos') !== false; }));
t_true(!$oseo || [$oseo[0]['fallas'], $oseo[0]['n']] === [49, 142], 'Informe: la vía ósea se cuenta sobre las atenciones que la pedían');
t_eq([$pasos[8]['fallas'], $pasos[8]['n'], $pasos[8]['peso']], [142, 142, 3], 'Informe: confirmar el umbral aéreo, ×3, falló en 142 de 142');

$titulos = array_column($inf['recomendaciones'], 'titulo');
t_eq($titulos, ['Verificar el umbral con 2 de 3', 'Tomar los umbrales óseos', 'Enmascarar donde el tono cruza',
    'Buscar adaptación en la sensorioneural asimétrica', 'Sostener el estímulo 1 a 2 segundos', 'Orden de las pruebas', 'Tinnitumetría'],
    'Informe: las recomendaciones que piden los datos, sin "seguimiento individual"');
t_true(strpos($inf['recomendaciones'][1]['evidencia'], '49 de las 142') !== false, 'Informe: la recomendación trae su cifra');

// A quién mirar: el promedio es el de las atenciones (52 %), no el de los alumnos (53 %).
$motivos = implode(' ', array_merge([], ...array_column($inf['mirar'], 'motivos')));
t_true(strpos($motivos, 'contra 52 %') !== false, 'Informe: a quién mirar con la media de las atenciones');
t_true(strpos($motivos, 'la atención completa viene bajando') !== false, 'Informe: a quién mirar suma la atención completa');

// registro(): los pasos en todos los oídos y el logro medio.
$tec = [
    'puntaje' => ['pct' => 50, 'total' => 3],
    'examenes' => ['entrevista' => ['pct' => 50]],
    'entrevista' => ['reglas' => [['texto' => 'Pregunta A', 'cumple' => true, 'peso' => 1], ['texto' => 'No aplica', 'cumple' => null]],
        'oidos' => ['OD' => [['texto' => 'Por oído', 'cumple' => true, 'logro' => 1.0, 'peso' => 2]],
            'OI' => [['texto' => 'Por oído', 'cumple' => false, 'logro' => 0.5, 'peso' => 2]]]],
    'audiometria' => null,
];
$reg = InformeCierre::registro($tec, ['appt' => 1, 'uid' => 2, 'case_id' => 'X', 'paciente' => 'Ana Pérez', 'fecha' => '2026-09-01']);
t_eq($reg['reglas'], ['entrevista|Pregunta A' => [true, 1.0, 1], 'entrevista|Por oído' => [false, 0.75, 2]],
    'Informe: registro junta los oídos (cumple en todos, logro medio) y omite lo que no aplica');
t_eq([$reg['audio'], $reg['examenes']], [null, ['entrevista' => 50]], 'Informe: registro sin audiometría');

t_eq(InformeCierre::nombreInterno('JUAN ANDRÉS PÉREZ SOTO'), 'Pérez S., Juan', 'Informe: nombre interno');
t_eq(InformeCierre::pacienteCorto('Julia Rosa Valdez Reyes'), 'Julia Valdez', 'Informe: paciente corto');
t_eq(InformeCierre::fechaTxt('2026-09-04'), '4 sep', 'Informe: fecha corta');
t_eq(InformeCierre::calcular([], [], []), ['n' => 0], 'Informe: sin atenciones');

require_once __DIR__ . '/../src/InformeCierreDatos.php';
t_eq(InformeCierreDatos::fecha('25-09-16', '2026-09-25 12:00:00'), '2026-09-25', 'Informe: la cita con año 16 toma el año del cierre');
t_eq(InformeCierreDatos::fecha('30-12-26', '2027-01-02 15:00:00'), '2026-12-30', 'Informe: cerrada al año siguiente conserva su fecha');
t_eq(InformeCierreDatos::fecha('sin fecha', '2026-10-02 02:00:00'), '2026-10-01', 'Informe: sin fecha legible, el día del cierre en hora de Chile');

// Texto fijo: cada frase sale de una cifra.
require_once __DIR__ . '/../src/InformeCierreTexto.php';
$tx = InformeCierreTexto::fijo($inf, 'Audiología aplicada');
t_true(strpos($tx['resumen'], 'Durante el segundo semestre de 2026, 14 estudiantes de Audiología aplicada atendieron 11 pacientes') === 0, 'Texto: resumen con las cifras del curso');
t_true(strpos($tx['resumen'], 'de 39 pasos evaluados por atención en los primeros pacientes a 61') !== false, 'Texto: la dificultad que sube');
t_eq(array_column($tx['hallazgos'], 'titulo'), [
    'El resultado final se ve bien; lo que falla está en el procedimiento.',
    'Hay exámenes que se hacen bien y otros que cuestan.',
    '¿Mejoraron? En los pasos comunes, no lo suficiente como para notarse.',
    'Cada estudiante mantuvo su lugar.',
], 'Texto: los cuatro hallazgos de ETMP176');
t_true(strpos($tx['hallazgos'][0]['texto'], 'El 89 % de los umbrales quedó a ±5 dB del real, pero solo el 32 %') === 0, 'Texto: hallazgo del procedimiento');
t_true(strpos($tx['hallazgos'][2]['texto'], 'bajó (67 % en los tres primeros, 61 % en los tres últimos)') !== false, 'Texto: ¿mejoraron?');
t_eq(InformeCierreTexto::titulo($inf), 'Cierre del segundo semestre 2026', 'Texto: título');
t_eq(InformeCierreTexto::desdeCuando($inf), ['la otoscopía' => '2026-11-13', 'los diapasones' => '2026-11-13', 'la tinnitumetría' => '2026-11-13',
    'la duración de cada tono' => '2026-10-09'], 'Texto: desde cuándo se midió cada cosa, sacado de los datos');
$conVieja = $inf;
$conVieja['pacientes'][0]['examenes'][] = 'otoscopia';
t_eq(array_slice(InformeCierreTexto::desdeCuando($conVieja), 0, 2), ['los diapasones' => '2026-11-13',
    'la tinnitumetría' => '2026-11-13'], 'Texto: con otoscopías del módulo anterior, la otoscopía no "empieza" a mitad del periodo');
t_eq(InformeCierreTexto::desdeCuando($conVieja)['la técnica del otoscopio (antes se evalúa por el informe)'] ?? null, EquiposTecnica::OTOSCOPIO_DESDE,
    'Texto: se avisa desde cuándo se evalúa la técnica del otoscopio');
// Si los estudiantes confirman el umbral, el hallazgo cambia.
$otro = $inf;
$otro['kpis']['verificacion'] = 85;
t_eq(InformeCierreTexto::fijo($otro, 'X')['hallazgos'][0]['titulo'], 'Umbrales y procedimiento van de la mano.', 'Texto: el hallazgo depende de la cifra');
t_eq(InformeCierreTexto::fijo(['n' => 0], 'X')['hallazgos'], [], 'Texto: sin atenciones, sin hallazgos');
t_true(strpos(implode(' ', array_merge([], ...array_column($inf['mirar'], 'motivos'))), 'en la audiometría, viene bajando') !== false,
    'Informe: a quién mirar dice cuál baja, la audiometría o la atención completa');

// ---- Redacción con IA (InformeRedactor) ----------------------------------
require_once __DIR__ . '/../src/InformeRedactor.php';
$hechos = InformeRedactor::hechos($inf, 'Audiología aplicada');
$json = json_encode($hechos, JSON_UNESCAPED_UNICODE);
foreach ($fx['nombres'] as $nom) {
    t_true(strpos($json, (string) $nom) === false && strpos($json, InformeCierre::nombreInterno((string) $nom)) === false,
        "IA: los hechos no traen el nombre de un estudiante ({$nom})");
}
t_true(strpos($json, 'E01') === false && strpos($json, '"uid"') === false, 'IA: ni códigos ni ids de estudiantes');
t_eq(InformeRedactor::cifrasAjenas($tx, $hechos), [], 'IA: el texto fijo pasa el control de cifras');

$bueno = ['resumen' => 'En 143 atenciones, el 89 % de los umbrales quedó a ±5 dB; los casos subieron de 3,0 a 4,7 exámenes.',
    'hallazgos' => [['titulo' => 'Confirman poco.', 'texto' => 'Solo el 32 % se confirmó con 2 de 3, con tonos de 0,43 s el 27 nov.']]];
t_eq(InformeRedactor::cifrasAjenas($bueno, $hechos), [], 'IA: cifras de los hechos, con sus decimales y fechas, pasan');
$malo = $bueno;
$malo['hallazgos'][0]['texto'] = 'La confirmación bajó 8 puntos y mejoró un 13,5 %.';
t_eq(InformeRedactor::cifrasAjenas($malo, $hechos), ['8', '13,5'], 'IA: una cifra inventada (una resta, un porcentaje) se detecta');

$fake = static function (array $t): callable {
    return static function () use ($t) { return '```json' . "\n" . json_encode($t, JSON_UNESCAPED_UNICODE) . "\n```"; };
};
t_eq(InformeRedactor::redactar($hechos, $tx, 1, 1, $fake($bueno)), $bueno, 'IA: un texto con cifras de los hechos se acepta');
$err = null;
try {
    InformeRedactor::redactar($hechos, $tx, 1, 1, $fake($malo));
} catch (RuntimeException $e) {
    $err = $e->getMessage();
}
t_true($err !== null && strpos($err, '8, 13,5') !== false, 'IA: un texto con una cifra inventada se rechaza');
t_eq(InformeRedactor::parse('no es json'), null, 'IA: respuesta sin JSON');
t_eq(InformeRedactor::parse('{"resumen": "x", "hallazgos": []}'), null, 'IA: sin hallazgos no sirve');

// Qué texto va (resolver): guardado, docente, IA o fijo.
$ia = static function () use ($bueno) { return $bueno; };
$sinKey = static function () { throw new RuntimeException('Falta configurar el api_key del LLM en Admin -> IA Paciente.'); };
$sinRed = static function () { throw new RuntimeException('No se pudo conectar con el LLM: timeout'); };
$r = InformeRedactor::resolver(null, 'h1', false, $tx, $sinKey);
t_eq([$r['texto'], $r['origen'], $r['guardar']], [$tx, 'fijo', false], 'IA: sin api_key sale el texto fijo y no se guarda');
$r = InformeRedactor::resolver(null, 'h1', false, $tx, $sinRed);
t_eq([$r['origen'], $r['guardar']], ['fijo', true], 'IA: sin red sale el texto fijo y se guarda con su nota');
$r = InformeRedactor::resolver(null, 'h1', false, $tx, $ia);
t_eq([$r['texto'], $r['origen'], $r['guardar']], [$bueno, 'ia', true], 'IA: sin nada guardado, redacta');
$g = ['hash' => 'h1', 'texto' => $bueno, 'origen' => 'ia', 'nota' => null];
$r = InformeRedactor::resolver($g, 'h1', false, $tx, $sinRed);
t_eq([$r['origen'], $r['guardar']], ['ia', false], 'IA: con los mismos hechos usa lo guardado');
$r = InformeRedactor::resolver($g, 'h2', false, $tx, $ia);
t_eq([$r['origen'], $r['guardar']], ['ia', true], 'IA: si cambian los datos, vuelve a redactar sola');
$doc = ['hash' => 'h1', 'texto' => $malo, 'origen' => 'docente', 'nota' => null];
$r = InformeRedactor::resolver($doc, 'h2', false, $tx, $ia);
t_eq([$r['texto'], $r['origen'], $r['guardar']], [$malo, 'docente', false], 'IA: lo editado por el docente se respeta aunque cambien los datos');
t_true(strpos((string) $r['aviso'], 'Los datos cambiaron') === 0, 'IA: y se le avisa que revise las cifras');
$r = InformeRedactor::resolver($doc, 'h1', true, $tx, $sinRed);
t_eq([$r['texto'], $r['origen'], $r['guardar']], [$malo, 'docente', false], 'IA: si "volver a redactar" falla, el texto del docente no se pierde');
$r = InformeRedactor::resolver($doc, 'h1', true, $tx, $ia);
t_eq([$r['origen'], $r['guardar']], ['ia', true], 'IA: volver a redactar reemplaza lo editado');
