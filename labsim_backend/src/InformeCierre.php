<?php

declare(strict_types=1);

require_once __DIR__ . '/AtencionTecnica.php';
require_once __DIR__ . '/CursoEstadisticas.php';
require_once __DIR__ . '/TecnicaComparada.php';
require_once __DIR__ . '/AlumnoIndicadores.php';
require_once __DIR__ . '/CaseProfile.php';

/**
 * Las cifras del informe de cierre de un curso (docs/plan_informe_cierre.md).
 * Sin base: recibe las atenciones ya evaluadas y devuelve todo lo que la
 * página (admin/course_informe.php) pinta. Es el armado de ETMP176
 * (~/Escritorio/indicadores_etmp176/informe.py, 2026-11-27) portado a PHP,
 * con las cifras de la audiometría de CursoEstadisticas y la comparación
 * frente al curso de TecnicaComparada, así el panel y el informe dicen lo
 * mismo.
 *
 * Cada atención entra como registro() (lo justo de AtencionTecnica::combinar
 * para el informe: puntajes, pasos y el resumen de la audiometría), con
 * 'uid', 'case_id', 'paciente' y 'fecha' (Y-m-d). El cuadro de cada paciente
 * sale de cuadroCaso().
 */
final class InformeCierre
{
    /**
     * Exámenes del informe, en el orden de sus tablas: todos los que puntúa
     * AtencionTecnica (audiología y potenciales), la ficha al final.
     */
    public const EXAMENES = ['entrevista', 'otoscopia', 'acumetria', 'audiometria', 'impedanciometria', 'eoa',
        'peatc', 'aabr', 'assr', 'ecochg', 'latencia_media', 'latencia_tardia', 'p300', 'mmn', 'cvemp', 'ovemp', 'psg', 'ficha'];

    public const EX_T = AtencionTecnica::EXAMENES;

    /**
     * El nombre del examen dentro de una frase: "otoscopía", "latencia media
     * (MLR)", pero las siglas quedan como están ("PEATC (ABR)", "ECochG").
     */
    public static function exMin(string $x): string
    {
        $t = self::EX_T[$x] ?? $x;
        $dos = mb_substr($t, 1, 1);
        return $dos !== '' && mb_strtolower($dos) === $dos && mb_strtoupper($dos) !== $dos
            ? mb_strtolower(mb_substr($t, 0, 1)) . mb_substr($t, 1) : $t;
    }

    public const SEC_T = [
        'orden' => 'Audiometría · orden', 'pertinencia' => 'Audiometría · pruebas indicadas',
        'aereos' => 'Audiometría · vía aérea', 'oseos' => 'Audiometría · vía ósea',
        'enmascaramiento' => 'Audiometría · enmascaramiento', 'tinnitus' => 'Tinnitumetría',
        'logo' => 'Audiometría · logoaudiometría', 'ldl' => 'Audiometría · LDL', 'reclutamiento' => 'Audiometría · reclutamiento',
        'stenger' => 'Audiometría · Stenger',
        'deterioro' => 'Audiometría · deterioro tonal',
    ];

    /** Lo que la audiometría de un caso puede exigir, con su nombre en el informe. */
    private const EXIGE = ['oseos' => 'vía ósea', 'enmascaramiento' => 'enmascarar', 'tinnitus' => 'tinnitumetría'];

    /** Pacientes del inicio y del final que se comparan ("los tres primeros"). */
    public const BORDE = 3;

    /** Un paso entra en "pasos con menor logro" si se evaluó en tantas atenciones. */
    public const MIN_PASO = 10;

    /**
     * El paso que respalda cada recomendación, 'sección|fragmento del texto'
     * (fragmento vacío: toda la sección). De ahí sale su ámbito y, con él,
     * qué ítems del programa del curso refuerza (ProgramaCurso::recomendaciones).
     */
    public const PASO_RECOMENDACION = [
        'Verificar el umbral con 2 de 3' => '|Se verifica el umbral con 2 de 3',
        'Tomar los umbrales óseos' => '|Se toman los umbrales óseos',
        'Enmascarar donde el tono cruza' => '|se enmascara donde el tono cruza',
        'Buscar adaptación en la sensorioneural asimétrica' => 'pertinencia|se busca adaptación',
        'Sostener el estímulo 1 a 2 segundos' => '|Cada estímulo dura entre',
        'Orden de las pruebas' => 'orden|',
        'Tinnitumetría' => 'tinnitus|',
    ];

