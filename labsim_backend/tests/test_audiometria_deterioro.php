<?php

declare(strict_types=1);

/**
 * Indicador del deterioro tonal (T10): AudiometriaRegistro arma la línea de
 * tiempo y AudiometriaDeterioro arma las corridas y las evalúa. Un Carhart,
 * un Rosemberg y un STAT al pie de la letra cumplen todo; los errores
 * típicos (los de las atenciones del 19-11-2026) aparecen en su regla.
 */

require_once dirname(__DIR__) . '/src/AudiometriaTecnica.php';

/**
 * OD 20 dB en todo; OI 60 dB (para que el tono cruce). Ósea igual a la
 * aérea. Carhart de OD: 10 dB en 1 kHz, 0 en el resto.
 */
function det_caso(array $extra = []): array
{
    $aerea = array_fill(0, 9, [20, 60]);
    return $extra + [
        'Aerea_mkg' => $aerea, 'Osea_mkg' => $aerea, 'Aerea' => $aerea, 'Osea' => $aerea,
        'LDL' => array_fill(0, 9, [115, 115]),
        'Carhart' => [[0, 0], [10, 20], [0, 0], [0, 0]],
        'Rosemberg' => [[0, 0], [10, 20], [0, 0], [0, 0]],
        'Stat' => [[0, 0], [0, 0], [0, 0]],
    ];
}

final class DetExaminador
{
    public $logs = [];
    private $t;

    public function __construct(bool $v2 = true)
    {
        $this->t = strtotime('2026-11-19 10:00:00');
        $this->v2 = $v2;
        $this->log('audio_caso_cargado', ['estado' => [
            'prueba' => 'Umbrales', 'freq' => '1000 Hz', 'step' => 5, 'instruccion' => null,
            'canales' => [
                ['on' => false, 'invertido' => false, 'intensity' => '20 dB HL', 'stim' => 'Tono', 'output' => 'Derecha', 'trans' => 'Aerea', 'contin' => 'Continuo'],
                ['on' => false, 'invertido' => false, 'intensity' => '20 dB HL', 'stim' => 'Narrow Band Noise', 'output' => 'Izquierda', 'trans' => 'Aerea', 'contin' => 'Continuo'],
            ],
        ]], 0);
    }

    /** @var bool */
    private $v2;

    public function log(string $accion, array $payload, float $dt = 0.5): self
    {
        $this->t += $dt;
        if ($this->v2) {
            $payload['v'] = 2;
        }
        $ms = (int) floor(round($this->t, 3) * 1000);
        $ts = date('Y-m-d H:i:s', intdiv($ms, 1000)) . sprintf('.%03d', $ms % 1000);
        $this->logs[] = ['client_ts' => $ts, 'action' => $accion, 'payload' => $payload];
        return $this;
    }

    public function instr(string $cmd): self { return $this->log('audio_talkback_press', ['command' => $cmd]); }
    public function freq(int $hz): self { return $this->log('audio_freq_change', ['freq' => $hz]); }
    public function nivel(int $db, int $ch = 0, float $dt = 0.5): self { return $this->log('audio_intensity_change', ['ch' => $ch, 'intensity' => $db], $dt); }
    public function oido(string $salida, int $ch = 0): self { return $this->log('audio_output_select', ['ch' => $ch, 'output' => $salida]); }
    public function mano(bool $m, float $dt = 0.05): self { return $this->log('audio_respuesta', ['mano' => $m], $dt); }
    public function esperar(float $s): self { $this->t += $s; return $this; }

    /** Tono continuo con Invertir; el motor dice qué prueba es y levanta la mano. */
    public function prender(?string $prueba = null, string $oido = 'OD', int $hz = 1000, int $sl = 0): self
    {
        $this->log('audio_reverse_toggle', ['ch' => 0, 'state' => 'Invertido']);
        if ($prueba !== null) {
            $this->log('audio_deterioro_tonal', ['prueba' => $prueba, 'oido' => $oido, 'freq' => $hz, 'inicio_sl' => $sl], 0.04);
        }
        return $this->mano(true);
    }

    public function apagar(float $tras): self
    {
        $this->log('audio_reverse_toggle', ['ch' => 0, 'state' => 'Normal'], $tras);
        return $this->mano(false);
    }

    public function ruido(string $stim, int $db, string $salida, bool $on = true): self
    {
        $this->log('audio_stim_select', ['ch' => 1, 'stim' => $stim]);
        $this->nivel($db, 1);
        $this->oido($salida, 1);
        return $this->log('audio_stim_button', ['ch' => 1, 'play' => $on]);
    }

