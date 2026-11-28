<?php

declare(strict_types=1);

require_once __DIR__ . '/AudiometriaPaciente.php';
require_once __DIR__ . '/AudiometriaRegistro.php';

/**
 * Indicador del deterioro tonal (Bibliografia::TECNICAS T10): Carhart,
 * Rosemberg y STAT, paso por paso.
 *
 * Lee la línea de tiempo que arma AudiometriaRegistro::leer() ('deterioro'):
 * una foto del equipo por evento mientras rige una instrucción de deterioro.
 * De ahí salen las corridas: el tono prendido en un oído y una frecuencia,
 * con cada nivel por el que pasó, cuándo bajó la mano el paciente y el ruido
 * del otro oído. Apagar el tono, cambiar de oído o de frecuencia empieza otra
 * corrida, como en el motor (src/audiometria/response.py).
 *
 * Qué prueba es cada corrida lo dice el motor (audio_deterioro_tonal, desde
 * el 2026-11-19): con "Mano levantada", Rosemberg si partió desde 10 dB
 * sobre el umbral y Carhart si no. Antes de ese registro, la instrucción.
 *
 * Criterios del docente (2026-11-27, docs/decisiones.md "Deterioro tonal"):
 * dos frecuencias contiguas por oído en Carhart y Rosemberg; ruido en el otro
 * oído solo donde el tono cruza; el cronómetro del equipo no se exige (se
 * miden los tiempos, con el reloj que sea); el LDL se mide antes del STAT.
 *
 * Cada error cuenta una vez: una mano que baja y no se sube es un error de
 * subida, no además un final mal hecho.
 */
final class AudiometriaDeterioro
{
    private const OIDOS = ['OD', 'OI'];

    /** Frecuencias de cada prueba (response.py DECAY_TESTS, ROSEMBERG). */
    public const FRECUENCIAS = ['Carhart' => [500, 1000, 2000, 4000], 'Rosemberg' => [500, 1000, 2000, 4000],
        'STAT' => [500, 1000, 2000]];
    /** Clave del caso con el deterioro de cada prueba, [posición de la frecuencia][oído]. */
    private const CLAVE_CASO = ['Carhart' => 'Carhart', 'Rosemberg' => 'Rosemberg', 'STAT' => 'Stat'];

    /** STAT: nivel del protocolo por frecuencia (response.py STAT_LEVEL_DB), ±5 dB. */
    public const STAT_NIVEL = [500 => 100, 1000 => 105, 2000 => 100];
    private const STAT_TOL = 5;
    /** STAT: ruido blanco en el otro oído; el motor no cronometra con menos de 90. */
    public const STAT_RUIDO = [90, 95];
    /** STAT: desde este deterioro el oído no sostiene el tono a nivel (STAT_POSITIVO_DB). */
    private const STAT_POSITIVO_DB = 30;

    /** El minuto, con la holgura de quien mira el reloj (como la inhibición residual). */
    public const MINUTO_S = 55;
    /** El Rosemberg corta al minuto total: pasado esto ya no es "un minuto". */
    public const ROSEMBERG_MAX_S = 75;
    /** Nivel de partida sobre el umbral: Carhart en el umbral, Rosemberg a 10 dB. */
    public const CARHART_SL = [0, 5];
    public const ROSEMBERG_SL = [10, 15];
    private const PASO_DB = 5;
    /** Salida máxima del audiómetro (response.py MAX_OUTPUT_DB). */
    private const TECHO_DB = 120;
    /**
     * Corridas más cortas y sin que el paciente baje la mano son arranques
     * (prender y apagar, o el motor que no la tomó), no pruebas.
     */
    private const MIN_CORRIDA_S = 5.0;
    /**
     * Cortar el tono cuando baja la mano y volver a prenderlo más arriba
     * dentro de este tiempo es la misma prueba con una subida mal hecha
     * ("sin cortar el tono"), no una corrida nueva.
     */
    private const CORTE_S = 45.0;
    /**
     * El ruido que se prende recién después del tono o se apaga justo antes
     * de cortarlo: esos segundos de las puntas no cuentan.
     */
    private const PUNTAS_S = 3.0;

    /**
     * $registro: AudiometriaRegistro::leer(); $umbralesAlumno: los umbrales
     * aéreos que obtuvo el alumno (sección 'aereos' -> 'umbrales'), para el
     * nivel de partida en dB SL como lo vería él.
     *
     * Devuelve la sección ('reglas', 'observaciones', 'hecha', 'resultado')
     * o null si no hubo deterioro tonal. Null también en los registros
     * reconstruidos: sin la mano del paciente no se sabe cuándo la bajó.
     */
    public static function evaluar(array $registro, array $caso, array $umbralesAlumno = []): ?array
    {
        if (!empty($registro['reconstruido'])) {
            return null;
        }
        $todas = self::encadenar(array_values(array_filter(self::corridas($registro['deterioro']['eventos'] ?? []),
            static function ($c) { return $c['t_off'] - $c['t_on'] >= self::MIN_CORRIDA_S || self::bajoLaMano($c); })));
        if ($todas === []) {
            return null;
        }
        $paciente = new AudiometriaPaciente($caso);
        $obs = [];
        $corridas = [];
        $fuera = [];
        $osea = [];
        foreach ($todas as $c) {
            if ($c['trans'] !== 'Aerea') {
                $osea[] = self::etiqueta($c);
                continue;
            }
            if (!in_array($c['freq'], self::FRECUENCIAS[$c['prueba']], true)) {
                $fuera[$c['prueba']][] = self::etiqueta($c);
                continue;
            }
            $corridas[] = self::analizar($c, $paciente, $caso, $umbralesAlumno);
        }
        foreach ($fuera as $prueba => $etqs) {
            $f = self::FRECUENCIAS[$prueba];
            $obs[] = sprintf('El %s se hace de %s a %s: no cuenta %s.', $prueba, self::hz($f[0]), self::hz(end($f)), self::lista(array_unique($etqs)));
        }
        if ($osea) {
            $obs[] = 'El deterioro tonal va por vía aérea: no cuenta ' . self::lista(array_unique($osea)) . '.';
        }
        if ($corridas === []) {
            return $obs === [] ? null : ['reglas' => [], 'observaciones' => $obs, 'hecha' => true];
        }

        $cr = array_values(array_filter($corridas, static function ($c) { return $c['prueba'] !== 'STAT'; }));
        $stat = array_values(array_filter($corridas, static function ($c) { return $c['prueba'] === 'STAT'; }));
        $reglas = array_merge(
            self::continuo($corridas),
            $cr ? self::carhartRosemberg($cr) : [],
            $stat ? self::stat($stat, $registro['presentaciones'] ?? []) : []
        );
        return ['reglas' => $reglas, 'observaciones' => $obs, 'hecha' => true, 'resultado' => self::resultado($corridas)];
    }

