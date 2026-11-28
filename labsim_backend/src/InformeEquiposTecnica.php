<?php

declare(strict_types=1);

/**
 * Técnica de las emisiones otoacústicas (T13), el AABR (T14) y el ASSR
 * (T15) desde el informe que sube la app: de estos equipos todavía no hay
 * registro acción por acción (TODO 82), así que se mira lo que el informe
 * deja ver: los parámetros de cada captura, si se completó, los oídos, la
 * preparación y el texto de la conclusión. Técnica del libro: H09, H10
 * §El AABR de tamizaje y H13.
 *
 * Como en PotencialesTecnica, cada sección sale de un informe y tiene la
 * forma de las de AudiometriaTecnica (reglas con logro; "Lo que debería
 * anotar" por oído).
 */
final class InformeEquiposTecnica
{
    private const OIDOS = ['OD', 'OI'];

    // ---- EOA (H09) ----------------------------------------------------------
    public const TEOAE_NIVEL_DB = 80;
    private const TEOAE_NIVEL_TOL = 3;
    public const DPOAE_L1_L2 = [65, 55];
    public const DPOAE_F2_HZ = [1000, 2000, 3000, 4000, 6000, 8000];
    public const SOAE_MIN_S = 30;
    /** Criterio del libro para "presentes": 3 de 5 bandas, reproducibilidad y estabilidad. */
    private const TEOAE_PASA = ['bandas' => 3, 'repro' => 70, 'estab' => 80];

    // ---- AABR (H10) ---------------------------------------------------------
    public const AABR_NIVEL_DB = 35;

    // ---- ASSR (H13) ---------------------------------------------------------
    public const ASSR_FRECUENCIAS = [500, 1000, 2000, 4000];
    public const ASSR_RECHAZO_MAX_UV = 40;
    private const ASSR_REFERENCIAS = ['M1', 'M2', 'A1', 'A2'];
    private const ASSR_TIERRA = ['Fpz', 'Fp1', 'Fp2', 'AFz'];
    private const ERRORES_PIEL = ['ida_y_vuelta' => 'frotar de ida y vuelta', 'gel_sin_alcohol' => 'gel sin limpiar con alcohol',
        'piel_irritada' => 'piel irritada', 'electrodo_sin_preparar' => 'sin preparar'];

    // =========================================================================
    // Emisiones otoacústicas
    // =========================================================================

