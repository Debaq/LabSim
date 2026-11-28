<?php

declare(strict_types=1);

require_once __DIR__ . '/AudiometriaPaciente.php';
require_once __DIR__ . '/AudiometriaRegistro.php';
require_once __DIR__ . '/AudiometriaDeterioro.php';
require_once __DIR__ . '/AudiometriaPertinencia.php';

/**
 * LDL (Bibliografia::TECNICAS T11) y reclutamiento (T12: SISI, Fowler,
 * Reger e IWA), paso por paso, como dice la técnica del libro (H05 §6 y
 * H06 §Fowler, §IWA, §SISI; el Reger, docs/decisiones.md "Reger").
 *
 * No se hacen todas: "se hacen las que contestan la pregunta del caso"
 * (H06, Elegir las pruebas). Qué prueba correspondía lo dice T05
 * (AudiometriaPertinencia); acá solo cómo se hizo la que se hizo. El LDL
 * va casi siempre: es parte de la batería (H05) y va antes de las
 * supraliminares ("El LDL primero", H06).
 *
 * Lee AudiometriaRegistro::leer(): las presentaciones (el LDL son tonos
 * cortos con "Pitos fuertes", y el paciente avisa con la mano) y la línea
 * de tiempo 'supra' (una foto del equipo por evento, con lo que dice el
 * paciente). Los registros reconstruidos no traen la mano: no se evalúan.
 *
 * Cada error cuenta una vez, y "Lo que debería anotar" sale de lo que
 * contestó el paciente, con el caso al lado para el docente.
 */
final class AudiometriaSupraliminar
{
    private const OIDOS = ['OD', 'OI'];

    // ---- LDL (H05 §6) ---------------------------------------------------------
    /** Frecuencias del LDL: de 250 a 4000 Hz. */
    public const LDL_FRECUENCIAS = [250, 500, 1000, 2000, 3000, 4000];
    /** Nivel de partida y paso. */
    public const LDL_INICIO_DB = 80;
    private const PASO_DB = 5;
    /** Tono corto: menos de 1 s, con la holgura de la mano en el botón. */
    public const LDL_TONO_MAX_S = 1.2;
    /** Con el umbral desde acá no hay campo para buscar molestia (salida máxima 120). */
    private const LDL_SIN_CAMPO_DB = 110;

    // ---- SISI (H06 §SISI) -----------------------------------------------------
    public const SISI_SL = 20;
    private const SISI_SL_TOL = 5;
    public const SISI_FAMILIARIZACION = 8;
    public const SISI_INCREMENTOS = 20;
    /** "Más o menos uno cada cinco segundos". */
    public const SISI_RITMO_S = [3.0, 10.0];
    /** Lo notó si levanta la mano hasta este tiempo después del incremento. */
    private const SISI_MANO_S = 2.0;

    // ---- Fowler, Reger e IWA ----------------------------------------------------
    /** La referencia sube de 20 en 20 sobre su umbral (±5 por el umbral del alumno). */
    public const BALANCE_REF_DB = 20;
    private const BALANCE_TOL_DB = 5;
    private const TECHO_DB = 120;
    private const RESPUESTAS_FOWLER = ['iguales', 'elderecho', 'elizquierdo', 'nose'];
    private const INSTR_FOWLER = ['dos_pitos', 'sonidos_iguales'];
    private const PATRONES = ['none' => 'sin reclutamiento', 'partial' => 'reclutamiento parcial',
        'complete' => 'reclutamiento completo', 'over' => 'sobrerreclutamiento'];

    /**
     * ['ldl' => sección o null, 'reclutamiento' => sección o null].
     * $corte: dB HL hasta donde un umbral aéreo es normal ('oido_sano').
     */
    public static function evaluar(array $registro, array $caso, array $umbralesAlumno, int $corte): array
    {
        if (!empty($registro['reconstruido'])) {
            return ['ldl' => null, 'reclutamiento' => null];
        }
        $paciente = new AudiometriaPaciente($caso);
        $eventos = $registro['supra']['eventos'] ?? [];
        $ctx = ['paciente' => $paciente, 'caso' => $caso, 'umbrales' => $umbralesAlumno, 'corte' => $corte];

        $reglas = [];
        $resultado = [];
        $obs = [];
        foreach ([self::sisi($eventos, $ctx), self::fowler($eventos, $ctx), self::reger($eventos, $ctx), self::iwa($eventos, $ctx)] as $r) {
            if ($r !== null) {
                $reglas = array_merge($reglas, $r['reglas']);
                $resultado = array_merge($resultado, $r['resultado'] ?? []);
                $obs = array_merge($obs, $r['observaciones'] ?? []);
            }
        }
        $rec = $reglas === [] && $obs === [] ? null
            : ['reglas' => $reglas, 'observaciones' => $obs, 'hecha' => true, 'resultado' => $resultado];
        return ['ldl' => self::ldl($registro, $eventos, $ctx), 'reclutamiento' => $rec];
    }

    // =========================================================================
    // LDL
    // =========================================================================