    // ---- Corridas -------------------------------------------------------------

    /**
     * Las corridas de la línea de tiempo, en orden: ['prueba', 'deducida'
     * (lo dijo el motor), 'oido', 'freq', 'trans', 't_on', 't_off',
     * 'niveles' => [[t, dB]], 'manos' => [[t, bool]], 'ruidos' => [[t,
     * ?['stim', 'int', 'oido']]], 'contin' => [lo que se vio], 'inicio_sl'].
     */
    public static function corridas(array $eventos, array $instrucciones = AudiometriaRegistro::INSTR_DETERIORO): array
    {
        $out = [];
        $abierta = null;
        $cerrar = static function (float $t) use (&$abierta, &$out): void {
            if ($abierta !== null) {
                $abierta['t_off'] = $t;
                $out[] = $abierta;
                $abierta = null;
            }
        };
        $ultimoT = null;
        foreach ($eventos as $e) {
            $t = (float) $e['t'];
            $ultimoT = $t;
            if (!in_array($e['instruccion'], $instrucciones, true) && $e['accion'] !== 'audio_deterioro_tonal') {
                $cerrar($t);
                continue;
            }
            $tono = self::canalTono($e['canales']);
            $clave = $tono === null ? null
                : [$tono, self::oido((string) $e['canales'][$tono]['output']), (int) $e['freq'], (string) $e['canales'][$tono]['trans']];
            if ($abierta !== null && $abierta['_clave'] !== $clave) {
                $cerrar($t);
            }
            if ($clave === null || $clave[1] === null) {
                continue;
            }
            $canal = $e['canales'][$tono];
            $ruido = self::ruido($e['canales'][1 - $tono]);
            if ($abierta === null) {
                $abierta = [
                    '_clave' => $clave,
                    'prueba' => self::pruebaDeInstruccion((string) $e['instruccion']),
                    'deducida' => false,
                    'oido' => $clave[1],
                    'freq' => $clave[2],
                    'trans' => $clave[3],
                    't_on' => $t,
                    't_off' => $t,
                    'niveles' => [[$t, (int) $canal['int']]],
                    'manos' => [[$t, (bool) $e['mano']]],
                    'ruidos' => [[$t, $ruido]],
                    'contin' => [],
                    'inicio_sl' => null,
                ];
            }
            if ($e['accion'] === 'audio_deterioro_tonal' && !$abierta['deducida']) {
                $p = $e['p'];
                if (($p['oido'] ?? null) === self::OIDOS[$abierta['oido']] && (int) ($p['freq'] ?? 0) === $abierta['freq']
                    && in_array($p['prueba'] ?? null, ['Carhart', 'Rosemberg'], true)) {
                    $abierta['prueba'] = (string) $p['prueba'];
                    $abierta['deducida'] = true;
                    $abierta['inicio_sl'] = isset($p['inicio_sl']) ? (int) $p['inicio_sl'] : null;
                }
            }
            $ultNivel = end($abierta['niveles']);
            if ((int) $canal['int'] !== $ultNivel[1]) {
                $abierta['niveles'][] = [$t, (int) $canal['int']];
            }
            $ultMano = end($abierta['manos']);
            if ((bool) $e['mano'] !== $ultMano[1]) {
                $abierta['manos'][] = [$t, (bool) $e['mano']];
            }
            $ultRuido = end($abierta['ruidos']);
            if ($ruido !== $ultRuido[1]) {
                $abierta['ruidos'][] = [$t, $ruido];
            }
            if (!empty($canal['contin']) && !in_array($canal['contin'], $abierta['contin'], true)) {
                $abierta['contin'][] = (string) $canal['contin'];
            }
        }
        if ($ultimoT !== null) {
            $cerrar($ultimoT);
        }
        foreach ($out as &$c) {
            unset($c['_clave']);
        }
        unset($c);
        return $out;
    }

    /**
     * Une la corrida que terminó con la mano abajo con la siguiente, si es
     * la misma prueba, oído y frecuencia, parte más arriba y se prende
     * dentro de CORTE_S: el alumno cortó el tono para subir. La subida queda
     * marcada (tercer elemento del nivel) y la partida es la de la primera.
     */
    public static function encadenar(array $corridas): array
    {
        $out = [];
        foreach ($corridas as $c) {
            $prev = $out ? $out[count($out) - 1] : null;
            if ($prev !== null && $prev['prueba'] === $c['prueba'] && $prev['oido'] === $c['oido'] && $prev['freq'] === $c['freq']
                && $prev['trans'] === $c['trans'] && $c['t_on'] - $prev['t_off'] <= self::CORTE_S
                && $c['niveles'][0][1] > end($prev['niveles'])[1] && self::terminoAbajo($prev)) {
                $c['niveles'][0][2] = true;
                $prev['niveles'] = array_merge($prev['niveles'], $c['niveles']);
                $prev['manos'] = array_merge($prev['manos'], $c['manos']);
                $prev['ruidos'] = array_merge($prev['ruidos'], $c['ruidos']);
                $prev['contin'] = array_values(array_unique(array_merge($prev['contin'], $c['contin'])));
                $prev['t_off'] = $c['t_off'];
                $out[count($out) - 1] = $prev;
                continue;
            }
            $out[] = $c;
        }
        return $out;
    }

