<?php

declare(strict_types=1);

require_once __DIR__ . '/OsceApp.php';
require_once __DIR__ . '/AudiometriaTecnica.php';

/**
 * Técnica del PEATC (ABR) en una atención común, desde el informe que sube
 * la app (reports.tipo = 'ABR'). Usa las MISMAS reglas que la estación de
 * protocolo del OSCE (OsceApp: ESPERADO_CURVAS y ESTRATEGIA_BASE del
 * 'peatc'), para que el alumno practique con lo que se le va a exigir:
 *
 * - Cada curva: polaridad alternada (o rarefacción y condensación en par,
 *   mismo oído y nivel: la microfónica coclear), tasa 21,1 u 81,1 y filtros
 *   100-3000 Hz.
 * - Estrategia, oído por oído en el orden en que se tomaron las curvas (la
 *   app las numera así: R1, R2...): parte en 80 dB, con respuesta baja de 20
 *   en 20, sin respuesta sube de 10 en 10, sin respuesta al partir sube a
 *   90-100, replica la curva máxima y la del umbral, y evalúa los dos oídos.
 *   "Hay respuesta" = el alumno marcó la onda V, como en el OSCE.
 * - Montaje: impedancias en norma al registrar.
 *
 * Lo que NO se evalúa, y por qué:
 * - Ventana (12 ms) y ganancia: son las de la app y nadie las cambia; el
 *   protocolo dice 10 ms, pero castigarlo sería castigar al equipo.
 * - El marcaje contra la latencia real y el umbral real: el informe no trae
 *   la verdad del generador (a propósito: el alumno lo vuelve a abrir). Se
 *   evaluarán cuando la app la registre aparte (docs/roadmap_seguimiento.md,
 *   fase 3).
 *
 * Null si el informe no tiene curvas de PEATC.
 */
final class AbrTecnica
{
    /** Parámetros de cada curva (del ESPERADO_CURVAS del OSCE, sin ventana ni transductor). */
    private const CURVA = [
        'rate' => 'Tasa 21,1 est/s (u 81,1 si se busca neuropatía).',
        'filter_passhigh' => 'Filtro pasa alto en 100 Hz.',
        'filter_down' => 'Filtro pasa bajo en 3000 Hz.',
    ];

    /** Reglas de estrategia del OSCE que no necesitan la verdad del generador. */
    private const ESTRATEGIA = ['ambos', 'inicio', 'baja', 'sube', 'sube_max', 'replica_max', 'replica_umbral'];