    private static function ldl(array $registro, array $eventos, array $ctx): ?array
    {
        $pres = array_values(array_filter($registro['presentaciones'] ?? [], static function ($x) {
            return ($x['instruccion'] ?? null) === 'pitos_fuertes' && $x['oido'] !== null && $x['via'] === 'aerea';
        }));
        if ($pres === []) {
            return null;
        }
        // "¿Molesto o fuerte?" y lo que contestó
        $preguntas = [];
        foreach ($eventos as $i => $e) {
            if ($e['accion'] === 'audio_talkback_press' && ($e['p']['command'] ?? null) === 'molesto_o') {
                $resp = null;
                for ($j = $i + 1; $j < count($eventos) && $eventos[$j]['t'] - $e['t'] < 8; $j++) {
                    if ($eventos[$j]['accion'] === 'audio_paciente_dice') {
                        $resp = (string) ($eventos[$j]['p']['frase'] ?? '');
                        break;
                    }
                }
                $preguntas[] = ['t' => $e['t'], 'resp' => $resp];
            }
        }
        $falsos = [];
        foreach ($eventos as $e) {
            if ($e['accion'] === 'audio_ldl_falso') {
                $falsos[($e['p']['oido'] ?? '') . '|' . (int) ($e['p']['freq'] ?? 0)] = (int) ($e['p']['nivel'] ?? 0);
            }
        }

        // el aviso es la mano (desde el 2026-11-13); antes, "molesta" de palabra
        $dichos = [];
        foreach ($eventos as $e) {
            if ($e['accion'] === 'audio_paciente_dice' && ($e['p']['frase'] ?? null) === 'molesta' && $e['instruccion'] === 'pitos_fuertes') {
                $dichos[] = $e['t'];
            }
        }
        foreach ($pres as $k => $x) {
            $hasta = isset($pres[$k + 1]) ? $pres[$k + 1]['t_on'] : $x['t_on'] + 4;
            foreach ($dichos as $td) {
                if ($td >= $x['t_on'] && $td < $hasta) {
                    $pres[$k]['oyo'] = true;
                }
            }
        }
        $grupos = [];
        foreach ($pres as $k => $x) {
            $grupos[$x['oido'] . '|' . $x['freq']][] = $k;
        }
        $inicioMal = $pasosMal = $sinConfirmar = [];
        $nPasos = 0;
        $conAviso = 0;
        $filas = [];
        foreach ($grupos as $clave => $idx) {
            [$o, $hz] = array_map('intval', explode('|', $clave));
            $etq = self::OIDOS[$o] . ' ' . self::hz($hz);
            $xs = array_map(static function ($k) use ($pres) { return $pres[$k]; }, $idx);
            if ($xs[0]['int'] !== self::LDL_INICIO_DB) {
                $inicioMal[] = sprintf('%s (partió en %d dB HL)', $etq, $xs[0]['int']);
            }
            // de 5 en 5 hasta el primer aviso
            $prev = $xs[0]['int'];
            foreach ($xs as $n => $x) {
                if ($n > 0 && $x['int'] !== $prev) {
                    $nPasos++;
                    if ($x['int'] - $prev !== self::PASO_DB) {
                        $pasosMal[] = sprintf('%s (de %d a %d dB)', $etq, $prev, $x['int']);
                    }
                    $prev = $x['int'];
                }
                if (!empty($x['oyo'])) {
                    break;
                }
            }
            // el último aviso, confirmado antes de pasar a otra cosa
            $ultimo = null;
            foreach ($xs as $x) {
                if (!empty($x['oyo'])) {
                    $ultimo = $x;
                }
            }
            $siguiente = null;
            foreach ($pres as $x) {
                if ($ultimo !== null && $x['t_on'] > $ultimo['t_on'] && ($x['oido'] !== $o || $x['freq'] !== $hz || $x['int'] !== $ultimo['int'])) {
                    $siguiente = $x['t_on'];
                    break;
                }
            }
            $confirmo = null;
            if ($ultimo !== null) {
                $conAviso++;
                foreach ($preguntas as $q) {
                    if ($q['t'] > $ultimo['t_on'] && ($siguiente === null || $q['t'] < $siguiente)) {
                        $confirmo = $q;
                    }
                }
                if ($confirmo === null) {
                    $sinConfirmar[] = $etq;
                }
            }
            $filas[] = self::filaLdl($o, $hz, $xs, $ultimo, $confirmo, $falsos[self::OIDOS[$o] . '|' . $hz] ?? null, $ctx);
        }

        $reglas = [];
        $n = count($grupos);
        $reglas[] = [
            'texto' => 'LDL: se parte en 80 dB HL.',
            'cumple' => $inicioMal === [],
            'logro' => ($n - count($inicioMal)) / $n,
            'detalle' => $inicioMal === [] ? 'Partió en 80 dB HL en cada frecuencia.' : 'Partió en otro nivel en ' . self::lista($inicioMal) . '.',
        ];
        if ($nPasos > 0) {
            $reglas[] = [
                'texto' => 'LDL: se sube de 5 en 5 hasta que avise.',
                'cumple' => $pasosMal === [],
                'logro' => ($nPasos - count($pasosMal)) / $nPasos,
                'detalle' => $pasosMal === [] ? 'Subió de 5 en 5.' : 'Saltos de otro tamaño en ' . self::lista($pasosMal) . '.',
            ];
        }
        $dur = array_values(array_filter(array_column($pres, 'duracion'), static function ($d) { return $d !== null; }));
        if ($dur) {
            $largos = count(array_filter($dur, static function ($d) { return $d > self::LDL_TONO_MAX_S; }));
            $reglas[] = [
                'texto' => 'LDL: tonos cortos, de menos de 1 s.',
                'cumple' => $largos === 0,
                'logro' => (count($dur) - $largos) / count($dur),
                'detalle' => $largos === 0 ? 'Todos los tonos fueron cortos.' : sprintf('%d de %d tonos duraron más de 1 s: cansan y pueden dejar un acúfeno.', $largos, count($dur)),
            ];
        }
        if ($conAviso > 0) {
            $reglas[] = [
                'texto' => 'Antes de anotar el LDL se confirma que molesta ("¿Molesto o fuerte?").',
                'cumple' => $sinConfirmar === [],
                'logro' => ($conAviso - count($sinConfirmar)) / $conAviso,
                'detalle' => $sinConfirmar === [] ? 'Confirmó cada aviso.'
                    : 'No confirmó el aviso en ' . self::lista($sinConfirmar) . ': si solo sonó fuerte, ese LDL queda bajo.',
            ];
        }
        // de 250 a 4000 Hz en los dos oídos, donde hay campo para buscarla
        $posibles = $hechas = 0;
        $faltan = [];
        foreach ([0, 1] as $o) {
            foreach (self::LDL_FRECUENCIAS as $hz) {
                $f = self::idx($hz);
                if ($f === null || $ctx['paciente']->umbralReal('aerea', $f, $o) >= self::LDL_SIN_CAMPO_DB) {
                    continue;
                }
                $posibles++;
                if (isset($grupos[$o . '|' . $hz])) {
                    $hechas++;
                } else {
                    $faltan[$o][] = self::hz($hz);
                }
            }
        }
        if ($posibles > 0) {
            $txt = [];
            foreach ($faltan as $o => $fs) {
                $txt[] = self::OIDOS[$o] . ' ' . self::lista($fs);
            }
            $reglas[] = [
                'texto' => 'El LDL se mide de 250 Hz a 4 kHz en los dos oídos.',
                'cumple' => $hechas === $posibles,
                'logro' => $hechas / $posibles,
                'detalle' => $faltan === [] ? 'Completo.' : sprintf('Midió %d de %d; faltó %s.', $hechas, $posibles, implode('; ', $txt)),
            ];
        }
        // el LDL primero: antes de las supraliminares
        $otras = array_values(array_filter($registro['presentaciones'] ?? [], static function ($x) {
            return ($x['prueba'] ?? null) === 'supra' && !in_array($x['instruccion'] ?? null, ['pitos_fuertes', null], true);
        }));
        if ($otras) {
            $antes = $pres[0]['t_on'] < $otras[0]['t_on'];
            $reglas[] = [
                'texto' => 'El LDL va antes de las demás supraliminares.',
                'cumple' => $antes,
                'detalle' => $antes ? 'Lo midió primero.' : 'Lo midió después de empezar las supraliminares: no sabía hasta dónde podía subir.',
            ];
        }
        return ['reglas' => $reglas, 'observaciones' => [], 'hecha' => true, 'resultado' => $filas];
    }

