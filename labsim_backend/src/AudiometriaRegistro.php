<?php

declare(strict_types=1);

require_once __DIR__ . '/AudiometriaPaciente.php';

/**
 * Lee el examen del audiómetro desde action_logs: cada presentación de tono
 * con oído, vía, frecuencia, intensidad, ruido en el otro oído, instrucción
 * vigente, duración y si el paciente levantó la mano.
 *
 * Mixto (ver docs/decisiones.md, "Audiometría: leer el examen del alumno
 * desde el registro"):
 * - Registro v2 (payload con "v"): cada estímulo trae la foto del equipo y
 *   la mano viene en audio_respuesta. Se lee tal cual.
 * - Registro viejo: el estado se reconstruye repasando los eventos desde
 *   los valores con que abre el audiómetro, y la mano se recalcula con
 *   AudiometriaPaciente. La hora viene en segundos enteros, así que la
 *   duración no se mide. Queda marcado 'reconstruido'.
 */
final class AudiometriaRegistro
{
    /** Instrucciones del talkback por prueba (resources/json/command_voice.json). */
    // aerea_+_ruido, vibrador_+_ruido y mano_levantada_en_ruido salieron de la
    // app el 2026-11-13 (ver AVISOS): quedan para leer las atenciones anteriores
    public const INSTR_AEREA = ['colocar_fonos', 'aerea_+_ruido'];
    public const INSTR_OSEA = ['colocar_vibrador', 'vibrador_+_ruido'];
    // dictar_compuestas (SRT) se reconoce desde el 2026-11-29; antes sus
    // tonos de habla igual eran logo por el estímulo
    public const INSTR_LOGO = ['escuche_mi_voz', 'dictar_compuestas', 'dictar_palabras'];
    /** Lo de la logoaudiometría que va a su línea de tiempo (AudiometriaLogo, T17). */
    private const EVENTOS_LOGO = ['audio_logo_response', 'audio_logo_reset', 'audio_papa'];
    public const INSTR_SUPRA = [
        'pitos_fuertes', 'dos_pitos', 'cambie_de_volumen', 'mano_levantada',
        'mano_levantada_en_ruido', 'ruido_blanco_contralateral', 'rosemberg_bilateral',
        // sonidos_iguales (¿Mismo volumen?) salió de la app el 2026-11-13: queda
        // para leer las atenciones anteriores
        'sonidos_iguales', 'en_qué_oído', 'sonidos_distintos',
        // Weber audiométrico e IWA (2026-11-13)
        'weber_audiometrico', 'donde_lo_escucha', 'reger', 'primero_o_segundo',
    ];
    /** Tinnitumetría (T03, src/audiometria/acufeno.py): instrucciones y sus dos preguntas. */
    public const INSTR_TINNITUS = [
        'acufeno_cual_se_parece', 'acufeno_igual_fuerte', 'acufeno_deje_de_escuchar',
        'acufeno_solo_el_mio', 'acufeno_un_minuto',
    ];
    public const PREG_TINNITUS = ['acufeno_cual', 'acufeno_como_esta'];
    /**
     * Deterioro tonal (T10, AudiometriaDeterioro): Carhart y Rosemberg se
     * instruyen con "Mano levantada" (el motor deduce cuál por el nivel de
     * partida, audio_deterioro_tonal); el STAT, con "Ruido blanco
     * contralateral". mano_levantada_en_ruido y rosemberg_bilateral salieron
     * de la app el 2026-11-13: quedan para leer las atenciones anteriores.
     */
    /**
     * LDL y reclutamiento (T11 y T12, AudiometriaSupraliminar): "Pitos
     * fuertes", "Dos pitos" (Fowler; "sonidos_iguales" hasta el 2026-11-13),
     * "Cambie de volumen" (SISI), Weber audiométrico (IWA) y Reger.
     */
    public const INSTR_SUPRA_EVAL = ['pitos_fuertes', 'dos_pitos', 'sonidos_iguales', 'cambie_de_volumen', 'weber_audiometrico', 'reger'];
    /** Lo que dice o hace el paciente y el motor en esas pruebas: va siempre a la línea de tiempo. */
    private const EVENTOS_SUPRA = ['audio_paciente_dice', 'audio_reger_respuesta', 'audio_ldl_falso', 'audio_ldl_aclarado', 'audio_sisi_sorteo'];