    /** Cambio frente al curso que todavía cuenta como estable (puntos). */
    public const ESTABLE = 5;

    // ---- Entrada -------------------------------------------------------------

    /**
     * Lo que el informe usa de una atención (AtencionTecnica::combinar), en
     * poco espacio: un curso entero cabe en memoria y el fixture de ETMP176
     * en el repo. 'reglas': cada paso evaluado, 'sección|texto' => [cumplió
     * del todo (en todos los oídos), logro medio, peso]; 'audio': la
     * audiometría (puntaje, resumen de conductas, puntaje por sección y las
     * observaciones del orden) o null.
     */
    public static function registro(array $tecnica, array $cita): array
    {
        $reglas = [];
        $secciones = array_merge(AudiometriaTecnica::SECCIONES, array_diff(array_keys(AtencionTecnica::EXAMENES), ['audiometria']));
        foreach ($secciones as $sec) {
            if (!is_array($tecnica[$sec] ?? null)) {
                continue;
            }
            $listas = [$tecnica[$sec]['reglas'] ?? []];
            foreach ($tecnica[$sec]['oidos'] ?? [] as $rs) {
                $listas[] = $rs;
            }
            $vistos = [];
            foreach ($listas as $rs) {
                foreach ($rs as $r) {
                    if (($r['cumple'] ?? null) === null) {
                        continue;
                    }
                    $k = $sec . '|' . $r['texto'];
                    $vistos[$k]['c'] = ($vistos[$k]['c'] ?? true) && $r['cumple'];
                    $vistos[$k]['l'][] = (float) ($r['logro'] ?? ($r['cumple'] ? 1 : 0));
                    $vistos[$k]['p'] = (int) ($r['peso'] ?? 1);
                }
            }
            foreach ($vistos as $k => $v) {
                $reglas[$k] = [$v['c'], array_sum($v['l']) / count($v['l']), $v['p']];
            }
        }
        $au = $tecnica['audiometria'] ?? null;
        $audio = null;
        if ($au !== null && ($au['puntaje']['pct'] ?? null) !== null) {
            $secs = [];
            foreach (AudiometriaTecnica::SECCIONES as $s) {
                $secs[$s] = $au[$s]['puntaje']['pct'] ?? null;
            }
            $audio = [
                'pct' => (int) $au['puntaje']['pct'],
                'total' => (int) ($au['puntaje']['total'] ?? 0),
                'resumen' => $au['resumen'] ?? null,
                'secciones' => $secs,
                'obs' => array_values($au['orden']['observaciones'] ?? []),
            ];
        }
        return [
            'appt' => (int) $cita['appt'],
            'uid' => (int) $cita['uid'],
            'case_id' => (string) $cita['case_id'],
            'paciente' => (string) $cita['paciente'],
            'fecha' => (string) $cita['fecha'],
            'pct' => (int) $tecnica['puntaje']['pct'],
            'total' => (int) ($tecnica['puntaje']['total'] ?? 0),
            'examenes' => array_map(static function ($p) { return $p['pct']; }, $tecnica['examenes'] ?? []),
            'reglas' => $reglas,
            'audio' => $audio,
        ];
    }

    /**
     * El cuadro de un paciente para "qué pedía cada caso": tipo por oído (la
     * clasificación del generador, CaseProfile::derivedType) y promedio tonal
     * (500-1000-2000 Hz) aéreo y óseo. Null si el caso no tiene audiograma.
     */
    public static function cuadroCaso(array $caso): ?array
    {
        if (!isset($caso['Aerea'])) {
            return null;
        }
        $perfil = CaseProfile::normalize($caso);
        $out = [];
        foreach (['OD' => 0, 'OI' => 1] as $lado => $i) {
            $cce = (float) $perfil[$lado]['cce_pct'];
            $dec = CaseProfile::decompose($caso['Aerea'] ?? [], $caso['Osea'] ?? [], $i, $cce);
            $ptp = static function (array $pares) use ($i): float {
                return round(((float) $pares[2][$i] + (float) $pares[3][$i] + (float) $pares[4][$i]) / 3);
            };
            $out[$lado] = [
                'tipo' => CaseProfile::derivedType($dec, $cce, $perfil[$lado]['retro']),
                'ptp' => $ptp($caso['Aerea']),
                'ptp_osea' => isset($caso['Osea'][4]) ? $ptp($caso['Osea']) : null,
            ];
        }
        $out['tinnitus'] = !empty($caso['Tinnitus']['presente'] ?? null);
        return $out;
    }