    private static function filaLdl(int $o, int $hz, array $xs, ?array $ultimo, ?array $confirmo, ?int $falso, array $ctx): array
    {
        $etq = self::OIDOS[$o] . ' ' . self::hz($hz);
        $f = self::idx($hz);
        $umbral = self::umbralAlumno($ctx['umbrales'], $o, $hz) ?? ($f !== null ? $ctx['paciente']->umbralReal('aerea', $f, $o) : null);
        if ($ultimo === null) {
            $max = max(array_column($xs, 'int'));
            $anotar = $max >= self::TECHO_DB ? 'Sin molestia hasta la salida máxima.' : sprintf('Sin LDL: no avisó hasta %d dB HL.', $max);
        } elseif ($confirmo !== null && $confirmo['resp'] === 'solofuerte') {
            $anotar = sprintf('Sin LDL: a %d dB HL solo sonó fuerte y no se siguió subiendo.', $ultimo['int']);
        } else {
            $anotar = sprintf('LDL %d dB HL', $ultimo['int'])
                . ($umbral !== null ? sprintf('; campo dinámico %d dB.', $ultimo['int'] - $umbral) : '.');
        }
        $ldl = $f !== null ? ($ctx['caso']['LDL'][$f][$o] ?? null) : null;
        $pac = is_numeric($ldl) ? sprintf('LDL %d dB HL', (int) $ldl) : '—';
        if ($falso !== null) {
            $pac .= sprintf(' (avisa en falso a %d dB HL si no se le pregunta)', $falso);
        }
        return ['parte' => 'LDL ' . $etq, 'anotar' => $anotar, 'paciente' => $pac . ($pac !== '—' ? '.' : '')];
    }

    // =========================================================================
    // SISI
    // =========================================================================

