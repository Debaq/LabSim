<?php

declare(strict_types=1);

require_once __DIR__ . '/OsceApp.php';
require_once __DIR__ . '/AudiometriaTecnica.php';

/**
 * Técnica de los potenciales evocados en una atención común (PEATC, ECochG,
 * latencia media, corticales, P300, MMN, cVEMP y oVEMP), desde el informe
 * que sube la app. Usa las MISMAS tablas del OSCE (OsceApp), para que el
 * alumno practique con lo que se le va a exigir:
 *
 * - Cada curva: los valores esperados del examen (ESPERADO_CURVAS, o
 *   ESPERADO si el examen no tiene los suyos), sin el tipo de prueba (es el
 *   informe) ni la intensidad ni el oído (son la estrategia). La polaridad
 *   alternada admite rarefacción y condensación en par (mismo oído y nivel).
 *   Los del equipo (ganancia, rechazo de artefacto, oddball) se miran una
 *   vez, en el equipo del informe.
 * - Estrategia: las reglas activas de ESTRATEGIA_BASE del examen (o 'otro'),
 *   oído por oído en el orden en que se tomaron las curvas, con la onda que
 *   define respuesta en ese examen (la primera de ONDAS en las intensidades
 *   que no son la máxima). En los multicanal solo cuenta el canal de lectura
 *   (CANAL_LECTURA): una captura deja una curva por canal y no es una réplica.
 * - Montaje: impedancias en norma (los registros del equipo de ABR).
 * - Marcaje: las ONDAS del examen a ±TOL_MS de la verdad del generador
 *   (report_verdad, ver ReportVerdad), sin marca donde ese oído no responde;
 *   basta una réplica por nivel. Umbral: donde el OSCE lo pide (PEATC y
 *   cVEMP), la regla "umbral" del OSCE.
 *
 * Dos ajustes respecto del OSCE para que cada error cuente una vez: las
 * reglas que el OSCE reparte entre dos oídos se miden en los oídos que se
 * registraron (el que falta lo descuenta "evalúa ambos oídos"), y el primer
 * salto sin respuesta desde la partida al rango de "sube a" no cuenta como
 * "sube de N en N".
 */
final class PotencialesTecnica
{
    /** Tipo de informe (reports.tipo) => examen del OSCE. El VEMP sale de su subtipo. */
    public const EXAMEN_DE_INFORME = [
        'ABR' => 'peatc', 'ELECTROCOCLEO' => 'ecochg', 'PEALM' => 'latencia_media', 'CAEP' => 'latencia_tardia',
        'P300' => 'p300', 'MMN' => 'mmn', 'VEMP' => null,
    ];

    /** Rótulo de cada examen en la técnica de la atención. */
    public const TITULOS = [
        'peatc' => 'PEATC (ABR)', 'ecochg' => 'ECochG', 'latencia_media' => 'Latencia media (MLR)',
        'latencia_tardia' => 'Corticales (CAEP)', 'p300' => 'P300', 'mmn' => 'MMN', 'cvemp' => 'cVEMP', 'ovemp' => 'oVEMP',
    ];

    /** Tipo de prueba de cada curva en el informe del ABR (curva['test']). */
    private const TEST = [
        'peatc' => 'ABR', 'ecochg' => 'ECochG', 'latencia_media' => 'MLR', 'latencia_tardia' => 'CAEP', 'p300' => 'P300', 'mmn' => 'MMN',
    ];

    /** Parámetros que no se miran en cada curva: el informe, la intensidad y el oído. */
    private const NO_CURVA = ['test', 'int', 'side', 'average', 'maniobra'];

    /** Parámetros del equipo (uno por informe, no por curva). */
    private const DEL_EQUIPO = ['gain', 'artifact_reject_uv', 'oddball_rare', 'oddball_pct'];

    /** Reglas de estrategia que no van acá: el umbral va con el marcaje; las demás son bonificación. */
    private const ESTRATEGIA_FUERA = ['umbral', 'umbral_chirp', 'polaridades'];

    /** Examen del OSCE de un informe, o null si no es de potenciales. */
    public static function examen(string $tipo, ?array $informe): ?string
    {
        if (!array_key_exists($tipo, self::EXAMEN_DE_INFORME)) {
            return null;
        }
        if ($tipo === 'VEMP') {
            $sub = strtolower((string) ($informe['subtipo'] ?? ''));
            return in_array($sub, ['cvemp', 'ovemp'], true) ? $sub : null;
        }
        return self::EXAMEN_DE_INFORME[$tipo];
    }