    public static function evaluar(?array $informe): ?array
    {
        $curvas = self::curvas($informe);
        if (!$curvas) {
            return null;
        }
        $reglas = [];
        $obs = [];

        // ---- configuración de cada curva ------------------------------------
        $esperado = OsceApp::ESPERADO_CURVAS['peatc'];
        $pares = [];
        foreach ($curvas as $c) {
            $pares[$c['side'] . '|' . $c['int']][(string) $c['pol']] = true;
        }
        $polOk = 0;
        $solas = [];
        foreach ($curvas as $c) {
            $p = $pares[$c['side'] . '|' . $c['int']];
            $ok = OsceApp::cumpleEsperado($c['pol'], $esperado['pol'])
                || (isset($p['Rarefacción'], $p['Condensación']) && in_array($c['pol'], ['Rarefacción', 'Condensación'], true));
            $polOk += $ok ? 1 : 0;
            if (!$ok) {
                $solas[$c['pol']] = ($solas[$c['pol']] ?? 0) + 1;
            }
        }
        $n = count($curvas);
        $reglas[] = [
            'texto' => 'Polaridad alternada (rarefacción y condensación solo en par, mismo oído y nivel).',
            'cumple' => $polOk === $n,
            'logro' => $polOk / $n,
            'detalle' => $polOk === $n ? "Las {$n} curvas." : "{$polOk} de {$n} curvas. "
                . implode(', ', array_map(static function ($pol, $k) { return "{$k} en " . mb_strtolower($pol) . ' sola'; }, array_keys($solas), $solas)) . '.',
            'peso' => 1,
        ];
        foreach (self::CURVA as $clave => $texto) {
            $bien = 0;
            $otros = [];
            foreach ($curvas as $c) {
                if (OsceApp::cumpleEsperado($c[$clave], $esperado[$clave])) {
                    $bien++;
                } else {
                    $otros[(string) $c[$clave]] = true;
                }
            }
            $reglas[] = [
                'texto' => $texto,
                'cumple' => $bien === $n,
                'logro' => $bien / $n,
                'detalle' => $bien === $n ? "Las {$n} curvas." : "{$bien} de {$n} curvas (también " . implode(', ', array_keys($otros)) . ').',
                'peso' => 1,
            ];
        }

        // ---- estrategia (las reglas del OSCE, sobre las mismas curvas) -------
        // Dos ajustes, para que cada error cuente una vez: "parte en 80" y
        // las réplicas se miden en los oídos que se registraron (el que no
        // se hizo ya lo cuenta "evalúa ambos oídos"), y "sube de 10 en 10"
        // no cuenta el primer salto sin respuesta hasta 90-100, que es lo
        // que pide "sin respuesta al partir, sube a 90-100".
        foreach (self::ESTRATEGIA as $regla) {
            [, $valor, $pts] = OsceApp::ESTRATEGIA_BASE['peatc'][$regla];
            if (in_array($regla, ['inicio', 'replica_max', 'replica_umbral'], true)) {
                [$frac, $detalle] = self::porOido($curvas, $regla, $valor);
            } elseif ($regla === 'sube') {
                [$frac, $detalle] = self::sube($curvas, (float) $valor, OsceApp::ESTRATEGIA_BASE['peatc']['sube_max'][1]);
            } else {
                $r = OsceApp::evaluarItem(['puntaje' => 1, 'cfg' => ['regla' => $regla, 'valor' => $valor, 'onda' => 'V']], ['curvas' => $curvas]);
                $frac = array_key_exists('fraccion', $r) ? $r['fraccion'] : ($r['ok'] ? 1.0 : 0.0);
                $detalle = (string) $r['alumno'];
            }
            $reglas[] = [
                'texto' => OsceApp::textoRegla($regla, $valor) . '.',
                'cumple' => $frac === null ? null : $frac >= 0.999,
                'logro' => $frac,
                'detalle' => ucfirst($detalle) . '.',
                'peso' => (int) $pts,
            ];
        }

        // ---- montaje -----------------------------------------------------------
        $conZ = array_values(array_filter($curvas, static function ($c) { return $c['z_ok'] !== null; }));
        if ($conZ) {
            $zOk = count(array_filter($conZ, static function ($c) { return $c['z_ok']; }));
            $reglas[] = [
                'texto' => 'Impedancias en norma al registrar.',
                'cumple' => $zOk === count($conZ),
                'logro' => $zOk / count($conZ),
                'detalle' => $zOk === count($conZ) ? 'En todas las curvas.' : "En {$zOk} de " . count($conZ) . ' curvas.',
                'peso' => 1,
            ];
        }
        $obs[] = 'El marcaje y el umbral contra los valores reales del paciente todavía no se evalúan fuera del OSCE.';

        return ['hecha' => true, 'reglas' => $reglas, 'oidos' => [], 'observaciones' => $obs];
    }

    /** Una regla del OSCE oído por oído, solo en los oídos que se registraron. */
    private static function porOido(array $curvas, string $regla, string $valor): array
    {
        $fracs = $txt = [];
        foreach (['OD', 'OI'] as $lado) {
            $suyas = array_values(array_filter($curvas, static function ($c) use ($lado) { return $c['side'] === $lado; }));
            if (!$suyas) {
                continue;
            }
            if ($regla === 'replica_umbral' && !array_filter($suyas, static function ($c) { return is_numeric($c['marcas']['V'] ?? null); })) {
                continue;   // sin respuesta en ese oído: no hay umbral que replicar
            }
            $r = OsceApp::evaluarItem(['puntaje' => 1, 'cfg' => ['regla' => $regla, 'valor' => $valor, 'onda' => 'V']], ['curvas' => $suyas]);
            if (($r['fraccion'] ?? null) === null) {
                continue;   // en ese oído no aplica (sin umbral que replicar)
            }
            // El OSCE reparte entre los dos oídos: con uno solo, su parte es la mitad.
            $fracs[] = min(1.0, 2 * $r['fraccion']);
            $txt[] = implode(' · ', array_filter(explode(' · ', (string) $r['alumno']), static function ($t) {
                return strpos($t, 'sin curvas') === false;
            }));
        }
        return [$fracs ? array_sum($fracs) / count($fracs) : null, $fracs ? implode(' · ', $txt) : 'no aplica'];
    }

