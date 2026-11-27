<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/PotencialesTecnica.php';
require_once __DIR__ . '/../src/ReportVerdad.php';

/** Potenciales evocados desde el informe, con las reglas del OSCE (PotencialesTecnica). */

/** Informe con curvas [nombre, int, V marcada?, pol]; el lado sale del nombre (R = OD). */
function abr_informe(array $curvas, array $extra = []): array
{
    $out = [];
    foreach ($curvas as [$nombre, $int, $v, $pol]) {
        $out[$nombre] = $extra + ['test' => 'ABR', 'side' => $nombre[0] === 'R' ? 'OD' : 'OI', 'int' => $int, 'pol' => $pol,
            'rate' => '21.1', 'filter_passhigh' => '100', 'filter_down' => '3000', 'transducer' => 'insert_earphone',
            'LatAmp' => ['V' => [$v ? 5.6 : null, null]], 'tecnica' => ['impedancia_en_norma' => true, 'ventana_ms' => 10]];
    }
    return ['equipo' => ['gain' => 10000, 'window_ms' => 10], 'curvas' => $out];
}

function abr_reglas(?array $sec): array
{
    $out = [];
    foreach ($sec['reglas'] ?? [] as $r) {
        $out[$r['texto']] = $r['cumple'];
    }
    return $out;
}

$A = 'Alternada';
// Protocolo al pie de la letra: 80, bajar de 20 en 20, réplica en cada nivel, los dos oídos.
$bien = [];
foreach (['R', 'L'] as $l) {
    $n = 1;
    foreach ([80, 60, 40, 20] as $db) {
        $bien[] = [$l . $n++, $db, true, $A];
        $bien[] = [$l . $n++, $db, true, $A];
    }
}
$r = abr_reglas(PotencialesTecnica::evaluar('peatc', abr_informe($bien)));
t_eq(array_values(array_unique(array_filter($r, static function ($c) { return $c !== null; }))), [true], 'PEATC: protocolo completo cumple todo lo evaluable');
t_eq($r['Sin respuesta, sube de 10 en 10 dB.'], null, 'PEATC: sin subidas, "sube" no aplica');

t_eq(PotencialesTecnica::evaluar('peatc', ['curvas' => []]), null, 'PEATC: sin curvas no hay sección');
t_eq(PotencialesTecnica::evaluar('peatc', abr_informe([['R1', 80, true, $A]], ['test' => 'ECochG'])), null, 'PEATC: las curvas de ECochG no son PEATC');

// Un solo oído: lo descuenta "ambos", no también "parte en 80" ni la réplica.
$uno = [['R1', 80, true, $A], ['R2', 80, true, $A], ['R3', 60, true, $A], ['R4', 60, true, $A]];
$r = abr_reglas(PotencialesTecnica::evaluar('peatc', abr_informe($uno)));
t_eq([$r['Evalúa ambos oídos.'], $r['Parte cada oído en 80 dB.'], $r['Replica la curva en la intensidad máxima.']], [false, true, true],
    'PEATC: el oído que falta se descuenta una sola vez');

// Sin respuesta al partir: 80 → 100 lo pide "sube a 90-100", no es un salto fuera de paso.
$sube = [['R1', 80, false, $A], ['R2', 80, false, $A], ['R3', 100, true, $A], ['R4', 100, true, $A], ['R5', 90, false, $A], ['R6', 90, false, $A]];
$r = abr_reglas(PotencialesTecnica::evaluar('peatc', abr_informe($sube)));
t_eq($r['Sin respuesta al partir, sube a 90–100 dB.'], true, 'PEATC: sube a 100 sin respuesta en 80');
t_eq($r['Sin respuesta, sube de 10 en 10 dB.'], null, 'PEATC: ese salto no cuenta como "sube de 10"');
$salta = [['R1', 80, true, $A], ['R2', 60, false, $A], ['R3', 80, true, $A]];
$r = abr_reglas(PotencialesTecnica::evaluar('peatc', abr_informe($salta)));
t_eq($r['Sin respuesta, sube de 10 en 10 dB.'], false, 'PEATC: 60 sin respuesta → 80 es un salto de 20');

// Polaridad: rarefacción sola no; rarefacción y condensación en par sí.
$r = abr_reglas(PotencialesTecnica::evaluar('peatc', abr_informe([['R1', 80, true, 'Rarefacción'], ['R2', 80, true, 'Rarefacción']])));
t_eq($r['Polaridad: Alternada (rarefacción y condensación solo en par, mismo oído y nivel).'], false, 'PEATC: rarefacción sola');
$r = abr_reglas(PotencialesTecnica::evaluar('peatc', abr_informe([['R1', 80, true, 'Rarefacción'], ['R2', 80, true, 'Condensación']])));
t_eq($r['Polaridad: Alternada (rarefacción y condensación solo en par, mismo oído y nivel).'], true, 'PEATC: el par para la microfónica');