    /** Lo esperado en cada curva del examen. */
    public static function esperado(string $examen): array
    {
        $base = OsceApp::ESPERADO_CURVAS[$examen] ?? (OsceApp::ESPERADO[$examen] ?? []);
        if ($examen === 'peatc') {
            $base += ['gain' => OsceApp::ESPERADO_PEATC['gain']];
        }
        return $base;
    }

    /** $verdad: ReportVerdad::utilizable() del informe, o null si no hay. Null si no hay curvas del examen. */
    public static function evaluar(string $examen, ?array $informe, ?array $verdad = null): ?array
    {
        $todas = self::curvas($examen, $informe);
        if (!$todas) {
            return null;
        }
        $lectura = OsceApp::CANAL_LECTURA[$examen] ?? null;
        $curvas = $lectura === null ? $todas : array_values(array_filter($todas, static function ($c) use ($lectura) {
            return $c['canal'] === $lectura;
        }));
        if (!$curvas) {
            return null;
        }
        $reglas = [];
        $obs = [];
        $rotulos = OsceApp::parametros($examen);

        // ---- configuración --------------------------------------------------
        foreach (self::esperado($examen) as $clave => $esperado) {
            if (in_array($clave, self::NO_CURVA, true)) {
                continue;
            }
            $rotulo = $rotulos[$clave][1] ?? $clave;
            if (in_array($clave, self::DEL_EQUIPO, true)) {
                $valor = $informe['equipo'][$clave] ?? null;
                if ($valor === null) {
                    continue;
                }
                $ok = OsceApp::cumpleEsperado($valor, (string) $esperado);
                $reglas[] = ['texto' => "{$rotulo}: " . self::mostrar($esperado) . '.', 'cumple' => $ok,
                    'detalle' => $ok ? 'Así quedó.' : 'Quedó en ' . self::mostrar($valor) . '.', 'peso' => 1];
                continue;
            }
            $conValor = array_values(array_filter($curvas, static function ($c) use ($clave) { return ($c[$clave] ?? null) !== null; }));
            if (!$conValor) {
                continue;   // el informe no trae ese dato: no se puede juzgar
            }
            $pares = [];
            foreach ($curvas as $c) {
                $pares[$c['side'] . '|' . $c['int']][(string) ($c['pol'] ?? '')] = true;
            }
            $bien = 0;
            $otros = [];
            foreach ($conValor as $c) {
                $ok = OsceApp::cumpleEsperado($c[$clave], (string) $esperado);
                if (!$ok && $clave === 'pol' && OsceApp::cumpleEsperado('Alternada', (string) $esperado)) {
                    $p = $pares[$c['side'] . '|' . $c['int']];
                    $ok = isset($p['Rarefacción'], $p['Condensación']) && in_array($c['pol'], ['Rarefacción', 'Condensación'], true);
                }
                $bien += $ok ? 1 : 0;
                if (!$ok) {
                    $otros[self::mostrar($c[$clave])] = ($otros[self::mostrar($c[$clave])] ?? 0) + 1;
                }
            }
            $n = count($conValor);
            $texto = "{$rotulo}: " . self::mostrar($esperado) . ($clave === 'pol' && OsceApp::cumpleEsperado('Alternada', (string) $esperado)
                ? ' (rarefacción y condensación solo en par, mismo oído y nivel)' : '') . '.';
            $reglas[] = [
                'texto' => $texto,
                'cumple' => $bien === $n,
                'logro' => $bien / $n,
                'detalle' => $bien === $n ? "Las {$n} curvas." : "{$bien} de {$n} curvas (también "
                    . implode(', ', array_map(static function ($v, $k) { return "{$v} en {$k}"; }, $otros, array_keys($otros))) . ').',
                'peso' => 1,
            ];
        }

        // ---- estrategia -----------------------------------------------------
        $onda = OsceApp::ONDAS[$examen][1][0] ?? 'V';
        $base = OsceApp::ESTRATEGIA_BASE[$examen] ?? OsceApp::ESTRATEGIA_BASE['otro'];
        foreach ($base as $regla => [$activa, $valor, $pts]) {
            if (!$activa || in_array($regla, self::ESTRATEGIA_FUERA, true)) {
                continue;
            }
            if (in_array($regla, ['inicio', 'replica_max', 'replica_umbral'], true)) {
                [$frac, $detalle] = self::porOido($curvas, $regla, (string) $valor, $onda);
            } elseif ($regla === 'sube') {
                [$frac, $detalle] = self::sube($curvas, (float) $valor, (string) ($base['sube_max'][1] ?? ''), $onda);
            } else {
                $r = OsceApp::evaluarItem(['puntaje' => 1, 'cfg' => ['regla' => $regla, 'valor' => $valor, 'onda' => $onda]], ['curvas' => $curvas]);
                $frac = array_key_exists('fraccion', $r) ? $r['fraccion'] : ($r['ok'] ? 1.0 : 0.0);
                $detalle = (string) $r['alumno'];
            }
            $reglas[] = [
                'texto' => OsceApp::textoRegla($regla, (string) $valor) . '.',
                'cumple' => $frac === null ? null : $frac >= 0.999,
                'logro' => $frac,
                'detalle' => ucfirst($detalle) . '.',
                'peso' => (int) $pts,
            ];
        }

        // ---- montaje ----------------------------------------------------------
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

        // ---- marcaje y umbral, con la verdad del generador ---------------------
        $real = $verdad['curvas'] ?? [];
        if ($real) {
            foreach (self::marcaje($examen, $curvas, $real, !empty($base['umbral'][0])) as $r) {
                $reglas[] = $r;
            }
        }
        if (!$real) {
            $obs[] = 'Sin la verdad del generador para este informe: el marcaje' . (!empty($base['umbral'][0]) ? ' y el umbral no se evaluaron.' : ' no se evaluó.');
        } elseif ($verdad['sin_verificar'] > 0) {
            $obs[] = "{$verdad['sin_verificar']} curva(s) sin verificar: la verdad recalculada no reproduce el trazo guardado, así que no se corrigen.";
        }

        return ['hecha' => true, 'reglas' => $reglas, 'oidos' => [], 'observaciones' => $obs];
    }