    /**
     * "Sin respuesta, sube de N en N", como el OSCE, salvo el primer salto
     * de un oído que parte sin respuesta y sube al rango de $maximo (90-100):
     * ese lo pide la otra regla.
     */
    private static function sube(array $curvas, float $paso, string $maximo): array
    {
        $fracs = $malos = [];
        foreach (['OD', 'OI'] as $lado) {
            $cs = array_values(array_filter($curvas, static function ($c) use ($lado) { return $c['side'] === $lado; }));
            $total = $bien = 0;
            for ($i = 1; $i < count($cs); $i++) {
                $resp = is_numeric($cs[$i - 1]['marcas']['V'] ?? null);
                $delta = $cs[$i]['int'] - $cs[$i - 1]['int'];
                if ($resp || $delta <= 0) {
                    continue;
                }
                // Primer salto desde la intensidad de partida (replicada o no) al rango máximo.
                $previas = array_slice($cs, 0, $i);
                $enPartida = max(array_column($previas, 'int')) === $cs[0]['int'];
                if ($enPartida && OsceApp::cumpleEsperado($cs[$i]['int'], $maximo)) {
                    continue;
                }
                $total++;
                $ok = abs($delta - $paso) < 0.01;
                $bien += $ok ? 1 : 0;
                if (!$ok) {
                    $malos[] = $lado . ' ' . (int) $cs[$i - 1]['int'] . '→' . (int) $cs[$i]['int'];
                }
            }
            if ($total > 0) {
                $fracs[] = $bien / $total;
            }
        }
        if (!$fracs) {
            return [null, 'no aplica'];
        }
        return [array_sum($fracs) / count($fracs), $malos ? 'fuera de paso: ' . implode(', ', array_slice($malos, 0, 4)) : 'siempre de ' . (int) $paso];
    }

    /**
     * Las curvas de PEATC del informe, cada oído en el orden en que se
     * tomaron (R1, R2... / L1, L2...), con lo que necesitan las reglas del
     * OSCE: lado, intensidad, polaridad, tasa, filtros y la latencia que el
     * alumno marcó en cada onda.
     */
    public static function curvas(?array $informe): array
    {
        $out = [];
        foreach ($informe['curvas'] ?? [] as $nombre => $c) {
            if (!is_array($c) || ($c['test'] ?? 'ABR') !== 'ABR' || !preg_match('/^([RL])(\d+)$/', (string) $nombre, $m)) {
                continue;
            }
            $marcas = [];
            foreach (($c['LatAmp'] ?? []) as $onda => $v) {
                $marcas[$onda] = is_array($v) && isset($v[0]) && is_numeric($v[0]) ? (float) $v[0] : null;
            }
            foreach (($c['marcas_graf'] ?? []) as $onda => $v) {
                if (($marcas[$onda] ?? null) === null && is_array($v) && isset($v[0]) && is_numeric($v[0])) {
                    $marcas[$onda] = (float) $v[0];
                }
            }
            $z = $c['tecnica']['impedancia_en_norma'] ?? null;
            $out[] = [
                'nombre' => (string) $nombre, 'orden' => [$m[1], (int) $m[2]],
                'side' => (string) ($c['side'] ?? ($m[1] === 'R' ? 'OD' : 'OI')),
                'int' => (float) ($c['int'] ?? 0), 'pol' => (string) ($c['pol'] ?? ''),
                'rate' => $c['rate'] ?? null, 'filter_passhigh' => $c['filter_passhigh'] ?? null, 'filter_down' => $c['filter_down'] ?? null,
                'stim' => (string) ($c['stim'] ?? ''), 'marcas' => $marcas,
                'z_ok' => $z === null ? null : (bool) $z,
            ];
        }
        usort($out, static function ($a, $b) { return $a['orden'] <=> $b['orden']; });
        return $out;
    }
}