    /** Los ruidos de la corrida sin los cambios de las puntas (PUNTAS_S). */
    private static function ruidosSinPuntas(array $c): array
    {
        $rs = $c['ruidos'];
        $out = [];
        foreach ($rs as $i => [$t, $r]) {
            if ($i > 0 && $t > $c['t_off'] - self::PUNTAS_S) {
                continue;
            }
            // el estado del arranque lo reemplaza un cambio de los primeros segundos
            if ($i === 0 && isset($rs[1]) && $rs[1][0] <= $c['t_on'] + self::PUNTAS_S) {
                continue;
            }
            $out[] = [$t, $r];
        }
        return $out ?: [$rs[0]];
    }

    /** La mano bajó alguna vez con el tono prendido. */
    private static function bajoLaMano(array $c): bool
    {
        for ($i = 1; $i < count($c['manos']); $i++) {
            if ($c['manos'][$i - 1][1] && !$c['manos'][$i][1]) {
                return true;
            }
        }
        return false;
    }

    /** La mano bajó con el tono prendido, después del último cambio de nivel. */
    private static function terminoAbajo(array $c): bool
    {
        $desde = end($c['niveles'])[0];
        for ($i = 1; $i < count($c['manos']); $i++) {
            if ($c['manos'][$i - 1][1] && !$c['manos'][$i][1] && $c['manos'][$i][0] >= $desde) {
                return true;
            }
        }
        return false;
    }

    /** El canal con el tono: uno solo prendido con tono (dos tonos es otra prueba). */
    private static function canalTono(array $canales): ?int
    {
        $tonos = [];
        foreach ([0, 1] as $c) {
            $stim = AudiometriaPaciente::estimulo((string) ($canales[$c]['stim'] ?? ''));
            if (!empty($canales[$c]['on']) && ($stim === 'Tono' || $stim === 'FM')) {
                $tonos[] = $c;
            }
        }
        return count($tonos) === 1 ? $tonos[0] : null;
    }

    /** El ruido del otro canal, o null si no suena ruido. */
    private static function ruido(array $canal): ?array
    {
        $stim = AudiometriaPaciente::estimulo((string) ($canal['stim'] ?? ''));
        if (empty($canal['on']) || !in_array($stim, ['Narrow Band Noise', 'White Noise', 'Speech Noise', 'Pink Noise'], true)) {
            return null;
        }
        return ['stim' => $stim, 'int' => (int) $canal['int'], 'oido' => self::oido((string) $canal['output'])];
    }

    private static function pruebaDeInstruccion(string $instr): string
    {
        if ($instr === 'ruido_blanco_contralateral') {
            return 'STAT';
        }
        if ($instr === 'cambie_de_volumen') {
            return 'SISI';
        }
        return $instr === 'rosemberg_bilateral' ? 'Rosemberg' : 'Carhart';
    }

    /**
     * Lo que se mide de una corrida: nivel de partida en dB SL, cada subida
     * (si fue de 5 dB y después de que bajara la mano), las veces que bajó
     * la mano sin que se subiera, cuánto oyó el último nivel y el techo.
     */
    private static function analizar(array $c, AudiometriaPaciente $paciente, array $caso, array $umbralesAlumno): array
    {
        $f = (int) array_search($c['freq'], AudiometriaPaciente::FRECUENCIAS, true);
        $o = (int) $c['oido'];
        $c['f'] = $f;
        $c['ruidos'] = self::ruidosSinPuntas($c);
        $c['_paciente'] = $paciente;
        $c['_caso'] = $caso;
        $c['umbral_real'] = $paciente->umbralReal('aerea', $f, $o);
        $c['umbral_alumno'] = self::umbralAlumno($umbralesAlumno, $o, $c['freq']);
        $inicio = $c['niveles'][0][1];
        $c['sl'] = $inicio - ($c['umbral_alumno'] ?? $c['umbral_real']);
        $ldl = $caso['LDL'][$f][$o] ?? null;
        $c['ldl'] = is_numeric($ldl) ? (int) $ldl : null;
        $c['techo'] = min(self::TECHO_DB, $c['ldl'] ?? self::TECHO_DB);

        $bajadas = [];
        for ($i = 1; $i < count($c['manos']); $i++) {
            if ($c['manos'][$i - 1][1] && !$c['manos'][$i][1]) {
                $bajadas[] = $c['manos'][$i][0];
            }
        }
        $subidas = [];
        $usadas = [];
        for ($i = 1; $i < count($c['niveles']); $i++) {
            [$t0, $de] = $c['niveles'][$i - 1];
            [$t1, $a] = $c['niveles'][$i];
            $bajo = null;
            foreach ($bajadas as $k => $tb) {
                if ($tb >= $t0 && $tb <= $t1 && !isset($usadas[$k])) {
                    $bajo = $k;
                }
            }
            if ($bajo !== null) {
                $usadas[$bajo] = true;
            }
            $corte = !empty($c['niveles'][$i][2]);
            $subidas[] = ['de' => $de, 'a' => $a, 'ok' => $a - $de === self::PASO_DB && $bajo !== null && !$corte,
                'bajo' => $bajo !== null, 'corte' => $corte];
        }
        $final = end($c['niveles']);
        // bajó la mano y no se subió: salvo en el techo, ahí no hay más
        $sinSubir = [];
        foreach ($bajadas as $k => $tb) {
            if (!isset($usadas[$k])) {
                $nivel = $c['niveles'][0][1];
                foreach ($c['niveles'] as [$tn, $dn]) {
                    if ($tn <= $tb) {
                        $nivel = $dn;
                    }
                }
                if ($nivel < $c['techo']) {
                    $sinSubir[] = $nivel;
                }
            }
        }
        $c['subidas'] = $subidas;
        $c['sin_subir'] = array_values(array_unique($sinSubir));
        $c['final'] = $final[1];
        $c['en_final'] = $c['t_off'] - $final[0];
        $c['total'] = $c['t_off'] - $c['t_on'];
        $c['bajo_al_final'] = $bajadas !== [] && end($bajadas) > $final[0];
        $c['t_bajo'] = $bajadas !== [] ? end($bajadas) - $c['t_on'] : null;
        $c['mano_al_cortar'] = end($c['manos'])[1];
        return $c;
    }

