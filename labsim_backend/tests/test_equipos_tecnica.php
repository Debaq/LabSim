<?php

declare(strict_types=1);

/**
 * Técnica de otoscopía, diapasones e impedanciometría (EquiposTecnica):
 * cada equipo se evalúa solo si se usó, cada prueba de la Z solo si se hizo
 * en algún oído, y las reglas siguen los capítulos H1, H2 y H7 del libro.
 */

require_once dirname(__DIR__) . '/src/EquiposTecnica.php';

/** Registro de una atención: [segundo, acción, payload]. */
function eq_logs(array $filas, string $dia = '2026-11-20'): array
{
    $out = [];
    foreach ($filas as [$s, $accion, $p]) {
        $out[] = ['client_ts' => $dia . ' 10:' . sprintf('%02d:%02d', intdiv($s, 60), $s % 60) . '.000', 'action' => $accion,
            'payload' => $p + ['appointment_id' => 5, 'case_id' => 1, 'con_paciente' => true]];
    }
    return $out;
}

function eq_reglas(?array $sec): array
{
    $out = [];
    foreach ($sec['reglas'] ?? [] as $r) {
        $out[$r['texto']] = $r['cumple'];
    }
    foreach ($sec['oidos'] ?? [] as $o => $rr) {
        foreach ($rr as $r) {
            $out[$o . ' · ' . $r['texto']] = $r['cumple'];
        }
    }
    return $out;
}

function eq_busca(array $reglas, string $frag)
{
    foreach ($reglas as $t => $c) {
        if (strpos($t, $frag) !== false) {
            return $c;
        }
    }
    return 'no está';
}

/** Caso adulto: oídos sanos, reflejos a 85 dB, Rinne positivo, Weber centrado. */
function eq_caso(array $extra = []): array
{
    $fila = array_fill(0, 15, [10, 10]);
    return $extra + [
        'edad' => 40, 'Aerea_mkg' => $fila, 'Osea_mkg' => $fila, 'Aerea' => $fila, 'Osea' => $fila,
        'Z_OD' => 'A', 'Z_OI' => 'A', 'ETF' => ['Normal', 'Normal'],
        'Reflex' => ['ipsi' => array_fill(0, 4, [85, 85]), 'contra' => array_fill(0, 5, [90, 90])],
        'Rinne' => ['500' => ['od' => 'positivo', 'oi' => 'positivo']], 'Weber' => ['500' => 'centrado'],
    ];
}

// ---- sin usar ningún equipo: nada ------------------------------------------------
$r = EquiposTecnica::evaluar([], eq_caso());
t_eq([$r['otoscopia'], $r['acumetria'], $r['impedanciometria']], [null, null, null], 'Equipos: sin usarlos no se evalúan (no descuenta no hacerlos)');

// ---- otoscopía -------------------------------------------------------------------------
$vista = static function (string $oido, bool $correcta, string $especulo = 'adulto', int $edad = 40): array {
    return ['oido' => $oido, 'especulo' => $especulo, 'traccion' => true, 'traccion_correcta' => $correcta,
        'traccion_calidad' => $correcta ? 'buena' : 'mala', 'edad' => $edad, 'hay_foto' => true];
};
$bien = eq_logs([
    [0, 'ot_instruccion', ['clave' => 'explicar_otoscopia']],
    [5, 'ot_otoscopio', $vista('od', true)],
    [20, 'ot_otoscopio', $vista('oi', true)],
]);
$r = EquiposTecnica::evaluar($bien, eq_caso(), ['informe_otoscopia' => ['od' => ['cae' => ['cae_normal']], 'oi' => []]]);
t_eq($r['otoscopia']['puntaje']['pct'], 100, 'Otoscopía: explicar, traccionar bien, espéculo de adulto, los dos oídos');
t_eq($r['acumetria'], null, 'Otoscopía sola: los diapasones no se evalúan');
$mal = eq_logs([
    [5, 'ot_otoscopio', $vista('oi', false, 'adulto', 4)],
    [6, 'ot_especulo_grande', ['oido' => 'oi', 'edad' => 4]],
]);
$rr = eq_reglas(EquiposTecnica::evaluar($mal, eq_caso(['edad' => 4]))['otoscopia']);
t_eq(eq_busca($rr, 'explica'), false, 'Otoscopía: sin explicar');
t_eq(eq_busca($rr, 'dos oídos'), false, 'Otoscopía: un solo oído');
t_eq(eq_busca($rr, 'OI · Se tracciona'), false, 'Otoscopía: sin tracción correcta');
t_eq(eq_busca($rr, 'OI · Se usa el espéculo'), false, 'Otoscopía: espéculo de adulto en un niño de 4 años');
// Empezar por el oído sano cuando se sabe cuál está alterado
$rr = eq_reglas(EquiposTecnica::evaluar($bien, eq_caso(['Z_OD' => 'NR']))['otoscopia']);
t_eq(eq_busca($rr, 'menos probablemente'), false, 'Otoscopía: empezó por el oído alterado (OD no realizable)');
$rr = eq_reglas(EquiposTecnica::evaluar($bien, eq_caso(['Z_OI' => 'NR']))['otoscopia']);
t_eq(eq_busca($rr, 'menos probablemente'), true, 'Otoscopía: empezó por el oído sano');
// Lo informado contra la imagen de la biblioteca
$rr = eq_reglas(EquiposTecnica::evaluar($bien, eq_caso(), [
    'informe_otoscopia' => ['od' => ['cuadrantes' => ['posterior_inferior' => ['perforation']]], 'oi' => ['cae' => ['cae_normal']]],
    'tipos_otoscopia' => ['od' => 'perforacion', 'oi' => 'cerumen']])['otoscopia']);
