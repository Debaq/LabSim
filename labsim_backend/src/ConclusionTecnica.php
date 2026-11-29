<?php

declare(strict_types=1);

require_once __DIR__ . '/InformeCierre.php';

/**
 * La conclusión escrita de los informes de potenciales (PEATC, ECochG,
 * corticales, P300, MMN): lo que el alumno informa con sus palabras. El
 * programa de la asignatura pide "informar los resultados con lenguaje
 * técnico" e "identificar las alteraciones" (topodiagnóstico); hasta
 * 2026-11-29 ese texto se guardaba pero no se leía.
 *
 * - Toda conclusión dice el resultado de cada oído, OD y OI (regla del
 *   docente: un informe habla de los dos oídos).
 * - En el PEATC, lo que dice de cada oído (normal o hipoacusia, y su tipo)
 *   se compara con el paciente en el rango del click (2 a 4 kHz).
 *
 * El texto se lee por frases y cláusulas: "audición normal en OD e
 * hipoacusia sensorioneural en OI" son dos lecturas, una por oído;
 * "bilateral" o "ambos oídos" vale para los dos.
 */
final class ConclusionTecnica
{
    /** Exámenes con conclusión libre que se lee. */
    public const EXAMENES = ['peatc', 'ecochg', 'latencia_media', 'latencia_tardia', 'p300', 'mmn'];

    /** Promedio de 2, 3 y 4 kHz (dB HL) hasta el que el PEATC con click es normal. */
    public const NORMAL_DB = 25;

    /** Umbral con click (dB nHL) hasta el que el PEATC es normal. */
    public const NORMAL_NHL = 30;

    /** Umbral con click (dB nHL) desde el que no hay respuesta al máximo del equipo. */
    public const SIN_RESPUESTA_NHL = 95;

    private const RE_OD = '/\b(od|o\.d\.|oído derecho|oido derecho|derech[oa])\b/u';
    private const RE_OI = '/\b(oi|o\.i\.|oído izquierdo|oido izquierdo|izquierd[oa])\b/u';
    private const RE_AMBOS = '/\b(bilateral(es|mente)?|ambos oídos|ambos oidos|ambos lados|ambos)\b/u';
    private const RE_NORMAL = '/\b(normal(es)?|indemne|dentro de (los )?(rangos?|valores|límites|limites) (de )?normal)/u';
    private const RE_ALTERADA = '/(hipoacus|hipoacuas|pérdida|perdida|sordera|cofosis|neuropat|retrococlear|alterad|ausencia de (respuesta|onda)|sin respuesta|no (se )?(observa|encuentra|registra|obtiene|aparece)n? (respuesta|onda))/u';
    private const TIPOS = [
        'neural' => '/(retro\\s*-?\\s*co?c?lear|neuropat|\\bneural|interpe(a)?c?k.*prolongad|desincroni)/u',
        'conductiva' => '/(conductiv|transmisi|de conducci)/u',
        'mixta' => '/\bmixta\b/u',
        'coclear' => '/(sensorioneural|sensorineural|sensoroneural|neurosensorial|sensorial|coclear|endococlear)/u',
    ];

    /**
     * Las reglas de la conclusión de un informe. $examen: clave de
     * AtencionTecnica::EXAMENES. Vacío si el examen no tiene conclusión
     * que leer.
     */
    public static function reglas(string $examen, ?array $informe, array $caso): array
    {
        if (!in_array($examen, self::EXAMENES, true) || !is_array($informe) || !array_key_exists('conclusion', $informe)) {
            return [];
        }
        $texto = trim((string) $informe['conclusion']);
        $lect = self::leer($texto);
        $dice = array_keys(array_filter(['OD' => $lect['OD'], 'OI' => $lect['OI']], static function ($l) { return $l !== []; }));
        $out = [[
            'texto' => 'La conclusión dice el resultado de cada oído (OD y OI).',
            'cumple' => count($dice) === 2,
            'logro' => count($dice) / 2,
            'detalle' => $texto === '' ? 'Sin conclusión.' : (count($dice) === 2 ? 'Habla de los dos oídos.'
                : ($dice === [] ? 'No dice de qué oído habla.' : 'Solo habla de ' . $dice[0] . '.')),
            'peso' => 1,
        ]];
        if ($examen === 'peatc' && $texto !== '') {
            // "Examen sugiere audición normal", sin oídos: ya descontó la
            // regla anterior; para lo que dice, vale para los dos (salvo
            // "unilateral", que no dice cuál)
            if ($dice === [] && $lect['sin_oido'] !== [] && !preg_match('/unilateral/u', mb_strtolower($texto))) {
                $lect['OD'] = $lect['OI'] = $lect['sin_oido'];
            }
            $r = self::corresponde($lect, InformeCierre::cuadroCaso($caso), $caso);
            if ($r !== null) {
                $out[] = $r;
            }
        }
        return $out;
    }