    // ---- Reglas ---------------------------------------------------------------

    /** El tono va continuo: pulsado o alternado, el motor no cronometra. */
    private static function continuo(array $corridas): array
    {
        $conDato = array_values(array_filter($corridas, static function ($c) { return $c['contin'] !== []; }));
        if ($conDato === []) {
            return [];
        }
        $mal = [];
        foreach ($conDato as $c) {
            if (array_diff($c['contin'], ['Continuo']) !== []) {
                $mal[] = [self::etiqueta($c), self::etiqueta($c) . ' (' . mb_strtolower(implode(', ', array_diff($c['contin'], ['Continuo']))) . ')'];
            }
        }
        return [[
            'texto' => 'Deterioro tonal: el tono va continuo.',
            'cumple' => $mal === [],
            'logro' => (count($conDato) - count($mal)) / count($conDato),
            'detalle' => $mal === [] ? 'Tono continuo en todas las corridas.' : 'No fue continuo en ' . self::agrupar($mal) . ': así el motor no cronometra.',
        ]];
    }

    private static function carhartRosemberg(array $cr): array
    {
        $reglas = [];
        foreach (['Carhart' => self::CARHART_SL, 'Rosemberg' => self::ROSEMBERG_SL] as $prueba => [$lo, $hi]) {
            $de = array_values(array_filter($cr, static function ($c) use ($prueba) { return $c['prueba'] === $prueba; }));
            if ($de === []) {
                continue;
            }
            $mal = [];
            foreach ($de as $c) {
                if ($c['sl'] < $lo || $c['sl'] > $hi) {
                    $mal[] = [self::etiqueta($c), sprintf('%s (partió en %d dB HL, %d dB %s %s)', self::etiqueta($c), $c['niveles'][0][1], abs($c['sl']),
                        $c['sl'] < 0 ? 'bajo' : 'sobre', $c['umbral_alumno'] !== null ? 'su umbral' : 'el umbral')];
                }
            }
            $reglas[] = [
                'texto' => $prueba === 'Carhart' ? 'El Carhart parte en el umbral del oído (hasta 5 dB sobre él).'
                    : 'El Rosemberg parte 10 dB sobre el umbral del oído.',
                'cumple' => $mal === [],
                'logro' => (count($de) - count($mal)) / count($de),
                'detalle' => $mal === [] ? 'Partió bien en ' . self::etiquetas($de) . '.'
                    : 'Partió fuera de nivel en ' . self::agrupar($mal) . '.',
            ];
        }

        // subidas: de a 5 dB y solo después de que bajara la mano; una mano
        // que baja sin que se suba es una subida que faltó
        $n = 0;
        $malas = 0;
        $tipos = [];   // etiqueta => [tipo => veces]
        $ejemplo = []; // etiqueta => primera falla, con sus dB
        foreach ($cr as $c) {
            $etq = self::etiqueta($c);
            foreach ($c['subidas'] as $s) {
                $n++;
                if ($s['ok']) {
                    continue;
                }
                $malas++;
                if ($s['a'] < $s['de']) {
                    $tipo = 'bajó el tono';
                } elseif ($s['a'] - $s['de'] !== self::PASO_DB) {
                    $tipo = 'subió más de 5 dB';
                } elseif ($s['corte']) {
                    $tipo = 'cortó el tono para subir';
                } else {
                    $tipo = 'subió sin que bajara la mano';
                }
                $tipos[$etq][$tipo] = ($tipos[$etq][$tipo] ?? 0) + 1;
                $ejemplo[$etq][$tipo] = $ejemplo[$etq][$tipo] ?? sprintf('de %d a %d dB', $s['de'], $s['a']);
            }
            foreach ($c['sin_subir'] as $nivel) {
                $n++;
                $malas++;
                $tipo = 'bajó la mano y no se subió';
                $tipos[$etq][$tipo] = ($tipos[$etq][$tipo] ?? 0) + 1;
                $ejemplo[$etq][$tipo] = $ejemplo[$etq][$tipo] ?? sprintf('en %d dB', $nivel);
            }
        }
        if ($n > 0) {
            $txt = [];
            foreach ($tipos as $etq => $ts) {
                $ej = $ejemplo[$etq];
                $txt[] = $etq . ': ' . self::lista(array_map(static function ($t, $v) use ($ej) {
                    return $t . ($v > 1 ? " ({$v} veces, la primera {$ej[$t]})" : " ({$ej[$t]})");
                }, array_keys($ts), $ts));
            }
            $reglas[] = [
                'texto' => 'Deterioro tonal: se sube de a 5 dB, sin cortar el tono y solo cuando el paciente baja la mano.',
                'cumple' => $malas === 0,
                'logro' => ($n - $malas) / $n,
                'detalle' => $malas === 0 ? sprintf('%d de %d subidas bien hechas.', $n, $n) : implode('; ', $txt) . '.',
            ];
        }

        // el final: Carhart, un minuto entero en un nivel; Rosemberg, un minuto total
        $car = array_values(array_filter($cr, static function ($c) { return $c['prueba'] === 'Carhart'; }));
        if ($car) {
            $mal = [];
            foreach ($car as $c) {
                if (!$c['bajo_al_final'] && $c['en_final'] < self::MINUTO_S) {
                    $mal[] = [self::etiqueta($c), sprintf('%s (cortó a los %d s en %d dB, con la mano arriba)', self::etiqueta($c), (int) $c['en_final'], $c['final'])];
                }
            }
            $reglas[] = [
                'texto' => 'El Carhart termina cuando el paciente oye un minuto entero en un nivel.',
                'cumple' => $mal === [],
                'logro' => (count($car) - count($mal)) / count($car),
                'detalle' => $mal === [] ? 'Llegó al minuto (o al techo) en ' . self::etiquetas($car) . '.'
                    : 'Cortó antes del minuto en ' . self::agrupar($mal) . '.',
            ];
        }
        $ros = array_values(array_filter($cr, static function ($c) { return $c['prueba'] === 'Rosemberg'; }));
        if ($ros) {
            $mal = [];
            foreach ($ros as $c) {
                if ($c['total'] < self::MINUTO_S && !($c['bajo_al_final'] && $c['final'] >= $c['techo'])) {
                    $mal[] = [self::etiqueta($c), sprintf('%s (cortó a los %d s)', self::etiqueta($c), (int) $c['total'])];
                } elseif ($c['total'] > self::ROSEMBERG_MAX_S) {
                    $mal[] = [self::etiqueta($c), sprintf('%s (siguió %d s)', self::etiqueta($c), (int) $c['total'])];
                }
            }
            $reglas[] = [
                'texto' => 'El Rosemberg dura un minuto en total, desde que se prende el tono.',
                'cumple' => $mal === [],
                'logro' => (count($ros) - count($mal)) / count($ros),
                'detalle' => $mal === [] ? 'Un minuto en ' . self::etiquetas($ros) . '.'
                    : 'Fuera del minuto en ' . self::agrupar($mal) . '.',
            ];
        }

        $reglas = array_merge($reglas, self::enmascaramiento($cr));

        // dos frecuencias contiguas por oído en cada prueba
        $porOido = [];
        foreach ($cr as $c) {
            $porOido[$c['prueba'] . ' ' . self::OIDOS[$c['oido']]][$c['freq']] = true;
        }
        ksort($porOido);
        $logros = [];
        $txt = [];
        foreach ($porOido as $quien => $fs) {
            $fs = array_keys($fs);
            sort($fs);
            [$prueba] = explode(' ', $quien);
            $orden = self::FRECUENCIAS[$prueba];
            $contiguas = false;
            for ($i = 0; $i + 1 < count($orden); $i++) {
                if (in_array($orden[$i], $fs, true) && in_array($orden[$i + 1], $fs, true)) {
                    $contiguas = true;
                }
            }
            $logros[] = $contiguas ? 1.0 : 0.5;
            $txt[] = $quien . ': ' . (count($fs) === 1 ? 'solo ' : '') . self::lista(array_map([self::class, 'hz'], $fs))
                . (count($fs) > 1 && !$contiguas ? ' (no contiguas)' : '');
        }
        $reglas[] = [
            'texto' => 'El Carhart y el Rosemberg se hacen en dos frecuencias contiguas de cada oído (500 Hz a 4 kHz).',
            'cumple' => min($logros) === 1.0,
            'logro' => array_sum($logros) / count($logros),
            'detalle' => implode('; ', $txt) . '.',
        ];
        return $reglas;
    }