t_eq(eq_busca($rr, 'OD · El informe dice'), true, 'Otoscopía: informó la perforación de la imagen');
t_eq(eq_busca($rr, 'OI · El informe dice'), false, 'Otoscopía: no informó el cerumen de la imagen');

// ---- diapasones ----------------------------------------------------------------------
$apoyo = static function (string $zona, ?string $oido, string $hz = '500'): array {
    return ['hz' => $hz, 'zona' => $zona, 'oido' => $oido, 'vibrando' => true, 'oye' => true];
};
$preg = static function (string $clave, string $zona, ?string $oido): array {
    return ['clave' => $clave, 'zona' => $zona, 'oido' => $oido, 'retirado' => false];
};
// Rinne primero y después el Weber, como lo enseña la autora del capítulo.
$acu = eq_logs([
    [0, 'ot_otoscopio', $vista('od', true)],
    [10, 'ac_instruccion', ['clave' => 'explicar_diapasones', 'zona' => null]],
    [20, 'ac_golpe', ['hz' => '500']],
    [21, 'ac_apoyo', $apoyo('pabellon', 'od')],
    [24, 'ac_apoyo', $apoyo('mastoides', 'od')],
    [26, 'ac_pregunta', $preg('donde_mas_fuerte', 'mastoides', 'od')],
    [30, 'ac_golpe', ['hz' => '500']],
    [31, 'ac_apoyo', $apoyo('pabellon', 'oi')],
    [34, 'ac_apoyo', $apoyo('mastoides', 'oi')],
    [36, 'ac_pregunta', $preg('donde_mas_fuerte', 'mastoides', 'oi')],
    [40, 'ac_golpe', ['hz' => '500']],
    [41, 'ac_apoyo', $apoyo('linea_media', 'frente')],
    [43, 'ac_pregunta', $preg('donde_mas_fuerte', 'linea_media', 'frente')],
]);
// El mismo examen con el Weber primero (orden de la BSA 2022).
$acuWeber = eq_logs([
    [0, 'ot_otoscopio', $vista('od', true)],
    [10, 'ac_instruccion', ['clave' => 'explicar_diapasones', 'zona' => null]],
    [12, 'ac_golpe', ['hz' => '500']],
    [13, 'ac_apoyo', $apoyo('linea_media', 'frente')],
    [15, 'ac_pregunta', $preg('donde_mas_fuerte', 'linea_media', 'frente')],
    [20, 'ac_golpe', ['hz' => '500']],
    [21, 'ac_apoyo', $apoyo('pabellon', 'od')],
    [24, 'ac_apoyo', $apoyo('mastoides', 'od')],
    [26, 'ac_pregunta', $preg('donde_mas_fuerte', 'mastoides', 'od')],
]);
$r = EquiposTecnica::evaluar($acu, eq_caso(), ['informe_otoscopia' => ['acumetria' => ['rinne' => ['500' => ['od' => 'positivo', 'oi' => 'positivo']], 'weber' => ['500' => 'centrado']]]]);
t_eq($r['acumetria']['puntaje']['pct'], 100, 'Diapasones: técnica del libro completa y lo anotado calza');
$rr = eq_reglas(EquiposTecnica::evaluar($acu, eq_caso(), ['informe_otoscopia' => ['acumetria' => ['weber' => ['500' => 'od']]]])['acumetria']);
t_eq(eq_busca($rr, 'Lo anotado'), false, 'Diapasones: anotó un Weber que el paciente no dijo');
// Rinne antes que Weber, un solo oído, golpes distintos para aire y hueso
$malAcu = eq_logs([
    [12, 'ac_golpe', ['hz' => '500']],
    [13, 'ac_apoyo', $apoyo('pabellon', 'od')],
    [20, 'ac_golpe', ['hz' => '500']],
    [21, 'ac_apoyo', $apoyo('mastoides', 'od')],
    [30, 'ac_golpe', ['hz' => '500']],
    [31, 'ac_apoyo', $apoyo('fuera_de_linea', 'od')],
]);
$sec = EquiposTecnica::evaluar($malAcu, eq_caso())['acumetria'];
$rr = eq_reglas($sec);
t_eq(eq_busca($rr, 'El Rinne va primero'), true, 'Diapasones: partió por el Rinne, como se enseña');
t_eq(eq_busca($rr, 'línea media (frente'), false, 'Diapasones: Weber a un lado de la línea media');
t_eq(eq_busca($rr, 'Rinne en los dos oídos'), false, 'Diapasones: aire y hueso con golpes distintos no es un Rinne');
t_true(in_array('Usó los diapasones sin otoscopía en esta atención: un tapón o una efusión cambian el resultado.', $sec['observaciones'], true), 'Diapasones: sin otoscopía es advertencia');
// Rinne por el oído al que fue el Weber
$lat = eq_caso(['Weber' => ['500' => 'oi']]);
$rr = eq_reglas(EquiposTecnica::evaluar($acuWeber, $lat)['acumetria']);
t_eq(eq_busca($rr, 'El Rinne va primero'), false, 'Diapasones: partió por el Weber');
t_eq(eq_busca($rr, 'oído al que fue el Weber'), 'no está', 'Diapasones: no se exige partir el Rinne por el oído del Weber');

