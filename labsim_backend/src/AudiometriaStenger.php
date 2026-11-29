<?php

declare(strict_types=1);

require_once __DIR__ . '/AudiometriaPaciente.php';
require_once __DIR__ . '/AudiometriaRegistro.php';
require_once __DIR__ . '/AudiometriaPertinencia.php';

/**
 * Técnica del Stenger (Bibliografia::TECNICAS T18), como el libro (H06
 * §Pérdida no orgánica). Si correspondía hacerlo lo dice T05
 * (AudiometriaPertinencia); acá, cómo se hizo.
 *
 * Lee las presentaciones de AudiometriaRegistro::leer(): el Stenger es el
 * mismo tono en los dos oídos a la vez (dos presentaciones 'supra' que no
 * vienen de una instrucción de supraliminar). El oído "bueno" es el de
 * mejor umbral informado (Aerea_mkg: lo que el paciente da, también el que
 * finge).
 */
final class AudiometriaStenger
{
    private const OIDOS = ['OD', 'OI'];
    public const SOBRE_BUENO_DB = 10;
    public const BAJO_MALO_DB = 10;
    private const TOL_DB = 5;
    /** El tono solo al oído bueno, hasta este tiempo antes del primer par. */
    private const ANTES_S = 120.0;

    public static function evaluar(array $registro, array $caso, array $umbralesAlumno = []): ?array
    {
        if (!empty($registro['reconstruido'])) {
            return null;
        }
        $pres = $registro['presentaciones'] ?? [];
        $pares = self::pares($pres);
        if ($pares === []) {
            return null;
        }
        $paciente = new AudiometriaPaciente($caso);
        $porFreq = [];
        foreach ($pares as $par) {
            $porFreq[$par['freq']][] = $par;
        }
        $instrMal = $monoMal = $nivelMal = $filas = [];
        foreach ($porFreq as $hz => $ps) {
            $f = array_search((int) $hz, AudiometriaPaciente::FRECUENCIAS, true);
            if ($f === false) {
                continue;
            }
            $etq = self::hz((int) $hz);
            $informado = [self::umbral($umbralesAlumno, 0, (int) $hz) ?? $paciente->umbralReal('aerea', $f, 0),
                self::umbral($umbralesAlumno, 1, (int) $hz) ?? $paciente->umbralReal('aerea', $f, 1)];
            // sin 20 dB de diferencia no es una situación de Stenger: lo dice
            // T05 ("hecho sin el requisito"); la técnica no se juzga
            if (abs($informado[0] - $informado[1]) < AudiometriaPertinencia::DIFERENCIA_DB) {
                continue;
            }
            $bueno = $informado[0] <= $informado[1] ? 0 : 1;
            $malo = 1 - $bueno;
            foreach ($ps as $par) {
                if (!in_array($par['instruccion'], AudiometriaRegistro::INSTR_AEREA, true)) {
                    $instrMal[$etq] = true;
                }
            }
            $primero = $ps[0];
            // antes, el tono solo al oído bueno a su umbral + 10
            $mono = false;
            foreach ($pres as $x) {
                if ($x['t_on'] < $primero['t'] && $x['t_on'] >= $primero['t'] - self::ANTES_S && $x['oido'] === $bueno
                    && (int) $x['freq'] === (int) $hz && ($x['prueba'] ?? '') === 'aereos'
                    && abs($x['int'] - ($informado[$bueno] + self::SOBRE_BUENO_DB)) <= self::TOL_DB) {
                    $mono = true;
                }
            }
            if (!$mono) {
                $monoMal[] = $etq;
            }
            $okB = abs($primero['niv'][$bueno] - ($informado[$bueno] + self::SOBRE_BUENO_DB)) <= self::TOL_DB;
            $okM = abs($primero['niv'][$malo] - ($informado[$malo] - self::BAJO_MALO_DB)) <= self::TOL_DB;
            if (!$okB || !$okM) {
                $nivelMal[] = sprintf('%s (bueno %s a %d dB, malo %s a %d dB; umbrales informados %d y %d)', $etq,
                    self::OIDOS[$bueno], $primero['niv'][$bueno], self::OIDOS[$malo], $primero['niv'][$malo], $informado[$bueno], $informado[$malo]);
            }
            $respondio = $primero['oyo'];
            $simulado = !empty(array_values((array) ($caso['Stenger'] ?? []))[$malo] ?? false);
            $filas[] = ['parte' => 'Stenger ' . $etq, 'anotar' => $respondio === null ? 'Sin respuesta registrada.'
                : ($respondio ? 'Negativo: respondió con el tono en los dos oídos.' : 'Positivo: dejó de responder (pérdida no orgánica en ' . self::OIDOS[$malo] . ').'),
                'paciente' => $simulado ? 'Pérdida no orgánica en ' . self::OIDOS[$malo] . ': positivo.' : 'Pérdida real: negativo.'];
        }
        $n = count($filas);
        if ($n === 0) {
            return null;
        }
        $reglas = [
            [
                'texto' => 'Stenger: con la instrucción de los umbrales, sin anunciar otra prueba.',
                'cumple' => $instrMal === [],
                'logro' => ($n - count($instrMal)) / $n,
                'detalle' => $instrMal === [] ? 'Con la instrucción de los umbrales.' : 'Con otra instrucción en ' . self::lista(array_keys($instrMal)) . '.',
            ],
            [
                'texto' => 'Stenger: primero el tono solo al oído bueno, 10 dB sobre su umbral.',
                'cumple' => $monoMal === [],
                'logro' => ($n - count($monoMal)) / $n,
                'detalle' => $monoMal === [] ? 'Comprobó que responde con el oído bueno.' : 'No lo hizo en ' . self::lista($monoMal) . '.',
            ],
            [
                'texto' => 'Stenger: el oído bueno 10 dB sobre su umbral y el malo 10 dB bajo el umbral informado.',
                'cumple' => $nivelMal === [],
                'logro' => ($n - count($nivelMal)) / $n,
                'detalle' => $nivelMal === [] ? 'Niveles de la prueba.' : self::lista($nivelMal) . '.',
            ],
        ];
        return ['reglas' => $reglas, 'observaciones' => [], 'hecha' => true, 'resultado' => $filas];
    }