    /**
     * Ruido en el otro oído donde el tono cruza: el nivel menos la
     * atenuación interaural alcanza la ósea del otro oído. El ruido va entre
     * el mínimo (para ese nivel de tono) y el máximo (sobre-enmascarado),
     * como en los umbrales (T04). Si la meseta se cierra, el nivel no se
     * juzga.
     */
    private static function enmascaramiento(array $cr): array
    {
        $pedia = 0;
        $faltan = [];
        $conRuido = 0;
        $fuera = [];
        $fueraDoc = [];
        $sobra = [];
        foreach ($cr as $c) {
            $o = (int) $c['oido'];
            $cruzo = false;
            $falto = false;
            $malNivel = null;
            $huboRuido = false;
            foreach (self::tramos($c) as [$nivel, $ruidos]) {
                $m0 = self::meseta($c, null);
                if ($nivel < $m0['cruce']) {
                    continue;
                }
                $cruzo = true;
                foreach ($ruidos as $r) {
                    if ($r === null || $r['oido'] !== 1 - $o) {
                        $falto = true;
                        continue;
                    }
                    $huboRuido = true;
                    $m = self::meseta($c, $r['stim']);
                    $min = $m['minimo'] + ($nivel - $m['real']);
                    if ($min > $m['maximo']) {
                        continue;
                    }
                    if ($r['int'] < $min || $r['int'] > $m['maximo']) {
                        $malNivel = $malNivel ?? sprintf('%s: tono %d dB, ruido %d dB, meseta %d a %d dB', self::etiqueta($c), $nivel, $r['int'], $min, $m['maximo']);
                        $fuera[self::etiqueta($c)] = $r['int'] < $min ? 'bajo el mínimo' : 'sobre el máximo';
                    }
                }
            }
            if ($cruzo) {
                $pedia++;
                if ($falto) {
                    $faltan[] = self::etiqueta($c);
                }
                if ($huboRuido) {
                    $conRuido++;
                    if ($malNivel !== null) {
                        $fueraDoc[] = $malNivel;
                    }
                }
            } else {
                foreach ($c['ruidos'] as [, $r]) {
                    if ($r !== null && $r['oido'] === 1 - $o) {
                        $sobra[self::etiqueta($c)] = true;
                    }
                }
            }
        }
        $reglas = [];
        if ($pedia > 0) {
            $reglas[] = [
                'texto' => 'Deterioro tonal: se enmascara donde el tono cruza al otro oído.',
                'cumple' => $faltan === [],
                'logro' => ($pedia - count($faltan)) / $pedia,
                'detalle' => $faltan === [] ? 'Hubo ruido en el otro oído donde el tono cruzaba.'
                    : 'Faltó ruido en el otro oído en ' . self::agrupar(array_map(static function ($e) { return [$e, $e]; }, $faltan)) . ': lo que respondió puede ser del otro oído.',
            ];
        }
        if ($conRuido > 0) {
            $reglas[] = [
                'texto' => 'Deterioro tonal: el ruido queda entre el mínimo y el máximo.',
                'cumple' => $fuera === [],
                'logro' => ($conRuido - count($fuera)) / $conRuido,
                'detalle' => $fuera === [] ? 'El ruido quedó en la meseta.'
                    : 'Fuera de la meseta en ' . self::lista(array_map(static function ($k, $v) { return $k . ' (' . $v . ')'; }, array_keys($fuera), $fuera)) . '.',
                'detalle_docente' => implode('; ', $fueraDoc),
            ];
        }
        return $reglas;
    }