    /** Marcaje (ONDAS del examen a ±TOL_MS) y, si el examen lo pide, el umbral del OSCE. */
    private static function marcaje(string $examen, array $curvas, array $real, bool $conUmbral): array
    {
        [$ondasMax, $ondasResto] = OsceApp::ONDAS[$examen] ?? OsceApp::ONDAS['peatc'];
        $tol = (float) (OsceApp::TOL_MS[$examen] ?? 0.2);
        $porNivel = [];
        foreach ($curvas as $c) {
            if (isset($real[$c['nombre']])) {
                $porNivel[$c['side']][(string) $c['int']][] = $c;
            }
        }
        $total = $bien = 0;
        $malas = [];
        $fmt = static function (float $ms) use ($tol): string {
            return number_format($ms, $tol >= 1 ? 0 : 2, ',', '');
        };
        foreach ($porNivel as $lado => $niveles) {
            $max = max(array_map('floatval', array_keys($niveles)));
            foreach ($niveles as $nivel => $cs) {
                foreach ((float) $nivel === $max ? $ondasMax : $ondasResto as $onda) {
                    $hay = $ok = false;
                    $marcas = [];
                    $lat = null;
                    foreach ($cs as $c) {
                        $v = $real[$c['nombre']];
                        $l = $v['waves'][$onda]['lat'] ?? null;
                        $existe = !empty($v['visible']) && $l !== null;
                        if ($existe) {
                            $hay = true;
                            $lat = $lat ?? (float) $l;
                        }
                        $m = $c['marcas'][$onda] ?? null;
                        if ($m !== null) {
                            $marcas[] = $m;
                        }
                        if ($existe && $m !== null && abs($m - (float) $l) <= $tol + 1e-9) {
                            $ok = true;
                        }
                    }
                    if (!$hay) {
                        $ok = $marcas === [];
                    }
                    $total++;
                    $bien += $ok ? 1 : 0;
                    if (!$ok && count($malas) < 6) {
                        $malas[] = "{$lado} {$nivel} dB {$onda}: " . ($marcas ? $fmt($marcas[0]) . ' ms' : 'sin marca')
                            . ($hay ? ' (real ' . $fmt($lat) . ')' : ' (no hay respuesta de ese oído)');
                    }
                }
            }
        }
        $out = [];
        if ($total > 0) {
            $tolTxt = str_replace('.', ',', (string) $tol);
            $out[] = [
                'texto' => 'Marcaje: ' . self::listaOndas($ondasMax, $ondasResto) . ", a ±{$tolTxt} ms de la real; sin marca donde no hay respuesta del oído.",
                'cumple' => $bien === $total,
                'logro' => $bien / $total,
                'detalle' => $bien === $total ? "Las {$total} ondas." : "{$bien} de {$total} ondas. " . implode('; ', $malas) . '.',
                'peso' => 2,
            ];
        }
        if (!$conUmbral) {
            return $out;
        }
        [, $tolDb, $pts] = OsceApp::ESTRATEGIA_BASE[$examen]['umbral'];
        $onda = $ondasResto[0];
        $conVerdad = array_values(array_filter($curvas, static function ($c) use ($real) { return isset($real[$c['nombre']]); }));
        $fracs = $txt = [];
        foreach (['OD', 'OI'] as $lado) {
            $suyas = array_values(array_filter($conVerdad, static function ($c) use ($lado) { return $c['side'] === $lado; }));
            if (!$suyas) {
                continue;
            }
            $r = OsceApp::evaluarItem(['puntaje' => 1, 'cfg' => ['regla' => 'umbral', 'valor' => (string) $tolDb, 'onda' => $onda]],
                ['curvas' => $suyas, 'verdad' => $real]);
            $fracs[] = min(1.0, 2 * (float) $r['fraccion']);
            $txt[] = self::sinVacios((string) $r['alumno']);
        }
        if ($fracs) {
            $frac = array_sum($fracs) / count($fracs);
            $out[] = [
                'texto' => "Umbral de la onda {$onda} a ±{$tolDb} dB del real.",
                'cumple' => $frac >= 0.999,
                'logro' => $frac,
                'detalle' => ucfirst(implode(' · ', $txt)) . '.',
                'peso' => (int) $pts,
            ];
        }
        return $out;
    }