// Filtros y tasa por curva, con logro proporcional.
$sec = PotencialesTecnica::evaluar('peatc', abr_informe([['R1', 80, true, $A], ['R2', 80, true, $A]], ['filter_passhigh' => '150']));
$f = array_values(array_filter($sec['reglas'], static function ($x) { return $x['texto'] === 'Filtro pasa alto (Hz): 100.'; }))[0];
t_eq([$f['cumple'], $f['logro']], [false, 0.0], 'PEATC: pasa alto en 150 Hz');

// Ventana y ganancia: las del protocolo (las de la app, 12 ms y ×100.000, no cumplen).
$inf = abr_informe([['R1', 80, true, $A]]);
$inf['equipo']['gain'] = 100000;
$inf['curvas']['R1']['tecnica']['ventana_ms'] = 12;
$r = abr_reglas(PotencialesTecnica::evaluar('peatc', $inf));
t_eq([$r['Ganancia: 10.000.'], $r['Ventana de análisis (ms): 10.']], [false, false], 'PEATC: ventana de 12 ms y ganancia ×100.000');

// Marcaje y umbral con la verdad del generador.
$curvasV = [['R1', 80, true, $A], ['R2', 60, true, $A], ['R3', 40, false, $A]];
$inf = abr_informe($curvasV);
$inf['curvas']['R1']['LatAmp'] = ['I' => [1.6, 0], 'III' => [3.8, 0], 'V' => [5.65, 0]];
$verdad = ['curvas' => [
    'R1' => ['visible' => true, 'threshold' => 40, 'waves' => ['I' => ['lat' => 1.6], 'III' => ['lat' => 3.75], 'V' => ['lat' => 5.6]]],
    'R2' => ['visible' => true, 'threshold' => 40, 'waves' => ['V' => ['lat' => 6.2]]],
    'R3' => ['visible' => true, 'threshold' => 40, 'waves' => ['V' => ['lat' => 7.2]]],
], 'sin_verificar' => 0, 'origen' => 'app'];
$sec = PotencialesTecnica::evaluar('peatc', $inf, $verdad);
$r = abr_reglas($sec);
$m = 'Marcaje: I, III y V en la intensidad máxima y V en las demás, a ±0,2 ms de la real; sin marca donde no hay respuesta del oído.';
t_eq($r[$m], false, 'PEATC: marcó la V de 60 dB en 5,6 (real 6,2) y no marcó la de 40');
$f = array_values(array_filter($sec['reglas'], static function ($x) use ($m) { return $x['texto'] === $m; }))[0];
t_eq(round($f['logro'], 2), 0.6, 'PEATC: 3 de 5 ondas bien');
t_eq($r['Umbral de la onda V a ±10 dB del real.'], false, 'PEATC: umbral marcado en 60 con el real en 40');
// La respuesta cruzada: el oído no responde y el alumno marcó V.
$cruz = abr_informe([['L1', 80, true, $A]]);
$r = abr_reglas(PotencialesTecnica::evaluar('peatc', $cruz, ['curvas' => ['L1' => ['visible' => false, 'threshold' => null, 'waves' => ['V' => ['lat' => 6.5]]]],
    'sin_verificar' => 0, 'origen' => 'app']));
t_eq($r[$m], false, 'PEATC: marcar la respuesta cruzada es un error de marcaje');
// Sin verdad: ni marcaje ni umbral, y se advierte.
$sec = PotencialesTecnica::evaluar('peatc', abr_informe($curvasV));
t_eq(isset(abr_reglas($sec)[$m]), false, 'PEATC: sin verdad no hay marcaje');
t_true((bool) preg_grep('/Sin la verdad del generador/', $sec['observaciones']), 'PEATC: sin verdad se advierte');
// Verdad recalculada que no reproduce el trazo: esa curva no se usa.
$u = ReportVerdad::utilizable(['R1' => ['visible' => true, 'r' => 0.95], 'R2' => ['visible' => true, 'r' => 0.7]], 'recalculada');
t_eq([array_keys($u['curvas']), $u['sin_verificar']], [['R1'], 1], 'PEATC: solo la verdad recalculada que reproduce el trazo');