    /** Un LDL (pitos fuertes) con un tono corto en el canal 0. */
    public function ldl(string $salida, int $hz, int $db): self
    {
        $this->instr('pitos_fuertes')->freq($hz)->oido($salida)->nivel($db);
        $this->log('audio_stim_button', ['ch' => 0, 'play' => true]);
        return $this->log('audio_stim_button', ['ch' => 0, 'play' => false], 2);
    }

    public function evaluar(array $caso, array $umbrales = []): ?array
    {
        $reg = AudiometriaRegistro::leer($this->logs, $caso);
        return AudiometriaDeterioro::evaluar($reg, $caso, $umbrales);
    }
}

/** La regla cuyo texto empieza con $frag, o null. */
function det_regla(?array $sec, string $frag): ?array
{
    foreach ($sec['reglas'] ?? [] as $r) {
        if (strpos($r['texto'], $frag) === 0) {
            return $r;
        }
    }
    return null;
}

$caso = det_caso();

// ---- Carhart al pie de la letra: OD 1 y 2 kHz -------------------------------
$e = new DetExaminador();
$e->instr('mano_levantada')->freq(1000)->oido('Derecha')->nivel(20)
    ->prender('Carhart', 'OD', 1000, 0)
    ->esperar(20)->mano(false)->nivel(25, 0, 0.6)->mano(true)
    ->esperar(30)->mano(false)->nivel(30, 0, 0.6)->mano(true)
    ->apagar(61);
$e->freq(2000)->nivel(20)->prender('Carhart', 'OD', 2000, 0)->apagar(62);
$s = $e->evaluar($caso);
t_true($s !== null && $s['hecha'], 'Deterioro: se reconoce el Carhart');
$corr = AudiometriaDeterioro::corridas(AudiometriaRegistro::leer($e->logs, $caso)['deterioro']['eventos']);
t_eq(count($corr), 2, 'Deterioro: dos corridas');
t_eq(array_column($corr[0]['niveles'], 1), [20, 25, 30], 'Deterioro: los niveles de la primera corrida');
foreach ($s['reglas'] as $r) {
    t_true($r['cumple'], 'Deterioro bien hecho: ' . $r['texto'] . ' — ' . ($r['detalle'] ?? ''));
}
t_true(det_regla($s, 'El Carhart parte en el umbral') !== null, 'Deterioro: regla de partida del Carhart');
t_true(det_regla($s, 'Deterioro tonal: se sube de a 5 dB') !== null, 'Deterioro: regla de subidas');
t_true(det_regla($s, 'Deterioro tonal: se enmascara') === null, 'Deterioro: a 20-30 dB el tono no cruza, no se pide ruido');
t_eq(det_regla($s, 'El Carhart y el Rosemberg se hacen en dos')['detalle'], 'Carhart OD: 1 kHz y 2 kHz.', 'Deterioro: dos frecuencias contiguas');
t_eq($s['resultado'][0]['anotar'], 'Subió 10 dB (de 20 a 30 dB HL) hasta oír el minuto.', 'Deterioro: lo que debería anotar');
t_eq($s['resultado'][0]['paciente'], 'Sostiene el minuto a 10 dB sobre el umbral (30 dB HL).', 'Deterioro: lo que tenía el caso');

// con el umbral del alumno más alto, partir en 20 es partir bajo su umbral
$s2 = $e->evaluar($caso, ['OD' => [['freq' => 1000, 'estimado' => 30], ['freq' => 2000, 'estimado' => 20]]]);
t_true(!det_regla($s2, 'El Carhart parte en el umbral')['cumple'], 'Deterioro: el nivel de partida se mide contra el umbral del alumno');

// ---- Los errores del 19-11: sube sin que baje la mano y corta antes del minuto --
$e = new DetExaminador();
$e->instr('mano_levantada')->freq(1000)->oido('Derecha')->nivel(25)
    ->prender('Carhart', 'OD', 1000, 5)->apagar(0.6)          // arranque: no cuenta
    ->esperar(18)->prender('Carhart', 'OD', 1000, 5)
    ->nivel(30, 0, 17)->apagar(48);
