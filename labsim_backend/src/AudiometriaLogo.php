<?php

declare(strict_types=1);

require_once __DIR__ . '/AudiometriaPaciente.php';
require_once __DIR__ . '/AudiometriaRegistro.php';
require_once __DIR__ . '/CaseCharts.php';
require_once __DIR__ . '/CaseProfile.php';

/**
 * Técnica de la logoaudiometría (Bibliografia::TECNICAS T17): SDT, SRT,
 * discriminación y su enmascaramiento, como el libro (H05 §1-5).
 *
 * Lee la línea de tiempo 'logo' de AudiometriaRegistro::leer(): el canal de
 * habla (oído, nivel, prendido), la instrucción vigente, la mano del
 * paciente (SDT), los aciertos que marca el alumno (+1/-1) y cada "Limpiar".
 *
 * El registro no guarda qué palabra se dictó ni qué repitió el paciente: la
 * cuenta del alumno no se puede verificar palabra por palabra. Por eso se
 * evalúa el procedimiento (niveles, pasos, listas, 92 %, tres listas,
 * ruido) y, al lado, lo que tenía el caso (SDT, SRT y su curva de
 * discriminación, CaseCharts::pctLogo) para que el docente compare.
 */
final class AudiometriaLogo
{
    private const OIDOS = ['OD', 'OI'];
    /** Frecuencias del mejor umbral para el SDT (índices de AudiometriaPaciente::FRECUENCIAS, 250-4000). */
    private const SDT_IDX = [1, 2, 3, 4, 5, 6];
    /** PTP: 500, 1000 y 2000 Hz. */
    private const PTP_IDX = [2, 3, 4];
    public const TOL_DB = 5;
    public const UMD_SOBRE_SRT = 20;
    public const UMD_MAXIMO_PCT = 92;
    public const UMD_LISTAS = 3;
    public const UMD_PALABRAS = 25;
    /** Atenuación interaural de la voz (protocolo ORL 2019, H05 §5). */
    public const ATENUACION_VOZ = 45;
    /** Roll-over: una lista más 15 a 20 dB sobre el máximo. */
    private const ROLLOVER_DB = [15, 20];
    /** Desde este PTP no hay logoaudiometría posible en ese oído. */
    private const SIN_LOGO_DB = 90;

    private const FASE = ['escuche_mi_voz' => 'sdt', 'dictar_compuestas' => 'srt', 'dictar_palabras' => 'umd'];