    /** [nivel del tono, ruidos que sonaron mientras estuvo en ese nivel] de una corrida. */
    private static function tramos(array $c): array
    {
        $out = [];
        $n = count($c['niveles']);
        for ($i = 0; $i < $n; $i++) {
            [$t0, $nivel] = $c['niveles'][$i];
            $t1 = $i + 1 < $n ? $c['niveles'][$i + 1][0] : $c['t_off'];
            $ruidos = [];
            $previo = null;
            foreach ($c['ruidos'] as [$tr, $r]) {
                if ($tr <= $t0) {
                    $previo = [$r];
                } elseif ($tr < $t1) {
                    $ruidos[] = $r;
                }
            }
            $out[] = [$nivel, array_merge($previo ?? [null], $ruidos)];
        }
        return $out;
    }

    private static function meseta(array $c, ?string $stim): array
    {
        $idx = $stim === null ? false : array_search($stim, AudiometriaPaciente::ESTIMULOS, true);
        $ce = $idx === false ? 0 : (AudiometriaPaciente::CE_TONAL[$idx] ?? 0);
        return $c['_paciente']->rangoEnmascaramiento('aerea', $c['f'], (int) $c['oido'], 1 - (int) $c['oido'], $ce);
    }

    private static function stat(array $stat, array $presentaciones): array
    {
        $reglas = [];
        $mal = [];
        foreach ($stat as $c) {
            $obj = self::STAT_NIVEL[$c['freq']];
            $niveles = array_unique(array_column($c['niveles'], 1));
            $fueraNivel = array_filter($niveles, static function ($n) use ($obj) { return abs($n - $obj) > self::STAT_TOL; });
            if ($fueraNivel) {
                $mal[] = [self::etiqueta($c), sprintf('%s (%s dB HL)', self::etiqueta($c), implode(', ', $niveles))];
            }
        }
        $reglas[] = [
            'texto' => 'El STAT va a 100 dB HL (105 en 1 kHz), sin subir ni bajar.',
            'cumple' => $mal === [],
            'logro' => (count($stat) - count($mal)) / count($stat),
            'detalle' => $mal === [] ? 'A nivel en ' . self::etiquetas($stat) . '.'
                : 'Fuera del nivel en ' . self::agrupar($mal) . ': el motor no cronometra y la prueba no da resultado.',
        ];

        $mal = [];
        foreach ($stat as $c) {
            $malos = [];
            foreach ($c['ruidos'] as [, $r]) {
                if ($r === null || $r['oido'] !== 1 - (int) $c['oido']) {
                    $malos[] = 'sin ruido en el otro oído';
                } elseif ($r['stim'] !== 'White Noise') {
                    $malos[] = 'ruido ' . $r['stim'];
                } elseif ($r['int'] < self::STAT_RUIDO[0] || $r['int'] > self::STAT_RUIDO[1]) {
                    $malos[] = 'ruido a ' . $r['int'] . ' dB';
                }
            }
            if ($malos) {
                $mal[] = [self::etiqueta($c), self::etiqueta($c) . ' (' . implode(', ', array_unique($malos)) . ')'];
            }
        }
        $reglas[] = [
            'texto' => 'En el STAT, ruido blanco a 90 dB en el otro oído durante todo el minuto.',
            'cumple' => $mal === [],
            'logro' => (count($stat) - count($mal)) / count($stat),
            'detalle' => $mal === [] ? 'Ruido blanco a nivel en todas las corridas.' : self::agrupar($mal) . '.',
        ];

        // el LDL antes, en esa frecuencia y oído; y no hacerlo donde el LDL no deja
        $mal = [];
        $sinMargen = [];
        foreach ($stat as $c) {
            $antes = false;
            foreach ($presentaciones as $x) {
                if (($x['instruccion'] ?? null) === 'pitos_fuertes' && $x['oido'] === $c['oido'] && (int) $x['freq'] === $c['freq']
                    && $x['t_on'] < $c['t_on']) {
                    $antes = true;
                    break;
                }
            }
            if (!$antes) {
                $mal[] = [self::etiqueta($c), self::etiqueta($c)];
            }
            if ($c['ldl'] !== null && $c['ldl'] <= self::STAT_NIVEL[$c['freq']]) {
                $sinMargen[] = [self::etiqueta($c), sprintf('%s (LDL %d dB HL)', self::etiqueta($c), $c['ldl'])];
            }
        }
        $reglas[] = [
            'texto' => 'Antes del STAT se mide el LDL en esa frecuencia y oído.',
            'cumple' => $mal === [],
            'logro' => (count($stat) - count($mal)) / count($stat),
            'detalle' => $mal === [] ? 'Midió el LDL antes en cada corrida.' : 'Sin LDL previo en ' . self::agrupar($mal) . '.',
        ];
        if ($sinMargen) {
            $reglas[] = [
                'texto' => 'El STAT no se hace donde el LDL llega al nivel de la prueba.',
                'cumple' => false,
                'logro' => (count($stat) - count($sinMargen)) / count($stat),
                'detalle' => 'Se hizo con el LDL al nivel del STAT o bajo él en ' . self::agrupar($sinMargen) . ': le molesta y no da resultado.',
            ];
        }

        $mal = [];
        foreach ($stat as $c) {
            if (!$c['bajo_al_final'] && $c['total'] < self::MINUTO_S) {
                $mal[] = [self::etiqueta($c), sprintf('%s (cortó a los %d s con la mano arriba)', self::etiqueta($c), (int) $c['total'])];
            }
        }
        $reglas[] = [
            'texto' => 'El STAT dura un minuto, o hasta que el paciente baja la mano.',
            'cumple' => $mal === [],
            'logro' => (count($stat) - count($mal)) / count($stat),
            'detalle' => $mal === [] ? 'Completo en ' . self::etiquetas($stat) . '.'
                : 'Cortó antes en ' . self::agrupar($mal) . '.',
        ];

        // 500, 1000 y 2000 Hz en cada oído, salvo donde el LDL no deja
        $porOido = [];
        foreach ($stat as $c) {
            $porOido[$c['oido']][$c['freq']] = true;
        }
        $logros = [];
        $txt = [];
        ksort($porOido);
        foreach ($porOido as $o => $fs) {
            $posibles = [];
            foreach (array_keys(self::STAT_NIVEL) as $hz) {
                $l = self::ldlDe($stat, $o, $hz);
                if ($l === null || $l > self::STAT_NIVEL[$hz]) {
                    $posibles[] = $hz;
                }
            }
            if ($posibles === []) {
                continue;
            }
            $hechas = array_values(array_intersect($posibles, array_keys($fs)));
            $logros[] = (float) count($hechas) / count($posibles);
            $faltan = array_diff($posibles, $hechas);
            $txt[] = self::OIDOS[$o] . ': ' . ($faltan === [] ? 'completo' : 'faltó ' . self::lista(array_map([self::class, 'hz'], $faltan)));
        }
        if ($logros) {
            $reglas[] = [
                'texto' => 'El STAT se hace en 500 Hz, 1 kHz y 2 kHz en cada oído evaluado.',
                'cumple' => min($logros) === 1.0,
                'logro' => array_sum($logros) / count($logros),
                'detalle' => implode('; ', $txt) . '.',
            ];
        }
        return $reglas;
    }