// ---- ECochG ------------------------------------------------------------------
$ecog = ['equipo' => ['gain' => 100000], 'curvas' => []];
foreach ([['L1', 'Rarefacción', 1.0, 1.55], ['L2', 'Condensación', 1.0, 1.6]] as [$n, $pol, $ps, $pa]) {
    $ecog['curvas'][$n] = ['test' => 'ECochG', 'side' => 'OI', 'int' => 80, 'stim' => 'Click', 'pol' => $pol, 'rate' => 11.1,
        'filter_passhigh' => 5, 'filter_down' => 3000, 'tecnica' => ['ventana_ms' => 10, 'impedancia_en_norma' => true],
        'marcas' => ['PS' => [$ps, -0.8], 'PA' => [$pa, -1.4]]];
}
$verdadE = ['curvas' => ['L1' => ['visible' => true, 'waves' => ['PS' => ['lat' => 1.05], 'PA' => ['lat' => 1.6]]],
    'L2' => ['visible' => true, 'waves' => ['PS' => ['lat' => 1.05], 'PA' => ['lat' => 1.6]]]], 'sin_verificar' => 0, 'origen' => 'app'];
$r = abr_reglas(PotencialesTecnica::evaluar('ecochg', $ecog, $verdadE));
t_eq($r['Polaridad: Alternada (rarefacción y condensación solo en par, mismo oído y nivel).'], true, 'ECochG: rarefacción y condensación en par');
t_eq([$r['Evalúa ambos oídos.'], $r['Replica la curva en la intensidad máxima.']], [false, true], 'ECochG: estrategia del OSCE (otro)');
t_eq($r['Marcaje: PS y PA en la intensidad máxima y PA en las demás, a ±0,2 ms de la real; sin marca donde no hay respuesta del oído.'], true,
    'ECochG: PS y PA a ±0,2 ms');
t_eq(PotencialesTecnica::evaluar('peatc', $ecog), null, 'ECochG: sus curvas no son PEATC');

// ---- Corticales: tres canales de una captura no son una réplica ---------------
$p300 = ['equipo' => ['oddball_rare' => 'Burst 2 kHz', 'oddball_pct' => 20], 'curvas' => []];
foreach (['Fz', 'Cz', 'Pz'] as $canal) {
    $p300['curvas']["R1.{$canal}"] = ['test' => 'P300', 'side' => 'OD', 'int' => 80, 'canal' => $canal, 'stim' => 'Burst 1 kHz',
        'rate' => 1, 'filter_passhigh' => 0.5, 'filter_down' => 30, 'tarea' => 'contar', 'tecnica' => ['ventana_ms' => 800],
        'marcas' => ['N1' => [100, -3], 'P2' => [180, 3], 'P3' => [$canal === 'Pz' ? 330 : 380, 5]]];
}
$verdadP = ['curvas' => ['R1.Pz' => ['visible' => true, 'waves' => ['N1' => ['lat' => 105], 'P2' => ['lat' => 175], 'P3' => ['lat' => 340]]]],
    'sin_verificar' => 0, 'origen' => 'app'];
$sec = PotencialesTecnica::evaluar('p300', $p300, $verdadP);
$r = abr_reglas($sec);
t_eq($r['Replica la curva en la intensidad máxima.'], false, 'P300: Fz, Cz y Pz de una captura no son réplicas');
t_eq($r['Marcaje: N1, P2 y P3 en la intensidad máxima y P3 en las demás, a ±25 ms de la real; sin marca donde no hay respuesta del oído.'], true,
    'P300: se marca en Pz, con tolerancia de 25 ms');
t_eq([$r['Instrucción al paciente (oddball): contar.'], $r['Oddball: proporción de infrecuentes (%): 20.']], [true, true], 'P300: tarea y oddball');

// ---- cVEMP: el orden es el del informe ----------------------------------------
$vemp = ['subtipo' => 'cvemp', 'curvas' => []];
foreach ([['a', 'OD', 95, true], ['b', 'OD', 85, true], ['c', 'OD', 75, false], ['d', 'OD', 80, true]] as [$n, $l, $db, $resp]) {
    $vemp['curvas'][$n] = ['side' => $l, 'int' => $db, 'freq' => '500 Hz', 'pol' => 'Rarefacción', 'rate' => 5.1,
        'transductor' => 'Inserto (vía aérea)', 'filter_passhigh' => 3, 'filter_down' => 1500, 'emg_ok' => true,
        'LatAmp' => ['p13' => [$resp ? 13.0 : null, null], 'n23' => [$resp ? 23.0 : null, null]]];
}
t_eq(PotencialesTecnica::examen('VEMP', $vemp), 'cvemp', 'VEMP: el examen sale del subtipo');
$r = abr_reglas(PotencialesTecnica::evaluar('cvemp', $vemp));
t_eq([$r['Con respuesta, baja de 10 en 10 dB.'], $r['Sin respuesta, sube de 5 en 5 dB.'], $r['EMG en la banda: sí.']], [true, true, true],
    'cVEMP: baja de 10, sube de 5, EMG en la banda');