    /**
     * Lo que dice de cada oído: ['OD' => [lecturas], 'OI' => [...]], cada
     * lectura ['estado' => 'normal'|'alterada'|null, 'tipo' => clave de
     * TIPOS|null], y 'sin_oido': lo que dicen las frases que no nombran
     * ningún oído ni "bilateral".
     */
    public static function leer(string $texto): array
    {
        $out = ['OD' => [], 'OI' => [], 'sin_oido' => []];
        // "sensorial/neural" es sensorioneural, no retrococlear
        $t = preg_replace('/sensorial\s*[\/-]\s*neural/u', 'sensorioneural', mb_strtolower($texto));
        foreach (preg_split('/\n|;|\.(?=\s|$)/u', $t) as $frase) {
            $ambosFrase = (bool) preg_match(self::RE_AMBOS, $frase);
            $clausulas = preg_split('/(?<!\d),(?!\d)|\s+(?:y|e)\s+(?=(?:en\s+)?(?:la\s+|el\s+)?(?:audici|hipoacus|hipoacuas|normal|od\b|oi\b|oído|oido|patr|p[ée]rdida|neuropat|retrococlear))/u', $frase);
            $sinOido = [];
            $pendiente = [];   // oídos nombrados sin lectura: "en OI de 0,40 (normal)"
            $algunaConOido = false;
            $ultima = null;
            foreach ($clausulas as $c) {
                $od = (bool) preg_match(self::RE_OD, $c);
                $oi = (bool) preg_match(self::RE_OI, $c);
                $l = self::lectura($c);
                if (!$od && !$oi) {
                    if ($l['estado'] !== null || $l['tipo'] !== null) {
                        if ($pendiente) {
                            foreach ($pendiente as $p) {
                                $out[$p][] = $l;
                            }
                            $pendiente = [];
                        } else {
                            $sinOido[] = $l;
                        }
                    }
                    continue;
                }
                $algunaConOido = true;
                if ($l['estado'] === null && $l['tipo'] === null && $ultima !== null) {
                    $l = $ultima;   // "audición normal en OD y OI"
                } elseif ($l['estado'] === null && $l['tipo'] === null && $sinOido) {
                    $l = end($sinOido);   // "hipoacusia sensorioneural, en OI"
                }
                if ($l['estado'] === null && $l['tipo'] === null) {
                    $pendiente = array_merge($od ? ['OD'] : [], $oi ? ['OI'] : []);
                    continue;
                }
                $ultima = $l;
                if ($od) {
                    $out['OD'][] = $l;
                }
                if ($oi) {
                    $out['OI'][] = $l;
                }
            }
            // "Examen sugiere hipoacusia sensorioneural bilateral": la
            // lectura sin oído vale para los dos si la frase dice bilateral
            if ($ambosFrase && !$algunaConOido) {
                foreach ($sinOido as $l) {
                    $out['OD'][] = $l;
                    $out['OI'][] = $l;
                }
            } elseif (!$algunaConOido) {
                foreach ($sinOido as $l) {
                    $out['sin_oido'][] = $l;
                }
            }
        }
        return $out;
    }

    /** Estado y tipo que dice una cláusula. */
    public static function lectura(string $c): array
    {
        $tipo = null;
        foreach (self::TIPOS as $k => $re) {
            if (preg_match($re, $c)) {
                $tipo = $k;
                break;
            }
        }
        $alterada = $tipo !== null || preg_match(self::RE_ALTERADA, $c);
        $normal = !$alterada && preg_match(self::RE_NORMAL, $c);
        return ['estado' => $alterada ? 'alterada' : ($normal ? 'normal' : null), 'tipo' => $tipo];
    }