    // ---- Cálculo -------------------------------------------------------------

    /**
     * Todas las cifras del informe.
     *
     * @param array<int,array> $registros registro() con uid, case_id, paciente y fecha
     * @param array<string,array> $cuadros [case_id => cuadroCaso()]
     * @param array<int,string> $nombres [uid => display_name]
     */
    public static function calcular(array $registros, array $cuadros, array $nombres): array
    {
        usort($registros, static function ($a, $b) {
            return [$a['fecha'], $a['appt']] <=> [$b['fecha'], $b['appt']];
        });
        if (!$registros) {
            return ['n' => 0];
        }
        $est = self::estadisticasAudio($registros, $nombres);
        $k = $est['kpis'];
        [$comunes, $pacientes] = self::pacientes($registros, $cuadros);
        $ini = array_slice($pacientes, 0, self::BORDE);
        $fin = array_slice($pacientes, -self::BORDE);
        $estudiantes = self::estudiantes($registros, $nombres, $est['alumnos']);
        // con pocos pacientes los tres primeros y los tres últimos se pisan:
        // no hay inicio ni final que comparar (ni para el curso ni por estudiante)
        $pocos = count($pacientes) <= 2 * self::BORDE;
        $conT = $pocos ? [] : array_values(array_filter($estudiantes, static function ($f) { return $f['tec_t'] !== null; }));
        $estables = count(array_filter($conT, static function ($f) { return abs($f['tec_t']) <= self::ESTABLE; }));

        $exMedia = $exN = [];
        foreach (self::EXAMENES as $x) {
            $v = [];
            foreach ($registros as $r) {
                if (isset($r['examenes'][$x]) && $r['examenes'][$x] !== null) {
                    $v[] = $r['examenes'][$x];
                }
            }
            $exMedia[$x] = AlumnoIndicadores::promedio($v);
            $exN[$x] = count($v);
        }
        $durs = array_values(array_filter($pacientes, static function ($p) { return $p['dur'] !== null; }));
        $misA = self::media(array_column($ini, 'mismos'));
        $misB = self::media(array_column($fin, 'mismos'));
        $otoscopia = null;
        foreach ($pacientes as $p) {
            if (in_array('otoscopia', $p['examenes'], true)) {
                $otoscopia = $p['fecha'];
                break;
            }
        }

        return [
            'n' => count($registros),
            'n_estudiantes' => count($estudiantes),
            'n_pacientes' => count($pacientes),
            'desde' => $registros[0]['fecha'],
            'hasta' => $registros[count($registros) - 1]['fecha'],
            'kpis' => $k,
            'media_audio' => $k['logro'],
            'examenes' => $exMedia,
            'examenes_n' => $exN,
            'pacientes' => $pacientes,
            'comunes' => count($comunes),
            'evolucion' => [
                'pasos' => [self::media(array_column($ini, 'pasos')), self::media(array_column($fin, 'pasos'))],
                'n_examenes' => [self::mediaF(array_map(static function ($p) { return count($p['examenes']); }, $ini)),
                    self::mediaF(array_map(static function ($p) { return count($p['examenes']); }, $fin))],
                'pasos_audio' => [self::media(array_map(static function ($p) { return $p['por_ex']['audiometria']; }, $ini)),
                    self::media(array_map(static function ($p) { return $p['por_ex']['audiometria']; }, $fin))],
                'mismos' => [$misA, $misB],
                'mov' => ($pocos || $misA === null || $misB === null) ? null : (abs($misB - $misA) < 3 ? 'se mantuvo' : ($misB < $misA ? 'bajó' : 'subió')),
                'verif' => [self::media(array_column($ini, 'verif')), self::media(array_column($fin, 'verif'))],
                'dur' => $durs ? [[$durs[0]['fecha'], $durs[0]['dur']], [$durs[count($durs) - 1]['fecha'], $durs[count($durs) - 1]['dur']]] : null,
                'desde_otoscopia' => $otoscopia,
            ],
            'estudiantes' => $estudiantes,
            'estables' => $estables,
            'con_tendencia' => count($conT),
            'pasos' => self::pasosMenorLogro($registros, $k),
            'recomendaciones' => self::recomendaciones($est, $pacientes),
            'mirar' => self::mirar($est['mirar'], $estudiantes),
        ];
    }