    public const INSTR_DETERIORO = ['mano_levantada', 'mano_levantada_en_ruido', 'rosemberg_bilateral', 'ruido_blanco_contralateral'];
    /**
     * Avisos del talkback (comandos_voz.AVISOS): "Ruido en el otro oído" se
     * dice además de la instrucción de la prueba y no la cambia.
     */
    public const AVISOS = ['ruido_otro_oido'];
    /** Preguntas del talkback: no cambian la instrucción vigente (comandos_voz.PREGUNTAS). */
    public const PREGUNTAS = [
        'escucha', 'dejo_de_escuchar', 'en_qué_oído', 'sonidos_iguales', 'no_entiende',
        'molesta', 'molesto_o', 'muy_fuerte', 'sonidos_distintos', 'acufeno_cual', 'acufeno_como_esta',
        'donde_lo_escucha', 'primero_o_segundo',
    ];

    /**
     * $logs: filas de action_logs de UNA atención, en orden de id, ya con el
     * payload decodificado en 'payload' (array). Las que no son del
     * audiómetro se ignoran.
     *
     * Devuelve ['reconstruido' => bool, 'con_ms' => bool,
     *   'presentaciones' => [...], 'pruebas' => [[t, prueba], ...]].
     */
    public static function leer(array $logs, array $caso): array
    {
        $logs = array_values(array_filter($logs, static function ($l) {
            return strpos((string) $l['action'], 'audio_') === 0;
        }));
        $v2 = false;
        foreach ($logs as $l) {
            if (isset($l['payload']['v'])) {
                $v2 = true;
            }
        }
        $paciente = new AudiometriaPaciente($caso);

        $estado = [
            'prueba' => 'Umbrales',
            'freq' => 1000,
            'freq_idx' => 3,
            'instruccion' => null,
            'step' => 5,
            'instr_prueba' => null,
            'canales' => [
                ['on' => false, 'invertido' => false, 'int' => 20, 'stim' => 'Tono', 'output' => 'Derecha', 'trans' => 'Aerea', 'contin' => null],
                ['on' => false, 'invertido' => false, 'int' => 20, 'stim' => 'Narrow Band Noise', 'output' => 'Izquierda', 'trans' => 'Aerea', 'contin' => null],
            ],
        ];
        $mano = false;
        $abiertas = [null, null];
        $presentaciones = [];
        $pruebas = [];
        // Tinnitumetría: la verdad del acúfeno (audio_caso_cargado) y una
        // foto del equipo por cada evento mientras rige una de sus
        // instrucciones; AudiometriaTecnica::tinnitus() la evalúa.
        $tin = ['verdad' => null, 'eventos' => []];
        $instrTin = null;
        // Deterioro tonal: una foto del equipo por evento mientras rige una
        // de sus instrucciones, más lo que dedujo el motor; lo evalúa
        // AudiometriaDeterioro.
        $det = ['eventos' => []];
        // LDL y reclutamiento: lo mismo, con lo que dice el paciente
        $sup = ['eventos' => []];
        // logoaudiometría: el canal de habla, la mano, los aciertos que marca
        // el alumno y cada "Limpiar"
        $logo = ['eventos' => []];
        // la instrucción de la prueba sin las preguntas ni los avisos: "¿Le
        // molesta?" en medio del STAT no corta la corrida
        $instrPrueba = null;

        foreach ($logs as $l) {
            $p = $l['payload'] ?? [];
            $t = self::segundos((string) $l['client_ts']);
            // la duración solo se mide con milisegundos en las dos puntas
            $ms = (bool) preg_match('/\.\d{3}$/', (string) $l['client_ts']);
            $accion = (string) $l['action'];
            $instrAntes = $instrPrueba;
            if (isset($p['estado']) && is_array($p['estado'])) {
                $estado = self::aplicarFoto($estado, $p['estado']);
                $fi = $p['estado']['instruccion'] ?? null;
                if (is_string($fi) && !in_array($fi, self::PREGUNTAS, true) && !in_array($fi, self::AVISOS, true)) {
                    $instrPrueba = $fi;
                }
            }
            if ($accion === 'audio_talkback_press') {
                $cmd = $p['command'] ?? null;
                if (is_string($cmd) && $cmd !== 'pa_pa_pa' && !in_array($cmd, self::PREGUNTAS, true) && !in_array($cmd, self::AVISOS, true)) {
                    $instrPrueba = $cmd;
                }
            }
            $estado['instr_prueba'] = $instrPrueba;
            $ch = isset($p['ch']) ? ((int) $p['ch'] === 1 ? 1 : 0) : null;
            $cambioEncendido = false;

            if (isset($p['step'])) {
                $estado['step'] = (int) $p['step'];
            } elseif (isset($p['estado']['step'])) {
                $estado['step'] = (int) $p['estado']['step'];
            }
            switch ($accion) {
                case 'audio_caso_cargado':
                    if (array_key_exists('acufeno', $p)) {
                        $tin['verdad'] = $p['acufeno'];
                    }
                    break;
                case 'audio_talkback_press':
                    $cmd = $p['command'] ?? null;
                    if ($cmd !== 'pa_pa_pa' && !in_array($cmd, self::AVISOS, true)) {
                        $estado['instruccion'] = $cmd;
                    }
                    if ($cmd !== null && $cmd !== 'pa_pa_pa' && !in_array($cmd, self::PREGUNTAS, true)
                        && !in_array($cmd, self::AVISOS, true)) {
                        $instrTin = in_array($cmd, self::INSTR_TINNITUS, true) ? $cmd : null;
                    }
                    $fase = self::pruebaDeInstruccion($cmd);
                    if ($fase === 'logo' || $fase === 'supra' || $fase === 'tinnitumetria') {
                        $pruebas[] = [$t, $fase];
                    }
                    break;
                case 'audio_stim_button':
                    if ($ch === null) {
                        break;
                    }
                    if (!isset($p['estado'])) {
                        // registro viejo: el estímulo trae su propio canal
                        $estado = self::aplicarCanal($estado, $ch, $p);
                        if (isset($p['freq'])) {
                            $estado = self::ponerFrecuencia($estado, (int) $p['freq']);
                        }
                    }
                    $estado['canales'][$ch]['on'] = (bool) ($p['play'] ?? false);
                    $cambioEncendido = true;
                    break;
                case 'audio_reverse_toggle':
                    if ($ch !== null) {
                        $inv = ($p['state'] ?? '') === 'Invertido';
                        $estado['canales'][$ch]['invertido'] = $inv;
                        $estado['canales'][$ch]['on'] = $inv;
                        $cambioEncendido = true;
                    }
                    break;
                case 'audio_intensity_change':
                    if ($ch !== null && isset($p['intensity'])) {
                        $estado['canales'][$ch]['int'] = (int) $p['intensity'];
                    }
                    break;
                case 'audio_freq_change':
                    if (isset($p['freq'])) {
                        $estado = self::ponerFrecuencia($estado, (int) $p['freq']);
                    }
                    break;
                case 'audio_output_select':
                    if ($ch !== null && isset($p['output'])) {
                        $estado['canales'][$ch]['output'] = (string) $p['output'];
                    }
                    break;
                case 'audio_trans_select':
                    if ($ch !== null && isset($p['trans'])) {
                        $estado['canales'][$ch]['trans'] = (string) $p['trans'];
                    }
                    break;
                case 'audio_stim_select':
                    if ($ch !== null && isset($p['stim'])) {
                        $estado['canales'][$ch]['stim'] = (string) $p['stim'];
                    }
                    break;
                case 'audio_pulsatil_toggle':
                    if ($ch !== null && isset($p['state'])) {
                        $estado['canales'][$ch]['contin'] = (string) $p['state'];
                    }
                    break;
                case 'audio_alternate_toggle':
                    foreach ([0, 1] as $c) {
                        $estado['canales'][$c]['contin'] = !empty($p['state']) ? 'Alternado' : null;
                    }
                    break;
                case 'audio_prueba_change':
                    if (isset($p['prueba'])) {
                        $estado['prueba'] = (string) $p['prueba'];
                    }
                    break;
                case 'audio_respuesta':
                    $mano = (bool) ($p['mano'] ?? false);
                    foreach ([0, 1] as $c) {
                        if ($abiertas[$c] !== null && $mano) {
                            $presentaciones[$abiertas[$c]]['oyo'] = true;
                        }
                    }
                    break;
            }

            if ($instrTin !== null || $accion === 'audio_acufeno_respuesta') {
                $tin['eventos'][] = [
                    't' => $t,
                    'accion' => $accion,
                    'instruccion' => $instrTin,
                    'step' => $estado['step'],
                    'freq' => (int) $estado['freq'],
                    'canales' => $estado['canales'],
                    'mano' => $mano,
                    'p' => $accion === 'audio_acufeno_respuesta' ? $p
                        : ($accion === 'audio_talkback_press' ? ['command' => $p['command'] ?? null] : []),
                ];
            }

            // también el cambio a otra instrucción: cierra la corrida que estaba sonando
            if ($accion === 'audio_deterioro_tonal' || in_array($instrPrueba, self::INSTR_DETERIORO, true)
                || in_array($instrAntes, self::INSTR_DETERIORO, true)) {
                $det['eventos'][] = [
                    't' => $t,
                    'accion' => $accion,
                    'instruccion' => $instrPrueba,
                    'freq' => (int) $estado['freq'],
                    'canales' => $estado['canales'],
                    'mano' => $mano,
                    'p' => $accion === 'audio_deterioro_tonal' ? $p : ['ch' => $ch],
                ];
            }

            $hayHabla = AudiometriaPaciente::estimulo((string) $estado['canales'][0]['stim']) === 'Habla'
                || AudiometriaPaciente::estimulo((string) $estado['canales'][1]['stim']) === 'Habla';
            if (in_array($accion, self::EVENTOS_LOGO, true) || in_array($instrPrueba, self::INSTR_LOGO, true)
                || in_array($instrAntes, self::INSTR_LOGO, true) || $hayHabla || $estado['prueba'] !== 'Umbrales') {
                $logo['eventos'][] = [
                    't' => $t,
                    'accion' => $accion,
                    'instruccion' => $instrPrueba,
                    'prueba' => $estado['prueba'],
                    'canales' => $estado['canales'],
                    'mano' => $mano,
                    'p' => in_array($accion, self::EVENTOS_LOGO, true) ? $p
                        : ($accion === 'audio_talkback_press' ? ['command' => $p['command'] ?? null] : ['ch' => $ch]),
                ];
            }
            if (in_array($accion, self::EVENTOS_SUPRA, true) || in_array($instrPrueba, self::INSTR_SUPRA_EVAL, true)
                || in_array($instrAntes, self::INSTR_SUPRA_EVAL, true)) {
                $sup['eventos'][] = [
                    't' => $t,
                    'accion' => $accion,
                    'instruccion' => $instrPrueba,
                    'freq' => (int) $estado['freq'],
                    'step' => $estado['step'],
                    'canales' => $estado['canales'],
                    'mano' => $mano,
                    'p' => in_array($accion, self::EVENTOS_SUPRA, true) ? $p
                        : ($accion === 'audio_talkback_press' ? ['command' => $p['command'] ?? null] : ['ch' => $ch]),
                ];
            }

            if (!$cambioEncendido) {
                continue;
            }
            if (!$v2) {
                $mano = $paciente->mano(self::estadoMotor($estado), $mano);
            }
            foreach ([0, 1] as $c) {
                $on = $estado['canales'][$c]['on'];
                if ($abiertas[$c] !== null && !$on) {
                    $i = $abiertas[$c];
                    $presentaciones[$i]['t_off'] = $t;
                    $presentaciones[$i]['duracion'] = $ms && $presentaciones[$i]['ms']
                        ? round($t - $presentaciones[$i]['t_on'], 3) : null;
                    $abiertas[$c] = null;
                } elseif ($abiertas[$c] === null && $on && self::esTono($estado['canales'][$c]['stim'])) {
                    $presentaciones[] = self::presentacion($estado, $c, $t, $mano) + ['ms' => $ms];
                    $abiertas[$c] = count($presentaciones) - 1;
                    if (self::esStenger($estado) && $abiertas[1 - $c] !== null) {
                        // el tono del otro canal se abrió primero, solo, y
                        // quedó como umbral: es la otra mitad del Stenger
                        $presentaciones[$abiertas[1 - $c]]['prueba'] = 'supra';
                    }
                    $pruebas[] = [$t, $presentaciones[$abiertas[$c]]['prueba']];
                } elseif ($on && ($estado['canales'][$c]['stim'] === 'Habla')) {
                    $pruebas[] = [$t, 'logo'];
                }
            }
        }

        $conMs = false;
        foreach ($presentaciones as $x) {
            if ($x['duracion'] !== null) {
                $conMs = true;
            }
        }
        return [
            'reconstruido' => !$v2,
            'con_ms' => $conMs,
            'presentaciones' => $presentaciones,
            'pruebas' => $pruebas,
            'tinnitus' => $tin,
            'deterioro' => $det,
            'supra' => $sup,
            'logo' => $logo,
        ];
    }