// ---- impedanciometría ------------------------------------------------------------------
$click = static function (string $screen, string $side, array $extra = []): array {
    return ['screen' => $screen, 'side' => $side] + $extra;
};
$refl = static function (string $side, string $mode, string $freq, int $db): array {
    return ['screen' => 'reflex', 'side' => $side, 'mode' => $mode, 'freq' => $freq, 'dB' => $db];
};
$z = [
    [0, 'ot_otoscopio', $vista('od', true)],
    [10, 'z_instruccion', ['clave' => 'explicar_examen']],
    [11, 'z_instruccion', ['clave' => 'sonidos_fuertes']],
];
$s = 20;
foreach (['OD', 'OI'] as $side) {
    $z[] = [$s++, 'z_stimulus_click', $click('tymp', $side)];
    foreach (['IPSI' => 85, 'CONTRA' => 90] as $mode => $umbral) {
        foreach (ImpedanciometriaTecnica::FRECUENCIAS as $f) {
            foreach ([80, 85, 90] as $db) {
                if ($db - 5 >= $umbral) {
                    break;
                }
                $z[] = [$s++, 'z_stimulus_click', $refl($side, $mode, $f, $db)];
            }
        }
    }
}
$r = EquiposTecnica::evaluar(eq_logs($z), eq_caso());
t_eq($r['impedanciometria']['puntaje']['pct'], 100, 'Z: timpanograma y reflejos completos, de 5 en 5 hasta el umbral');
t_true(in_array('No hizo reflejos estapediales.', $r['impedanciometria']['observaciones'], true) === false, 'Z: con reflejos no se advierte que faltan');
// Solo timpanometría: los reflejos no descuentan, se advierten
$soloT = eq_logs([[0, 'ot_otoscopio', $vista('od', true)], [10, 'z_instruccion', ['clave' => 'explicar_examen']],
    [20, 'z_stimulus_click', $click('tymp', 'OD')], [30, 'z_stimulus_click', $click('tymp', 'OI')]]);
$sec = EquiposTecnica::evaluar($soloT, eq_caso())['impedanciometria'];
t_eq($sec['puntaje']['pct'], 100, 'Z: solo timpanometría en los dos oídos cumple lo que se hizo');
t_true(in_array('No hizo reflejos estapediales.', $sec['observaciones'], true), 'Z: sin reflejos es advertencia');
// Timpanograma en un solo oído realizable
$uno = eq_logs([[20, 'z_stimulus_click', $click('tymp', 'OD')]]);
$rr = eq_reglas(EquiposTecnica::evaluar($uno, eq_caso())['impedanciometria']);
t_eq(eq_busca($rr, 'OI · Timpanograma'), false, 'Z: falta el timpanograma de OI');
$rr = eq_reglas(EquiposTecnica::evaluar($uno, eq_caso(['Z_OI' => 'NR']))['impedanciometria']);
t_eq(eq_busca($rr, 'OI · Timpanograma'), 'no está', 'Z: en el oído NR no se pide nada');
// Medición bloqueada por falta de sello no cuenta como timpanograma
$sinSello = eq_logs([[20, 'z_stimulus_click', $click('tymp', 'OD')], [20, 'z_sin_sello', ['screen' => 'tymp', 'side' => 'OD', 'que' => 'sin_sonda']],
    [30, 'z_stimulus_click', $click('tymp', 'OI')]]);
$rr = eq_reglas(EquiposTecnica::evaluar($sinSello, eq_caso())['impedanciometria']);
t_eq(eq_busca($rr, 'OD · Timpanograma'), false, 'Z: sin sello no hay timpanograma');
// Saltos de 10 dB y umbral no encontrado: dos errores distintos
$saltos = eq_logs([[20, 'z_stimulus_click', $click('tymp', 'OD')], [30, 'z_stimulus_click', $refl('OD', 'IPSI', '1000', 70)],
    [31, 'z_stimulus_click', $refl('OD', 'IPSI', '1000', 80)], [32, 'z_stimulus_click', $refl('OD', 'IPSI', '1000', 100)]]);