    /** El LDL real de ese oído y frecuencia, si alguna corrida lo trae. */
    private static function ldlDe(array $corridas, int $o, int $hz): ?int
    {
        foreach ($corridas as $c) {
            if ($c['oido'] === $o && $c['freq'] === $hz) {
                return $c['ldl'];
            }
        }
        return null;
    }

    // ---- Lo que debería anotar ------------------------------------------------

    /**
     * Por prueba, oído y frecuencia (la última corrida): lo que salió según
     * la mano del paciente, y al lado (solo el docente) el deterioro del
     * caso. El alumno lo anota por escrito y eso no llega acá.
     */
    private static function resultado(array $corridas): array
    {
        // la última corrida de cada prueba, oído y frecuencia; si las de
        // antes terminaron con la mano abajo (se cortó para subir, con una
        // pausa larga), los dB subidos se cuentan desde la primera
        $ultimas = [];
        foreach ($corridas as $c) {
            $k = $c['prueba'] . '|' . $c['oido'] . '|' . $c['freq'];
            if (isset($ultimas[$k]) && $ultimas[$k]['bajo_al_final'] && $c['niveles'][0][1] > $ultimas[$k]['final']) {
                $c['niveles'][0][1] = $ultimas[$k]['niveles'][0][1];
            }
            $ultimas[$k] = $c;
        }
        $filas = [];
        foreach ($ultimas as $c) {
            $filas[] = ['parte' => $c['prueba'] . ' ' . self::etiqueta($c), 'anotar' => self::anotar($c), 'paciente' => self::delCaso($c)];
        }
        return $filas;
    }