    /** "I, III y V en la intensidad máxima y V en las demás" / "p13 y n23 en todas". */
    private static function listaOndas(array $max, array $resto): string
    {
        $y = static function (array $o): string {
            return count($o) > 1 ? implode(', ', array_slice($o, 0, -1)) . ' y ' . end($o) : (string) reset($o);
        };
        return $max === $resto ? $y($max) . ' en todas las curvas' : $y($max) . ' en la intensidad máxima y ' . $y($resto) . ' en las demás';
    }

    /** Una regla del OSCE oído por oído, solo en los oídos que se registraron. */
    private static function porOido(array $curvas, string $regla, string $valor, string $onda): array
    {
        $fracs = $txt = [];
        foreach (['OD', 'OI'] as $lado) {
            $suyas = array_values(array_filter($curvas, static function ($c) use ($lado) { return $c['side'] === $lado; }));
            if (!$suyas) {
                continue;
            }
            if ($regla === 'replica_umbral' && !array_filter($suyas, static function ($c) use ($onda) { return is_numeric($c['marcas'][$onda] ?? null); })) {
                continue;   // sin respuesta en ese oído: no hay umbral que replicar
            }
            $r = OsceApp::evaluarItem(['puntaje' => 1, 'cfg' => ['regla' => $regla, 'valor' => $valor, 'onda' => $onda]], ['curvas' => $suyas]);
            if (($r['fraccion'] ?? null) === null) {
                continue;
            }
            // El OSCE reparte entre los dos oídos: con uno solo, su parte es la mitad.
            $fracs[] = min(1.0, 2 * $r['fraccion']);
            $txt[] = self::sinVacios((string) $r['alumno']);
        }
        return [$fracs ? array_sum($fracs) / count($fracs) : null, $fracs ? implode(' · ', $txt) : 'no aplica'];
    }