    private static function sisi(array $eventos, array $ctx): ?array
    {
        $corridas = array_values(array_filter(AudiometriaDeterioro::corridas($eventos, ['cambie_de_volumen']), static function ($c) {
            return count($c['niveles']) > 1;
        }));
        if ($corridas === []) {
            return null;
        }
        // por oído y frecuencia: el portador y cada incremento
        $por = [];
        foreach ($corridas as $c) {
            $k = $c['oido'] . '|' . $c['freq'];
            $por[$k]['corridas'][] = $c;
        }
        $portadorMal = $famMal = $pruebaMal = $ritmoMal = $continuo = [];
        $nRitmo = 0;
        $ritmoBien = 0;
        $filas = [];
        $mask = ['pedia' => 0, 'faltan' => [], 'conRuido' => 0, 'fuera' => []];
        foreach ($por as $k => $g) {
            [$o, $hz] = array_map('intval', explode('|', $k));
            $etq = self::OIDOS[$o] . ' ' . self::hz($hz);
            $inc = [];
            $portador = null;
            foreach ($g['corridas'] as $c) {
                $portador = $portador ?? self::portador($c);
                $inc = array_merge($inc, self::incrementos($c));
                if (array_diff($c['contin'], ['Continuo']) !== []) {
                    $continuo[] = $etq;
                }
                self::mascara($c, $ctx['paciente'], $mask);
            }
            $f = self::idx($hz);
            $umbral = self::umbralAlumno($ctx['umbrales'], $o, $hz) ?? ($f !== null ? $ctx['paciente']->umbralReal('aerea', $f, $o) : 0);
            if (abs(($portador - $umbral) - self::SISI_SL) > self::SISI_SL_TOL) {
                $portadorMal[] = sprintf('%s (portador a %d dB sobre el umbral)', $etq, $portador - $umbral);
            }
            $prueba = array_values(array_filter($inc, static function ($i) { return $i['db'] === 1; }));
            $tPrueba = $prueba ? $prueba[0]['t'] : INF;
            $fam = count(array_filter($inc, static function ($i) use ($tPrueba) { return $i['db'] === self::PASO_DB && $i['t'] < $tPrueba; }));
            if ($fam < self::SISI_FAMILIARIZACION) {
                $famMal[$etq] = $fam;
            }
            $volvio = count(array_filter($prueba, static function ($i) { return $i['volvio']; }));
            if ($volvio !== self::SISI_INCREMENTOS) {
                $pruebaMal[$etq] = $volvio;
            }
            for ($i = 1; $i < count($prueba); $i++) {
                $nRitmo++;
                $d = $prueba[$i]['t'] - $prueba[$i - 1]['t'];
                if ($d >= self::SISI_RITMO_S[0] && $d <= self::SISI_RITMO_S[1]) {
                    $ritmoBien++;
                } else {
                    $ritmoMal[$etq] = ($ritmoMal[$etq] ?? 0) + 1;
                }
            }
            $notados = count(array_filter($prueba, static function ($i) { return $i['noto']; }));
            $filas[] = self::filaSisi($o, $etq, count($prueba), $notados, $eventos, $ctx['caso']);
            $por[$k]['oido'] = $o;
            $por[$k]['hz'] = $hz;
        }
        $n = count($por);
        $reglas = [];
        if ($continuo) {
            $reglas[] = ['texto' => 'SISI: el portador va continuo.', 'cumple' => false,
                'logro' => ($n - count(array_unique($continuo))) / $n,
                'detalle' => 'No fue continuo en ' . self::lista(array_values(array_unique($continuo))) . '.'];
        }
        $reglas[] = [
            'texto' => 'SISI: el portador va 20 dB sobre el umbral.',
            'cumple' => $portadorMal === [],
            'logro' => ($n - count($portadorMal)) / $n,
            'detalle' => $portadorMal === [] ? 'Portador a 20 dB SL.' : 'Fuera de nivel en ' . self::lista($portadorMal) . '.',
        ];
        $reglas[] = [
            'texto' => 'SISI: familiarización con 8 a 10 incrementos de 5 dB.',
            'cumple' => $famMal === [],
            'logro' => self::promedio(array_map(static function ($g) use ($famMal) {
                $e = self::OIDOS[$g['oido']] . ' ' . self::hz($g['hz']);
                return isset($famMal[$e]) ? min(1.0, $famMal[$e] / self::SISI_FAMILIARIZACION) : 1.0;
            }, $por)),
            'detalle' => $famMal === [] ? 'Familiarizó antes de medir.'
                : self::lista(array_map(static function ($e, $v) { return sprintf('%s: %d', $e, $v); }, array_keys($famMal), $famMal)) . ' incrementos de 5 dB.',
        ];
        $reglas[] = [
            'texto' => 'SISI: 20 incrementos de 1 dB, volviendo al portador cada vez.',
            'cumple' => $pruebaMal === [],
            'logro' => self::promedio(array_map(static function ($g) use ($pruebaMal) {
                $e = self::OIDOS[$g['oido']] . ' ' . self::hz($g['hz']);
                if (!isset($pruebaMal[$e])) {
                    return 1.0;
                }
                $v = $pruebaMal[$e];
                return $v <= self::SISI_INCREMENTOS ? $v / self::SISI_INCREMENTOS : self::SISI_INCREMENTOS / $v;
            }, $por)),
            'detalle' => $pruebaMal === [] ? 'Veinte incrementos de 1 dB en cada frecuencia.'
                : self::lista(array_map(static function ($e, $v) { return sprintf('%s: %d de 20', $e, $v); }, array_keys($pruebaMal), $pruebaMal)) . ': el puntaje se calcula sobre 20.',
        ];
        if ($nRitmo > 0) {
            $reglas[] = [
                'texto' => 'SISI: un incremento cada 5 s, más o menos.',
                'cumple' => $ritmoMal === [],
                'logro' => $ritmoBien / $nRitmo,
                'detalle' => $ritmoMal === [] ? 'Buen ritmo.' : 'Fuera de ritmo (3 a 10 s) en ' . self::lista(array_map(static function ($e, $v) {
                    return sprintf('%s (%d veces)', $e, $v);
                }, array_keys($ritmoMal), $ritmoMal)) . '.',
            ];
        }
        $reglas = array_merge($reglas, self::reglasMascara('SISI', $mask));
        // en cada oído con pérdida sensorioneural
        $conPerdida = [];
        foreach ([0, 1] as $o) {
            foreach ([2, 3, 4, 5, 6] as $f) {
                if (self::sensorioneural($ctx['paciente'], $f, $o, $ctx['corte'])) {
                    $conPerdida[$o] = true;
                }
            }
        }
        if ($conPerdida) {
            $hechos = [];
            foreach ($por as $g) {
                $hechos[$g['oido']] = true;
            }
            $faltan = array_diff(array_keys($conPerdida), array_keys($hechos));
            $reglas[] = [
                'texto' => 'El SISI se hace en cada oído con pérdida sensorioneural.',
                'cumple' => $faltan === [],
                'logro' => (count($conPerdida) - count($faltan)) / count($conPerdida),
                'detalle' => $faltan === [] ? 'Lo hizo en cada oído con pérdida.'
                    : 'Faltó ' . self::lista(array_map(static function ($o) { return self::OIDOS[$o]; }, array_values($faltan))) . '.',
            ];
        }
        return ['reglas' => $reglas, 'resultado' => $filas];
    }

    /**
     * Los incrementos de una corrida: cada subida desde el portador
     * ('db', 't', 'volvio' al portador antes del siguiente cambio, 'noto':
     * levantó la mano al rato). El portador es el primer nivel; si el
     * alumno lo cambia (sube y no vuelve), el nuevo nivel pasa a ser el
     * portador.
     */
    private static function incrementos(array $c): array
    {
        $out = [];
        $portador = self::portador($c);
        $n = count($c['niveles']);
        for ($i = 1; $i < $n; $i++) {
            [$t, $nivel] = $c['niveles'][$i];
            $prev = $c['niveles'][$i - 1][1];
            if ($prev === $portador && $nivel > $portador) {
                $volvio = $i + 1 < $n && $c['niveles'][$i + 1][1] === $portador;
                $noto = false;
                foreach ($c['manos'] as [$tm, $m]) {
                    if ($m && $tm >= $t && $tm - $t <= self::SISI_MANO_S) {
                        $noto = true;
                    }
                }
                $out[] = ['db' => $nivel - $portador, 't' => $t, 'volvio' => $volvio, 'noto' => $noto];
                if (!$volvio && $i + 1 >= $n) {
                    break;
                }
                if (!$volvio) {
                    $portador = $nivel;
                }
            } elseif ($nivel !== $portador && $prev !== $portador) {
                $portador = $nivel;
            }
        }
        return $out;
    }