    public static function eoa(?array $data): ?array
    {
        $pr = is_array($data['pruebas'] ?? null) ? $data['pruebas'] : [];
        $pr = array_filter($pr, static function ($p) { return is_array($p) && $p !== []; });
        if ($pr === []) {
            return null;
        }
        $reglas = [];
        $filas = [];
        // las dos orejas en cada prueba que se hizo
        $faltan = [];
        $n = 0;
        foreach ($pr as $prueba => $oidos) {
            foreach (self::OIDOS as $o) {
                $n++;
                if (!isset($oidos[$o])) {
                    $faltan[] = strtoupper($prueba) . ' ' . $o;
                }
            }
        }
        $reglas[] = [
            'texto' => 'Emisiones: cada prueba en los dos oídos.',
            'cumple' => $faltan === [],
            'logro' => ($n - count($faltan)) / $n,
            'detalle' => $faltan === [] ? 'Los dos oídos en cada prueba.' : 'Faltó ' . self::lista($faltan) . '.',
        ];
        // capturas completas
        $capt = 0;
        $parciales = [];
        foreach ($pr as $prueba => $oidos) {
            foreach ($oidos as $o => $r) {
                $capt++;
                if (!empty($r['parcial'])) {
                    $parciales[] = strtoupper($prueba) . ' ' . $o;
                }
            }
        }
        $reglas[] = [
            'texto' => 'Emisiones: cada captura llega al final (no se detiene a medias).',
            'cumple' => $parciales === [],
            'logro' => ($capt - count($parciales)) / $capt,
            'detalle' => $parciales === [] ? 'Todas completas.' : 'Detenida antes de terminar en ' . self::lista($parciales) . '.',
        ];
        if (isset($pr['teoae'])) {
            $mal = [];
            $conModo = 0;
            foreach ($pr['teoae'] as $o => $r) {
                $filas[] = self::filaTeoae($o, $r);
                // nivel y modo se eligen en la app desde el 2026-10-15; antes, fijos
                if (empty($r['modo_click'])) {
                    continue;
                }
                $conModo++;
                $modo = (string) ($r['modo_click'] ?? '');
                $nivel = (float) ($r['nivel_click_db_spl'] ?? 0);
                if ($modo !== 'no_lineal' || abs($nivel - self::TEOAE_NIVEL_DB) > self::TEOAE_NIVEL_TOL) {
                    $mal[] = sprintf('%s (%s, %s dB SPL)', $o, $modo === 'no_lineal' ? 'no lineal' : str_replace('_', ' ', $modo), self::num($nivel));
                }
            }
            if ($conModo > 0) {
                $reglas[] = [
                    'texto' => 'TEOAE: click no lineal a 80 dB SPL.',
                    'cumple' => $mal === [],
                    'logro' => ($conModo - count($mal)) / $conModo,
                    'detalle' => $mal === [] ? 'Click no lineal a 80 dB SPL.' : 'Otro estímulo en ' . self::lista($mal) . '.',
                ];
            }
        }
        if (isset($pr['dpoae'])) {
            $malL = $malF = [];
            foreach ($pr['dpoae'] as $o => $r) {
                $l = [(int) round((float) ($r['l1_db'] ?? 0)), (int) round((float) ($r['l2_db'] ?? 0))];
                if ($l !== self::DPOAE_L1_L2) {
                    $malL[] = sprintf('%s (%d/%d)', $o, $l[0], $l[1]);
                }
                $f2 = array_map(static function ($p) { return (int) round((float) ($p['f2_hz'] ?? 0)); }, $r['puntos'] ?? []);
                $faltanF = array_diff(self::DPOAE_F2_HZ, $f2);
                if ($faltanF) {
                    $malF[$o] = count(self::DPOAE_F2_HZ) - count($faltanF);
                }
                $filas[] = self::filaDpoae($o, $r);
            }
            $nd = count($pr['dpoae']);
            $reglas[] = [
                'texto' => 'DPOAE: L1/L2 65/55 dB SPL.',
                'cumple' => $malL === [],
                'logro' => ($nd - count($malL)) / $nd,
                'detalle' => $malL === [] ? '65/55 dB SPL.' : 'Otros niveles en ' . self::lista($malL) . '.',
            ];
            $reglas[] = [
                'texto' => 'DPOAE: DP-grama de 1 a 8 kHz (al menos 1, 2, 3, 4, 6 y 8 kHz).',
                'cumple' => $malF === [],
                'logro' => self::promedio(array_map(static function ($o) use ($malF) {
                    return isset($malF[$o]) ? $malF[$o] / count(self::DPOAE_F2_HZ) : 1.0;
                }, array_keys($pr['dpoae']))),
                'detalle' => $malF === [] ? 'DP-grama completo.' : self::lista(array_map(static function ($o, $v) {
                    return sprintf('%s: %d de 6 frecuencias', $o, $v);
                }, array_keys($malF), $malF)) . '.',
            ];
        }
        if (isset($pr['soae'])) {
            $cortos = [];
            foreach ($pr['soae'] as $o => $r) {
                if ((float) ($r['duracion_s'] ?? 0) < self::SOAE_MIN_S) {
                    $cortos[] = sprintf('%s (%s s)', $o, self::num((float) ($r['duracion_s'] ?? 0)));
                }
            }
            $reglas[] = [
                'texto' => 'SOAE: registro en silencio de 30 s o más.',
                'cumple' => $cortos === [],
                'logro' => (count($pr['soae']) - count($cortos)) / count($pr['soae']),
                'detalle' => $cortos === [] ? '30 s o más.' : 'Más corto en ' . self::lista($cortos) . '.',
            ];
        }
        // el orden SOAE, TEOAE, DPOAE no queda en el informe: no se juzga
        $reglas[] = self::conclusion((string) ($data['conclusion'] ?? ''), (string) ($data['hallazgos'] ?? ''),
            'Emisiones: la conclusión habla de función coclear, no de audición ni de umbral.',
            static function (string $t): ?string {
                if (!preg_match('/coclea|cocle|ciliad|cce\b/u', $t)) {
                    return 'no habla de función coclear (células ciliadas externas)';
                }
                if (preg_match('/audici[oó]n normal|umbral/u', $t)) {
                    return 'habla de audición o de umbral: las emisiones no los miden';
                }
                return null;
            });
        return ['reglas' => $reglas, 'observaciones' => [], 'resultado' => $filas];
    }