    public static function evaluar(array $registro, array $caso, array $umbralesAlumno = []): ?array
    {
        if (!empty($registro['reconstruido'])) {
            return null;
        }
        $eventos = $registro['logo']['eventos'] ?? [];
        $tramos = self::tramos($eventos);
        $listas = self::listas($eventos);
        if ($tramos === [] && $listas === []) {
            return null;
        }
        $paciente = new AudiometriaPaciente($caso);
        $reglas = [];
        $filas = [];

        // cada tramo de habla con la instrucción de su prueba
        $sinInstr = array_values(array_filter($tramos, static function ($t) { return $t['fase'] === null; }));
        if ($tramos) {
            $reglas[] = [
                'texto' => 'Logoaudiometría: cada prueba con su instrucción ("Escuche mi voz", palabras compuestas, "Dictar palabras").',
                'cumple' => $sinInstr === [],
                'logro' => (count($tramos) - count($sinInstr)) / count($tramos),
                'detalle' => $sinInstr === [] ? 'Cada prueba con su instrucción.'
                    : sprintf('%d presentaciones de voz sin la instrucción de su prueba.', count($sinInstr)),
            ];
        }

        // ---- SDT -------------------------------------------------------------
        $sdtAlumno = [null, null];
        $partMal = $pasoMal = [];
        $nPasos = $nSdt = 0;
        foreach ([0, 1] as $o) {
            $ts = self::de($tramos, 'sdt', $o);
            if ($ts === []) {
                continue;
            }
            $nSdt++;
            $mejor = self::mejorUmbral($paciente, $umbralesAlumno, $o);
            $esperado = $mejor - 10;
            if (abs($ts[0]['nivel'] - $esperado) > self::TOL_DB) {
                $partMal[] = sprintf('%s (partió en %d dB HL; su mejor umbral es %d)', self::OIDOS[$o], $ts[0]['nivel'], $mejor);
            }
            // los pasos, hasta la primera mano
            $prev = null;
            foreach ($ts as $t) {
                if ($prev !== null && $t['nivel'] !== $prev) {
                    $nPasos++;
                    if ($t['nivel'] - $prev !== 5) {
                        $pasoMal[] = sprintf('%s (de %d a %d dB)', self::OIDOS[$o], $prev, $t['nivel']);
                    }
                }
                $prev = $t['nivel'];
                if ($t['mano']) {
                    break;
                }
            }
            // el SDT que anota: el nivel más bajo en que levantó la mano
            foreach ($ts as $t) {
                if ($t['mano'] && ($sdtAlumno[$o] === null || $t['nivel'] < $sdtAlumno[$o])) {
                    $sdtAlumno[$o] = $t['nivel'];
                }
            }
            $filas[] = ['parte' => 'SDT ' . self::OIDOS[$o],
                'anotar' => $sdtAlumno[$o] !== null ? sprintf('%d dB HL (levantó la mano).', $sdtAlumno[$o]) : 'Sin SDT: no levantó la mano.',
                'paciente' => self::valorCaso($caso, 'SDT', $o)];
        }
        if ($nSdt > 0) {
            $reglas[] = [
                'texto' => 'SDT: se parte 10 dB bajo el mejor umbral tonal de 250 Hz a 4 kHz.',
                'cumple' => $partMal === [],
                'logro' => ($nSdt - count($partMal)) / $nSdt,
                'detalle' => $partMal === [] ? 'Partió bien.' : self::lista($partMal) . '.',
            ];
            if ($nPasos > 0) {
                $reglas[] = [
                    'texto' => 'SDT: se sube de 5 en 5 hasta que levante la mano.',
                    'cumple' => $pasoMal === [],
                    'logro' => ($nPasos - count($pasoMal)) / $nPasos,
                    'detalle' => $pasoMal === [] ? 'De 5 en 5.' : 'Saltos de otro tamaño: ' . self::lista($pasoMal) . '.',
                ];
            }
        }

        // ---- SRT -------------------------------------------------------------
        $partMal = $pasoMal = [];
        $nPasos = $nSrt = 0;
        foreach ([0, 1] as $o) {
            $ts = self::de($tramos, 'srt', $o);
            if ($ts === []) {
                continue;
            }
            $nSrt++;
            $sdt = $sdtAlumno[$o] ?? self::numCaso($caso, 'SDT', $o);
            if ($sdt !== null && ($ts[0]['nivel'] < $sdt - self::TOL_DB || $ts[0]['nivel'] > $sdt + 10)) {
                $partMal[] = sprintf('%s (partió en %d dB HL, SDT %d)', self::OIDOS[$o], $ts[0]['nivel'], $sdt);
            }
            $niveles = [];
            foreach ($ts as $t) {
                if ($niveles === [] || end($niveles) !== $t['nivel']) {
                    $niveles[] = $t['nivel'];
                }
            }
            for ($i = 1; $i < count($niveles); $i++) {
                $nPasos++;
                if ($niveles[$i] - $niveles[$i - 1] !== 5) {
                    $pasoMal[] = sprintf('%s (de %d a %d dB)', self::OIDOS[$o], $niveles[$i - 1], $niveles[$i]);
                }
            }
            $filas[] = ['parte' => 'SRT ' . self::OIDOS[$o],
                'anotar' => sprintf('El primer nivel en que repitió una de dos palabras (dictó de %d a %d dB HL; el registro no guarda las palabras).',
                    $niveles[0], end($niveles)),
                'paciente' => self::valorCaso($caso, 'SRT', $o)];
        }
        if ($nSrt > 0) {
            $reglas[] = [
                'texto' => 'SRT: se parte desde el SDT (hasta 10 dB sobre él).',
                'cumple' => $partMal === [],
                'logro' => ($nSrt - count($partMal)) / $nSrt,
                'detalle' => $partMal === [] ? 'Partió desde el SDT.' : self::lista($partMal) . '.',
            ];
            if ($nPasos > 0) {
                $reglas[] = [
                    'texto' => 'SRT: se sube de 5 en 5, dos palabras por nivel.',
                    'cumple' => $pasoMal === [],
                    'logro' => ($nPasos - count($pasoMal)) / $nPasos,
                    'detalle' => $pasoMal === [] ? 'De 5 en 5.' : 'Saltos de otro tamaño: ' . self::lista($pasoMal) . '.',
                ];
            }
        }

        // ---- Discriminación ----------------------------------------------------
        $porOido = [[], []];
        foreach ($listas as $l) {
            if ($l['oido'] !== null) {
                $porOido[$l['oido']][] = $l;
            }
        }
        $inicioMal = $limpiarMal = $decMal = $ldlMal = [];
        $nIni = $nLimp = $nDec = $nLdl = 0;
        $ri = CaseProfile::rolloverDeCaso($caso);
        foreach ([0, 1] as $o) {
            $ls = $porOido[$o];
            if ($ls === []) {
                continue;
            }
            $etq = self::OIDOS[$o];
            $srt = self::numCaso($caso, 'SRT', $o);
            if ($srt !== null) {
                $nIni++;
                if (abs($ls[0]['nivel'] - ($srt + self::UMD_SOBRE_SRT)) > self::TOL_DB) {
                    $inicioMal[] = sprintf('%s (primera lista a %d dB HL; el SRT es %d)', $etq, $ls[0]['nivel'], $srt);
                }
            }
            $ldl = self::ldlVoz($caso, $o);
            $max = 0;
            foreach ($ls as $i => $l) {
                if ($i > 0) {
                    $nLimp++;
                    if (!$l['limpio']) {
                        $limpiarMal[] = sprintf('%s a %d dB', $etq, $l['nivel']);
                    }
                }
                if ($ldl !== null) {
                    $nLdl++;
                    if ($l['nivel'] >= $ldl) {
                        $ldlMal[] = sprintf('%s a %d dB (LDL de la voz ~%d)', $etq, $l['nivel'], $ldl);
                    }
                }
                // qué se hizo después de esta lista
                $sig = $ls[$i + 1] ?? null;
                $listasHechas = $i + 1;
                $max = max($max, $l['pct']);
                if ($l['pct'] >= self::UMD_MAXIMO_PCT) {
                    $nDec++;
                    $rollover = $sig !== null && $sig['nivel'] - $l['nivel'] >= self::ROLLOVER_DB[0] && $sig['nivel'] - $l['nivel'] <= self::ROLLOVER_DB[1];
                    if ($sig !== null && !$rollover) {
                        $decMal[] = sprintf('%s: siguió después del %d %% a %d dB', $etq, $l['pct'], $l['nivel']);
                    }
                    if ($rollover) {
                        break;
                    }
                } elseif ($listasHechas < self::UMD_LISTAS) {
                    $nDec++;
                    if ($sig === null) {
                        $decMal[] = sprintf('%s: paró con %d %% a %d dB sin subir 5 dB', $etq, $l['pct'], $l['nivel']);
                    } elseif ($sig['nivel'] - $l['nivel'] !== 5) {
                        $decMal[] = sprintf('%s: de %d a %d dB con %d %%', $etq, $l['nivel'], $sig['nivel'], $l['pct']);
                    }
                }
            }
            $cfg = self::cfg($caso, $o, (float) ($ri[$o] ?? 0));
            $filas[] = ['parte' => 'Discriminación ' . $etq,
                'anotar' => implode('; ', array_map(static function ($l) {
                    return sprintf('%d/%d = %d %% a %d dB HL', $l['aciertos'], self::UMD_PALABRAS, $l['pct'], $l['nivel']);
                }, $ls)) . sprintf(' → máximo %d %%.', $max),
                'paciente' => $cfg === null ? '—' : implode('; ', array_map(static function ($l) use ($cfg) {
                    return sprintf('~%d %% a %d dB', (int) round(CaseCharts::pctLogo($cfg, (float) $l['nivel'])), $l['nivel']);
                }, $ls)) . sprintf(' (máximo del caso %d %% a %d dB).', (int) $cfg['umd_pct'], (int) $cfg['umd_int'])];
        }
        if ($nIni > 0) {
            $reglas[] = [
                'texto' => 'Discriminación: la primera lista 20 dB sobre el SRT.',
                'cumple' => $inicioMal === [],
                'logro' => ($nIni - count($inicioMal)) / $nIni,
                'detalle' => $inicioMal === [] ? 'A SRT + 20.' : self::lista($inicioMal) . '.',
            ];
        }
        if ($nLimp > 0) {
            $reglas[] = [
                'texto' => 'Discriminación: se limpia el contador antes de cada lista.',
                'cumple' => $limpiarMal === [],
                'logro' => ($nLimp - count($limpiarMal)) / $nLimp,
                'detalle' => $limpiarMal === [] ? 'Limpió antes de cada lista.' : 'Sin limpiar en ' . self::lista($limpiarMal) . ': el % suma la lista anterior.',
            ];
        }
        if ($nDec > 0) {
            $reglas[] = [
                'texto' => 'Discriminación: si no llega a 92 %, se sube 5 dB con otra lista, hasta tres listas.',
                'cumple' => $decMal === [],
                'logro' => ($nDec - count($decMal)) / $nDec,
                'detalle' => $decMal === [] ? 'Buscó el máximo como corresponde.' : self::lista($decMal) . '.',
            ];
        }
        if ($ldlMal) {
            $reglas[] = [
                'texto' => 'Discriminación: sin pasar el LDL.',
                'cumple' => false,
                'logro' => ($nLdl - count($ldlMal)) / max(1, $nLdl),
                'detalle' => 'Sobre la molestia en ' . self::lista($ldlMal) . '.',
            ];
        }
        // en los dos oídos, salvo uno sin logo posible
        $posibles = array_values(array_filter([0, 1], static function ($o) use ($paciente) {
            return self::ptp($paciente, 'aerea', $o) < self::SIN_LOGO_DB;
        }));
        if ($posibles && ($listas || $tramos)) {
            // hecha si hubo listas marcadas o voz con "Dictar palabras" en ese oído
            $faltan = array_values(array_filter($posibles, static function ($o) use ($porOido, $tramos) {
                return $porOido[$o] === [] && self::de($tramos, 'umd', $o) === [];
            }));
            $reglas[] = [
                'texto' => 'La discriminación se mide en los dos oídos.',
                'cumple' => $faltan === [],
                'logro' => (count($posibles) - count($faltan)) / count($posibles),
                'detalle' => $faltan === [] ? 'En los dos.' : 'Faltó ' . self::lista(array_map(static function ($o) { return self::OIDOS[$o]; }, $faltan)) . '.',
            ];
        }

        // ---- Enmascaramiento con ruido de habla ----------------------------------
        $reglas = array_merge($reglas, self::enmascaramiento($tramos, $paciente));

        return ['reglas' => $reglas, 'observaciones' => [], 'hecha' => true, 'resultado' => $filas];
    }

