<?php

declare(strict_types=1);

/**
 * Indicadores de la ficha del alumno (admin/student.php) armados a partir de
 * lo que ya se mide: la técnica de cada atención (AtencionTecnica, o solo
 * AudiometriaTecnica::evaluar), las duraciones y los informes. Sin base:
 * recibe los resultados ya calculados, así se puede testear.
 */
final class AlumnoIndicadores
{
    /**
     * Secciones que se recorren: las de la audiometría y las de los demás
     * exámenes de la atención (AtencionTecnica las deja en el primer nivel).
     * Un resultado de solo audiometría no trae las últimas y se salta igual.
     */
    private const SECCIONES = ['ficha' => 'Ficha', 'entrevista' => 'Entrevista', 'otoscopia' => 'Otoscopía',
        'acumetria' => 'Diapasones', 'orden' => 'Orden', 'pertinencia' => 'Pruebas que correspondían', 'aereos' => 'Aéreos',
        'oseos' => 'Óseos', 'enmascaramiento' => 'Enmascaramiento', 'tinnitus' => 'Tinnitumetría', 'logo' => 'Logoaudiometría', 'ldl' => 'LDL', 'reclutamiento' => 'Reclutamiento', 'deterioro' => 'Deterioro tonal', 'stenger' => 'Stenger',
        'impedanciometria' => 'Impedanciometría', 'eoa' => 'EOA', 'aabr' => 'AABR', 'assr' => 'ASSR', 'peatc' => 'PEATC', 'ecochg' => 'ECochG', 'latencia_media' => 'MLR',
        'latencia_tardia' => 'CAEP', 'p300' => 'P300', 'mmn' => 'MMN', 'cvemp' => 'cVEMP', 'ovemp' => 'oVEMP', 'psg' => 'PSG'];

    /**
     * Pasos de la técnica que el alumno no cumplió, sumados entre atenciones:
     * "Se parte por el oído mejor" falló en 3 de 4. Una regla cuenta una vez
     * por atención aunque se repita por oído (falló si falló en alguno).
     *
     * @param array<int,array> $tecnicas resultados de AtencionTecnica::combinar (o AudiometriaTecnica::evaluar)
     * @return array<int,array{seccion:string, texto:string, fallos:int, evaluadas:int}>
     *         los que fallaron al menos una vez, el que más falla primero
     */
    public static function pasosDificiles(array $tecnicas): array
    {
        $fallados = array_values(array_filter(self::conteoPasos($tecnicas), static function (array $c): bool {
            return $c['fallos'] > 0;
        }));
        usort($fallados, static function (array $a, array $b): int {
            return [$b['fallos'] / $b['evaluadas'], $b['fallos']] <=> [$a['fallos'] / $a['evaluadas'], $a['fallos']];
        });
        return $fallados;
    }

    /**
     * Cada paso evaluado, cumplido o no, con sus fallos y evaluaciones,
     * indexado por "Sección|texto". Lo usan pasosDificiles() y el avance del
     * curso (que cuenta alumnos en vez de atenciones). Con las técnicas en
     * orden cronológico (la más vieja primero), 'historial' es si cumplió en
     * cada atención donde se evaluó y 'estado' lo resume (ver estadoPaso).
     *
     * @return array<string,array{seccion:string, texto:string, fallos:int, evaluadas:int, historial:array<int,bool>, estado:?string}>
     */
    public static function conteoPasos(array $tecnicas): array
    {
        $cuenta = [];
        foreach ($tecnicas as $t) {
            foreach (self::SECCIONES as $clave => $seccion) {
                $listas = [$t[$clave]['reglas'] ?? []];
                foreach ($t[$clave]['oidos'] ?? [] as $reglas) {
                    $listas[] = $reglas;
                }
                $enEsta = [];
                foreach ($listas as $reglas) {
                    foreach ($reglas as $r) {
                        if (($r['cumple'] ?? null) === null) {
                            continue;
                        }
                        $k = $seccion . '|' . $r['texto'];
                        $enEsta[$k] = ($enEsta[$k] ?? true) && $r['cumple'];
                    }
                }
                foreach ($enEsta as $k => $cumplio) {
                    if (!isset($cuenta[$k])) {
                        [$s, $texto] = explode('|', $k, 2);
                        $cuenta[$k] = ['seccion' => $s, 'texto' => $texto, 'fallos' => 0, 'evaluadas' => 0, 'historial' => []];
                    }
                    $cuenta[$k]['evaluadas']++;
                    $cuenta[$k]['fallos'] += $cumplio ? 0 : 1;
                    $cuenta[$k]['historial'][] = $cumplio;
                }
            }
        }
        foreach ($cuenta as &$c) {
            $c['estado'] = self::estadoPaso($c['historial']);
        }
        unset($c);
        return $cuenta;
    }