    /** Una presentación nueva del tono del canal $c. */
    private static function presentacion(array $estado, int $c, float $t, ?bool $mano): array
    {
        $canal = $estado['canales'][$c];
        $otro = $estado['canales'][1 - $c];
        $ruido = null;
        $stimOtro = AudiometriaPaciente::estimulo((string) $otro['stim']);
        if ($otro['on'] && in_array($stimOtro, ['Narrow Band Noise', 'White Noise', 'Speech Noise', 'Pink Noise'], true)) {
            $ruido = ['int' => (int) $otro['int'], 'stim' => $stimOtro, 'oido' => self::oido($otro['output'])];
        }
        $via = $canal['trans'] === 'Aerea' ? 'aerea' : ($canal['trans'] === 'Oséa' ? 'osea' : 'campo');
        // una pregunta ("¿Molesto o fuerte?", "¿En qué oído?") no cambia la
        // prueba: el tono que sigue es de la misma (2026-11-28; antes, los
        // tonos del LDL después de preguntar contaban como umbrales aéreos)
        if (in_array($estado['instruccion'], self::PREGUNTAS, true) && ($estado['instr_prueba'] ?? null) !== null) {
            $estado['instruccion'] = $estado['instr_prueba'];
        }
        return [
            't_on' => $t,
            't_off' => null,
            'duracion' => null,
            'canal' => $c,
            'oido' => self::oido($canal['output']),
            'via' => $via,
            'freq' => (int) $estado['freq'],
            'int' => (int) $canal['int'],
            'ruido' => $ruido,
            'instruccion' => $estado['instruccion'],
            'prueba' => self::pruebaDe($estado, $via),
            'oyo' => $mano,
        ];
    }