    /**
     * Los pares del Stenger: dos presentaciones 'supra' a la vez, una por
     * oído, en la misma frecuencia, sin instrucción de supraliminar (si no,
     * es otra prueba de dos tonos, como el Fowler).
     */
    public static function pares(array $pres): array
    {
        $cand = array_values(array_filter($pres, static function ($x) {
            return ($x['prueba'] ?? '') === 'supra' && $x['oido'] !== null && ($x['via'] ?? '') === 'aerea'
                && AudiometriaRegistro::pruebaDeInstruccion($x['instruccion'] ?? null) !== 'supra';
        }));
        $out = [];
        $usado = [];
        foreach ($cand as $i => $a) {
            if (isset($usado[$i])) {
                continue;
            }
            foreach ($cand as $j => $b) {
                if ($j <= $i || isset($usado[$j]) || $b['oido'] === $a['oido'] || (int) $b['freq'] !== (int) $a['freq']
                    || abs($b['t_on'] - $a['t_on']) > 1.5) {
                    continue;
                }
                $niv = [];
                $niv[$a['oido']] = (int) $a['int'];
                $niv[$b['oido']] = (int) $b['int'];
                $oyo = ($a['oyo'] === null && $b['oyo'] === null) ? null : (bool) ($a['oyo'] || $b['oyo']);
                $out[] = ['t' => min($a['t_on'], $b['t_on']), 'freq' => (int) $a['freq'], 'niv' => $niv, 'oyo' => $oyo,
                    'instruccion' => $a['instruccion'] ?? $b['instruccion']];
                $usado[$i] = $usado[$j] = true;
                break;
            }
        }
        return $out;
    }

    private static function umbral(array $umbrales, int $oido, int $hz): ?int
    {
        $u = null;
        foreach ($umbrales[self::OIDOS[$oido]] ?? [] as $f) {
            if ((int) $f['freq'] === $hz && ($f['estimado'] ?? null) !== null && (int) $f['estimado'] < 120) {
                $u = (int) $f['estimado'];
            }
        }
        return $u;
    }

    private static function hz(int $hz): string
    {
        return $hz >= 1000 ? ($hz / 1000) . ' kHz' : $hz . ' Hz';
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