$b = ImpedanciometriaTecnica::busqueda(array_column(array_map(static function ($x) { return ['dB' => $x]; }, [70, 80, 100]), null), 85);
t_eq([$b['pasos'], $b['llego']], [false, false], 'Z: subir de 10 en 10 y pasar 15 dB sobre el umbral');
$b = ImpedanciometriaTecnica::busqueda([['dB' => 80], ['dB' => 85]], 85);
t_eq([$b['pasos'], $b['llego']], [true, true], 'Z: 80 → 85 con umbral 85');
$b = ImpedanciometriaTecnica::busqueda([['dB' => 80], ['dB' => 90], ['dB' => 95], ['dB' => 100]], null);
t_eq([$b['pasos'], $b['llego']], [false, true], 'Z: sin reflejo, llegó a 100 pero con un salto de 10');
$b = ImpedanciometriaTecnica::busqueda([['dB' => 70], ['dB' => 80], ['dB' => 85]], 85);
t_eq($b['pasos'], true, 'Z: subir de 70 a 80 es llegar a la partida, no un salto');
$b = ImpedanciometriaTecnica::busqueda([['dB' => 80], ['dB' => 85], ['dB' => 90], ['dB' => 95], ['dB' => 100], ['dB' => 105]], 110);
t_eq($b['llego'], true, 'Z: reflejo a 110 y paró en el tope sin respuesta: buscado');
$b = ImpedanciometriaTecnica::busqueda([['dB' => 80], ['dB' => 85], ['dB' => 90]], 110);
t_eq($b['llego'], false, 'Z: reflejo a 110 y paró en 90: no lo buscó');
// Instrucciones: antes del 31-10 la app no las tenía
$viejo = EquiposTecnica::evaluar(eq_logs([[20, 'z_stimulus_click', $click('tymp', 'OD')]], '2026-10-09'), eq_caso())['impedanciometria'];
t_eq(eq_busca(eq_reglas($viejo), 'explica el examen'), 'no está', 'Z: antes del 31-10 no se exigen las instrucciones');
t_eq($viejo['observaciones'] === [] || strpos(implode(' ', $viejo['observaciones']), 'otoscopía') === false, true, 'Z: antes del 06-11 no se pide otoscopía (no estaba en la app)');
// Función tubaria según la membrana
$etf = static function (string $prueba, string $side, array $extra = []): array {
    return ['prueba' => $prueba, 'side' => $side] + $extra;
};
$rr = eq_reglas(EquiposTecnica::evaluar(eq_logs([[20, 'z_etf_test', $etf('perforada', 'OD', ['pressure' => -200])]]),
    eq_caso(['ETF' => ['Permeable', 'Normal']]))['impedanciometria']);
t_eq(eq_busca($rr, 'trompa corresponde'), true, 'Z: membrana perforada, prueba de perforada');
$rr = eq_reglas(EquiposTecnica::evaluar(eq_logs([[20, 'z_etf_test', $etf('perforada', 'OD', ['pressure' => -200])]]), eq_caso())['impedanciometria']);
t_eq(eq_busca($rr, 'trompa corresponde'), false, 'Z: membrana íntegra, prueba de perforada');
$rr = eq_reglas(EquiposTecnica::evaluar(eq_logs([[20, 'z_etf_test', $etf('integra', 'OD', ['maniobra' => 'toynbee'])]]), eq_caso())['impedanciometria']);
t_eq(eq_busca($rr, 'basal'), false, 'Z: maniobra sin timpanograma basal');
// Deterioro donde no hay reflejo, a 2 kHz
$sinRefl = eq_caso(['Reflex' => ['ipsi' => array_fill(0, 4, [130, 130]), 'contra' => array_fill(0, 5, [130, 130])]]);
$rr = eq_reglas(EquiposTecnica::evaluar(eq_logs([[20, 'z_stimulus_click', ['screen' => 'decay', 'side' => 'OD', 'mode' => 'CONTRA', 'freq' => '2000', 'dB' => 100]]]), $sinRefl)['impedanciometria']);
t_eq(eq_busca($rr, 'donde hay reflejo'), false, 'Z: deterioro sin reflejo');
t_eq(eq_busca($rr, 'en 500 o 1000'), false, 'Z: deterioro en 2 kHz');

// ---- lo que muestra la foto (cargado por el docente en la ficha) --------------------
$h = CaseBuilder::otoscopiaHallazgos(['normal' => '1', 'cae' => ['cae_cerumen'], 'cuadrantes' => ['posterior_inferior' => ['perforation']]]);
t_eq([$h['cae'], $h['cuadrantes'], $h['definida']], [['cae_normal'], [], true], 'Ficha otoscopía: "Normal" deja conducto normal y sin hallazgos');
$h = CaseBuilder::otoscopiaHallazgos(['cuadrantes' => ['posterior_inferior' => ['perforation', 'inventado'], 'otro' => ['tube']], 'cae' => ['cae_otorrhea', 'x']]);
t_eq([$h['cuadrantes'], $h['cae']], [['posterior_inferior' => ['perforation']], ['cae_otorrhea']], 'Ficha otoscopía: solo claves conocidas');
t_eq(CaseBuilder::otoscopiaHallazgos(null)['definida'], false, 'Ficha otoscopía: vacío = sin describir');
$verdadCaso = eq_caso(['Otoscopia' => ['fases' => [['texto' => '']], 'hallazgos' => [
    'od' => ['cuadrantes' => ['posterior_inferior' => ['perforation']], 'cae' => ['cae_otorrhea'], 'texto' => 'Perforación posteroinferior con otorrea'],
    'oi' => ['normal' => true],
]]]);
$inf = ['od' => ['cuadrantes' => ['anterior_inferior' => ['perforation']], 'cae' => ['cae_normal'], 'observaciones' => 'perforación'],
    'oi' => ['cae' => ['cae_normal']]];
