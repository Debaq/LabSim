<?php

declare(strict_types=1);

require_once __DIR__ . '/AtencionTecnica.php';
require_once __DIR__ . '/AlumnoIndicadores.php';

/**
 * La técnica de una atención comparada con la del curso en el MISMO
 * paciente (caso y curso). Existe porque los casos no son iguales: en
 * ETMP176 los de septiembre pedían 3 exámenes y ~40 pasos y los de
 * noviembre casi 5 y hasta 74, así que el puntaje crudo bajaba aunque los
 * alumnos no empeoraran. Restar el promedio de los demás en ese paciente
 * cancela la dificultad del caso: "8 puntos sobre el curso" se puede
 * comparar entre un caso fácil y uno difícil (2026-11-27).
 *
 * Una atención es ['caso' => 'curso|case_id', 'uid' => alumno, 'tecnica' =>
 * AtencionTecnica::combinar()]. El promedio que se resta es el de los OTROS
 * alumnos en ese caso (el propio no se cuenta) y hace falta al menos
 * MIN_OTROS para comparar.
 */
final class TecnicaComparada
{
    public const MIN_OTROS = 2;

    /**
     * Sumas por caso: total, por examen, pasos evaluados y cuántos hicieron
     * cada examen, para sacar después "los demás" restando el propio.
     *
     * @param array<int,array{caso:string, uid:int, tecnica:array}> $atenciones
     */
    public static function sumas(array $atenciones): array
    {
        $out = [];
        foreach ($atenciones as $a) {
            $t = $a['tecnica'];
            if (($t['puntaje']['pct'] ?? null) === null) {
                continue;
            }
            $pct = (int) $t['puntaje']['pct'];
            $c = &$out[$a['caso']];
            $c['n'] = ($c['n'] ?? 0) + 1;
            $c['pct'] = ($c['pct'] ?? 0) + $pct;
            $c['pasos'] = ($c['pasos'] ?? 0) + (int) ($t['puntaje']['total'] ?? 0);
            $u = &$c['uid'][$a['uid']];
            $u['n'] = ($u['n'] ?? 0) + 1;
            $u['pct'] = ($u['pct'] ?? 0) + $pct;
            foreach ($t['examenes'] ?? [] as $k => $p) {
                if (($p['pct'] ?? null) !== null) {
                    $c['ex'][$k]['n'] = ($c['ex'][$k]['n'] ?? 0) + 1;
                    $c['ex'][$k]['pct'] = ($c['ex'][$k]['pct'] ?? 0) + (int) $p['pct'];
                    $c['ex'][$k]['uids'][$a['uid']] = true;
                    $u['ex'][$k]['n'] = ($u['ex'][$k]['n'] ?? 0) + 1;
                    $u['ex'][$k]['pct'] = ($u['ex'][$k]['pct'] ?? 0) + (int) $p['pct'];
                }
            }
            unset($c, $u);
        }
        return $out;
    }

    /**
     * Cada caso en limpio, para la tabla "por paciente": alumnos, técnica
     * media, pasos evaluados (media) y exámenes [examen => cuántos lo
     * hicieron].
     *
     * @return array<string,array{n:int, pct:int, pasos:int, examenes:array<string,int>}>
     */
    public static function casos(array $sumas): array
    {
        $out = [];
        foreach ($sumas as $k => $c) {
            $out[$k] = [
                'n' => $c['n'],
                'pct' => (int) round($c['pct'] / $c['n']),
                'pasos' => (int) round($c['pasos'] / $c['n']),
                'examenes' => array_map(static function ($e) { return $e['n']; }, $c['ex'] ?? []),
            ];
        }
        return $out;
    }

    /**
     * Una atención frente a los demás alumnos en ese caso: ['otros' =>
     * cuántos alumnos, 'curso' => el promedio de sus atenciones, 'dif' => propia menos curso, 'ex' =>
     * [examen => dif]], o null si hay menos de MIN_OTROS.
     */
    public static function frente(array $atencion, array $sumas): ?array
    {
        $c = $sumas[$atencion['caso']] ?? null;
        $t = $atencion['tecnica'];
        $pct = $t['puntaje']['pct'] ?? null;
        // Los demás son los OTROS alumnos: ninguna atención propia en ese
        // caso cuenta (un alumno que repitió el paciente no se compara
        // consigo mismo).
        if ($c === null || $pct === null || count($c['uid']) - 1 < self::MIN_OTROS) {
            $c = null;
        }
        if ($c === null) {
            return null;
        }
        $yo = $c['uid'][$atencion['uid']] ?? ['n' => 0, 'pct' => 0, 'ex' => []];
        $otros = $c['n'] - $yo['n'];
        $curso = (int) round(($c['pct'] - $yo['pct']) / $otros);
        $ex = [];
        foreach ($t['examenes'] ?? [] as $k => $p) {
            $e = $c['ex'][$k] ?? null;
            if (($p['pct'] ?? null) === null || $e === null) {
                continue;
            }
            $mio = $yo['ex'][$k] ?? ['n' => 0, 'pct' => 0];
            if (count($e['uids']) - (isset($e['uids'][$atencion['uid']]) ? 1 : 0) >= self::MIN_OTROS) {
                $ex[$k] = (int) $p['pct'] - (int) round(($e['pct'] - $mio['pct']) / ($e['n'] - $mio['n']));
            }
        }
        return ['otros' => count($c['uid']) - 1, 'curso' => $curso, 'dif' => (int) $pct - $curso, 'ex' => $ex];
    }