    // ---- Lectura ------------------------------------------------------------------

    /**
     * Tramos de voz: el canal de habla prendido en un oído a un nivel, con la
     * fase (por la instrucción), la mano y el ruido del otro canal. Un cambio
     * de nivel abre otro tramo.
     */
    public static function tramos(array $eventos): array
    {
        $out = [];
        $abierto = null;
        foreach ($eventos as $e) {
            $ch = null;
            foreach ([0, 1] as $c) {
                if (!empty($e['canales'][$c]['on']) && AudiometriaPaciente::estimulo((string) $e['canales'][$c]['stim']) === 'Habla') {
                    $ch = $c;
                }
            }
            $clave = $ch === null ? null : [self::oido((string) $e['canales'][$ch]['output']), (int) $e['canales'][$ch]['int'],
                self::FASE[$e['instruccion']] ?? null];
            if ($abierto !== null && $abierto['_clave'] !== $clave) {
                $out[] = $abierto;
                $abierto = null;
            }
            if ($clave === null || $clave[0] === null) {
                continue;
            }
            if ($abierto === null) {
                $abierto = ['_clave' => $clave, 'oido' => $clave[0], 'nivel' => $clave[1], 'fase' => $clave[2], 't' => (float) $e['t'],
                    'mano' => false, 'ruidos' => []];
            }
            if ($e['accion'] === 'audio_respuesta' && $e['mano']) {
                $abierto['mano'] = true;
            }
            $abierto['ruidos'][] = self::ruido($e['canales'][1 - $ch]);
        }
        if ($abierto !== null) {
            $out[] = $abierto;
        }
        foreach ($out as &$t) {
            unset($t['_clave']);
        }
        unset($t);
        return $out;
    }

