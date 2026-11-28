<?php

declare(strict_types=1);

/**
 * LDL (T11) y reclutamiento (T12): AudiometriaRegistro arma la línea de
 * tiempo y AudiometriaSupraliminar la evalúa. Cada prueba al pie de la
 * letra cumple todo; los errores de las atenciones reales (partir en otro
 * nivel, no confirmar la molestia, el SISI solo con pasos de 5 dB...)
 * aparecen en su regla.
 */

require_once dirname(__DIR__) . '/src/AudiometriaTecnica.php';

/** OD 10 dB en todo; OI 40 dB (sensorioneural). LDL 100 en todo. */
function sup_caso(): array
{
    $aerea = array_fill(0, 9, [10, 40]);
    return [
        'Aerea_mkg' => $aerea, 'Osea_mkg' => $aerea, 'Aerea' => $aerea, 'Osea' => $aerea,
        'LDL' => array_fill(0, 9, [100, 100]),
        'SISI' => [0, 80],
        'Fowler' => ['enabled' => true, 'patterns' => ['3' => 'complete'], 'diplacusia' => []],
    ];
}

final class SupExaminador
{
    public $logs = [];
    private $t;

    public function __construct()
    {
        $this->t = strtotime('2026-11-27 10:00:00');
        $this->log('audio_caso_cargado', ['estado' => [
            'prueba' => 'Umbrales', 'freq' => '1000 Hz', 'step' => 5, 'instruccion' => null,
            'canales' => [
                ['on' => false, 'invertido' => false, 'intensity' => '20 dB HL', 'stim' => 'Tono', 'output' => 'Derecha', 'trans' => 'Aerea', 'contin' => 'Continuo'],
                ['on' => false, 'invertido' => false, 'intensity' => '20 dB HL', 'stim' => 'Tono', 'output' => 'Izquierda', 'trans' => 'Aerea', 'contin' => 'Continuo'],
            ],
        ]], 0);
    }

    public function log(string $accion, array $payload, float $dt = 0.5): self
    {
        $this->t += $dt;
        $payload['v'] = 2;
        $ms = (int) floor(round($this->t, 3) * 1000);
        $ts = date('Y-m-d H:i:s', intdiv($ms, 1000)) . sprintf('.%03d', $ms % 1000);
        $this->logs[] = ['client_ts' => $ts, 'action' => $accion, 'payload' => $payload];
        return $this;
    }

    public function instr(string $cmd): self { return $this->log('audio_talkback_press', ['command' => $cmd]); }
    public function freq(int $hz): self { return $this->log('audio_freq_change', ['freq' => $hz]); }
    public function nivel(int $db, int $ch = 0, float $dt = 0.3): self { return $this->log('audio_intensity_change', ['ch' => $ch, 'intensity' => $db], $dt); }
    public function oido(string $salida, int $ch = 0): self { return $this->log('audio_output_select', ['ch' => $ch, 'output' => $salida]); }
    public function mano(bool $m, float $dt = 0.05): self { return $this->log('audio_respuesta', ['mano' => $m], $dt); }
    public function dice(string $frase, float $dt = 0.8): self { return $this->log('audio_paciente_dice', ['frase' => $frase], $dt); }

    /** Un tono corto en el canal 0, con la mano arriba si avisa. */
    public function pulso(int $db, bool $avisa = false): self
    {
        $this->nivel($db);
        $this->log('audio_stim_button', ['ch' => 0, 'play' => true]);
        if ($avisa) {
            $this->mano(true, 0.3);
        }
        $this->log('audio_stim_button', ['ch' => 0, 'play' => false], $avisa ? 0.3 : 0.6);
        return $avisa ? $this->mano(false, 0.3) : $this;
    }

    public function evaluar(array $caso): array
    {
        return AudiometriaTecnica::evaluar(AudiometriaRegistro::leer($this->logs, $caso), $caso, AudiometriaTecnica::parametrosDefault());
    }
}

function sup_regla(?array $sec, string $frag): ?array
{
    foreach ($sec['reglas'] ?? [] as $r) {
        if (strpos($r['texto'], $frag) === 0) {
            return $r;
        }
    }
    return null;
}

$caso = sup_caso();