    /** A qué prueba de la audiometría pertenece un tono (T00). */
    private static function pruebaDe(array $estado, string $via): string
    {
        $porInstr = self::pruebaDeInstruccion($estado['instruccion']);
        if ($porInstr === 'supra' || $porInstr === 'logo' || $porInstr === 'tinnitumetria') {
            return $porInstr;
        }
        if ($estado['prueba'] !== 'Umbrales') {
            return 'logo';
        }
        if (self::esStenger($estado)) {
            // se instruye como los umbrales (colocar_fonos), pero es una
            // supraliminar y no entra en la técnica de los aéreos
            return 'supra';
        }
        return $via === 'osea' ? 'oseos' : 'aereos';
    }

    /**
     * Stenger: el mismo tono por vía aérea en los dos oídos a la vez
     * (response.py: _es_stenger).
     */
    private static function esStenger(array $estado): bool
    {
        $a = $estado['canales'][0];
        $b = $estado['canales'][1];
        return $estado['prueba'] === 'Umbrales'
            && $a['on'] && $b['on']
            && self::esTono((string) $a['stim']) && $a['stim'] === $b['stim']
            && $a['trans'] === 'Aerea' && $b['trans'] === 'Aerea'
            && self::oido((string) $a['output']) !== null
            && self::oido((string) $b['output']) !== null
            && self::oido((string) $a['output']) !== self::oido((string) $b['output']);
    }