$sec = EquiposTecnica::evaluar($bien, $verdadCaso, ['informe_otoscopia' => $inf])['otoscopia'];
$od = array_values(array_filter($sec['oidos']['OD'], static function ($r) { return strpos($r['texto'], 'El informe dice') === 0; }))[0];
t_eq(round($od['logro'], 2), 0.5, 'Otoscopía: encontró la perforación y no la otorrea (1 de 2)');
t_true(strpos($od['detalle'], 'Encontró 1 de 2') === 0, 'Otoscopía: el alumno ve cuántos encontró, no cuáles');
t_true(strpos($od['detalle_docente'], 'Perforación (PI)') !== false && strpos($od['detalle_docente'], 'Docente: "Perforación') !== false, 'Otoscopía: el docente ve cuadrantes y textos');
$oi = array_values(array_filter($sec['oidos']['OI'], static function ($r) { return strpos($r['texto'], 'El informe dice') === 0; }))[0];
t_eq($oi['cumple'], true, 'Otoscopía: oído normal informado sin hallazgos');
$inf['oi'] = ['cuadrantes' => ['toda' => ['retraction']]];
$sec = EquiposTecnica::evaluar($bien, $verdadCaso, ['informe_otoscopia' => $inf])['otoscopia'];
$oi = array_values(array_filter($sec['oidos']['OI'], static function ($r) { return strpos($r['texto'], 'El informe dice') === 0; }))[0];
t_eq($oi['cumple'], false, 'Otoscopía: marcó un hallazgo en un oído normal');
$rr = eq_reglas($sec);
t_eq(eq_busca($rr, 'menos probablemente'), false, 'Otoscopía: con la ficha cargada, OD es el alterado y empezó por OD');

// ---- otoscopía del módulo anterior (antes del otoscopio de la app): solo el informe ----------
$inf = ['od' => ['cuadrantes' => ['posterior_inferior' => ['perforation']], 'cae' => ['cae_otorrhea'], 'observaciones' => ''],
    'oi' => ['cuadrantes' => [], 'cae' => [], 'observaciones' => '']];
$sec = EquiposTecnica::evaluar([], $verdadCaso, ['informe_otoscopia' => $inf, 'fecha_otoscopia' => '2026-10-02'])['otoscopia'];
t_eq([$sec['hecha'], $sec['solo_informe'], array_keys($sec['oidos'])], [true, true, ['OD']], 'Otoscopía antigua: se evalúa con el informe, el oído que describe');
t_eq($sec['oidos']['OD'][0]['cumple'], true, 'Otoscopía antigua: lo informado contra la foto');
$rr = eq_reglas($sec);
t_eq([eq_busca($rr, 'dos oídos'), eq_busca($rr, 'Se deja el informe'), eq_busca($rr, 'Se le explica')], [false, true, 'no está'],
    'Otoscopía antigua: un solo oído descrito, informe dejado, sin reglas de técnica');
t_eq(EquiposTecnica::evaluar([], $verdadCaso, ['informe_otoscopia' => $inf, 'fecha_otoscopia' => EquiposTecnica::OTOSCOPIO_DESDE])['otoscopia'], null,
    'Otoscopía: desde el otoscopio de la app, informe sin mirar no se evalúa como antigua');
t_eq(EquiposTecnica::evaluar([], $verdadCaso, ['informe_otoscopia' => ['od' => ['observaciones' => ' '], 'oi' => []], 'fecha_otoscopia' => '2026-10-02'])['otoscopia'], null,
    'Otoscopía antigua: informe vacío, nada que evaluar');