$s = $e->evaluar($caso);
$sub = det_regla($s, 'Deterioro tonal: se sube de a 5 dB');
t_true(!$sub['cumple'] && $sub['detalle'] === 'OD 1 kHz: subió sin que bajara la mano (de 25 a 30 dB).', 'Deterioro: subir sin que baje la mano');
$fin = det_regla($s, 'El Carhart termina');
t_true(!$fin['cumple'] && strpos($fin['detalle'], 'cortó a los 48 s en 30 dB, con la mano arriba') !== false, 'Deterioro: cortar antes del minuto');
t_eq(det_regla($s, 'El Carhart y el Rosemberg se hacen en dos')['logro'], 0.5, 'Deterioro: una sola frecuencia cumple a medias');
t_eq($s['resultado'][0]['anotar'], 'Sin resultado: la prueba no terminó.', 'Deterioro: sin resultado si no terminó');

// bajó la mano y se cortó en vez de subir: es una subida que faltó, no un final mal hecho
$e = new DetExaminador();
$e->instr('mano_levantada')->freq(1000)->oido('Derecha')->nivel(20)
    ->prender('Carhart', 'OD', 1000, 0)->esperar(20)->mano(false)->apagar(3);
$s = $e->evaluar($caso);
t_true(det_regla($s, 'Deterioro tonal: se sube de a 5 dB')['detalle'] === 'OD 1 kHz: bajó la mano y no se subió (en 20 dB).', 'Deterioro: mano que baja y no se sube');
t_true(det_regla($s, 'El Carhart termina')['cumple'], 'Deterioro: ese error no se cuenta dos veces');

// cortar el tono para subir: una sola falla, la de la subida; la partida es la primera
$e = new DetExaminador();
$e->instr('mano_levantada')->freq(1000)->oido('Derecha')->nivel(20)
    ->prender('Carhart', 'OD', 1000, 0)->esperar(20)->mano(false)->apagar(1)
    ->nivel(25, 0, 2)->prender('Carhart', 'OD', 1000, 5)->apagar(61);
$s = $e->evaluar($caso);
$corr = AudiometriaDeterioro::encadenar(AudiometriaDeterioro::corridas(AudiometriaRegistro::leer($e->logs, $caso)['deterioro']['eventos']));
t_eq(count($corr), 1, 'Deterioro: cortar y volver a prender más arriba es la misma corrida');
t_eq(det_regla($s, 'Deterioro tonal: se sube de a 5 dB')['detalle'], 'OD 1 kHz: cortó el tono para subir (de 20 a 25 dB).', 'Deterioro: cortar el tono para subir');
t_true(det_regla($s, 'El Carhart parte en el umbral')['cumple'] && det_regla($s, 'El Carhart termina')['cumple'], 'Deterioro: ese corte no se cuenta en la partida ni en el final');

// ---- Rosemberg: 10 dB sobre el umbral, un minuto total ----------------------
$e = new DetExaminador();
$e->instr('mano_levantada')->freq(1000)->oido('Derecha')->nivel(30)
    ->prender('Rosemberg', 'OD', 1000, 10)->apagar(64)
    ->freq(2000)->nivel(30)->prender('Rosemberg', 'OD', 2000, 10)->apagar(40)
    ->freq(4000)->nivel(30)->prender('Rosemberg', 'OD', 4000, 10)->apagar(90)
    ->freq(500)->nivel(30)->prender('Rosemberg', 'OD', 500, 10)->esperar(30)->mano(false)->apagar(31);
$s = $e->evaluar($caso);
t_true(det_regla($s, 'El Rosemberg parte 10 dB')['cumple'], 'Rosemberg: partió a 10 dB SL');
$dur = det_regla($s, 'El Rosemberg dura un minuto');
t_true(strpos($dur['detalle'], 'OD 2 kHz (cortó a los 40 s)') !== false && strpos($dur['detalle'], 'OD 4 kHz (siguió 90 s)') !== false,
    'Rosemberg: corto y largo fuera del minuto');
t_eq(round($dur['logro'], 2), 0.5, 'Rosemberg: 2 de 4 en el minuto');
t_true(det_regla($s, 'Deterioro tonal: se sube de a 5 dB')['detalle'] === 'OD 500 Hz: bajó la mano y no se subió (en 30 dB).',
    'Rosemberg: la mano que baja pide subir 5 dB');
t_eq($s['resultado'][0]['paciente'], 'Sostiene el minuto a 10 dB sobre el umbral (30 dB HL): desde 10 dB SL, sube 0 dB.', 'Rosemberg: el caso');