// ---- LDL ---------------------------------------------------------------------
$e = new SupExaminador();
$e->instr('pitos_fuertes')->freq(1000)->oido('Derecha');
foreach ([80, 85, 90, 95] as $db) {
    $e->pulso($db);
}
$e->pulso(100, true)->instr('molesto_o')->dice('molesta');
$e->freq(2000)->pulso(90)->pulso(100, true);   // parte en 90, sube 10 y no confirma
$r = $e->evaluar($caso)['ldl'];
t_true($r !== null, 'LDL: se reconoce');
t_eq(sup_regla($r, 'LDL: se parte en 80')['detalle'], 'Partió en otro nivel en OD 2 kHz (partió en 90 dB HL).', 'LDL: partir en 80 dB HL');
t_eq(sup_regla($r, 'LDL: se sube de 5 en 5')['detalle'], 'Saltos de otro tamaño en OD 2 kHz (de 90 a 100 dB).', 'LDL: de 5 en 5');
t_true(sup_regla($r, 'LDL: tonos cortos')['cumple'], 'LDL: tonos cortos');
$conf = sup_regla($r, 'Antes de anotar el LDL se confirma');
t_true(!$conf['cumple'] && $conf['logro'] === 0.5 && strpos($conf['detalle'], 'OD 2 kHz') !== false, 'LDL: confirmar la molestia');
t_eq(round(sup_regla($r, 'El LDL se mide de 250 Hz a 4 kHz')['logro'], 3), round(2 / 12, 3), 'LDL: 2 de 12 frecuencias');
t_eq($r['resultado'][0]['anotar'], 'LDL 100 dB HL; campo dinámico 90 dB.', 'LDL: lo que debería anotar');
t_eq($r['resultado'][0]['paciente'], 'LDL 100 dB HL.', 'LDL: el caso');

// el falso aviso: si se confirma y dice "solo fuerte", no hay LDL todavía
$e = new SupExaminador();
$e->log('audio_ldl_falso', ['oido' => 'OD', 'freq' => 1000, 'nivel' => 85, 'ldl' => 100]);
$e->instr('pitos_fuertes')->freq(1000)->oido('Derecha')->pulso(80)->pulso(85, true)->instr('molesto_o')->dice('solofuerte');
$r = $e->evaluar($caso)['ldl'];
t_eq($r['resultado'][0]['anotar'], 'Sin LDL: a 85 dB HL solo sonó fuerte y no se siguió subiendo.', 'LDL: el falso aviso aclarado');
t_eq($r['resultado'][0]['paciente'], 'LDL 100 dB HL (avisa en falso a 85 dB HL si no se le pregunta).', 'LDL: el caso con su falso aviso');

// antes de 2026-11-13 el aviso era de palabra
$e = new SupExaminador();
$e->instr('pitos_fuertes')->freq(1000)->oido('Derecha')->pulso(80)->pulso(85)->nivel(90)
    ->log('audio_stim_button', ['ch' => 0, 'play' => true])->dice('molesta', 0.3)->log('audio_stim_button', ['ch' => 0, 'play' => false]);
t_eq($e->evaluar($caso)['ldl']['resultado'][0]['anotar'], 'LDL 90 dB HL; campo dinámico 80 dB.', 'LDL: el aviso de palabra');

// ---- SISI: OI 1 kHz (umbral 40), portador 60 -----------------------------------
$sisi = static function (int $fam, int $prueba, int $notados, float $cada = 5.0): SupExaminador {
    $e = new SupExaminador();
    $e->instr('cambie_de_volumen')->freq(1000)->oido('Izquierda')->nivel(60)
        ->log('audio_reverse_toggle', ['ch' => 0, 'state' => 'Invertido']);
    for ($i = 0; $i < $fam; $i++) {
        $e->nivel(65, 0, 2.0)->mano(true)->nivel(60, 0, 0.3)->mano(false, 0.7);
    }
    $e->log('audio_step_change', ['step' => 1]);
    for ($i = 0; $i < $prueba; $i++) {
        $e->nivel(61, 0, $cada - 0.3);
        if ($i < $notados) {
            $e->mano(true);
        }
        $e->nivel(60, 0, 0.25);
        if ($i < $notados) {
            $e->mano(false, 0.7);
        }
    }
    return $e->log('audio_reverse_toggle', ['ch' => 0, 'state' => 'Normal']);
};
$r = $sisi(8, 20, 16)->evaluar($caso)['reclutamiento'];
foreach (['SISI: el portador va 20 dB', 'SISI: familiarización', 'SISI: 20 incrementos', 'SISI: un incremento cada 5 s', 'El SISI se hace en cada oído'] as $frag) {
    t_true(sup_regla($r, $frag)['cumple'], 'SISI bien hecho: ' . $frag);
}
t_true(!sup_regla($r, 'SISI: se enmascara')['cumple'], 'SISI: a 60 dB en OI el tono cruza al OD (ósea 10 + 40): pide ruido');
t_eq($r['resultado'][0]['anotar'], 'Notó 16 de 20 incrementos de 1 dB: 80 %.', 'SISI: lo que debería anotar');
t_eq($r['resultado'][0]['paciente'], 'Nota el 80 % de los incrementos de 1 dB (reclutamiento).', 'SISI: el caso');

// el error de las atenciones reales: solo pasos de 5 dB, sin la prueba de 1 dB
$r = $sisi(6, 0, 0)->evaluar($caso)['reclutamiento'];
t_eq(sup_regla($r, 'SISI: 20 incrementos')['logro'], 0.0, 'SISI: sin incrementos de 1 dB');
t_eq(round(sup_regla($r, 'SISI: familiarización')['logro'], 2), 0.75, 'SISI: 6 de 8 de familiarización');
t_eq($r['resultado'][0]['anotar'], 'Sin resultado: no hubo incrementos de 1 dB.', 'SISI: sin resultado');
// apurado: uno por segundo
t_true(!sup_regla($sisi(8, 20, 20, 1.2)->evaluar($caso)['reclutamiento'], 'SISI: un incremento cada 5 s')['cumple'], 'SISI: incrementos apurados');