// ---- entrevista: ¿preguntó por el acúfeno? -----------------------------------------------
t_eq(EntrevistaTecnica::preguntaAcufeno('¿Ha sentido algún pitido o zumbido en los oídos?'), true, 'Entrevista: pregunta por pitido o zumbido');
t_eq(EntrevistaTecnica::preguntaAcufeno('ese silbido, es en ambos oidos?'), true, 'Entrevista: pregunta por el silbido que contó');
t_eq(EntrevistaTecnica::preguntaAcufeno('ahora van a sonar unos pitidos, usted no tiene que moverse'), false, 'Entrevista: la instrucción de la audiometría no es una pregunta');
t_eq(EntrevistaTecnica::preguntaAcufeno('le voy a colocar una gomita en el oido y va a escuchar pititos'), false, 'Entrevista: la instrucción de la Z tampoco');
t_eq(EntrevistaTecnica::preguntaAcufeno('¿Desde cuándo oye menos?'), false, 'Entrevista: otra pregunta no cuenta');
// Frases del chat real de ETMP176 que se escapaban (2026-11-27)
t_eq(EntrevistaTecnica::pregunta('lado', 'entiendo, del oido izquierdo escucha bien?'), true, 'Entrevista: preguntar por un oído en particular es preguntar el lado');
t_eq(EntrevistaTecnica::pregunta('lado', 'es solo en el oido drecho'), true, 'Entrevista: "solo en el oído" es el lado');
t_eq(EntrevistaTecnica::pregunta('lado', 'ahora le reviso el oido derecho.'), false, 'Entrevista: anunciar un oído no es preguntar el lado');
t_eq(EntrevistaTecnica::pregunta('ruido', 'se expone mucho a ruido normalmente?'), true, 'Entrevista: "se expone" a ruido');
t_eq(EntrevistaTecnica::pregunta('otologicos', 'usted alguna vez ha tenido alguna enfermedad auditiva antes?'), true, 'Entrevista: enfermedad auditiva previa');
t_eq(EntrevistaTecnica::pregunta('otologicos', 'a tenido golpes o cirujias en el oido?'), true, 'Entrevista: cirujía con j y golpe en el oído');
t_eq(EntrevistaTecnica::pregunta('otologicos', 'tiene antecedentes familiares de enfermedades auditivas?'), false, 'Entrevista: la enfermedad auditiva de la familia es del tema familia');
t_eq(EntrevistaTecnica::pregunta('motivo', 'buenas tardes mi nombre es javier oliva, cuenteme cual es su motivo de consulta?'), true, 'Entrevista: un alumno apellidado Oliva no da una instrucción de la Z');
t_eq(EntrevistaTecnica::pregunta('acufeno', 'ahora le colocare una oliva en su oido y escuchara unos pititos'), false, 'Entrevista: la oliva de la Z sí es instrucción');
t_eq(EntrevistaTecnica::pregunta('otologicos', 'Usó o usa audífonos?'), true, 'Entrevista: "¿usa audífonos?" es un antecedente, no la instrucción');
t_eq(EntrevistaTecnica::pregunta('ruido', 'Ha estado expuesto a sonidos fuertes?'), true, 'Entrevista: "sonidos fuertes" en una pregunta es ruido');
t_eq(EntrevistaTecnica::evaluar([['role' => 'user', 'content' => 'hola buenos dias'],
    ['role' => 'assistant', 'content' => 'Buenos días. Vengo porque me mandaron a hacerme un examen de oído.']], eq_caso())['temas']['motivo'], true,
    'Entrevista: el motivo que cuenta el paciente al llegar cuenta');
t_eq(EntrevistaTecnica::pregunta('otorrea', 'tiene sangrado o liqueido en los oidos?'), true, 'Entrevista: sangrado del oído y líquido mal escrito son secreción');
$chat = [['role' => 'user', 'content' => 'Buenos días, ¿qué lo trae?'], ['role' => 'assistant', 'content' => 'Oigo menos.'],
    ['role' => 'user', 'content' => '¿Tiene zumbidos?'], ['role' => 'assistant', 'content' => 'Sí, en el derecho.']];
$acuf = static function (?array $sec): ?array {
    foreach ($sec['reglas'] ?? [] as $r) {
        if (strpos($r['texto'], 'Acúfeno') === 0) {
            return $r;
        }
    }
    return null;
};
$sec = EquiposTecnica::evaluar([], eq_caso(['Tinnitus' => ['presente' => true]]), ['chat' => $chat])['entrevista'];
t_eq($acuf($sec)['cumple'], true, 'Entrevista: preguntó');
t_eq($acuf($sec)['peso'], 2, 'Entrevista: el acúfeno pesa el doble');
t_true(strpos($acuf($sec)['detalle_docente'], 'Respondió: "Sí, en el derecho."') !== false, 'Entrevista: el docente ve la respuesta');
$sec = EquiposTecnica::evaluar([], eq_caso(), ['chat' => array_slice($chat, 0, 2)])['entrevista'];
t_eq($acuf($sec)['cumple'], false, 'Entrevista: no preguntó');
t_eq(EquiposTecnica::evaluar([], eq_caso())['entrevista'], null, 'Entrevista: sin chat no se evalúa');

// ---- anamnesis completa ---------------------------------------------------------------
$ana = [
    ['role' => 'user', 'content' => 'Buenos días, ¿qué lo trae por aquí?'], ['role' => 'assistant', 'content' => 'Oigo menos del derecho y me duele un poco.'],
    ['role' => 'user', 'content' => '¿Desde cuándo?'], ['role' => 'assistant', 'content' => 'Hace un mes.'],
    ['role' => 'user', 'content' => '¿Tiene alguna enfermedad crónica como diabetes?'], ['role' => 'assistant', 'content' => 'No.'],
    ['role' => 'user', 'content' => 'ahora le voy a colocar los audífonos y va a escuchar pitidos'], ['role' => 'assistant', 'content' => 'Ya.'],
];
$sec = EquiposTecnica::evaluar([], eq_caso(), ['chat' => $ana])['entrevista'];
t_eq(count($sec['reglas']), count(EntrevistaTecnica::ADULTO), 'Anamnesis: la lista del adulto');
t_eq([$sec['temas']['motivo'], $sec['temas']['evolucion'], $sec['temas']['morbidos'], $sec['temas']['acufeno']], [true, true, true, false],
    'Anamnesis: motivo, evolución y mórbidos; la instrucción con pitidos no cuenta como pregunta por el acúfeno');