    /**
     * CursoEstadisticas sobre las audiometrías, con el nombre interno de cada
     * alumno (así salen las recomendaciones y "a quién mirar").
     */
    private static function estadisticasAudio(array $registros, array $nombres): array
    {
        $alumnos = [];
        foreach ($registros as $r) {
            if ($r['audio'] === null) {
                continue;
            }
            $uid = $r['uid'];
            $alumnos[$uid]['nombre'] = self::nombreInterno($nombres[$uid] ?? (string) $uid);
            $alumnos[$uid]['tecnicas'][] = self::tecnicaAudio($r);
        }
        return CursoEstadisticas::calcular($alumnos);
    }

    /** La forma de AudiometriaTecnica::evaluar que leen CursoEstadisticas y TecnicaComparada. */
    private static function tecnicaAudio(array $r): array
    {
        $a = $r['audio'];
        $t = ['puntaje' => ['pct' => $a['pct'], 'total' => $a['total']], 'examenes' => [], 'resumen' => $a['resumen'],
            '_cita' => ['fecha' => $r['fecha'], 'paciente' => $r['paciente'], 'case_id' => $r['case_id']]];
        foreach ($a['secciones'] as $s => $pct) {
            if ($pct !== null) {
                $t[$s] = ['puntaje' => ['pct' => $pct]];
            }
        }
        $t['orden']['observaciones'] = $a['obs'];
        return $t;
    }

    /** El examen de un paso ('oseos|...' es de la audiometría). */
    private static function seccionDe(string $clave): string
    {
        $sec = substr($clave, 0, (int) strpos($clave, '|'));
        return in_array($sec, AudiometriaTecnica::SECCIONES, true) ? 'audiometria' : $sec;
    }

    /**
     * Cada paciente en el orden en que se atendió, con lo que exigía y cómo
     * le fue al curso. Devuelve [pasos comunes a todos los pacientes,
     * pacientes].
     */
    private static function pacientes(array $registros, array $cuadros): array
    {
        $porCaso = [];
        foreach ($registros as $r) {
            $porCaso[$r['case_id']][] = $r;
        }
        $casosDeRegla = [];
        foreach ($registros as $r) {
            foreach ($r['reglas'] as $k => $_) {
                $casosDeRegla[$k][$r['case_id']] = true;
            }
        }
        $comunes = [];
        foreach ($casosDeRegla as $k => $casos) {
            if (count($casos) === count($porCaso)) {
                $comunes[$k] = true;
            }
        }

        $out = [];
        $vistos = [];
        foreach ($porCaso as $cid => $es) {
            $ea = array_values(array_filter($es, static function ($r) { return $r['audio'] !== null; }));
            $mism = [];
            foreach ($es as $r) {
                $num = $den = 0.0;
                foreach ($r['reglas'] as $k => [$c, $l, $p]) {
                    if (isset($comunes[$k])) {
                        $num += $p * $l;
                        $den += $p;
                    }
                }
                if ($den > 0) {
                    $mism[] = 100 * $num / $den;
                }
            }
            $exige = [];
            foreach (self::EXIGE as $sec => $txt) {
                $n = 0;
                foreach ($ea as $r) {
                    foreach ($r['reglas'] as $k => $_) {
                        if (strpos($k, $sec . '|') === 0) {
                            $n++;
                            break;
                        }
                    }
                }
                if ($n * 2 > count($ea)) {
                    $exige[] = $txt;
                }
            }
            $examenes = [];
            foreach (self::EXAMENES as $x) {
                $n = count(array_filter($es, static function ($r) use ($x) { return isset($r['examenes'][$x]); }));
                if ($n * 2 > count($es)) {
                    $examenes[] = $x;
                }
            }
            $porEx = array_fill_keys(self::EXAMENES, 0.0);
            foreach ($es as $r) {
                foreach ($r['reglas'] as $k => $_) {
                    $porEx[self::seccionDe($k)] = ($porEx[self::seccionDe($k)] ?? 0) + 1;
                }
            }
            foreach ($porEx as $x => $v) {
                $porEx[$x] = $v / count($es);
            }
            $frec = $verif = $med = $ok5 = 0;
            $durs = [];
            foreach ($ea as $r) {
                $s = $r['audio']['resumen'];
                if ($s === null) {
                    continue;
                }
                $frec += (int) $s['frecuencias'];
                $verif += (int) $s['verificadas'];
                $med += (int) $s['medibles'];
                $ok5 += (int) $s['a_5db'];
                if ($s['duracion_mediana'] !== null) {
                    $durs[] = (float) $s['duracion_mediana'];
                }
            }
            sort($durs);
            $mk = [];
            foreach ($ea as $r) {
                $v = $r['audio']['resumen']['enmascaramiento_aerea'] ?? null;
                if ($v !== null) {
                    $mk[] = 100 * (float) $v;
                }
            }
            $cuadro = $cuadros[$cid] ?? null;
            $nuevo = [];
            foreach ($examenes as $x) {
                if (!isset($vistos[$x])) {
                    $nuevo[] = self::EX_T[$x];
                }
            }
            foreach ($exige as $t) {
                if (!isset($vistos[$t])) {
                    $nuevo[] = $t;
                }
            }
            $out[] = [
                'cid' => (string) $cid,
                'fecha' => $es[0]['fecha'],
                'pac' => self::pacienteCorto($es[0]['paciente']),
                'n' => count($es),
                'examenes' => $examenes,
                'exige' => $exige,
                'por_ex' => $porEx,
                'pasos' => (int) round(array_sum(array_map(static function ($r) { return count($r['reglas']); }, $es)) / count($es)),
                'pct' => self::media(array_column($es, 'pct')),
                'mismos' => self::media($mism),
                'verif' => self::pct($verif, $frec),
                'ok5' => self::pct($ok5, $med),
                // Mediana de las medianas de cada atención, como la cifra del
                // curso (CursoEstadisticas::kpis): el resumen guardado de cada
                // atención trae su mediana, no cada tono.
                'dur' => $durs ? $durs[intdiv(count($durs), 2)] : null,
                'enmascaramiento' => self::media($mk),
                'cuadro' => $cuadro,
                'rasgos' => self::rasgos($cuadro),
                'nuevo' => $out ? $nuevo : [],
            ];
            foreach (array_merge($examenes, $exige) as $v) {
                $vistos[$v] = true;
            }
        }
        return [$comunes, $out];
    }