// ---- Fowler: referencia OD (10 dB), estudio OI (40 dB), 1 kHz; LDL 100 ------
$fowler = static function (array $pasos, bool $diplo): SupExaminador {
    $e = new SupExaminador();
    $e->instr('dos_pitos')->freq(1000)->log('audio_alternate_toggle', ['state' => true])->oido('Derecha', 0)->oido('Izquierda', 1);
    foreach ($pasos as [$ref, $est, $resp]) {
        $e->nivel($ref, 0)->nivel($est, 1)->instr('en_qué_oído')->dice($resp);
    }
    if ($diplo) {
        $e->instr('sonidos_distintos')->dice('si');
    }
    return $e;
};
$bien = [[10, 40, 'iguales'], [30, 45, 'elderecho'], [30, 50, 'iguales'], [50, 55, 'elderecho'], [50, 60, 'iguales'],
    [70, 70, 'iguales'], [90, 90, 'iguales']];
$r = $fowler($bien, true)->evaluar($caso)['reclutamiento'];
foreach ($r['reglas'] as $x) {
    t_true($x['cumple'], 'Fowler bien hecho: ' . $x['texto'] . ' — ' . $x['detalle']);
}
t_eq($r['resultado'][0]['anotar'], 'Pares iguales (referencia = estudio, dB HL): 10 = 40; 30 = 50; 50 = 60; 70 = 70; 90 = 90 → reclutamiento completo.', 'Fowler: los pares');
t_eq($r['resultado'][0]['paciente'], 'Reclutamiento completo.', 'Fowler: el caso');

// sube la referencia sin igualar, salta 10 en el estudio y se queda en dos niveles
$r = $fowler([[10, 40, 'iguales'], [30, 50, 'elderecho'], [50, 60, 'elderecho'], [50, 70, 'iguales']], false)->evaluar($caso)['reclutamiento'];
t_true(strpos(sup_regla($r, 'Fowler: la referencia queda fija')['detalle'], 'de 30 a 50 dB sin haber igualado') !== false, 'Fowler: referencia que sube sin igualar');
t_true(strpos(sup_regla($r, 'Fowler: el oído en estudio se mueve de 5 en 5')['detalle'], 'de 60 a 70 dB') !== false, 'Fowler: salto de 10 en el estudio');
t_eq(sup_regla($r, 'Fowler: se iguala nivel por nivel')['logro'], 0.25, 'Fowler: 1 de 4 niveles bajo el LDL');
t_true(!sup_regla($r, 'Fowler: se pregunta por diploacusia')['cumple'], 'Fowler: sin preguntar diploacusia');

// ---- Reger: OI, 1 kHz y 4 kHz (el caso con 4 kHz peor) ----------------------
$casoR = sup_caso();
$casoR['Aerea_mkg'][6] = [10, 70];
$casoR['Osea_mkg'][6] = [10, 70];
$e = new SupExaminador();
$e->instr('reger');
foreach ([[60, 85, 'elprimero'], [60, 90, 'iguales'], [80, 95, 'iguales']] as [$ref, $pat, $resp]) {
    $e->log('audio_reger_respuesta', ['respuesta' => $resp, 'comparados' => [
        ['oido' => 'OI', 'freq' => 1000, 'int' => $ref], ['oido' => 'OI', 'freq' => 4000, 'int' => $pat]]], 6);
}
$r = $e->evaluar($casoR)['reclutamiento'];
t_true(sup_regla($r, 'Reger: la referencia va 20, 40, 60')['cumple'], 'Reger: referencia en escalones de 20');
t_true(sup_regla($r, 'Reger: la frecuencia patológica se mueve de 5 en 5')['cumple'], 'Reger: la patológica de 5 en 5');
t_eq($r['resultado'][0]['parte'], 'Reger OI 1 kHz y 4 kHz', 'Reger: la fila del resultado');

// ---- Más de una de reclutamiento: aviso, no descuento -------------------------
$res = $sisi(8, 20, 16)->evaluar($caso);
t_eq($res['pertinencia']['observaciones'] ?? [], [], 'Pertinencia: una sola de reclutamiento, sin aviso');

// los pesos
t_eq(AudiometriaTecnica::peso('SISI: 20 incrementos de 1 dB, volviendo al portador cada vez.'), 3, 'SISI: peso de la prueba');
t_eq(AudiometriaTecnica::peso('Fowler: la referencia queda fija hasta que suenan iguales y después sube 20 dB.'), 3, 'Fowler: peso de la referencia fija');
t_eq(AudiometriaTecnica::peso('SISI: se enmascara donde el tono cruza al otro oído.'), 3, 'SISI: peso del enmascaramiento');
t_eq(AudiometriaTecnica::peso('LDL: se parte en 80 dB HL.'), 1, 'LDL: peso de la partida');