    /** El portador: el nivel en que más tiempo estuvo el tono (el más repetido, a igualdad el más bajo). */
    private static function portador(array $c): int
    {
        $veces = array_count_values(array_column($c['niveles'], 1));
        $max = max($veces);
        $cands = array_keys(array_filter($veces, static function ($v) use ($max) { return $v === $max; }));
        return (int) min($cands);
    }

    private static function filaSisi(int $o, string $etq, int $n, int $notados, array $eventos, array $caso): array
    {
        $anotar = $n === 0 ? 'Sin resultado: no hubo incrementos de 1 dB.'
            : sprintf('Notó %d de %d incrementos de 1 dB: %d %%%s.', $notados, $n, (int) round(100 * $notados / $n),
                $n !== self::SISI_INCREMENTOS ? ' (calculado sobre los que dio)' : '');
        $pct = (int) (($caso['SISI'][$o] ?? 0));
        if ($pct === 0) {
            foreach ($eventos as $e) {
                if ($e['accion'] === 'audio_sisi_sorteo' && ($e['p']['oido'] ?? null) === self::OIDOS[$o]) {
                    $pct = (int) ($e['p']['pct'] ?? 0);
                }
            }
        }
        return ['parte' => 'SISI ' . $etq, 'anotar' => $anotar, 'paciente' => sprintf('Nota el %d %% de los incrementos de 1 dB (%s).', $pct, self::lecturaSisi($pct))];
    }

    private static function lecturaSisi(int $pct): string
    {
        if ($pct >= 70) {
            return 'reclutamiento';
        }
        return $pct >= 25 ? 'dudoso' : 'sin reclutamiento';
    }

    // =========================================================================
    // Fowler y Reger: balance de sonoridad
    // =========================================================================

    private static function fowler(array $eventos, array $ctx): ?array
    {
        // comparaciones: cada vez que el paciente dice cuál suena más fuerte o si son iguales
        $comps = [];
        $diplo = false;
        $preguntaIguales = null;
        foreach ($eventos as $e) {
            if (!in_array($e['instruccion'], self::INSTR_FOWLER, true)) {
                continue;
            }
            if ($e['accion'] === 'audio_talkback_press') {
                $cmd = $e['p']['command'] ?? null;
                if ($cmd === 'sonidos_distintos') {
                    $diplo = true;
                }
                $preguntaIguales = $cmd === 'sonidos_iguales' ? $e['t'] : $preguntaIguales;
                continue;
            }
            if ($e['accion'] !== 'audio_paciente_dice') {
                continue;
            }
            $frase = (string) ($e['p']['frase'] ?? '');
            if (in_array($frase, ['si', 'no'], true) && $preguntaIguales !== null && $e['t'] - $preguntaIguales < 8) {
                $frase = $frase === 'si' ? 'iguales' : 'distintos';
            } elseif (!in_array($frase, self::RESPUESTAS_FOWLER, true)) {
                continue;
            }
            $niv = [null, null];
            $alt = true;
            foreach ([0, 1] as $ch) {
                $c = $e['canales'][$ch];
                $stim = AudiometriaPaciente::estimulo((string) $c['stim']);
                $o = $c['output'] === 'Derecha' ? 0 : ($c['output'] === 'Izquierda' ? 1 : null);
                if (($stim === 'Tono' || $stim === 'FM') && $o !== null) {
                    $niv[$o] = (int) $c['int'];
                }
                if (($c['contin'] ?? null) !== null && $c['contin'] !== 'Alternado') {
                    $alt = false;
                }
            }
            if ($niv[0] === null || $niv[1] === null) {
                continue;
            }
            $comps[$e['freq']][] = ['t' => $e['t'], 'niv' => $niv, 'resp' => $frase, 'alt' => $alt];
        }
        if ($comps === []) {
            return null;
        }
        $grupos = [];
        $altMal = 0;
        $nComp = 0;
        foreach ($comps as $hz => $cs) {
            $f = self::idx((int) $hz);
            if ($f === null) {
                continue;
            }
            $r0 = $ctx['paciente']->umbralReal('aerea', $f, 0);
            $r1 = $ctx['paciente']->umbralReal('aerea', $f, 1);
            $ref = $r0 <= $r1 ? 0 : 1;
            $est = 1 - $ref;
            $lista = [];
            foreach ($cs as $c) {
                $nComp++;
                if (!$c['alt']) {
                    $altMal++;
                }
                $lista[] = ['t' => $c['t'], 'ref' => $c['niv'][$ref], 'est' => $c['niv'][$est], 'resp' => $c['resp']];
            }
            $grupos[] = [
                'etq' => self::hz((int) $hz) . ', referencia ' . self::OIDOS[$ref],
                'comps' => $lista,
                'thr_ref' => self::umbralAlumno($ctx['umbrales'], $ref, (int) $hz) ?? $ctx['paciente']->umbralReal('aerea', $f, $ref),
                'thr_est' => self::umbralAlumno($ctx['umbrales'], $est, (int) $hz) ?? $ctx['paciente']->umbralReal('aerea', $f, $est),
                'tope' => min(self::TECHO_DB, (int) ($ctx['caso']['LDL'][$f][$ref] ?? self::TECHO_DB), (int) ($ctx['caso']['LDL'][$f][$est] ?? self::TECHO_DB)),
                'patron' => self::patron($ctx['caso'], $f),
            ];
        }
        if ($grupos === []) {
            return null;
        }
        $reglas = [];
        $reglas[] = [
            'texto' => 'Fowler: los dos tonos en Alternado, uno en cada oído.',
            'cumple' => $altMal === 0,
            'logro' => ($nComp - $altMal) / $nComp,
            'detalle' => $altMal === 0 ? 'Comparó en Alternado.' : sprintf('%d de %d comparaciones sin Alternado.', $altMal, $nComp),
        ];
        $reglas = array_merge($reglas, self::reglasBalance('Fowler', $grupos, 'el oído en estudio'));
        $reglas[] = [
            'texto' => 'Fowler: se pregunta por diploacusia ("¿Diferentes en forma?").',
            'cumple' => $diplo,
            'detalle' => $diplo ? 'Preguntó.' : 'No preguntó si el tono sonaba igual de agudo en los dos oídos.',
        ];
        return ['reglas' => $reglas, 'resultado' => array_map(static function ($g) { return self::filaBalance('Fowler', $g); }, $grupos)];
    }