    /** Lo que hace difícil un cuadro: grado, asimetría y tipo. */
    public static function rasgos(?array $d): array
    {
        if (!$d) {
            return [];
        }
        $ptps = [];
        foreach (['OD', 'OI'] as $l) {
            if (isset($d[$l])) {
                $ptps[$l] = (float) $d[$l]['ptp'];
            }
        }
        $out = [];
        if ($ptps) {
            $peor = array_keys($ptps, max($ptps))[0];
            $v = $ptps[$peor];
            if ($v >= 20) {
                $grado = $v >= 70 ? 'severa' : ($v >= 55 ? 'moderada-severa' : ($v >= 40 ? 'moderada' : 'leve'));
                $out[] = sprintf('pérdida %s (%s %d dB)', $grado, $peor, (int) $v);
            }
        }
        if (count($ptps) === 2 && abs($ptps['OD'] - $ptps['OI']) >= 25) {
            $out[] = 'asimétrica';
        }
        $tipos = [];
        $mixta = false;
        foreach (['OD', 'OI'] as $l) {
            if (isset($d[$l])) {
                $tipos[$d[$l]['tipo']] = true;
                $mixta = $mixta || ($d[$l]['tipo'] === 'transmission' && ($d[$l]['ptp_osea'] ?? 0) > 25);
            }
        }
        if ($mixta) {
            $out[] = 'mixta';
        } elseif (isset($tipos['transmission'])) {
            $out[] = 'conductiva';
        }
        if (isset($tipos['neural'])) {
            $out[] = 'retrococlear';
        }
        if ($ptps && max($ptps) < 20 && isset($tipos['coclear'])) {
            $out[] = 'pérdida solo en agudos';
        }
        return $out;
    }

    /** "OD conductiva 28 dB · OI normal". */
    public static function cuadroTexto(?array $d): string
    {
        if (!$d) {
            return '—';
        }
        $tipo = ['normal' => 'normal', 'transmission' => 'conductiva', 'coclear' => 'coclear', 'neural' => 'retrococlear'];
        $partes = [];
        foreach (['OD', 'OI'] as $l) {
            $o = $d[$l];
            $t = $o['tipo'] === 'transmission' && ($o['ptp_osea'] ?? 0) > 25 ? 'mixta' : ($tipo[$o['tipo']] ?? $o['tipo']);
            $partes[] = "{$l} {$t}" . ($o['tipo'] === 'normal' ? '' : ' ' . (int) $o['ptp'] . ' dB');
        }
        return implode(' · ', $partes);
    }