t_eq($sec['temas']['otalgia'], true, 'Anamnesis: el dolor lo contó el paciente');
$detOtalgia = array_values(array_filter($sec['reglas'], static function ($r) { return strpos($r['texto'], 'Dolor') === 0; }))[0]['detalle'];
t_eq($detOtalgia, 'Lo contó el paciente.', 'Anamnesis: dice que lo contó el paciente');
t_eq(EntrevistaTecnica::pregunta('otalgia', 'los electrodos no duelen, no se preocupe'), false, 'Anamnesis: "no duele" al explicar no es preguntar por dolor');
t_eq(EntrevistaTecnica::pregunta('familiares', '¿Usted es la mamá de Camila?'), false, 'Anamnesis: identificar a la mamá no es antecedente familiar');
t_eq(EntrevistaTecnica::pregunta('familiares', '¿En su familia hay alguien con problemas de audición?'), true, 'Anamnesis: antecedente familiar');
$sec = EquiposTecnica::evaluar([], eq_caso(['edad' => 1]), ['chat' => $ana])['entrevista'];
t_eq(array_keys($sec['temas']), EntrevistaTecnica::NINO, 'Anamnesis: en el niño, la lista del niño');
$sec = EquiposTecnica::evaluar([], eq_caso(), ['chat' => $ana, 'anamnesis_completa' => false])['entrevista'];
t_eq(array_keys($sec['temas']), ['acufeno'], 'Anamnesis: curso que no la evalúa completa, solo el acúfeno');

// ---- revisión de la ficha --------------------------------------------------------------
$inicio = ['appointment_id' => 5, 'case_id' => 1, 'trae' => ['Audiometría', 'Impedanciometría'], 'registra' => ['ficha'], 'ficha_abierta' => false];
$conFicha = eq_logs([
    [0, 'ficha_ver', ['abrir' => true]],
    [0, 'ficha_visible', ['visible' => true]],
    [40, 'ficha_previo', ['examen' => 'Audiometría', 'archivo' => 'x.pdf']],
    [90, 'ficha_visible', ['visible' => false]],
    [100, 'atencion_inicio', $inicio],
]);
$sec = EquiposTecnica::evaluar($conFicha, eq_caso())['ficha'];
$rr = eq_reglas($sec);
t_eq(eq_busca($rr, 'antes de empezar'), true, 'Ficha: la revisó antes de empezar');
t_eq(eq_busca($rr, 'exámenes que trae'), false, 'Ficha: abrió 1 de los 2 exámenes que trae');
t_true(strpos($sec['reglas'][0]['detalle_docente'], '1 min') !== false || strpos($sec['reglas'][0]['detalle_docente'], '90 s') !== false, 'Ficha: el docente ve cuánto rato estuvo a la vista');
$sinFicha = eq_logs([[100, 'atencion_inicio', $inicio], [500, 'ficha_ver', ['abrir' => true]]]);
t_eq(eq_busca(eq_reglas(EquiposTecnica::evaluar($sinFicha, eq_caso())['ficha']), 'antes de empezar'), false, 'Ficha: la abrió recién después de empezar');
t_eq(EquiposTecnica::evaluar(eq_logs([[20, 'z_stimulus_click', $click('tymp', 'OD')]]), eq_caso())['ficha'], null, 'Ficha: app anterior (sin atencion_inicio), no se evalúa');
// Lo que la ficha ya dice cuenta en la entrevista si se revisó
$lactante = eq_caso(['edad' => 0.5, 'nacimiento' => ['parto' => 'cesarea', 'semanas' => 38]]);
$chatMama = [['role' => 'user', 'content' => 'Hola, ¿qué la trae con su bebé?'], ['role' => 'assistant', 'content' => 'No pasó la prueba de audición.']];
$sec = EquiposTecnica::evaluar($conFicha, $lactante, ['chat' => $chatMama])['entrevista'];
$peri = array_values(array_filter($sec['reglas'], static function ($r) { return strpos($r['texto'], 'Embarazo') === 0; }))[0];
t_eq([$peri['cumple'], $peri['detalle']], [true, 'Lo leyó en la ficha.'], 'Entrevista: el parto está en la ficha y la revisó');
$sec = EquiposTecnica::evaluar($sinFicha, $lactante, ['chat' => $chatMama])['entrevista'];
$peri = array_values(array_filter($sec['reglas'], static function ($r) { return strpos($r['texto'], 'Embarazo') === 0; }))[0];
t_eq($peri['cumple'], true, 'Entrevista: la abrió después, pero la revisó: cuenta lo que dice');
$sec = EquiposTecnica::evaluar([], $lactante, ['chat' => $chatMama])['entrevista'];
$peri = array_values(array_filter($sec['reglas'], static function ($r) { return strpos($r['texto'], 'Embarazo') === 0; }))[0];
t_eq($peri['cumple'], false, 'Entrevista: sin revisar la ficha ni preguntar, no cuenta');
$hc = eq_caso(['historia_clinica' => 'Paciente con otitis a repetición en la infancia. Usa audífono desde 2020.']);
t_eq(EntrevistaTecnica::enFicha($hc, 'otologicos'), true, 'Ficha: la historia clínica trae antecedentes otológicos');
t_eq(EntrevistaTecnica::enFicha($hc, 'farmacos'), false, 'Ficha: no trae fármacos');