    private static function reger(array $eventos, array $ctx): ?array
    {
        $por = [];
        foreach ($eventos as $e) {
            if ($e['accion'] !== 'audio_reger_respuesta') {
                continue;
            }
            $cs = $e['p']['comparados'] ?? [];
            if (count($cs) !== 2 || ($cs[0]['oido'] ?? null) !== ($cs[1]['oido'] ?? null) || ($cs[0]['freq'] ?? 0) === ($cs[1]['freq'] ?? 0)) {
                continue;
            }
            $o = array_search($cs[0]['oido'], self::OIDOS, true);
            if ($o === false) {
                continue;
            }
            $fs = [(int) $cs[0]['freq'], (int) $cs[1]['freq']];
            sort($fs);
            $por[$o . '|' . implode('-', $fs)][] = ['t' => $e['t'], 'cs' => $cs, 'resp' => (string) ($e['p']['respuesta'] ?? '')];
        }
        if ($por === []) {
            return null;
        }
        $grupos = [];
        foreach ($por as $k => $lista) {
            [$o, $par] = explode('|', $k);
            $o = (int) $o;
            [$fa, $fb] = array_map('intval', explode('-', $par));
            $ia = self::idx($fa);
            $ib = self::idx($fb);
            if ($ia === null || $ib === null) {
                continue;
            }
            $ua = $ctx['paciente']->umbralReal('aerea', $ia, $o);
            $ub = $ctx['paciente']->umbralReal('aerea', $ib, $o);
            [$fRef, $fEst, $iRef, $iEst] = $ua <= $ub ? [$fa, $fb, $ia, $ib] : [$fb, $fa, $ib, $ia];
            $comps = [];
            foreach ($lista as $x) {
                $niv = [];
                foreach ($x['cs'] as $c) {
                    $niv[(int) $c['freq']] = (int) $c['int'];
                }
                $comps[] = ['t' => $x['t'], 'ref' => $niv[$fRef], 'est' => $niv[$fEst], 'resp' => $x['resp']];
            }
            $grupos[] = [
                'etq' => sprintf('%s %s y %s', self::OIDOS[$o], self::hz($fRef), self::hz($fEst)),
                'comps' => $comps,
                'thr_ref' => self::umbralAlumno($ctx['umbrales'], $o, $fRef) ?? $ctx['paciente']->umbralReal('aerea', $iRef, $o),
                'thr_est' => self::umbralAlumno($ctx['umbrales'], $o, $fEst) ?? $ctx['paciente']->umbralReal('aerea', $iEst, $o),
                'tope' => min(self::TECHO_DB, (int) ($ctx['caso']['LDL'][$iRef][$o] ?? self::TECHO_DB), (int) ($ctx['caso']['LDL'][$iEst][$o] ?? self::TECHO_DB)),
                'patron' => self::patron($ctx['caso'], $iEst),
            ];
        }
        if ($grupos === []) {
            return null;
        }
        return ['reglas' => self::reglasBalance('Reger', $grupos, 'la frecuencia patológica'),
            'resultado' => array_map(static function ($g) { return self::filaBalance('Reger', $g); }, $grupos)];
    }

    /**
     * Las reglas comunes del Fowler y el Reger sobre las comparaciones de
     * cada grupo ([ref, est, resp] en orden): la referencia en su umbral
     * +20, +40...; fija hasta que suenan iguales; el otro de 5 en 5; y
     * hasta cerca del LDL (el siguiente escalón lo pasaría).
     */
    private static function reglasBalance(string $prueba, array $grupos, string $otro): array
    {
        $refMal = $fijaMal = $estMal = $nivelesTxt = [];
        $nRef = $nCambios = $nEst = 0;
        $logrosNiveles = [];
        foreach ($grupos as $g) {
            $refs = array_values(array_unique(array_column($g['comps'], 'ref')));
            foreach ($refs as $r) {
                $nRef++;
                $sl = $r - $g['thr_ref'];
                $k = (int) round($sl / self::BALANCE_REF_DB);
                // 0 es el punto de partida (los dos en su umbral)
                if ($k < 0 || abs($sl - $k * self::BALANCE_REF_DB) > self::BALANCE_TOL_DB) {
                    $refMal[] = sprintf('%s (referencia a %d dB sobre el umbral)', $g['etq'], $sl);
                }
            }
            $prev = null;
            foreach ($g['comps'] as $c) {
                if ($prev !== null && $c['ref'] !== $prev['ref']) {
                    $nCambios++;
                    if ($prev['resp'] !== 'iguales' || $c['ref'] - $prev['ref'] !== self::BALANCE_REF_DB) {
                        $fijaMal[] = sprintf('%s (de %d a %d dB%s)', $g['etq'], $prev['ref'], $c['ref'],
                            $prev['resp'] !== 'iguales' ? ' sin haber igualado' : '');
                    }
                } elseif ($prev !== null && $c['est'] !== $prev['est']) {
                    $nEst++;
                    if (abs($c['est'] - $prev['est']) !== self::PASO_DB) {
                        $estMal[] = sprintf('%s (de %d a %d dB)', $g['etq'], $prev['est'], $c['est']);
                    }
                }
                $prev = $c;
            }
            // niveles igualados contra los que caben bajo el LDL
            $igualados = count(array_unique(array_map(static function ($c) { return $c['ref']; },
                array_filter($g['comps'], static function ($c) use ($g) {
                    return $c['resp'] === 'iguales' && $c['ref'] - $g['thr_ref'] >= self::BALANCE_REF_DB - self::BALANCE_TOL_DB;
                }))));
            $esperados = 0;
            for ($n = $g['thr_ref'] + self::BALANCE_REF_DB; $n < $g['tope']; $n += self::BALANCE_REF_DB) {
                $esperados++;
            }
            $esperados = max(1, $esperados);
            $logrosNiveles[] = min(1.0, (float) $igualados / $esperados);
            $nivelesTxt[] = sprintf('%s: %d de %d', $g['etq'], min($igualados, $esperados), $esperados);
        }
        $reglas = [];
        $reglas[] = [
            'texto' => "{$prueba}: la referencia va 20, 40, 60... dB sobre su umbral.",
            'cumple' => $refMal === [],
            'logro' => ($nRef - count($refMal)) / max(1, $nRef),
            'detalle' => $refMal === [] ? 'Referencia en escalones de 20 dB.' : self::lista($refMal) . '.',
        ];
        if ($nCambios > 0) {
            $reglas[] = [
                'texto' => "{$prueba}: la referencia queda fija hasta que suenan iguales y después sube 20 dB.",
                'cumple' => $fijaMal === [],
                'logro' => ($nCambios - count($fijaMal)) / $nCambios,
                'detalle' => $fijaMal === [] ? 'Subió la referencia solo después de igualar.' : self::lista($fijaMal) . '.',
            ];
        }
        if ($nEst > 0) {
            $reglas[] = [
                'texto' => "{$prueba}: {$otro} se mueve de 5 en 5 hasta igualar.",
                'cumple' => $estMal === [],
                'logro' => ($nEst - count($estMal)) / $nEst,
                'detalle' => $estMal === [] ? 'Pasos de 5 dB.' : 'Saltos de otro tamaño: ' . self::lista($estMal) . '.',
            ];
        }
        $reglas[] = [
            'texto' => "{$prueba}: se iguala nivel por nivel hasta cerca del LDL o del máximo.",
            'cumple' => min($logrosNiveles) >= 1.0,
            'logro' => self::promedio($logrosNiveles),
            'detalle' => 'Niveles igualados: ' . implode('; ', $nivelesTxt) . '.',
        ];
        return $reglas;
    }