// ---- Enmascaramiento: OI a 60 dB cruza al OD (ósea 20 + 40 de atenuación) ---
$e = new DetExaminador();
$e->instr('mano_levantada')->freq(1000)->oido('Izquierda')->nivel(60)
    ->prender('Carhart', 'OI', 1000, 0)->apagar(62);
$s = $e->evaluar($caso);
t_true(!det_regla($s, 'Deterioro tonal: se enmascara')['cumple'], 'Deterioro: sin ruido donde el tono cruza');
$e = new DetExaminador();
$e->instr('mano_levantada')->ruido('Narrow Band Noise', 70, 'Derecha')->freq(1000)->oido('Izquierda')->nivel(60)
    ->prender('Carhart', 'OI', 1000, 0)->apagar(62);
$s = $e->evaluar($caso);
t_true(det_regla($s, 'Deterioro tonal: se enmascara')['cumple'], 'Deterioro: con ruido en el otro oído');
t_true(det_regla($s, 'Deterioro tonal: el ruido queda entre')['cumple'], 'Deterioro: ruido en la meseta (min 40, max 100)');
$e = new DetExaminador();
$e->instr('mano_levantada')->ruido('Narrow Band Noise', 105, 'Derecha')->freq(1000)->oido('Izquierda')->nivel(60)
    ->prender('Carhart', 'OI', 1000, 0)->apagar(62);
t_true(!det_regla($e->evaluar($caso), 'Deterioro tonal: el ruido queda entre')['cumple'], 'Deterioro: ruido sobre el máximo');

// ---- STAT -------------------------------------------------------------------
$e = new DetExaminador();
$e->ldl('Derecha', 1000, 110);
$e->instr('ruido_blanco_contralateral')->ruido('White Noise', 90, 'Izquierda')
    ->freq(1000)->oido('Derecha')->nivel(105)->prender()->instr('molesta')->apagar(61)
    ->freq(500)->nivel(100)->prender()->apagar(62)
    ->nivel(80, 1)->freq(2000)->nivel(100)->prender()->esperar(20)->mano(false)->apagar(2);
$s = $e->evaluar($caso);
$corr = AudiometriaDeterioro::corridas(AudiometriaRegistro::leer($e->logs, $caso)['deterioro']['eventos']);
t_eq(array_column($corr, 'prueba'), ['STAT', 'STAT', 'STAT'], 'STAT: tres corridas; la pregunta no corta la de 1 kHz');
t_true(det_regla($s, 'El STAT va a 100 dB HL')['cumple'], 'STAT: a nivel');
$ldl = det_regla($s, 'Antes del STAT se mide el LDL');
t_true(!$ldl['cumple'] && strpos($ldl['detalle'], 'OD 500 Hz') !== false && strpos($ldl['detalle'], '1 kHz') === false, 'STAT: falta el LDL en 500 Hz');
t_true(strpos(det_regla($s, 'En el STAT, ruido blanco')['detalle'], 'OD 2 kHz (ruido a 80 dB)') !== false, 'STAT: ruido bajo los 90 dB');
t_true(det_regla($s, 'El STAT dura un minuto')['cumple'], 'STAT: el minuto o hasta que baja la mano');
t_true(det_regla($s, 'El STAT se hace en 500 Hz, 1 kHz y 2 kHz')['cumple'], 'STAT: las tres frecuencias');
t_eq($s['resultado'][2]['anotar'], 'Sin resultado: sin ruido blanco desde 90 dB en el otro oído el STAT no se cronometra.', 'STAT: sin el ruido no hay resultado');
$e = new DetExaminador();
$e->instr('ruido_blanco_contralateral')->ruido('White Noise', 90, 'Izquierda')->freq(2000)->oido('Derecha')->nivel(100)
    ->prender()->esperar(20)->mano(false)->apagar(2);
t_eq($e->evaluar($caso)['resultado'][0]['anotar'], 'Positivo: bajó la mano a los 20 s, antes del minuto.', 'STAT: positivo');
// la misma falla en varias corridas se dice una vez por oído y frecuencia
$e = new DetExaminador();
$e->instr('mano_levantada')->freq(500)->oido('Derecha');
foreach ([40, 45, 50] as $db) {
    $e->nivel($db)->prender('Rosemberg', 'OD', 500, $db - 20)->apagar(5);
}
t_eq(det_regla($e->evaluar($caso), 'El Rosemberg parte 10 dB')['detalle'],
    'Partió fuera de nivel en OD 500 Hz (partió en 40 dB HL, 20 dB sobre el umbral; 3 corridas así).', 'Deterioro: fallas agrupadas');

