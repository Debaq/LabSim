<?php

declare(strict_types=1);

/**
 * Técnica de la polisomnografía y la poligrafía respiratoria
 * (Bibliografia::TECNICAS T16), desde el informe POLISOMNOGRAFIA que sube la
 * app y la noche de verdad que manda aparte (report_verdad 'noche':
 * nasal/sueno.py verdad_informe). Técnica del libro: H31.
 *
 * Port al backend de scripts/nasal/revisar_psg.py: cada evento del alumno
 * se cruza con los de verdad (bien, tipo equivocado, sobra) y cada apnea o
 * hipopnea de verdad sin nada encima se le pasó. Sin la verdad (informes de
 * antes del 2026-11-29 que no se recalcularon) se evalúa todo lo demás.
 *
 * Las listas del estudio (SENSORES, BIOCAL) son copia de nasal/sueno.py; el
 * test las compara con el archivo de la app.
 */
final class PsgTecnica
{
    /** clave => va en la poligrafía (sueno.SENSORES). */
    public const SENSORES = ['eeg' => false, 'eog' => false, 'emg' => false, 'termico' => false, 'canula' => true,
        'torax' => true, 'abd' => true, 'spo2' => true, 'ron' => true, 'pos' => true];
    public const NOMBRE_SENSOR = ['eeg' => 'EEG', 'eog' => 'EOG', 'emg' => 'EMG mentoniano', 'termico' => 'sensor térmico',
        'canula' => 'cánula nasal', 'torax' => 'banda de tórax', 'abd' => 'banda de abdomen', 'spo2' => 'oxímetro',
        'ron' => 'micrófono de ronquido', 'pos' => 'sensor de posición'];
    /** Biocalibraciones de la polisomnografía (sueno.BIOCAL). */
    public const BIOCAL = ['ojos_abiertos', 'ojos_cerrados', 'mire_a_los_lados', 'mire_arriba_abajo', 'parpadee',
        'apriete_dientes', 'respire_nariz', 'respire_boca', 'aguante', 'ronque'];
    public const CORTO = ['ao' => 'AO', 'am' => 'AM', 'ac' => 'AC', 'h' => 'H', 'rera' => 'RERA'];
    /** Lo que el informe no escribe: diagnóstico ni tratamiento (H31, Errores frecuentes). */
    private const PROHIBIDO = ['/\bSA[HO]{1,2}S\b/u', '/s[ií]ndrome/iu', '/\bCPAP\b/u', '/roncador simple/iu', '/no tiene nada/iu',
        '/debe dormir/iu', '/necesita/iu', '/\bdiagn[oó]stic/iu', '/tratamiento/iu', '/cirug[ií]a/iu'];
    /**
     * Decir que NO se diagnostica no es diagnosticar: "No incluye diagnóstico
     * ni indicación terapéutica" (9 de 16 informes de ETMP172) se saca
     * antes de buscar lo prohibido.
     */
    private const NEGADO = '/\b(no|sin|ni)\s+(incluye\s+|se\s+hace\s+|es\s+(un\s+)?|constituye\s+|emite\s+|entrega\s+)?(un\s+|el\s+|la\s+)?(diagn[oó]stic\w*|tratamiento\w*|indicaci[oó]n\w*(\s+terap[eé]utic\w*)?)/iu';

    /** La poligrafía pide al menos 4 h de buena señal (Kapur y cols., 2017). */
    public const PG_MIN_MINUTOS = 240;

    /** Gravedad por IAH (H31): < 5 normal, < 15 leve, < 30 moderada, ≥ 30 grave. */
    public static function gravedad(?float $iah): ?string
    {
        if ($iah === null) {
            return null;
        }
        return $iah < 5 ? 'normal' : ($iah < 15 ? 'leve' : ($iah < 30 ? 'moderada' : 'grave'));
    }