    private static function filaBalance(string $prueba, array $g): array
    {
        $pares = [];
        foreach ($g['comps'] as $c) {
            if ($c['resp'] === 'iguales') {
                $pares[$c['ref']] = $c['est'];
            }
        }
        if ($pares === []) {
            $anotar = 'Sin resultado: el paciente no dijo que sonaran iguales en ningún nivel.';
        } else {
            $txt = implode('; ', array_map(static function ($r, $e) { return "{$r} = {$e}"; }, array_keys($pares), $pares));
            $dIni = $g['thr_est'] - $g['thr_ref'];
            $ultRef = max(array_keys($pares));
            $dFin = $pares[$ultRef] - $ultRef;
            if ($dFin < 0) {
                $lect = 'sobrerreclutamiento';
            } elseif ($dFin === 0) {
                $lect = 'reclutamiento completo';
            } elseif ($dFin < $dIni - self::BALANCE_TOL_DB) {
                $lect = 'reclutamiento parcial';
            } else {
                $lect = 'sin reclutamiento';
            }
            $anotar = sprintf('Pares iguales (referencia = estudio, dB HL): %s → %s.', $txt, $lect);
        }
        return ['parte' => $prueba . ' ' . $g['etq'], 'anotar' => $anotar,
            'paciente' => $g['patron'] !== null ? ucfirst(self::PATRONES[$g['patron']] ?? $g['patron']) . '.' : '—'];
    }

    private static function patron(array $caso, int $f): ?string
    {
        $fd = $caso['Fowler'] ?? null;
        if (!is_array($fd) || !is_array($fd['patterns'] ?? null)) {
            return 'none';
        }
        return (string) ($fd['patterns'][(string) $f] ?? 'none');
    }

    // =========================================================================
    // IWA: Weber audiométrico subiendo
    // =========================================================================

    private static function iwa(array $eventos, array $ctx): ?array
    {
        $resp = [];
        foreach ($eventos as $e) {
            if ($e['instruccion'] !== 'weber_audiometrico' || $e['accion'] !== 'audio_paciente_dice') {
                continue;
            }
            $frase = (string) ($e['p']['frase'] ?? '');
            if (!in_array($frase, ['elderecho', 'elizquierdo', 'almedio'], true)) {
                continue;
            }
            $nivel = null;
            foreach ($e['canales'] as $c) {
                if ($c['trans'] === 'Oséa' && in_array(AudiometriaPaciente::estimulo((string) $c['stim']), ['Tono', 'FM'], true)) {
                    $nivel = (int) $c['int'];
                }
            }
            if ($nivel !== null) {
                $resp[$e['freq']][] = ['nivel' => $nivel, 'lado' => $frase];
            }
        }
        if ($resp === []) {
            return null;
        }
        $partidaMal = $pasosMal = $finMal = $filas = [];
        $nPasos = 0;
        foreach ($resp as $hz => $rs) {
            $f = self::idx((int) $hz);
            if ($f === null) {
                continue;
            }
            $etq = self::hz((int) $hz);
            $osea = min($ctx['paciente']->umbralReal('osea', $f, 0), $ctx['paciente']->umbralReal('osea', $f, 1));
            if (abs($rs[0]['nivel'] - $osea) > self::BALANCE_TOL_DB) {
                $partidaMal[] = sprintf('%s (partió en %d dB HL)', $etq, $rs[0]['nivel']);
            }
            for ($i = 1; $i < count($rs); $i++) {
                if ($rs[$i]['nivel'] !== $rs[$i - 1]['nivel']) {
                    $nPasos++;
                    if ($rs[$i]['nivel'] - $rs[$i - 1]['nivel'] !== self::PASO_DB) {
                        $pasosMal[] = sprintf('%s (de %d a %d dB)', $etq, $rs[$i - 1]['nivel'], $rs[$i]['nivel']);
                    }
                }
            }
            $cambio = count(array_unique(array_column($rs, 'lado'))) > 1;
            $tope = AudiometriaTecnica::TOPES['oseos'][(int) $hz][0] ?? 70;
            $ultimo = end($rs)['nivel'];
            if (!$cambio && $ultimo < $tope) {
                $finMal[] = sprintf('%s (terminó en %d dB HL sin que el Weber cambiara)', $etq, $ultimo);
            }
            $filas[] = ['parte' => 'IWA ' . $etq, 'anotar' => implode('; ', array_map(static function ($r) {
                return $r['nivel'] . ' dB: ' . ['elderecho' => 'derecho', 'elizquierdo' => 'izquierdo', 'almedio' => 'al medio'][$r['lado']];
            }, $rs)) . '.', 'paciente' => ucfirst(self::PATRONES[self::patron($ctx['caso'], $f)] ?? '—') . '.'];
        }
        $n = count($resp);
        $reglas = [[
            'texto' => 'IWA: se parte en el umbral óseo.',
            'cumple' => $partidaMal === [],
            'logro' => ($n - count($partidaMal)) / $n,
            'detalle' => $partidaMal === [] ? 'Partió en el umbral.' : self::lista($partidaMal) . '.',
        ]];
        if ($nPasos > 0) {
            $reglas[] = [
                'texto' => 'IWA: se sube de 5 en 5, preguntando dónde lo oye en cada nivel.',
                'cumple' => $pasosMal === [],
                'logro' => ($nPasos - count($pasosMal)) / $nPasos,
                'detalle' => $pasosMal === [] ? 'Preguntó en cada nivel.' : 'Saltos sin preguntar en ' . self::lista($pasosMal) . '.',
            ];
        }
        $reglas[] = [
            'texto' => 'IWA: se sube hasta que el Weber cambia de lado o hasta el máximo de la vía ósea.',
            'cumple' => $finMal === [],
            'logro' => ($n - count($finMal)) / $n,
            'detalle' => $finMal === [] ? 'Llegó al final de la prueba.' : self::lista($finMal) . '.',
        ];
        return ['reglas' => $reglas, 'resultado' => $filas];
    }