    public static function pruebaDeInstruccion(?string $cmd): ?string
    {
        if ($cmd === null) {
            return null;
        }
        if (in_array($cmd, self::INSTR_AEREA, true)) {
            return 'aereos';
        }
        if (in_array($cmd, self::INSTR_OSEA, true)) {
            return 'oseos';
        }
        if (in_array($cmd, self::INSTR_LOGO, true)) {
            return 'logo';
        }
        if (in_array($cmd, self::INSTR_SUPRA, true)) {
            return 'supra';
        }
        if (in_array($cmd, self::INSTR_TINNITUS, true) || in_array($cmd, self::PREG_TINNITUS, true)) {
            return 'tinnitumetria';
        }
        return null;
    }

    /** El estado en los índices que usa el motor del paciente. */
    private static function estadoMotor(array $estado): array
    {
        $canales = [];
        foreach ($estado['canales'] as $c) {
            $stim = array_search(AudiometriaPaciente::estimulo((string) $c['stim']), AudiometriaPaciente::ESTIMULOS, true);
            $trans = array_search($c['trans'], AudiometriaPaciente::TRANSDUCTORES, true);
            $canales[] = [
                'on' => $c['on'],
                'int' => $c['int'],
                'output' => $c['output'] === 'Derecha' ? 0 : 1,
                'trans' => $trans === false ? 0 : $trans,
                'stim' => $stim === false ? 0 : $stim,
            ];
        }
        return [
            'prueba' => $estado['prueba'],
            'freq_idx' => $estado['freq_idx'],
            'instruccion' => $estado['instruccion'],
            'canales' => $canales,
        ];
    }