    /**
     * Listas de discriminación: los aciertos que marca el alumno, de un
     * "Limpiar" al siguiente o hasta que cambia el nivel o el oído.
     */
    public static function listas(array $eventos): array
    {
        $out = [];
        $actual = null;
        $limpio = true;
        foreach ($eventos as $e) {
            if ($e['accion'] === 'audio_logo_reset') {
                if ($actual !== null) {
                    $out[] = $actual;
                    $actual = null;
                }
                $limpio = true;
                continue;
            }
            if ($e['accion'] !== 'audio_logo_response') {
                continue;
            }
            $nivel = (int) ($e['p']['intensity'] ?? 0);
            $oido = null;
            foreach ([0, 1] as $c) {
                if (AudiometriaPaciente::estimulo((string) $e['canales'][$c]['stim']) === 'Habla') {
                    $oido = self::oido((string) $e['canales'][$c]['output']);
                    break;
                }
            }
            if ($actual !== null && ($actual['nivel'] !== $nivel || $actual['oido'] !== $oido)) {
                $out[] = $actual;
                $actual = null;
                $limpio = false;
            }
            if ($actual === null) {
                $actual = ['oido' => $oido, 'nivel' => $nivel, 'aciertos' => 0, 'limpio' => $limpio];
                $limpio = false;
            }
            $actual['aciertos'] = max(0, $actual['aciertos'] + (!empty($e['p']['correct']) ? 1 : -1));
        }
        if ($actual !== null) {
            $out[] = $actual;
        }
        foreach ($out as &$l) {
            $l['pct'] = (int) round(100 * min($l['aciertos'], self::UMD_PALABRAS) / self::UMD_PALABRAS);
        }
        unset($l);
        return $out;
    }