    /** Veces seguidas que un paso tiene que fallar al final para avisar. */
    public const REPITE = 3;

    /**
     * Cómo viene un paso, de su historial (cumplió o no, de la más vieja a la
     * más nueva): 'se_repite' si falló en las REPITE últimas; 'mejora' si
     * falló alguna vez y cumplió en las dos últimas; null si no hay nada que
     * decir.
     *
     * @param array<int,bool> $historial
     */
    public static function estadoPaso(array $historial): ?string
    {
        $n = count($historial);
        if ($n >= self::REPITE && !in_array(true, array_slice($historial, -self::REPITE), true)) {
            return 'se_repite';
        }
        if ($n >= 3 && in_array(false, array_slice($historial, 0, $n - 2), true)
                && !in_array(false, array_slice($historial, -2), true)) {
            return 'mejora';
        }
        return null;
    }

    /** Puntos que tiene que bajar un examen (segunda mitad contra la primera) para avisar. */
    public const BAJA_EXAMEN = 15;

    /**
     * La serie de cada examen (pct en orden cronológico), de las técnicas de
     * la atención (AtencionTecnica::combinar) en orden cronológico.
     *
     * @return array<string,array<int,int>> examen => pcts
     */
    public static function seriesPorExamen(array $tecnicas): array
    {
        $out = [];
        foreach ($tecnicas as $t) {
            foreach ($t['examenes'] ?? [] as $k => $p) {
                if (($p['pct'] ?? null) !== null) {
                    $out[$k][] = (int) $p['pct'];
                }
            }
        }
        return $out;
    }

    /**
     * Avisos para el docente sobre un alumno, de sus técnicas en orden
     * cronológico: el mismo paso fallado en las REPITE últimas atenciones
     * donde se evaluó (hasta dos) y cada examen que baja BAJA_EXAMEN puntos
     * o más de sus primeras atenciones a las últimas.
     *
     * Los pasos van de a uno por sección (dos de la entrevista no tapan uno
     * de la audiometría).
     *
     * Que un examen baje se mide frente al curso en los mismos pacientes
     * ($frente = TecnicaComparada::series()['examenes']): los casos no piden
     * lo mismo (en ETMP176 los de noviembre pedían casi el doble de pasos que
     * los de septiembre) y el puntaje crudo bajaba aunque nadie empeorara.
     * Sin $frente no hay aviso de examen (2026-11-27).
     *
     * $conPasos = false deja solo los exámenes que bajan: con unos 60 pasos
     * por atención casi todo alumno repite alguno (en ETMP176, los 14), así
     * que en las listas que eligen a quién mirar (Avance, dashboard) los
     * pasos no sirven; van en la ficha de cada alumno.
     *
     * @param array<string,string> $nombres examen => nombre corto
     * @return array<int,string>
     */
    public static function avisos(array $tecnicas, array $nombres = [], bool $conPasos = true, array $frente = []): array
    {
        $out = [];
        $secciones = [];
        foreach ($conPasos ? self::conteoPasos($tecnicas) : [] as $k => $c) {
            if ($c['estado'] !== 'se_repite' || isset($secciones[$c['seccion']])) {
                continue;
            }
            $secciones[$c['seccion']] = true;
            $out[] = 'repite «' . self::corto($c['texto']) . '» (' . $c['seccion'] . ', ' . self::REPITE . ' veces seguidas)';
            if (count($out) === 2) {
                break;
            }
        }
        foreach ($frente as $k => $serie) {
            $t = count($serie) >= 4 ? self::tendencia($serie) : null;
            if ($t !== null && $t <= -self::BAJA_EXAMEN) {
                $out[] = ($nombres[$k] ?? $k) . ' bajando frente al curso (' . $t . ' pts)';
            }
        }
        return $out;
    }