    /**
     * Cada estudiante: técnica de la atención completa y de la audiometría,
     * las dos frente al curso (TecnicaComparada) y su cambio, las conductas
     * de la audiometría (CursoEstadisticas::porAlumno) y cada examen.
     * Código E01... por orden alfabético del nombre: no dice nada del desempeño.
     */
    private static function estudiantes(array $registros, array $nombres, array $porAlumnoAudio): array
    {
        $tot = $au = [];
        foreach ($registros as $r) {
            $tot[] = ['caso' => $r['case_id'], 'uid' => $r['uid'], 'appt' => $r['appt'],
                'tecnica' => ['puntaje' => ['pct' => $r['pct'], 'total' => $r['total']],
                    'examenes' => array_map(static function ($p) { return ['pct' => $p]; }, $r['examenes'])]];
            if ($r['audio'] !== null) {
                $au[] = ['caso' => $r['case_id'], 'uid' => $r['uid'], 'appt' => $r['appt'],
                    'tecnica' => ['puntaje' => ['pct' => $r['audio']['pct'], 'total' => $r['audio']['total']], 'examenes' => []]];
            }
        }
        $sTot = TecnicaComparada::sumas($tot);
        $sAu = TecnicaComparada::sumas($au);
        $uids = array_values(array_unique(array_column($registros, 'uid')));
        $interno = [];
        foreach ($uids as $uid) {
            $interno[$uid] = self::nombreInterno($nombres[$uid] ?? (string) $uid);
        }
        uasort($interno, static function ($a, $b) { return strcoll($a, $b) ?: strcmp($a, $b); });
        $out = [];
        $i = 0;
        foreach ($interno as $uid => $nombre) {
            $mias = array_values(array_filter($registros, static function ($r) use ($uid) { return $r['uid'] === $uid; }));
            $ft = TecnicaComparada::resumen(array_values(array_filter($tot, static function ($a) use ($uid) { return $a['uid'] === $uid; })), $sTot);
            $fa = TecnicaComparada::resumen(array_values(array_filter($au, static function ($a) use ($uid) { return $a['uid'] === $uid; })), $sAu);
            $a = $porAlumnoAudio[$uid] ?? null;
            $ex = [];
            foreach (self::EXAMENES as $x) {
                $v = [];
                foreach ($mias as $r) {
                    if (isset($r['examenes'][$x]) && $r['examenes'][$x] !== null) {
                        $v[] = $r['examenes'][$x];
                    }
                }
                $ex[$x] = [AlumnoIndicadores::promedio($v), count($v)];
            }
            $out[] = [
                'uid' => $uid,
                'nombre' => $nombre,
                'codigo' => sprintf('E%02d', ++$i),
                'n' => count($mias),
                'tec' => self::media(array_column($mias, 'pct')),
                'tec_f' => $ft['frente'],
                'tec_t' => $ft['tendencia'],
                'au' => $a['logro'] ?? null,
                'au_f' => $fa['frente'],
                'au_t' => $fa['tendencia'],
                'verif' => $a['verificacion'] ?? null,
                'ok5' => $a['a_5db'] ?? null,
                'oseos' => $a['oseos'] ?? [0, 0],
                'mk' => $a['enmascaramiento'] ?? null,
                'ex' => $ex,
            ];
        }
        return $out;
    }

    /**
     * Pasos con menor logro de todo el semestre (evaluados en MIN_PASO
     * atenciones o más), del más bajo al más alto. "Se toman los umbrales
     * óseos" solo se evalúa cuando faltan: su cifra real es la del curso
     * sobre las atenciones que los pedían.
     *
     * @return array<int,array{logro:float, fallas:int, n:int, examen:string, texto:string, peso:int}>
     */
    private static function pasosMenorLogro(array $registros, array $kpis): array
    {
        $acc = [];
        foreach ($registros as $r) {
            foreach ($r['reglas'] as $k => [$c, $l, $p]) {
                $acc[$k]['n'] = ($acc[$k]['n'] ?? 0) + 1;
                $acc[$k]['f'] = ($acc[$k]['f'] ?? 0) + ($c ? 0 : 1);
                $acc[$k]['l'] = ($acc[$k]['l'] ?? 0) + $l;
                $acc[$k]['p'] = $p;
            }
        }
        $out = [];
        foreach ($acc as $k => $v) {
            if ($v['n'] < self::MIN_PASO) {
                continue;
            }
            [$sec, $texto] = explode('|', $k, 2);
            $f = $v['f'];
            $n = $v['n'];
            $l = $v['l'] / $n;
            if (strpos($texto, 'Se toman los umbrales óseos') !== false && $kpis['oseos'][1] > 0) {
                [$h, $p] = $kpis['oseos'];
                [$f, $n, $l] = [$p - $h, $p, $h / $p];
            }
            $out[] = ['logro' => $l, 'fallas' => $f, 'n' => $n, 'examen' => self::SEC_T[$sec] ?? self::EX_T[$sec] ?? $sec,
                'texto' => $texto, 'peso' => $v['p']];
        }
        usort($out, static function ($a, $b) {
            return [$a['logro'], $a['fallas'], $a['n'], $a['examen'], $a['texto']] <=> [$b['logro'], $b['fallas'], $b['n'], $b['examen'], $b['texto']];
        });
        return $out;
    }