    /**
     * Ruido de habla en el oído no evaluado donde la voz cruza: voz − PTP
     * óseo del no evaluado ≥ 45. Mínimo = voz − 45 − PTP óseo + PTP aéreo del
     * no evaluado; máximo = PTP óseo del evaluado + 45 (H05 §5).
     */
    private static function enmascaramiento(array $tramos, AudiometriaPaciente $p): array
    {
        $pedia = $faltan = $conRuido = $fuera = [];
        foreach ($tramos as $t) {
            $o = (int) $t['oido'];
            $ne = 1 - $o;
            $oseaNe = self::ptp($p, 'osea', $ne);
            if ($t['nivel'] - $oseaNe < self::ATENUACION_VOZ) {
                continue;
            }
            $k = self::OIDOS[$o] . ' a ' . $t['nivel'] . ' dB';
            $pedia[$k] = true;
            $rs = array_values(array_filter($t['ruidos'], static function ($r) use ($ne) { return $r !== null && $r['oido'] === $ne; }));
            if ($rs === []) {
                $faltan[$k] = true;
                continue;
            }
            $conRuido[$k] = true;
            $r = end($rs);
            $min = $t['nivel'] - self::ATENUACION_VOZ - $oseaNe + self::ptp($p, 'aerea', $ne);
            $max = self::ptp($p, 'osea', $o) + self::ATENUACION_VOZ;
            if ($r['stim'] !== 'Speech Noise') {
                $fuera[$k] = 'con ' . $r['stim'] . ': va ruido de habla';
            } elseif ($min <= $max && ($r['int'] < $min || $r['int'] > $max)) {
                $fuera[$k] = sprintf('ruido %d dB, meseta %d a %d', $r['int'], $min, $max);
            }
        }
        $reglas = [];
        if ($pedia) {
            $reglas[] = [
                'texto' => 'Logoaudiometría: se enmascara con ruido de habla donde la voz cruza al otro oído.',
                'cumple' => $faltan === [],
                'logro' => (count($pedia) - count($faltan)) / count($pedia),
                'detalle' => $faltan === [] ? 'Enmascaró donde la voz cruzaba.' : 'Faltó ruido en ' . self::lista(array_keys($faltan)) . ': el otro oído pudo contestar.',
            ];
        }
        if ($conRuido) {
            $reglas[] = [
                'texto' => 'Logoaudiometría: el ruido queda entre el mínimo y el máximo.',
                'cumple' => $fuera === [],
                'logro' => (count($conRuido) - count($fuera)) / count($conRuido),
                'detalle' => $fuera === [] ? 'El ruido quedó en la meseta.' : self::lista(array_map(static function ($k, $v) { return "{$k} ({$v})"; }, array_keys($fuera), $fuera)) . '.',
            ];
        }
        return $reglas;
    }

