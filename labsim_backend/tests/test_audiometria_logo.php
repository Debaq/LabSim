<?php

declare(strict_types=1);

/**
 * Logoaudiometría (T17) y Stenger (T18): AudiometriaRegistro arma la línea
 * de tiempo y AudiometriaLogo / AudiometriaStenger la evalúan. Al pie de la
 * letra cumple todo; los errores de las atenciones reales aparecen en su
 * regla.
 */

require_once dirname(__DIR__) . '/src/AudiometriaTecnica.php';

function logo_caso(array $extra = []): array
{
    $aerea = array_fill(0, 9, [20, 20]);
    return $extra + [
        'Aerea_mkg' => $aerea, 'Osea_mkg' => $aerea, 'Aerea' => $aerea, 'Osea' => $aerea,
        'LDL' => array_fill(0, 9, [110, 110]),
        'SDT' => [15, 15], 'SRT' => [25, 25], 'UMD' => [['int' => 45, 'percentage' => 100], ['int' => 45, 'percentage' => 100]],
    ];
}

final class LogoExaminador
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
                ['on' => false, 'invertido' => false, 'intensity' => '20 dB HL', 'stim' => 'Narrow Band Noise', 'output' => 'Izquierda', 'trans' => 'Aerea', 'contin' => 'Continuo'],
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
    public function nivel(int $db, int $ch = 0): self { return $this->log('audio_intensity_change', ['ch' => $ch, 'intensity' => $db]); }
    public function oido(string $salida, int $ch = 0): self { return $this->log('audio_output_select', ['ch' => $ch, 'output' => $salida]); }
    public function mano(bool $m): self { return $this->log('audio_respuesta', ['mano' => $m], 0.05); }
    public function voz(bool $on): self { return $this->log('audio_reverse_toggle', ['ch' => 0, 'state' => $on ? 'Invertido' : 'Normal'], 2); }

    public function habla(string $salida): self
    {
        $this->log('audio_stim_select', ['ch' => 0, 'stim' => 'Habla'])->log('audio_prueba_change', ['prueba' => 'Logoaudiometría']);
        $this->log('audio_stim_select', ['ch' => 1, 'stim' => 'Speech Noise']);
        return $this->oido($salida)->oido($salida === 'Derecha' ? 'Izquierda' : 'Derecha', 1);
    }

    public function lista(int $nivel, int $aciertos, bool $limpiar = true): self
    {
        if ($limpiar) {
            $this->log('audio_logo_reset', []);
        }
        $this->nivel($nivel)->voz(true);
        for ($i = 0; $i < $aciertos; $i++) {
            $this->log('audio_logo_response', ['correct' => true, 'intensity' => "{$nivel} dB HL"], 3);
        }
        return $this->voz(false);
    }

    /** SDT desde 10 dB bajo el mejor umbral (20), SRT desde el SDT y una lista a SRT + 20. */
    public function bien(string $salida): self
    {
        $this->habla($salida)->instr('escuche_mi_voz');
        foreach ([10, 15, 20] as $db) {
            $this->nivel($db)->voz(true);
            if ($db === 20) {
                $this->mano(true);
            }
            $this->voz(false);
            if ($db === 20) {
                $this->mano(false);
            }
        }
        $this->instr('dictar_compuestas');
        foreach ([20, 25] as $db) {
            $this->nivel($db)->voz(true)->voz(false);
        }
        return $this->instr('dictar_palabras')->lista(45, 24);
    }

    public function evaluar(array $caso): array
    {
        return AudiometriaTecnica::evaluar(AudiometriaRegistro::leer($this->logs, $caso), $caso, AudiometriaTecnica::parametrosDefault());
    }
}

function logo_regla(?array $sec, string $frag): ?array
{
    foreach ($sec['reglas'] ?? [] as $r) {
        if (strpos($r['texto'], $frag) === 0) {
            return $r;
        }
    }
    return null;
}

$caso = logo_caso();
$e = new LogoExaminador();
$e->bien('Derecha')->bien('Izquierda');
$r = $e->evaluar($caso)['logo'];
t_true($r !== null, 'Logo: se reconoce');
foreach ($r['reglas'] as $x) {
    t_true($x['cumple'], 'Logo bien hecha: ' . $x['texto'] . ' — ' . $x['detalle']);
}
t_eq($r['resultado'][0], ['parte' => 'SDT OD', 'anotar' => '20 dB HL (levantó la mano).', 'paciente' => '15 dB HL.'], 'Logo: el SDT');
$umd = array_values(array_filter($r['resultado'], static function ($f) { return $f['parte'] === 'Discriminación OD'; }))[0];
t_eq($umd['anotar'], '24/25 = 96 % a 45 dB HL → máximo 96 %.', 'Logo: la discriminación');
t_true(strpos($umd['paciente'], 'máximo del caso 100 % a 45 dB') !== false, 'Logo: el máximo del caso');