    /** La foto v2 (Audiometer._estado) pisa el estado reconstruido. */
    private static function aplicarFoto(array $estado, array $foto): array
    {
        if (isset($foto['prueba'])) {
            $estado['prueba'] = (string) $foto['prueba'];
        }
        if (isset($foto['freq'])) {
            $estado = self::ponerFrecuencia($estado, (int) $foto['freq']);
        }
        if (array_key_exists('instruccion', $foto) && !in_array($foto['instruccion'], self::AVISOS, true)) {
            $estado['instruccion'] = $foto['instruccion'];
        }
        foreach ([0, 1] as $c) {
            $fc = $foto['canales'][$c] ?? null;
            if (!is_array($fc)) {
                continue;
            }
            $estado = self::aplicarCanal($estado, $c, $fc);
            $estado['canales'][$c]['on'] = (bool) ($fc['on'] ?? false);
            $estado['canales'][$c]['invertido'] = (bool) ($fc['invertido'] ?? false);
            if (isset($fc['contin'])) {
                $estado['canales'][$c]['contin'] = (string) $fc['contin'];
            }
        }
        return $estado;
    }

    private static function aplicarCanal(array $estado, int $c, array $datos): array
    {
        if (isset($datos['intensity'])) {
            $estado['canales'][$c]['int'] = (int) $datos['intensity'];
        }
        foreach (['stim', 'output', 'trans'] as $k) {
            if (isset($datos[$k])) {
                $estado['canales'][$c][$k] = (string) $datos[$k];
            }
        }
        return $estado;
    }

    /** Una frecuencia fuera de la tabla del motor deja el índice anterior (como response.py). */
    private static function ponerFrecuencia(array $estado, int $hz): array
    {
        if ($hz <= 0) {
            return $estado;
        }
        $estado['freq'] = $hz;
        $idx = array_search($hz, AudiometriaPaciente::FRECUENCIAS, true);
        if ($idx !== false) {
            $estado['freq_idx'] = $idx;
        }
        return $estado;
    }

    private static function esTono(string $stim): bool
    {
        return $stim === 'Tono' || $stim === 'FM';
    }

    /** 0 derecho, 1 izquierdo, null simultáneo. */
    private static function oido(string $output): ?int
    {
        if ($output === 'Derecha') {
            return 0;
        }
        return $output === 'Izquierda' ? 1 : null;
    }

    /** client_ts a segundos, con los milisegundos si los trae. */
    public static function segundos(string $ts): float
    {
        $ms = 0.0;
        if (preg_match('/^(.*)\.(\d{1,6})$/', $ts, $m)) {
            $ts = $m[1];
            $ms = (float) ('0.' . $m[2]);
        }
        $base = strtotime($ts);
        return ($base === false ? 0.0 : (float) $base) + $ms;
    }
}