    /** La sección, o null si el informe no trae estudio. */
    public static function evaluar(?array $data, ?array $noche): ?array
    {
        if (!is_array($data) || empty($data['estudio'])) {
            return null;
        }
        $estudio = (string) $data['estudio'];
        $psg = $estudio === 'psg';
        $nombre = $psg ? 'polisomnografía' : 'poligrafía';
        $reglas = [];
        $filas = [];

        // montaje del estudio elegido
        $req = $noche['sensores'] ?? array_keys(array_filter(self::SENSORES, static function ($pg) use ($psg) { return $psg || $pg; }));
        $montaje = array_values(array_filter((array) ($data['montaje'] ?? []), 'is_string'));
        $faltan = array_values(array_diff($req, $montaje));
        $reglas[] = [
            'texto' => 'Estudio de sueño: el montaje completo del estudio elegido.',
            'cumple' => $faltan === [],
            'logro' => (count($req) - count($faltan)) / max(1, count($req)),
            'detalle' => $faltan === [] ? "Montaje completo de la {$nombre}."
                : 'Faltó ' . self::lista(array_map(static function ($k) { return self::NOMBRE_SENSOR[$k] ?? $k; }, $faltan)) . '.',
        ];
        // las biocalibraciones están en la app desde el 2026-11-16 (12:40):
        // un informe sin 'bio' es de antes y no se le exigen
        if ($psg && array_key_exists('bio', $data)) {
            $hechas = [];
            foreach ((array) ($data['bio'] ?? []) as $b) {
                if (is_array($b) && isset($b[1])) {
                    $hechas[(string) $b[1]] = true;
                }
            }
            $bio = $noche['biocal'] ?? self::BIOCAL;
            $n = count(array_intersect($bio, array_keys($hechas)));
            $reglas[] = [
                'texto' => 'Polisomnografía: biocalibraciones antes de apagar las luces.',
                'cumple' => $n === count($bio),
                'logro' => $n / max(1, count($bio)),
                'detalle' => sprintf('Hizo %d de %d maniobras.', $n, count($bio)),
            ];
        } elseif (!$psg) {
            $min = (float) ($data['indices']['min validos'] ?? 0);
            $reglas[] = [
                'texto' => 'Poligrafía: al menos 4 h de registro con buena señal.',
                'cumple' => $min >= self::PG_MIN_MINUTOS,
                'detalle' => sprintf('%s h válidas.', self::num($min / 60)),
            ];
        }
        $reglas[] = [
            'texto' => 'Estudio de sueño: la noche se registra completa antes de cerrar.',
            'cumple' => ($data['t_actual'] ?? null) === null,
            'detalle' => ($data['t_actual'] ?? null) === null ? 'Noche completa.' : 'Cerró con la noche todavía corriendo.',
        ];

        // la puntuación contra la noche de verdad
        $eventos = [];
        foreach ((array) ($data['eventos'] ?? []) as $e) {
            if (is_array($e) && isset(self::CORTO[$e['tipo'] ?? ''])) {
                $eventos[] = ['t' => (int) $e['t'], 'dur' => (int) $e['dur'], 'tipo' => (string) $e['tipo'], 'auto' => !empty($e['auto'])];
            }
        }
        if (is_array($noche) && is_array($noche['eventos'] ?? null)) {
            $c = self::comparar($eventos, $noche['eventos']);
            $n = count($eventos);
            $mal = self::cuentaMal($c['mal']);
            $reglas[] = [
                'texto' => 'Estudio de sueño: cada evento marcado existe y tiene su tipo (obstructiva, central, mixta, hipopnea).',
                'cumple' => $n > 0 && count($c['bien']) === $n,
                'logro' => $n > 0 ? count($c['bien']) / $n : 0.0,
                'detalle' => $n === 0 ? 'No puntuó eventos.' : sprintf('%d de %d bien%s%s.', count($c['bien']), $n,
                    $c['mal'] ? '; con otro tipo: ' . $mal : '',
                    $c['sobra'] ? sprintf('; %d que no existen (%d de la automática sin revisar)', count($c['sobra']),
                        count(array_filter($c['sobra'], static function ($e) { return $e['auto']; }))) : ''),
            ];
            $v = count(array_filter($noche['eventos'], static function ($x) { return ($x['tipo'] ?? '') !== 'rera'; }));
            $reglas[] = [
                'texto' => 'Estudio de sueño: no se pasa ninguna apnea ni hipopnea.',
                'cumple' => $c['perdidos'] === [],
                'logro' => $v > 0 ? ($v - count($c['perdidos'])) / $v : 1.0,
                'detalle' => $c['perdidos'] === [] ? 'Ninguna se le pasó.' : sprintf('Se le pasaron %d de %d (%s).', count($c['perdidos']), $v,
                    self::cuentaTipos($c['perdidos'])),
            ];
            $filas[] = ['parte' => 'Eventos', 'anotar' => sprintf('Puntuó %d: %d bien, %d con otro tipo, %d que no existen; se le pasaron %d.',
                $n, count($c['bien']), count($c['mal']), count($c['sobra']), count($c['perdidos'])),
                'paciente' => sprintf('%d apneas e hipopneas (%s).', $v, self::cuentaTipos(array_filter($noche['eventos'], static function ($x) {
                    return ($x['tipo'] ?? '') !== 'rera';
                })))];
        }

        // regla de hipopnea, gravedad y el texto
        $regla = (string) ($data['regla'] ?? '3');
        $reglas[] = [
            'texto' => 'Estudio de sueño: hipopneas con la regla recomendada (desaturación ≥ 3 % o despertar).',
            'cumple' => $regla === '3',
            'detalle' => $regla === '3' ? 'Regla del 3 % o despertar.' : 'Quedó con la regla del 4 %.',
        ];
        $iah = isset($data['indices']['IAH']) && is_numeric($data['indices']['IAH']) ? (float) $data['indices']['IAH'] : null;
        $suya = self::gravedad($iah);
        $eligio = (string) ($data['gravedad'] ?? '');
        $reglas[] = [
            'texto' => 'Estudio de sueño: la gravedad corresponde a su IAH (< 5, 5 a 15, 15 a 30, 30 o más).',
            'cumple' => $eligio !== '' && $eligio === $suya,
            'detalle' => $eligio === '' ? 'No eligió gravedad.'
                : ($eligio === $suya ? 'Calza.' : sprintf('Eligió %s; con su IAH de %s corresponde %s.', $eligio, self::num((float) $iah), $suya ?? '—')),
        ];
        $texto = trim(((string) ($data['hallazgos'] ?? '')) . ' ' . ((string) ($data['conclusion'] ?? '')));
        $prohibido = [];
        $sinNegados = (string) preg_replace(self::NEGADO, ' ', $texto);
        foreach (self::PROHIBIDO as $re) {
            if (preg_match($re, $sinNegados, $m)) {
                $prohibido[] = '"' . $m[0] . '"';
            }
        }
        $sinTexto = trim((string) ($data['conclusion'] ?? '')) === '';
        $reglas[] = [
            'texto' => 'Estudio de sueño: el informe dice qué regla de hipopnea usó.',
            'cumple' => !$sinTexto && (bool) preg_match('/(3|4)\s*%|regla/iu', $texto),
            'detalle' => $sinTexto ? 'Sin conclusión.' : (preg_match('/(3|4)\s*%|regla/iu', $texto) ? 'Lo dice.' : 'No dice la regla: con 3 % o con 4 % el IAH cambia.'),
        ];
        $reglas[] = [
            'texto' => 'Estudio de sueño: el informe describe, sin diagnóstico ni tratamiento.',
            'cumple' => !$sinTexto && $prohibido === [],
            'detalle' => $sinTexto ? 'Sin conclusión.' : ($prohibido === [] ? 'Describe.' : 'Escribe ' . self::lista($prohibido) . ': el diagnóstico es del médico.'),
        ];
        $filas[] = ['parte' => 'IAH', 'anotar' => $iah === null ? '—' : sprintf('%s por hora%s con la regla del %s %% → %s.', self::num($iah),
            $psg ? ' de sueño' : ' de registro', $regla, $suya),
            'paciente' => isset($noche['iah']) ? sprintf('Bien puntuada: %s con 3 %%, %s con 4 %% → %s.', self::num((float) ($noche['iah']['3'] ?? 0)),
                self::num((float) ($noche['iah']['4'] ?? 0)), (string) ($noche['gravedad'] ?? '—')) : '—'];
        return ['reglas' => $reglas, 'observaciones' => $noche === null ? ['Sin la noche de verdad: la puntuación de los eventos no se corrige.'] : [],
            'resultado' => $filas];
    }