    /**
     * Lo que el PEATC con click debería mostrar en cada oído: ['tipo' =>
     * 'normal'|'conductiva'|'coclear'|'neural'|'mixta', 'sin_respuesta' =>
     * bool]. Manda lo que el docente configuró para el ABR del caso
     * (ABR.OD.type y su umbral con click); si el caso no lo tiene, el
     * audiograma (InformeCierre::cuadroCaso, 2 a 4 kHz). Sin respuesta al
     * máximo no hay ondas con qué localizar la lesión: se pide solo que diga
     * que está alterado (salvo la neuropatía, que se ve en la microfónica).
     */
    public static function esperado(?array $cuadro, array $caso): array
    {
        $out = [];
        foreach (['OD' => 0, 'OI' => 1] as $lado => $i) {
            $abr = $caso['ABR'][$lado] ?? null;
            if (is_array($abr) && isset($abr['type'])) {
                $click = $abr['umbral_por_estimulo']['click'] ?? ($abr['umbral'] ?? null);
                $click = is_numeric($click) ? (float) $click : null;
                $t = (string) $abr['type'];
                if ($t === 'neural') {
                    $tipo = 'neural';
                } elseif ($t === 'normal' || ($click !== null && $click <= self::NORMAL_NHL)) {
                    $tipo = 'normal';
                } else {
                    $tipo = $t === 'transmission' ? 'conductiva' : 'coclear';
                }
                $out[$lado] = ['tipo' => $tipo, 'sin_respuesta' => $tipo !== 'neural' && $click !== null && $click >= self::SIN_RESPUESTA_NHL];
                continue;
            }
            $tipo = $cuadro[$lado]['tipo'] ?? null;
            if ($tipo === null) {
                continue;
            }
            $agudos = [];
            foreach ([4, 5, 6] as $f) {
                if (isset($caso['Aerea'][$f][$i]) && is_numeric($caso['Aerea'][$f][$i])) {
                    $agudos[] = (float) $caso['Aerea'][$f][$i];
                }
            }
            $prom = $agudos ? array_sum($agudos) / count($agudos) : 0.0;
            if ($tipo === 'neural') {
                $e = 'neural';
            } elseif ($tipo === 'normal' || $prom <= self::NORMAL_DB) {
                $e = 'normal';
            } elseif ($tipo === 'transmission') {
                $osea = $cuadro[$lado]['ptp_osea'] ?? null;
                $e = $osea !== null && $osea > 25 ? 'mixta' : 'conductiva';
            } else {
                $e = 'coclear';
            }
            $out[$lado] = ['tipo' => $e, 'sin_respuesta' => $e !== 'neural' && $prom >= 90];
        }
        return $out;
    }

    /**
     * Por oído que nombra (el que calla ya descontó en la regla de los dos
     * oídos): normal bien dicho = 1; alterado = la mitad por decir que
     * está alterado y la otra mitad por el tipo (el topodiagnóstico). Una
     * mixta acepta "mixta" entera y conductiva o sensorioneural a medias.
     */
    private static function corresponde(array $lect, ?array $cuadro, array $caso): ?array
    {
        $esp = self::esperado($cuadro, $caso);
        if ($esp === []) {
            return null;
        }
        $logros = $mal = $docente = [];
        foreach ($esp as $lado => $ee) {
            $e = $ee['tipo'];
            $ls = $lect[$lado] ?? [];
            if ($ls === []) {
                continue;   // no lo nombra: lo descuenta "dice el resultado de cada oído"
            }
            $estado = null;
            $tipo = null;
            foreach ($ls as $l) {
                $estado = $l['estado'] ?? $estado;
                $tipo = $l['tipo'] ?? $tipo;
            }
            if ($e === 'normal') {
                $v = $estado === 'normal' ? 1.0 : 0.0;
            } elseif ($estado !== 'alterada') {
                $v = 0.0;
            } elseif ($tipo === $e || $ee['sin_respuesta']) {
                $v = 1.0;
            } elseif ($e === 'mixta' && in_array($tipo, ['conductiva', 'coclear'], true)) {
                $v = 0.75;
            } else {
                $v = 0.5;
            }
            $logros[] = $v;
            if ($v < 1) {
                $mal[] = $lado;
            }
            $docente[] = $lado . ': registro ' . self::nombre($e) . '; informó ' . (($estado === 'normal' ? 'normal' : 'hipoacusia' . ($tipo !== null ? ' ' . self::nombre($tipo) : ' sin tipo')));
        }
        if ($logros === []) {
            return null;
        }
        $logro = array_sum($logros) / count($logros);
        return [
            'texto' => 'La conclusión de cada oído corresponde al registro: normal o hipoacusia, y su tipo.',
            'cumple' => $logro >= 0.999,
            'logro' => $logro,
            'detalle' => $mal === [] ? 'Lo concluido calza con el registro.' : 'No calza en ' . implode(' y ', $mal) . '.',
            'detalle_docente' => implode(' · ', $docente) . '.',
            'peso' => 3,
        ];
    }

    private static function nombre(string $tipo): string
    {
        $n = ['normal' => 'normal', 'conductiva' => 'conductiva', 'coclear' => 'coclear (sensorioneural)',
            'neural' => 'retrococlear', 'mixta' => 'mixta'];
        return $n[$tipo] ?? $tipo;
    }
}