    private static function anotar(array $c): string
    {
        $subio = $c['final'] - $c['niveles'][0][1];
        $invalida = self::invalida($c);
        if ($invalida !== null) {
            return 'Sin resultado: ' . $invalida . '.';
        }
        if ($c['prueba'] === 'STAT') {
            if ($c['bajo_al_final']) {
                return sprintf('Positivo: bajó la mano a los %d s, antes del minuto.', (int) round((float) $c['t_bajo']));
            }
            return $c['total'] >= self::MINUTO_S ? 'Negativo: oyó el minuto completo.' : 'Sin resultado: se cortó antes del minuto.';
        }
        if ($c['prueba'] === 'Carhart') {
            if (!$c['bajo_al_final'] && $c['en_final'] >= self::MINUTO_S) {
                return sprintf('Subió %d dB (de %d a %d dB HL) hasta oír el minuto.', $subio, $c['niveles'][0][1], $c['final']);
            }
            if ($c['bajo_al_final'] && $c['final'] >= $c['techo']) {
                return sprintf('Llegó al techo (%d dB HL) sin oír el minuto: deterioro de %d dB o más.', $c['final'], $subio);
            }
            return 'Sin resultado: la prueba no terminó.';
        }
        if ($c['total'] >= self::MINUTO_S || ($c['bajo_al_final'] && $c['final'] >= $c['techo'])) {
            return sprintf('Subió %d dB en el minuto (de %d a %d dB HL).', $subio, $c['niveles'][0][1], $c['final']);
        }
        return 'Sin resultado: se cortó antes del minuto.';
    }

    /**
     * Por qué el motor no cronometró esa corrida, o null: tono no continuo;
     * en el STAT, fuera del nivel o sin ruido blanco desde 90 dB en el otro
     * oído. Lo que haya hecho la mano ahí no es un resultado.
     */
    private static function invalida(array $c): ?string
    {
        if (array_diff($c['contin'], ['Continuo']) !== []) {
            return 'el tono no fue continuo';
        }
        if ($c['prueba'] !== 'STAT') {
            return null;
        }
        foreach ($c['niveles'] as [, $n]) {
            if (abs($n - self::STAT_NIVEL[$c['freq']]) > self::STAT_TOL) {
                return sprintf('el STAT se dio a %d dB HL, fuera del nivel de la prueba', $n);
            }
        }
        foreach ($c['ruidos'] as [, $r]) {
            if ($r === null || $r['oido'] !== 1 - (int) $c['oido'] || $r['stim'] !== 'White Noise' || $r['int'] < self::STAT_RUIDO[0]) {
                return 'sin ruido blanco desde 90 dB en el otro oído el STAT no se cronometra';
            }
        }
        return null;
    }

    private static function delCaso(array $c): string
    {
        $total = self::verdad($c);
        if ($total === null) {
            return '—';
        }
        if ($c['prueba'] === 'STAT') {
            $positivo = $total >= self::STAT_POSITIVO_DB || self::STAT_NIVEL[$c['freq']] - $c['umbral_real'] < $total;
            return ($positivo ? 'Positivo' : 'Negativo') . sprintf(' (deterioro de %d dB).', $total);
        }
        if ($total <= 0) {
            return sprintf('Sin deterioro: sostiene el minuto en el umbral (%d dB HL).', $c['umbral_real']);
        }
        $txt = sprintf('Sostiene el minuto a %d dB sobre el umbral (%d dB HL)', $total, $c['umbral_real'] + $total);
        if ($c['prueba'] === 'Rosemberg') {
            $txt .= sprintf(': desde 10 dB SL, sube %d dB', max(0, $total - 10));
        }
        return $txt . '.';
    }

    /** dB sobre el umbral que el caso pide para sostener el minuto, o null. */
    private static function verdad(array $c): ?int
    {
        $pos = array_search($c['freq'], self::FRECUENCIAS[$c['prueba']], true);
        $datos = $c['_caso'][self::CLAVE_CASO[$c['prueba']]] ?? null;
        if ($pos === false || !is_array($datos) || !isset($datos[$pos][$c['oido']])) {
            return null;
        }
        return (int) $datos[$pos][$c['oido']];
    }

    // ---- Utilidades -----------------------------------------------------------

    private static function umbralAlumno(array $umbrales, int $oido, int $hz): ?int
    {
        $u = null;
        foreach ($umbrales[self::OIDOS[$oido]] ?? [] as $f) {
            // "sin respuesta" (120 o más) no sirve para el nivel de partida
            if ((int) $f['freq'] === $hz && ($f['estimado'] ?? null) !== null && (int) $f['estimado'] < self::TECHO_DB) {
                $u = (int) $f['estimado'];
            }
        }
        return $u;
    }

    public static function etiqueta(array $c): string
    {
        return self::OIDOS[$c['oido']] . ' ' . self::hz($c['freq']);
    }

    private static function oido(string $output): ?int
    {
        if ($output === 'Derecha') {
            return 0;
        }
        return $output === 'Izquierda' ? 1 : null;
    }

    public static function hz(int $hz): string
    {
        return $hz >= 1000 ? rtrim(rtrim(number_format($hz / 1000, 1, ',', ''), '0'), ',') . ' kHz' : $hz . ' Hz';
    }

    /**
     * Una falla por oído y frecuencia, aunque se repita en varias corridas:
     * [[etiqueta, texto]] -> "OD 500 Hz (partió en 25 dB HL...) y 12
     * corridas más igual".
     */
    private static function agrupar(array $pares): string
    {
        $por = [];
        foreach ($pares as [$etq, $txt]) {
            $por[$etq][] = $txt;
        }
        $out = [];
        foreach ($por as $etq => $txts) {
            $t = $txts[0];
            if (count($txts) > 1) {
                $t = substr($t, -1) === ')' ? substr($t, 0, -1) . sprintf('; %d corridas así)', count($txts)) : $t . sprintf(' (%d corridas así)', count($txts));
            }
            $out[] = $t;
        }
        return self::lista($out);
    }

    /** Las etiquetas de las corridas, sin repetir. */
    private static function etiquetas(array $corridas): string
    {
        return self::lista(array_values(array_unique(array_map([self::class, 'etiqueta'], $corridas))));
    }

    private static function lista(array $items): string
    {
        $items = array_values($items);
        if (count($items) <= 1) {
            return (string) ($items[0] ?? '');
        }
        return implode(', ', array_slice($items, 0, -1)) . ' y ' . end($items);
    }
}
