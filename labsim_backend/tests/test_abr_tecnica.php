<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/AbrTecnica.php';

/** PEATC desde el informe ABR, con las reglas del OSCE (AbrTecnica). */

/** Informe con curvas [nombre, int, V marcada?, pol]; el lado sale del nombre (R = OD). */
function abr_informe(array $curvas, array $extra = []): array
{
    $out = [];
    foreach ($curvas as [$nombre, $int, $v, $pol]) {
        $out[$nombre] = $extra + ['test' => 'ABR', 'side' => $nombre[0] === 'R' ? 'OD' : 'OI', 'int' => $int, 'pol' => $pol,
            'rate' => '21.1', 'filter_passhigh' => '100', 'filter_down' => '3000',
            'LatAmp' => ['V' => [$v ? 5.6 : null, null]], 'tecnica' => ['impedancia_en_norma' => true]];
    }
    return ['curvas' => $out];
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
$r = abr_reglas(AbrTecnica::evaluar(abr_informe($bien)));
t_eq(array_values(array_unique(array_filter($r, static function ($c) { return $c !== null; }))), [true], 'PEATC: protocolo completo cumple todo lo evaluable');
t_eq($r['Sin respuesta, sube de 10 en 10 dB.'], null, 'PEATC: sin subidas, "sube" no aplica');

t_eq(AbrTecnica::evaluar(['curvas' => []]), null, 'PEATC: sin curvas no hay sección');
t_eq(AbrTecnica::evaluar(abr_informe([['R1', 80, true, $A]], ['test' => 'ECochG'])), null, 'PEATC: las curvas de ECochG no son PEATC');

// Un solo oído: lo descuenta "ambos", no también "parte en 80" ni la réplica.
$uno = [['R1', 80, true, $A], ['R2', 80, true, $A], ['R3', 60, true, $A], ['R4', 60, true, $A]];
$r = abr_reglas(AbrTecnica::evaluar(abr_informe($uno)));
t_eq([$r['Evalúa ambos oídos.'], $r['Parte cada oído en 80 dB.'], $r['Replica la curva en la intensidad máxima.']], [false, true, true],
    'PEATC: el oído que falta se descuenta una sola vez');

// Sin respuesta al partir: 80 → 100 lo pide "sube a 90-100", no es un salto fuera de paso.
$sube = [['R1', 80, false, $A], ['R2', 80, false, $A], ['R3', 100, true, $A], ['R4', 100, true, $A], ['R5', 90, false, $A], ['R6', 90, false, $A]];
$r = abr_reglas(AbrTecnica::evaluar(abr_informe($sube)));
t_eq($r['Sin respuesta al partir, sube a 90–100 dB.'], true, 'PEATC: sube a 100 sin respuesta en 80');
t_eq($r['Sin respuesta, sube de 10 en 10 dB.'], null, 'PEATC: ese salto no cuenta como "sube de 10"');
$salta = [['R1', 80, true, $A], ['R2', 60, false, $A], ['R3', 80, true, $A]];
$r = abr_reglas(AbrTecnica::evaluar(abr_informe($salta)));
t_eq($r['Sin respuesta, sube de 10 en 10 dB.'], false, 'PEATC: 60 sin respuesta → 80 es un salto de 20');

// Polaridad: rarefacción sola no; rarefacción y condensación en par sí.
$r = abr_reglas(AbrTecnica::evaluar(abr_informe([['R1', 80, true, 'Rarefacción'], ['R2', 80, true, 'Rarefacción']])));
t_eq($r['Polaridad alternada (rarefacción y condensación solo en par, mismo oído y nivel).'], false, 'PEATC: rarefacción sola');
$r = abr_reglas(AbrTecnica::evaluar(abr_informe([['R1', 80, true, 'Rarefacción'], ['R2', 80, true, 'Condensación']])));
t_eq($r['Polaridad alternada (rarefacción y condensación solo en par, mismo oído y nivel).'], true, 'PEATC: el par para la microfónica');

// Filtros y tasa por curva, con logro proporcional.
$sec = AbrTecnica::evaluar(abr_informe([['R1', 80, true, $A], ['R2', 80, true, $A]], ['filter_passhigh' => '150']));
$f = array_values(array_filter($sec['reglas'], static function ($x) { return $x['texto'] === 'Filtro pasa alto en 100 Hz.'; }))[0];
t_eq([$f['cumple'], $f['logro']], [false, 0.0], 'PEATC: pasa alto en 150 Hz');