    // ---- Utilidades -------------------------------------------------------------

    private static function de(array $tramos, string $fase, int $o): array
    {
        return array_values(array_filter($tramos, static function ($t) use ($fase, $o) { return $t['fase'] === $fase && $t['oido'] === $o; }));
    }

    private static function ruido(array $canal): ?array
    {
        $stim = AudiometriaPaciente::estimulo((string) ($canal['stim'] ?? ''));
        if (empty($canal['on']) || !in_array($stim, ['Narrow Band Noise', 'White Noise', 'Speech Noise', 'Pink Noise'], true)) {
            return null;
        }
        return ['stim' => $stim, 'int' => (int) $canal['int'], 'oido' => self::oido((string) $canal['output'])];
    }

    /** El mejor umbral de 250 a 4000 Hz: el del alumno si lo tomó, si no el real. */
    private static function mejorUmbral(AudiometriaPaciente $p, array $umbrales, int $o): int
    {
        $vals = [];
        foreach (self::SDT_IDX as $f) {
            $hz = AudiometriaPaciente::FRECUENCIAS[$f];
            $u = null;
            foreach ($umbrales[self::OIDOS[$o]] ?? [] as $x) {
                if ((int) $x['freq'] === $hz && ($x['estimado'] ?? null) !== null && (int) $x['estimado'] < 120) {
                    $u = (int) $x['estimado'];
                }
            }
            $vals[] = $u ?? $p->umbralReal('aerea', $f, $o);
        }
        return min($vals);
    }

    private static function ptp(AudiometriaPaciente $p, string $via, int $o): int
    {
        $s = 0;
        foreach (self::PTP_IDX as $f) {
            $s += $p->umbralReal($via, $f, $o);
        }
        return (int) round($s / count(self::PTP_IDX));
    }

    /** LDL de la voz: el promedio del LDL de 500 a 2000 Hz de ese oído (como response._ldl_voz). */
    private static function ldlVoz(array $caso, int $o): ?int
    {
        $v = [];
        foreach (self::PTP_IDX as $f) {
            if (isset($caso['LDL'][$f][$o]) && is_numeric($caso['LDL'][$f][$o])) {
                $v[] = (float) $caso['LDL'][$f][$o];
            }
        }
        return $v ? (int) round(array_sum($v) / count($v)) : null;
    }

    private static function numCaso(array $caso, string $k, int $o): ?int
    {
        $v = $caso[$k][$o] ?? null;
        return is_numeric($v) ? (int) $v : null;
    }

    private static function valorCaso(array $caso, string $k, int $o): string
    {
        $v = self::numCaso($caso, $k, $o);
        return $v === null ? '—' : "{$v} dB HL.";
    }

    /** La curva de discriminación del caso (la misma del PDF, CaseSheetPdf::logoaudiometria). */
    private static function cfg(array $caso, int $o, float $ri): ?array
    {
        $umd = $caso['UMD'][$o] ?? null;
        $srt = self::numCaso($caso, 'SRT', $o);
        if (!is_array($umd) || $srt === null) {
            return null;
        }
        return ['sdt' => (float) (self::numCaso($caso, 'SDT', $o) ?? $srt), 'srt' => (float) $srt,
            'umd_int' => (float) ($umd['int'] ?? 35), 'umd_pct' => (float) ($umd['percentage'] ?? 100), 'ri' => $ri];
    }

    private static function oido(string $output): ?int
    {
        if ($output === 'Derecha') {
            return 0;
        }
        return $output === 'Izquierda' ? 1 : null;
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