    private static function filaTeoae(string $o, array $r): array
    {
        $nPass = (int) ($r['n_pass'] ?? 0);
        $nB = (int) ($r['n_bandas'] ?? 5);
        $repro = (float) ($r['reproducibilidad_pct'] ?? 0);
        $estab = (float) ($r['estabilidad_pct'] ?? 0);
        $pasa = $nPass >= self::TEOAE_PASA['bandas'] && $repro >= self::TEOAE_PASA['repro'] && $estab >= self::TEOAE_PASA['estab'];
        $calidad = $repro < self::TEOAE_PASA['repro'] || $estab < self::TEOAE_PASA['estab'];
        $anotar = sprintf('%d de %d bandas con SNR ≥ 6 dB; reproducibilidad %s %%, estabilidad %s %% → %s.', $nPass, $nB,
            self::num($repro), self::num($estab),
            $pasa ? 'presentes' : ($calidad && $nPass >= self::TEOAE_PASA['bandas'] ? 'no concluyente (registro de mala calidad)' : 'ausentes o reducidas'));
        return ['parte' => 'TEOAE ' . $o, 'anotar' => $anotar, 'paciente' => '—'];
    }

    private static function filaDpoae(string $o, array $r): array
    {
        $anotar = sprintf('%d de %d frecuencias con DP ≥ 6 dB sobre el ruido → %s.', (int) ($r['n_pass'] ?? 0), (int) ($r['n_total'] ?? 0),
            mb_strtolower((string) ($r['veredicto'] ?? '')) === 'pass' ? 'presentes' : 'ausentes o reducidas');
        return ['parte' => 'DPOAE ' . $o, 'anotar' => $anotar, 'paciente' => '—'];
    }

    // =========================================================================
    // AABR de tamizaje
    // =========================================================================

    public static function aabr(?array $data): ?array
    {
        $res = is_array($data['resultados'] ?? null) ? $data['resultados'] : [];
        if ($res === []) {
            return null;
        }
        $tec = is_array($data['tecnica'] ?? null) ? $data['tecnica'] : [];
        $reglas = [];
        $faltan = array_values(array_diff(self::OIDOS, array_keys($res)));
        $reglas[] = [
            'texto' => 'AABR: los dos oídos.',
            'cumple' => $faltan === [],
            'logro' => (2 - count($faltan)) / 2,
            'detalle' => $faltan === [] ? 'Los dos oídos.' : 'Faltó ' . self::lista($faltan) . '.',
        ];
        $nivelMal = $cortado = $filas = [];
        $criterio = (float) ($tec['criterio_fsp'] ?? 3.1);
        $maxBarr = (int) ($tec['barridos_maximos'] ?? 0);
        foreach ($res as $o => $r) {
            if ((int) ($r['nivel'] ?? 0) !== self::AABR_NIVEL_DB) {
                $nivelMal[] = sprintf('%s (%d dB nHL)', $o, (int) ($r['nivel'] ?? 0));
            }
            $fsp = (float) ($r['fsp'] ?? 0);
            $barr = (int) ($r['barridos'] ?? 0);
            if ($fsp < $criterio && ($maxBarr === 0 || $barr < $maxBarr)) {
                $cortado[] = sprintf('%s (%d barridos, FSP %s)', $o, $barr, self::num($fsp));
            }
            $filas[] = ['parte' => 'AABR ' . $o, 'anotar' => sprintf('%s: FSP %s con %d barridos a %d dB nHL.',
                ucfirst(mb_strtolower((string) ($r['veredicto'] ?? '—'))), self::num($fsp), $barr, (int) ($r['nivel'] ?? 0)), 'paciente' => '—'];
        }
        $n = count($res);
        $reglas[] = [
            'texto' => 'AABR: nivel fijo de 35 dB nHL, sin subirlo.',
            'cumple' => $nivelMal === [],
            'logro' => ($n - count($nivelMal)) / $n,
            'detalle' => $nivelMal === [] ? 'A 35 dB nHL.' : 'Otro nivel en ' . self::lista($nivelMal) . '.',
        ];
        $reglas[] = [
            'texto' => 'AABR: se deja terminar el registro, hasta el criterio del equipo o el máximo de barridos.',
            'cumple' => $cortado === [],
            'logro' => ($n - count($cortado)) / $n,
            'detalle' => $cortado === [] ? 'Cada oído terminó.' : 'Cortado antes en ' . self::lista($cortado) . '.',
        ];
        if (array_key_exists('sello_sonda_ok', $tec)) {
            $reglas[] = [
                'texto' => 'AABR: la sonda sella antes de registrar.',
                'cumple' => (bool) $tec['sello_sonda_ok'],
                'detalle' => $tec['sello_sonda_ok'] ? 'Sonda sellada.' : 'La sonda no quedó sellada.',
            ];
        }
        $refiere = (bool) array_filter($res, static function ($r) { return mb_strtoupper((string) ($r['veredicto'] ?? '')) === 'REFIERE'; });
        $reglas[] = self::conclusion((string) ($data['conclusion'] ?? ''), (string) ($data['hallazgos'] ?? ''),
            'AABR: la conclusión dice pasa o refiere por oído (no "hipoacusia") y la conducta.',
            static function (string $t) use ($refiere): ?string {
                if (!preg_match('/pasa|refiere/u', $t)) {
                    return 'no dice pasa o refiere';
                }
                if (preg_match('/hipoacusia/u', $t)) {
                    return 'habla de hipoacusia: el tamizaje no la diagnostica';
                }
                if ($refiere && !preg_match('/rescreen|re-?evalu|repet|control|peatc|abr|deriv/u', $t)) {
                    return 'con un refiere falta la conducta (rescreening o ABR diagnóstico)';
                }
                return null;
            });
        return ['reglas' => $reglas, 'observaciones' => [], 'resultado' => $filas];
    }