    /**
     * Las series "frente al curso" de un alumno, en orden: 'total' (dif de
     * cada atención comparable) y por examen.
     *
     * @param array<int,array> $suyas sus atenciones en orden cronológico
     * @return array{total: array<int,int>, examenes: array<string,array<int,int>>}
     */
    public static function series(array $suyas, array $sumas): array
    {
        $out = ['total' => [], 'examenes' => []];
        foreach ($suyas as $a) {
            $f = self::frente($a, $sumas);
            if ($f === null) {
                continue;
            }
            $out['total'][] = $f['dif'];
            foreach ($f['ex'] as $k => $d) {
                $out['examenes'][$k][] = $d;
            }
        }
        return $out;
    }

    /**
     * Las atenciones cerradas de los prácticos del curso en los mismos casos
     * que $appointmentIds (de cualquier alumno), con su técnica: para
     * comparar a un alumno con sus compañeros desde su ficha. Las técnicas
     * salen guardadas (AtencionTecnica::deAtenciones).
     *
     * @return array<int,array{caso:string, uid:int, appointment_id:int, tecnica:array}>
     */
    public static function delCurso(array $appointmentIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $appointmentIds)));
        if (!$ids) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Db::get()->prepare(
            "SELECT DISTINCT a2.id AS appointment_id, a2.case_id, a2.course_id, att.student_id
               FROM appointments a1
               JOIN appointments a2 ON a2.case_id = a1.case_id AND IFNULL(a2.course_id, 0) = IFNULL(a1.course_id, 0)
               JOIN attendances att ON att.appointment_id = a2.id AND att.estado = 'atendido'
              WHERE a1.id IN ({$ph}) AND a1.case_id IS NOT NULL AND " . Practica::sinPractica('a2')
        );
        $stmt->execute($ids);
        $filas = $stmt->fetchAll();
        $stmt->closeCursor();
        $porAlumno = [];
        foreach ($filas as $f) {
            $porAlumno[(int) $f['student_id']][(int) $f['appointment_id']] = self::clave($f['course_id'], $f['case_id']);
        }
        $out = [];
        foreach ($porAlumno as $uid => $citas) {
            // solo puntaje y exámenes: el resumen guardado (ver AtencionTecnica::resumenes)
            foreach (AtencionTecnica::resumenes($uid, array_keys($citas)) as $ap => $t) {
                if ($t !== null) {
                    $out[] = ['caso' => $citas[$ap], 'uid' => $uid, 'appointment_id' => $ap, 'tecnica' => $t];
                }
            }
        }
        return $out;
    }

    /**
     * Lo de cada alumno frente al curso: ['frente' => promedio de sus
     * diferencias, 'tendencia' => cuánto cambió esa diferencia de la primera
     * mitad a la segunda (AlumnoIndicadores::tendencia), 'series' =>
     * series(), 'n' => atenciones comparables]. Sin atenciones comparables,
     * frente y tendencia quedan en null: nunca se cae al puntaje crudo.
     *
     * @param array<int,array> $suyas sus atenciones en orden cronológico
     */
    public static function resumen(array $suyas, array $sumas): array
    {
        $series = self::series($suyas, $sumas);
        $t = $series['total'];
        return [
            'frente' => AlumnoIndicadores::promedio($t),
            'tendencia' => count($t) >= 2 ? AlumnoIndicadores::tendencia($t) : null,
            'series' => $series,
            'n' => count($t),
        ];
    }

    /**
     * resumen() de varios alumnos con una sola búsqueda de compañeros:
     * [uid => [appointment_id en orden cronológico]] → [uid => resumen].
     */
    public static function porAlumno(array $citasPorAlumno): array
    {
        $todas = self::delCurso(array_merge([], ...array_values(array_map('array_values', $citasPorAlumno))));
        $sumas = self::sumas($todas);
        $de = [];
        foreach ($todas as $a) {
            $de[$a['uid']][$a['appointment_id']] = $a;
        }
        $out = [];
        foreach ($citasPorAlumno as $uid => $citas) {
            $suyas = [];
            foreach ($citas as $ap) {
                if (isset($de[$uid][(int) $ap])) {
                    $suyas[] = $de[$uid][(int) $ap];
                }
            }
            $out[$uid] = self::resumen($suyas, $sumas);
        }
        return $out;
    }

    /** La clave de un caso dentro de un curso. */
    public static function clave($courseId, $caseId): string
    {
        return (string) ($courseId ?? '') . '|' . (string) $caseId;
    }
}