    // =========================================================================
    // Enmascaramiento (SISI): el contrario, donde el tono cruza
    // =========================================================================

    private static function mascara(array $c, AudiometriaPaciente $paciente, array &$m): void
    {
        $f = self::idx($c['freq']);
        if ($f === null) {
            return;
        }
        $o = (int) $c['oido'];
        $nivel = max(array_column($c['niveles'], 1));
        $r0 = $paciente->rangoEnmascaramiento('aerea', $f, $o, 1 - $o);
        if ($nivel < $r0['cruce']) {
            return;
        }
        $etq = self::OIDOS[$o] . ' ' . self::hz($c['freq']);
        $m['pedia']++;
        $ruidos = array_column($c['ruidos'], 1);
        $con = array_values(array_filter($ruidos, static function ($r) use ($o) { return $r !== null && $r['oido'] === 1 - $o; }));
        if (count($con) < count($ruidos) || $con === []) {
            $m['faltan'][] = $etq;
        }
        if ($con) {
            $m['conRuido']++;
            foreach ($con as $r) {
                $idx = array_search($r['stim'], AudiometriaPaciente::ESTIMULOS, true);
                $rm = $paciente->rangoEnmascaramiento('aerea', $f, $o, 1 - $o, $idx === false ? 0 : (AudiometriaPaciente::CE_TONAL[$idx] ?? 0));
                $min = $rm['minimo'] + ($nivel - $rm['real']);
                if ($min <= $rm['maximo'] && ($r['int'] < $min || $r['int'] > $rm['maximo'])) {
                    $m['fuera'][$etq] = true;
                }
            }
        }
    }

    private static function reglasMascara(string $prueba, array $m): array
    {
        $reglas = [];
        if ($m['pedia'] > 0) {
            $faltan = array_values(array_unique($m['faltan']));
            $reglas[] = [
                'texto' => "{$prueba}: se enmascara donde el tono cruza al otro oído.",
                'cumple' => $faltan === [],
                'logro' => ($m['pedia'] - count($faltan)) / $m['pedia'],
                'detalle' => $faltan === [] ? 'Hubo ruido en el otro oído.' : 'Faltó ruido en el otro oído en ' . self::lista($faltan) . '.',
            ];
        }
        if ($m['conRuido'] > 0) {
            $reglas[] = [
                'texto' => "{$prueba}: el ruido queda entre el mínimo y el máximo.",
                'cumple' => $m['fuera'] === [],
                'logro' => ($m['conRuido'] - count($m['fuera'])) / $m['conRuido'],
                'detalle' => $m['fuera'] === [] ? 'El ruido quedó en la meseta.' : 'Fuera de la meseta en ' . self::lista(array_keys($m['fuera'])) . '.',
            ];
        }
        return $reglas;
    }

    // ---- Utilidades -------------------------------------------------------------

    /** Pérdida sensorioneural en ese oído y frecuencia: aérea alterada sin gap (T05). */
    private static function sensorioneural(AudiometriaPaciente $p, int $f, int $o, int $corte): bool
    {
        $a = $p->umbralReal('aerea', $f, $o);
        return $a > $corte && $a - $p->umbralReal('osea', $f, $o) < AudiometriaPertinencia::GAP_DB;
    }

    private static function umbralAlumno(array $umbrales, int $oido, int $hz): ?int
    {
        $u = null;
        foreach ($umbrales[self::OIDOS[$oido]] ?? [] as $f) {
            if ((int) $f['freq'] === $hz && ($f['estimado'] ?? null) !== null && (int) $f['estimado'] < self::TECHO_DB) {
                $u = (int) $f['estimado'];
            }
        }
        return $u;
    }

    private static function idx(int $hz): ?int
    {
        $i = array_search($hz, AudiometriaPaciente::FRECUENCIAS, true);
        return $i === false ? null : $i;
    }

    private static function promedio(array $xs): float
    {
        $xs = array_values($xs);
        return $xs ? array_sum($xs) / count($xs) : 1.0;
    }

    public static function hz(int $hz): string
    {
        return $hz >= 1000 ? rtrim(rtrim(number_format($hz / 1000, 1, ',', ''), '0'), ',') . ' kHz' : $hz . ' Hz';
    }

    private static function lista(array $items): string
    {
        $items = array_values(array_unique($items));
        if (count($items) <= 1) {
            return (string) ($items[0] ?? '');
        }
        return implode(', ', array_slice($items, 0, -1)) . ' y ' . end($items);
    }
}