    /** Un paso en pocas palabras, para los avisos. */
    private static function corto(string $texto): string
    {
        $t = rtrim(preg_replace('/\s+/u', ' ', $texto), '.');
        return mb_strlen($t) > 60 ? rtrim(mb_substr($t, 0, 57), ' ,:') . '…' : $t;
    }

    /**
     * Cuánto cambió un porcentaje entre la primera y la segunda mitad de la
     * serie (en orden cronológico). null con menos de 2 puntos. Con un número
     * impar, el del medio no entra en ninguna mitad.
     *
     * @param array<int,int> $serie
     */
    public static function tendencia(array $serie): ?int
    {
        $serie = array_values($serie);
        $n = count($serie);
        if ($n < 2) {
            return null;
        }
        $mitad = intdiv($n, 2);
        $antes = array_slice($serie, 0, $mitad);
        $despues = array_slice($serie, $n - $mitad);
        return (int) round(array_sum($despues) / $mitad - array_sum($antes) / $mitad);
    }

    /** @param array<int,int|float> $valores */
    public static function promedio(array $valores): ?int
    {
        return $valores ? (int) round(array_sum($valores) / count($valores)) : null;
    }

    /** @param array<int,int|float> $valores */
    public static function mediana(array $valores): ?int
    {
        if (!$valores) {
            return null;
        }
        sort($valores);
        $n = count($valores);
        $m = intdiv($n, 2);
        return (int) round($n % 2 ? $valores[$m] : ($valores[$m - 1] + $valores[$m]) / 2);
    }

    /** Equipo de cada prefijo de action_logs (lo único que la app registra acción por acción). */
    public const EQUIPOS = ['audio_' => 'Audiómetro', 'z_' => 'Impedanciómetro', 'ac_' => 'Diapasones', 'ot_' => 'Otoscopio',
        'rm_' => 'Rinomanómetro', 'ra_' => 'Rinómetro acústico', 'rs_' => 'Rinoscopía',
        'abr_' => 'Potenciales evocados'];

    /**
     * Cuánto usó cada equipo en una atención, en palabras: suma los
     * intervalos entre acciones seguidas del mismo equipo, sin contar los de
     * más de $pausaMax segundos (se fue a otra cosa: conversar, el otro
     * equipo, un informe). Sin acciones, el equipo no aparece.
     *
     * @param array<int,array{action:string, client_ts:string}> $logs en orden
     * @return array<string,array{segundos:int, acciones:int}> por nombre de equipo, en orden de uso
     */
    public static function usoEquipos(array $logs, int $pausaMax = 60): array
    {
        $out = [];
        $anterior = [];
        foreach ($logs as $l) {
            $equipo = null;
            foreach (self::EQUIPOS as $prefijo => $nombre) {
                if (strpos((string) $l['action'], $prefijo) === 0) {
                    $equipo = $nombre;
                    break;
                }
            }
            if ($equipo === null) {
                continue;
            }
            $t = strtotime((string) $l['client_ts']);
            if (!isset($out[$equipo])) {
                $out[$equipo] = ['segundos' => 0, 'acciones' => 0];
            }
            $out[$equipo]['acciones']++;
            if (isset($anterior[$equipo]) && $t !== false) {
                $dt = $t - $anterior[$equipo];
                if ($dt > 0 && $dt <= $pausaMax) {
                    $out[$equipo]['segundos'] += $dt;
                }
            }
            if ($t !== false) {
                $anterior[$equipo] = $t;
            }
        }
        return $out;
    }

    /** "hace 5 min", "hace 3 h", "hace 2 días": para "última atención". */
    public static function hace(int $segundos): string
    {
        if ($segundos < 60) {
            return 'recién';
        }
        if ($segundos < 3600) {
            return 'hace ' . intdiv($segundos, 60) . ' min';
        }
        if ($segundos < 86400) {
            return 'hace ' . intdiv($segundos, 3600) . ' h';
        }
        $dias = intdiv($segundos, 86400);
        return $dias === 1 ? 'ayer' : "hace {$dias} días";
    }

    /** "12 min", "1 h 05 min": para una duración típica no hacen falta segundos. */
    public static function minutos(?int $segundos): string
    {
        if ($segundos === null) {
            return '—';
        }
        $min = (int) round($segundos / 60);
        return $min < 60 ? "{$min} min" : sprintf('%d h %02d min', intdiv($min, 60), $min % 60);
    }
}