    /**
     * Las recomendaciones de CursoEstadisticas (las que piden los datos) con
     * el texto del informe: sin jerga del sistema y con la cifra que las
     * respalda. "Seguimiento individual" no va: es "a quién mirar".
     */
    private static function recomendaciones(array $est, array $pacientes): array
    {
        $k = $est['kpis'];
        $peor = null;
        foreach ($pacientes as $p) {
            if ($p['enmascaramiento'] !== null && ($peor === null || $p['enmascaramiento'] < $peor['enmascaramiento'])) {
                $peor = $p;
            }
        }
        $dur = $k['duracion_mediana'] !== null ? self::dec((float) $k['duracion_mediana'], 2) : '—';
        $txt = [
            'Verificar el umbral con 2 de 3' => [
                "Solo el {$k['verificacion']} % de las frecuencias se cerró confirmando el umbral (2 respuestas de 3 al subir), aunque el "
                . "{$k['a_5db']} % de los umbrales quedó a ±5 dB del real: llegan al nivel, pero no lo confirman.",
                'En el práctico, pedir que confirmen cada umbral con 2 de 3 subiendo antes de cambiar de frecuencia. Es el paso que más pesa en el puntaje.'],
            'Tomar los umbrales óseos' => [
                sprintf('Faltaron en %d de las %d atenciones en que la vía aérea estaba alterada.', $k['oseos'][1] - $k['oseos'][0], $k['oseos'][1]),
                'Recordar que la vía ósea se mide en todo oído con la vía aérea alterada, y revisarla antes de dar por cerrada la audiometría.'],
            'Enmascarar donde el tono cruza' => [
                "Pusieron ruido de enmascaramiento en el {$k['enmascaramiento']} % de los umbrales que lo necesitaban"
                . ($peor ? sprintf('; el paciente con menos fue %s (%s, %d %%).', $peor['pac'], self::fechaTxt($peor['fecha']), $peor['enmascaramiento']) : '.'),
                'Repasar cuándo cruza el tono al otro oído y cómo encontrar el nivel de ruido correcto, idealmente sobre ese caso.'],
            'Buscar adaptación en la sensorioneural asimétrica' => [
                sprintf('Hicieron una prueba de adaptación en %d de las %d atenciones con pérdida sensorioneural asimétrica, donde corresponde.',
                    $k['adaptacion'][0], $k['adaptacion'][1]),
                'En los casos asimétricos, pedir una prueba de adaptación antes de concluir si la lesión es coclear o retrococlear.'],
            'Sostener el estímulo 1 a 2 segundos' => [
                "La duración típica del tono fue {$dur} s y el {$k['bajo_1s']} % de los tonos duró menos de 1 s.",
                'Mostrar en cabina cuánto dura un tono de 1 a 2 s. El paciente simulado responde al instante, así que nada los obliga a sostenerlo.'],
            'Orden de las pruebas' => [
                sprintf('El orden de las pruebas se cumplió en un %d %%; lo más frecuente fue volver a los umbrales aéreos después de las pruebas supraliminares.',
                    $k['secciones']['orden'] ?? 0),
                'Recordar el orden: umbrales aéreos, logoaudiometría, tinnitumetría, supraliminares y umbrales óseos, terminando cada prueba antes de pasar a la siguiente.'],
            'Tinnitumetría' => [
                sprintf('La técnica de la tinnitumetría logró un %d %% en los pacientes con acúfeno.', $k['secciones']['tinnitus'] ?? 0),
                'Reforzar la comparación en el oído contrario, el ajuste de intensidad de 1 en 1 dB y la prueba de inhibición residual.'],
        ];
        $out = [];
        foreach ($est['recomendaciones'] as $r) {
            if (!isset($txt[$r['titulo']])) {
                continue;
            }
            // "lo más frecuente" del orden sale de las observaciones reales
            [$ev, $accion] = $txt[$r['titulo']];
            if ($r['titulo'] === 'Orden de las pruebas') {
                $obs = array_keys($est['observaciones']);
                $ev = sprintf('El orden de las pruebas se cumplió en un %d %%', $k['secciones']['orden'] ?? 0)
                    . ($obs ? '; lo más frecuente: ' . lcfirst(rtrim($obs[0], '.')) . '.' : '.');
            }
            $out[] = ['titulo' => $r['titulo'], 'evidencia' => $ev, 'accion' => $accion,
                'alumnos' => $r['alumnos'], 'motivo' => $r['alumnos_motivo'], 'paso' => self::PASO_RECOMENDACION[$r['titulo']] ?? ''];
        }
        return $out;
    }