    /**
     * "Sin respuesta, sube de N en N", como el OSCE, salvo el primer salto
     * desde la intensidad de partida (replicada o no) al rango de $maximo:
     * ese lo pide "sin respuesta al partir, sube a ...".
     */
    private static function sube(array $curvas, float $paso, string $maximo, string $onda): array
    {
        $fracs = $malos = [];
        foreach (['OD', 'OI'] as $lado) {
            $cs = array_values(array_filter($curvas, static function ($c) use ($lado) { return $c['side'] === $lado; }));
            $total = $bien = 0;
            for ($i = 1; $i < count($cs); $i++) {
                $delta = $cs[$i]['int'] - $cs[$i - 1]['int'];
                if (is_numeric($cs[$i - 1]['marcas'][$onda] ?? null) || $delta <= 0) {
                    continue;
                }
                $enPartida = max(array_column(array_slice($cs, 0, $i), 'int')) === $cs[0]['int'];
                if ($maximo !== '' && $enPartida && OsceApp::cumpleEsperado($cs[$i]['int'], $maximo)) {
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
     * Las curvas del examen en el informe, cada oído en el orden en que se
     * tomaron, en el formato de las curvas del OSCE (osce_curvas de la app):
     * lado, intensidad, parámetros, canal y la latencia que el alumno marcó
     * en cada onda. Los nombres del ABR (R1, L2, R3.Cz) se ordenan por su
     * número; los del VEMP quedan en el orden del informe.
     */
    public static function curvas(string $examen, ?array $informe): array
    {
        $out = [];
        $vemp = in_array($examen, ['cvemp', 'ovemp'], true);
        $i = 0;
        foreach ($informe['curvas'] ?? [] as $nombre => $c) {
            $i++;
            if (!is_array($c)) {
                continue;
            }
            if (!$vemp && ($c['test'] ?? 'ABR') !== self::TEST[$examen]) {
                continue;
            }
            preg_match('/^([RL])(\d+)/', (string) $nombre, $m);
            $marcas = [];
            foreach (array_merge((array) ($c['LatAmp'] ?? []), (array) ($c['marcas'] ?? []), (array) ($c['marcas_graf'] ?? [])) as $onda => $v) {
                $lat = is_array($v) && isset($v[0]) && is_numeric($v[0]) ? (float) $v[0] : null;
                if ($lat !== null || !array_key_exists($onda, $marcas)) {
                    $marcas[$onda] = $marcas[$onda] ?? $lat;
                }
            }
            $z = $c['tecnica']['impedancia_en_norma'] ?? null;
            $emg = $c['emg_ok'] ?? null;
            $out[] = [
                'nombre' => (string) $nombre,
                'orden' => $m ? [$m[1], (int) $m[2], $i] : ['', 0, $i],
                'side' => (string) ($c['side'] ?? ($m && $m[1] === 'R' ? 'OD' : 'OI')),
                'int' => (float) ($c['int'] ?? 0),
                'canal' => isset($c['canal']) ? (string) $c['canal'] : null,
                'stim' => $c['stim'] ?? null, 'pol' => $c['pol'] ?? null, 'rate' => $c['rate'] ?? null,
                'freq' => $c['freq'] ?? null, 'tarea' => $c['tarea'] ?? null,
                'filter_passhigh' => $c['filter_passhigh'] ?? null, 'filter_down' => $c['filter_down'] ?? null,
                'transducer' => $c['transducer'] ?? ($c['transductor'] ?? null),
                'window_ms' => $c['tecnica']['ventana_ms'] ?? ($informe['equipo']['window_ms'] ?? null),
                'emg_ok' => $emg === null ? null : ($emg ? 'sí' : 'no'),
                'mkg' => $c['mkg'] ?? null,
                'marcas' => $marcas,
                'z_ok' => $z === null ? null : (bool) $z,
            ];
        }
        if (!$vemp) {
            usort($out, static function ($a, $b) { return $a['orden'] <=> $b['orden']; });
        }
        return $out;
    }

    private static function mostrar($v): string
    {
        $rotulos = ['insert_earphone' => 'fono de inserción', 'TDH39_headphone' => 'fono de copa', 'bone_vibrator' => 'vibrador óseo'];
        if (is_bool($v)) {
            return $v ? 'sí' : 'no';
        }
        $s = (string) $v;
        if (isset($rotulos[$s])) {
            return $rotulos[$s];
        }
        if (is_numeric($s) && (float) $s >= 1000 && floor((float) $s) === (float) $s) {
            return number_format((float) $s, 0, ',', '.');
        }
        return str_replace('.', ',', $s);
    }

    private static function sinVacios(string $t): string
    {
        return implode(' · ', array_filter(explode(' · ', $t), static function ($p) {
            return strpos($p, 'sin curvas') === false;
        }));
    }
}