// LDL a 100 dB en 2 kHz: ahí el STAT no se hace
$casoLdl = det_caso();
$casoLdl['LDL'][4] = [100, 115];
$e = new DetExaminador();
$e->instr('ruido_blanco_contralateral')->ruido('White Noise', 90, 'Izquierda')->freq(2000)->oido('Derecha')->nivel(100)->prender()->apagar(61);
t_true(!det_regla($e->evaluar($casoLdl), 'El STAT no se hace donde el LDL')['cumple'], 'STAT: hecho donde el LDL no deja margen');
// apagar el ruido un segundo antes que el tono no es dejar el STAT sin ruido
$e = new DetExaminador();
$e->ldl('Derecha', 1000, 110);
$e->instr('ruido_blanco_contralateral')->ruido('White Noise', 90, 'Izquierda')->freq(1000)->oido('Derecha')->nivel(105)
    ->prender()->log('audio_stim_button', ['ch' => 1, 'play' => false], 61)->apagar(1);
t_true(det_regla($e->evaluar($caso), 'En el STAT, ruido blanco')['cumple'], 'STAT: las puntas del ruido no cuentan');

// a 90 dB HL, fuera del nivel del protocolo
$e = new DetExaminador();
$e->instr('ruido_blanco_contralateral')->ruido('White Noise', 90, 'Izquierda')->freq(1000)->oido('Derecha')->nivel(90)->prender()->apagar(61);
t_true(!det_regla($e->evaluar($caso), 'El STAT va a 100 dB HL')['cumple'], 'STAT: fuera de nivel');

// ---- Lo demás -----------------------------------------------------------------
// otra instrucción con el tono prendido cierra la corrida
$e = new DetExaminador();
$e->instr('mano_levantada')->freq(1000)->oido('Derecha')->nivel(20)->prender('Carhart', 'OD', 1000, 0)
    ->esperar(30)->instr('colocar_fonos')->apagar(200);
$corr = AudiometriaDeterioro::corridas(AudiometriaRegistro::leer($e->logs, $caso)['deterioro']['eventos']);
t_true(count($corr) === 1 && $corr[0]['t_off'] - $corr[0]['t_on'] < 32, 'Deterioro: cambiar de instrucción cierra la corrida');
// tono pulsado
$e = new DetExaminador();
$e->instr('mano_levantada')->log('audio_pulsatil_toggle', ['ch' => 0, 'state' => 'Pulsado'])->freq(1000)->oido('Derecha')->nivel(20)
    ->prender('Carhart', 'OD', 1000, 0)->apagar(61);
t_true(!det_regla($e->evaluar($caso), 'Deterioro tonal: el tono va continuo')['cumple'], 'Deterioro: tono pulsado');
// frecuencia fuera del protocolo
$e = new DetExaminador();
$e->instr('mano_levantada')->freq(250)->oido('Derecha')->nivel(20)->prender()->apagar(61);
$s = $e->evaluar($caso);
t_true($s['reglas'] === [] && strpos($s['observaciones'][0], 'no cuenta OD 250 Hz') !== false, 'Deterioro: 250 Hz no es del protocolo');
// sin la mano (registro reconstruido) no se evalúa
$e = new DetExaminador(false);
$e->instr('mano_levantada')->freq(1000)->oido('Derecha')->nivel(20)->prender()->apagar(61);
t_eq($e->evaluar($caso), null, 'Deterioro: registro reconstruido, sin evaluar');
// sin deterioro, nada
$e = new DetExaminador();
$e->instr('colocar_fonos')->freq(1000)->nivel(20)->log('audio_stim_button', ['ch' => 0, 'play' => true])->log('audio_stim_button', ['ch' => 0, 'play' => false]);
t_eq($e->evaluar($caso), null, 'Deterioro: sin deterioro tonal no hay sección');

// los pesos: lo que cambia el resultado pesa el triple
t_eq(AudiometriaTecnica::peso('Deterioro tonal: se sube de a 5 dB, sin cortar el tono y solo cuando el paciente baja la mano.'), 3, 'Deterioro: peso de las subidas');
t_eq(AudiometriaTecnica::peso('Deterioro tonal: se enmascara donde el tono cruza al otro oído.'), 3, 'Deterioro: peso del enmascaramiento');
t_eq(AudiometriaTecnica::peso('El Carhart y el Rosemberg se hacen en dos frecuencias contiguas de cada oído (500 Hz a 4 kHz).'), 1, 'Deterioro: peso de las frecuencias');