    /**
     * A quién mirar (solo la versión interna): lo de CursoEstadisticas::
     * paraMirar (la audiometría, el mismo criterio del panel) más quien
     * viene bajando frente al curso en la atención completa.
     *
     * @return array<int,array{nombre:string, motivos:array<int,string>}>
     */
    private static function mirar(array $mirarAudio, array $estudiantes): array
    {
        $out = [];
        foreach ($mirarAudio as $uid => $m) {
            // Lo de paraMirar es de la audiometría; aquí conviven con la atención completa.
            $out[$uid] = ['nombre' => $m['nombre'], 'motivos' => array_map(static function (string $x): string {
                return strpos($x, 'logro bajo') === 0 || strpos($x, 'viene bajando') === 0 ? 'en la audiometría, ' . $x : $x;
            }, $m['motivos'])];
        }
        foreach ($estudiantes as $f) {
            if ($f['tec_t'] !== null && $f['tec_t'] <= -10) {
                $out[$f['uid']]['nombre'] = $f['nombre'];
                $out[$f['uid']]['motivos'][] = sprintf('la atención completa viene bajando frente al curso (%+d puntos)', $f['tec_t']);
            }
        }
        uasort($out, static function ($a, $b) { return strcoll($a['nombre'], $b['nombre']); });
        return $out;
    }

    // ---- Formatos ------------------------------------------------------------

    /** 'JUAN ANDRÉS PÉREZ SOTO' -> 'Pérez S., Juan'. */
    public static function nombreInterno(string $nombre): string
    {
        $p = preg_split('/\s+/', mb_convert_case(trim($nombre), MB_CASE_TITLE, 'UTF-8')) ?: [];
        return count($p) >= 3 ? $p[count($p) - 2] . ' ' . mb_substr($p[count($p) - 1], 0, 1) . '., ' . $p[0] : implode(' ', $p);
    }

    /** 'Julia Rosa Valdez Reyes' -> 'Julia Valdez', igual en todo el informe. */
    public static function pacienteCorto(string $nombre): string
    {
        $n = preg_split('/\s+/', trim($nombre)) ?: [];
        return count($n) >= 3 ? $n[0] . ' ' . $n[count($n) - 2] : trim($nombre);
    }

    /** '2026-09-04' -> '4 sep'. */
    public static function fechaTxt(string $iso): string
    {
        $mes = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        return (int) substr($iso, 8, 2) . ' ' . $mes[(int) substr($iso, 5, 2)];
    }

    /** 0.4321 -> '0,43'. */
    public static function dec(float $x, int $n = 1): string
    {
        return number_format($x, $n, ',', '');
    }

    /** +5, -3, ±0, —. */
    public static function signo(?int $d): string
    {
        return $d === null ? '—' : ($d === 0 ? '±0' : sprintf('%+d', $d));
    }

    private static function media(array $v): ?int
    {
        $v = array_values(array_filter($v, static function ($x) { return $x !== null; }));
        return AlumnoIndicadores::promedio($v);
    }

    private static function mediaF(array $v): ?float
    {
        return $v ? array_sum($v) / count($v) : null;
    }

    private static function pct(int $a, int $b): ?int
    {
        return $b > 0 ? (int) round(100 * $a / $b) : null;
    }
}