// los errores: SDT en el umbral, salto en el SRT, 80 % y sube 10 sin limpiar, sin ruido donde cruza
$e = new LogoExaminador();
$e->habla('Derecha')->instr('escuche_mi_voz')->nivel(20)->voz(true)->mano(true)->voz(false)->mano(false);
$e->instr('dictar_compuestas')->nivel(20)->voz(true)->voz(false)->nivel(30)->voz(true)->voz(false);
$e->instr('dictar_palabras')->lista(45, 20)->lista(75, 22, false);
$r = $e->evaluar($caso)['logo'];
t_eq(logo_regla($r, 'SDT: se parte 10 dB')['detalle'], 'OD (partió en 20 dB HL; su mejor umbral es 20).', 'Logo: SDT sin partir 10 dB abajo');
t_eq(logo_regla($r, 'SRT: se sube de 5 en 5')['detalle'], 'Saltos de otro tamaño: OD (de 20 a 30 dB).', 'Logo: salto en el SRT');
t_eq(logo_regla($r, 'Discriminación: si no llega a 92')['detalle'], 'OD: de 45 a 75 dB con 80 % y OD: paró con 88 % a 75 dB sin subir 5 dB.', 'Logo: subir más de 5 dB con 80 %, y parar en 88 % con listas por delante');
t_eq(logo_regla($r, 'Discriminación: se limpia el contador')['detalle'], 'Sin limpiar en OD a 75 dB: el % suma la lista anterior.', 'Logo: sin limpiar');
t_true(strpos(logo_regla($r, 'Logoaudiometría: se enmascara')['detalle'], 'OD a 75 dB') !== false, 'Logo: a 75 dB la voz cruza (75 − 20 ≥ 45)');
t_eq(logo_regla($r, 'La discriminación se mide en los dos')['detalle'], 'Faltó OI.', 'Logo: falta un oído');
// con ruido de habla en la meseta: mínimo 75 − 45 − 20 + 20 = 30, máximo 20 + 45 = 65
$e = new LogoExaminador();
$e->habla('Derecha')->nivel(40, 1)->log('audio_reverse_toggle', ['ch' => 1, 'state' => 'Invertido'])->instr('dictar_palabras')->lista(75, 24);
t_true(logo_regla($e->evaluar($caso)['logo'], 'Logoaudiometría: se enmascara')['cumple'], 'Logo: con ruido de habla');
t_true(logo_regla($e->evaluar($caso)['logo'], 'Logoaudiometría: el ruido queda')['cumple'], 'Logo: ruido en la meseta');
// "Dictar palabras compuestas" es de logo
t_eq(AudiometriaRegistro::pruebaDeInstruccion('dictar_compuestas'), 'logo', 'Logo: el SRT es logoaudiometría');

// ---- Stenger: OI informada a 60 (finge), OD 10 ----------------------------------
$aerea = array_fill(0, 9, [10, 60]);
$casoS = logo_caso(['Aerea_mkg' => $aerea, 'Osea_mkg' => array_fill(0, 9, [10, 10]), 'Stenger' => [false, true]]);
$stenger = static function (int $mono, int $bueno, int $malo, bool $responde): LogoExaminador {
    $e = new LogoExaminador();
    $e->instr('colocar_fonos')->log('audio_freq_change', ['freq' => 1000])->oido('Derecha')->nivel($mono)
        ->log('audio_stim_button', ['ch' => 0, 'play' => true])->mano(true)->log('audio_stim_button', ['ch' => 0, 'play' => false])->mano(false);
    $e->log('audio_stim_select', ['ch' => 1, 'stim' => 'Tono'])->oido('Izquierda', 1)->nivel($bueno)->nivel($malo, 1);
    $e->log('audio_stim_button', ['ch' => 0, 'play' => true])->log('audio_stim_button', ['ch' => 1, 'play' => true], 0.1);
    if ($responde) {
        $e->mano(true);
    }
    $e->log('audio_stim_button', ['ch' => 0, 'play' => false], 1)->log('audio_stim_button', ['ch' => 1, 'play' => false], 0.05);
    return $responde ? $e->mano(false) : $e;
};
$r = $stenger(20, 20, 50, false)->evaluar($casoS)['stenger'];
foreach ($r['reglas'] as $x) {
    t_true($x['cumple'], 'Stenger bien hecho: ' . $x['texto'] . ' — ' . $x['detalle']);
}
t_eq($r['resultado'][0]['anotar'], 'Positivo: dejó de responder (pérdida no orgánica en OI).', 'Stenger: positivo');
t_eq($r['resultado'][0]['paciente'], 'Pérdida no orgánica en OI: positivo.', 'Stenger: el caso');
$r = $stenger(40, 40, 70, true)->evaluar($casoS)['stenger'];
t_true(!logo_regla($r, 'Stenger: primero el tono solo')['cumple'], 'Stenger: el tono solo, no a +10');
t_true(strpos(logo_regla($r, 'Stenger: el oído bueno')['detalle'], 'bueno OD a 40 dB, malo OI a 70 dB') !== false, 'Stenger: niveles de la prueba');
// oídos parejos: no es una situación de Stenger (lo dice T05), no se juzga la técnica
t_eq($stenger(30, 30, 30, true)->evaluar(logo_caso())['stenger'], null, 'Stenger: sin 20 dB de diferencia no hay sección');

t_eq(AudiometriaTecnica::peso('Discriminación: si no llega a 92 %, se sube 5 dB con otra lista, hasta tres listas.'), 3, 'Logo: peso de buscar el máximo');
t_eq(AudiometriaTecnica::peso('Stenger: el oído bueno 10 dB sobre su umbral y el malo 10 dB bajo el umbral informado.'), 3, 'Stenger: peso de los niveles');