    /** Como revisar_psg.comparar: bien, tipo equivocado [alumno, verdad], sobra, perdidos (sin RERA). */
    public static function comparar(array $eventos, array $verdad): array
    {
        $cruza = static function (array $a, array $b): bool {
            return $a['t'] < $b['t'] + $b['dur'] && $b['t'] < $a['t'] + $a['dur'];
        };
        $bien = $mal = $sobra = [];
        foreach ($eventos as $e) {
            $v = null;
            foreach ($verdad as $x) {
                if ($cruza($e, $x)) {
                    $v = $x;
                    break;
                }
            }
            if ($v === null) {
                $sobra[] = $e;
            } elseif ($v['tipo'] === $e['tipo']) {
                $bien[] = $e;
            } else {
                $mal[] = [$e, $v];
            }
        }
        $perdidos = [];
        foreach ($verdad as $x) {
            if (($x['tipo'] ?? '') === 'rera') {
                continue;
            }
            $tocado = false;
            foreach ($eventos as $e) {
                if ($cruza($e, $x)) {
                    $tocado = true;
                    break;
                }
            }
            if (!$tocado) {
                $perdidos[] = $x;
            }
        }
        return ['bien' => $bien, 'mal' => $mal, 'sobra' => $sobra, 'perdidos' => $perdidos];
    }

    /** "AC (era AO) ×3, H (era AO) ×1". */
    private static function cuentaMal(array $mal): string
    {
        $c = [];
        foreach ($mal as [$e, $v]) {
            $k = self::CORTO[$e['tipo']] . ' (era ' . (self::CORTO[$v['tipo']] ?? $v['tipo']) . ')';
            $c[$k] = ($c[$k] ?? 0) + 1;
        }
        arsort($c);
        return implode(', ', array_map(static function ($k, $n) { return "{$k} ×{$n}"; }, array_keys($c), $c));
    }

    /** "12 AO, 3 H". */
    private static function cuentaTipos(array $evs): string
    {
        $c = [];
        foreach ($evs as $x) {
            $k = self::CORTO[$x['tipo']] ?? $x['tipo'];
            $c[$k] = ($c[$k] ?? 0) + 1;
        }
        arsort($c);
        return implode(', ', array_map(static function ($k, $n) { return "{$n} {$k}"; }, array_keys($c), $c));
    }

    private static function num(float $x): string
    {
        return rtrim(rtrim(number_format($x, 1, ',', ''), '0'), ',');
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