// ---- hallazgos escritos en el texto del informe (sin marcar el dibujo) ---------------
t_eq(OtoscopiaTecnica::hallazgosDelTexto('membrana timpanica perforado y CAE con liquido'), ['perforation', 'cae_otorrhea'], 'Otoscopía: perforación y otorrea escritas');
t_eq(OtoscopiaTecnica::hallazgosDelTexto('CAE despejado y MT indemne'), [], 'Otoscopía: indemne y despejado = sin hallazgos');
t_eq(OtoscopiaTecnica::hallazgosDelTexto('no se observa perforacion ni secrecion'), [], 'Otoscopía: lo negado no cuenta');
t_eq(OtoscopiaTecnica::hallazgosDelTexto('sin perforación, CAE con cerumen'), ['cae_cerumen'], 'Otoscopía: "sin" anula solo lo que sigue');
$infTexto = ['od' => ['cuadrantes' => [], 'cae' => [], 'observaciones' => 'membrana timpanica perforado y CAE con liquido'], 'oi' => []];
$r = OtoscopiaTecnica::compararHallazgos(CaseBuilder::otoscopiaHallazgos(['cuadrantes' => ['toda' => ['perforation']], 'cae' => ['cae_otorrhea']]), $infTexto, 'od');
t_eq($r['cumple'], true, 'Otoscopía: lo descrito en texto cuenta igual que lo marcado');

// ---- Explicar por el chat y preguntar con el diapasón retirado (2026-11-27) ----
$zonaAntes = date_default_timezone_get();
date_default_timezone_set('America/Santiago');   // la zona de la app (Clock::ZONA)
// 10:00:05 en Chile = 13:00:05 UTC (noviembre, UTC-3)
$otoChat = eq_logs([[5, 'ot_otoscopio', $vista('od', true)], [20, 'ot_otoscopio', $vista('oi', true)]]);
$chatAntes = [['role' => 'user', 'content' => 'ahora le voy a revisar los oidos', 'created_at' => '2026-11-20 13:00:01']];
$chatDespues = [['role' => 'user', 'content' => 'ahora le voy a revisar los oidos', 'created_at' => '2026-11-20 13:00:30']];
$chatNombre = [['role' => 'user', 'content' => 'hola, soy javier oliva, estudiante', 'created_at' => '2026-11-20 13:00:01']];
t_eq(eq_busca(eq_reglas(EquiposTecnica::evaluar($otoChat, eq_caso(), ['chat' => $chatAntes])['otoscopia']), 'Se le explica'), true,
    'Otoscopía: explicarlo en el chat antes de mirar cuenta');
t_eq(eq_busca(eq_reglas(EquiposTecnica::evaluar($otoChat, eq_caso(), ['chat' => $chatDespues])['otoscopia']), 'Se le explica'), false,
    'Otoscopía: explicarlo en el chat después de mirar no');
t_eq(EquiposTecnica::explicoEnChat($chatNombre, 'impedanciometria'), null, 'Z: el apellido Oliva no es explicar la oliva');
t_eq(EquiposTecnica::explicoEnChat([['role' => 'user', 'content' => '¿ha estado expuesto a ruidos fuertes?', 'created_at' => '2026-11-20 13:00:01']], 'sonidos_fuertes'),
    null, 'Z: preguntar por ruido no es avisar los sonidos fuertes');
date_default_timezone_set($zonaAntes);
// La pregunta con el diapasón recién retirado: la app contesta por lo que sintió.
$ret = static function (string $clave, string $zona, ?string $oido): array {
    return ['clave' => $clave, 'zona' => $zona, 'oido' => $oido, 'retirado' => true];
};
$acuRet = eq_logs([
    [10, 'ac_instruccion', ['clave' => 'explicar_diapasones', 'zona' => null]],
    [20, 'ac_golpe', ['hz' => '500']], [21, 'ac_apoyo', $apoyo('pabellon', 'od')], [24, 'ac_apoyo', $apoyo('mastoides', 'od')],
    [25, 'ac_retirar', ['hz' => '500', 'zona' => 'mastoides']], [26, 'ac_pregunta', $ret('donde_mas_fuerte', 'mastoides', 'od')],
    [30, 'ac_golpe', ['hz' => '500']], [31, 'ac_apoyo', $apoyo('pabellon', 'oi')], [34, 'ac_apoyo', $apoyo('mastoides', 'oi')],
    [35, 'ac_retirar', ['hz' => '500', 'zona' => 'mastoides']], [36, 'ac_pregunta', $ret('donde_mas_fuerte', 'mastoides', 'oi')],
]);
t_eq(eq_busca(eq_reglas(EquiposTecnica::evaluar($acuRet, eq_caso())['acumetria']), 'En el Rinne se pregunta'), true,
    'Diapasones: se pone, se saca y se pregunta (como en la consulta)');

// Ficha: con la app de antes solo llega ficha_ver y el "se cerró" (como en
// prod el 27-11): el tiempo a la vista se cuenta desde ficha_ver.
$fichaVieja = eq_logs([
    [0, 'ficha_ver', ['abrir' => true]],
    [43, 'ficha_visible', ['visible' => false]],
    [44, 'atencion_inicio', ['trae' => [], 'registra' => ['ficha'], 'ficha_abierta' => false]],
]);
$r = FichaTecnica::evaluar($fichaVieja, eq_caso());
t_eq([$r['reglas'][0]['cumple'], $r['reglas'][0]['detalle_docente']], [true, 'Ficha a la vista: 43 s.'], 'Ficha: el tiempo a la vista desde ficha_ver');