    // =========================================================================
    // ASSR
    // =========================================================================

    public static function assr(?array $data): ?array
    {
        $a = is_array($data['assr'] ?? null) ? $data['assr'] : null;
        if ($a === null || !is_array($a['canales'] ?? null) || $a['canales'] === []) {
            return null;
        }
        $tec = is_array($data['tecnica'] ?? null) ? $data['tecnica'] : [];
        $reglas = [];
        // montaje: activo en el vértex (Cz), referencias en las mastoides, tierra en la frente
        $el = is_array($tec['electrodos'] ?? null) ? $tec['electrodos'] : [];
        if ($el) {
            $mal = [];
            if (($el['vertex'] ?? null) !== 'Cz') {
                $mal[] = 'activo en ' . ($el['vertex'] ?? '—') . ' (va en Cz)';
            }
            foreach (['right' => 'derecha', 'left' => 'izquierda'] as $k => $lado) {
                if (!in_array($el[$k] ?? null, self::ASSR_REFERENCIAS, true)) {
                    $mal[] = "referencia {$lado} en " . ($el[$k] ?? '—');
                }
            }
            if (!in_array($el['ground'] ?? null, self::ASSR_TIERRA, true) || ($el['ground'] ?? null) === ($el['vertex'] ?? null)) {
                $mal[] = 'tierra en ' . ($el['ground'] ?? '—');
            }
            $reglas[] = [
                'texto' => 'ASSR: activo en Cz, referencias en las mastoides y tierra en la frente.',
                'cumple' => $mal === [],
                'logro' => (4 - min(4, count($mal))) / 4,
                'detalle' => $mal === [] ? 'Montaje correcto.' : ucfirst(self::lista($mal)) . '.',
            ];
        }
        if (array_key_exists('impedancia_en_norma', $tec)) {
            $reglas[] = [
                'texto' => 'ASSR: impedancias bajas y parecidas entre electrodos.',
                'cumple' => (bool) $tec['impedancia_en_norma'],
                'detalle' => $tec['impedancia_en_norma'] ? 'En norma.'
                    : sprintf('Fuera de norma (máxima %s kΩ, desbalance %s kΩ).', self::num((float) ($tec['impedancia_max_kohm'] ?? 0)),
                        self::num((float) ($tec['impedancia_desbalance_kohm'] ?? 0))),
            ];
        }
        $errores = is_array($data['preparacion_errores'] ?? null) ? $data['preparacion_errores'] : [];
        $sitios = array_values(array_unique(array_filter([$el['vertex'] ?? null, $el['right'] ?? null, $el['left'] ?? null, $el['ground'] ?? null])));
        if ($sitios) {
            $conError = [];
            foreach ($errores as $err) {
                if (is_array($err) && in_array($err[1] ?? null, $sitios, true)) {
                    $conError[$err[1]][self::ERRORES_PIEL[$err[0]] ?? (string) $err[0]] = true;
                }
            }
            $reglas[] = [
                'texto' => 'ASSR: la piel de cada electrodo se prepara en un solo sentido, con alcohol y sin irritarla.',
                'cumple' => $conError === [],
                'logro' => (count($sitios) - count($conError)) / count($sitios),
                'detalle' => $conError === [] ? 'Preparación sin errores.' : self::lista(array_map(static function ($s, $es) {
                    return $s . ': ' . implode(', ', array_keys($es));
                }, array_keys($conError), $conError)) . '.',
            ];
        }
        if (isset($tec['rechazo_artefacto_uv'])) {
            $r = (float) $tec['rechazo_artefacto_uv'];
            $reglas[] = [
                'texto' => 'ASSR: rechazo de artefactos hasta ±40 µV (±20 en el lactante).',
                'cumple' => $r <= self::ASSR_RECHAZO_MAX_UV,
                'detalle' => sprintf('±%s µV.', self::num($r)),
            ];
        }
        // 500 a 4000 Hz en los dos oídos, cada una concluyente
        $esperadas = 0;
        $hechas = $concl = 0;
        $faltan = $noConcl = $filas = [];
        foreach (self::OIDOS as $o) {
            foreach (self::ASSR_FRECUENCIAS as $hz) {
                $esperadas++;
                $c = $a['canales']["{$o}:{$hz}"] ?? null;
                if ($c === null) {
                    $faltan[] = "{$o} " . self::hz($hz);
                    continue;
                }
                $hechas++;
                $st = is_array($c['stats'] ?? null) ? $c['stats'] : [];
                if (!empty($st['conclusive'])) {
                    $concl++;
                } else {
                    $noConcl[] = "{$o} " . self::hz($hz);
                }
                $filas[] = ['parte' => "ASSR {$o} " . self::hz($hz), 'anotar' => sprintf('%s a %d dB nHL%s.', (string) ($st['estado'] ?? '—'),
                    (int) ($c['nivel'] ?? 0), isset($a['correccion'][(string) $hz]) ? sprintf(' (%d dB eHL con la corrección de %d)',
                        (int) ($c['nivel'] ?? 0) - (int) $a['correccion'][(string) $hz], (int) $a['correccion'][(string) $hz]) : ''), 'paciente' => '—'];
            }
        }
        $reglas[] = [
            'texto' => 'ASSR: 500 Hz, 1, 2 y 4 kHz en los dos oídos.',
            'cumple' => $faltan === [],
            'logro' => $hechas / $esperadas,
            'detalle' => $faltan === [] ? 'Las ocho portadoras.' : 'Faltó ' . self::lista($faltan) . '.',
        ];
        if ($hechas > 0) {
            $reglas[] = [
                'texto' => 'ASSR: cada nivel se deja hasta que el registro es concluyente (respuesta o ausencia con ruido bajo).',
                'cumple' => $noConcl === [],
                'logro' => $concl / $hechas,
                'detalle' => $noConcl === [] ? 'Todas concluyentes.' : 'No concluyente en ' . self::lista($noConcl) . '.',
            ];
        }
        $reglas[] = self::conclusion((string) ($data['conclusion'] ?? ''), (string) ($data['hallazgos'] ?? ''),
            'ASSR: el informe da los umbrales en dB nHL y en dB eHL.',
            static function (string $t): ?string {
                $falta = [];
                if (!preg_match('/nhl/u', $t)) {
                    $falta[] = 'dB nHL';
                }
                if (!preg_match('/ehl/u', $t)) {
                    $falta[] = 'dB eHL';
                }
                return $falta ? 'falta ' . implode(' y ', $falta) : null;
            });
        return ['reglas' => $reglas, 'observaciones' => [], 'resultado' => $filas];
    }

    // ---- Utilidades -------------------------------------------------------------

    /** Una regla sobre el texto del informe: $falla devuelve el problema o null. */
    private static function conclusion(string $conclusion, string $hallazgos, string $texto, callable $falla): array
    {
        $t = mb_strtolower(trim($hallazgos . ' ' . $conclusion));
        if ($t === '') {
            return ['texto' => $texto, 'cumple' => false, 'detalle' => 'El informe no tiene hallazgos ni conclusión.'];
        }
        $p = $falla($t);
        return ['texto' => $texto, 'cumple' => $p === null, 'detalle' => $p === null ? 'Bien.' : ucfirst($p) . '.'];
    }

    private static function hz(int $hz): string
    {
        return $hz >= 1000 ? ($hz / 1000) . ' kHz' : $hz . ' Hz';
    }

    private static function num(float $x): string
    {
        return rtrim(rtrim(number_format($x, 1, ',', ''), '0'), ',');
    }

    private static function promedio(array $xs): float
    {
        return $xs ? array_sum($xs) / count($xs) : 1.0;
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
