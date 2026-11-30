<?php

declare(strict_types=1);

require_once __DIR__ . '/CourseAvance.php';
require_once __DIR__ . '/CursoEstadisticas.php';
require_once __DIR__ . '/Practica.php';

/**
 * La pestaña Avance de un curso, calculada una vez y guardada
 * (curso_avance_cache): los alumnos con sus indicadores, la semana a semana,
 * los pasos del curso, "necesitan atención" y las estadísticas de la
 * audiometría. Todo sale de la técnica completa de cada atención; con la
 * base fría eso eran 4 s al abrir la pestaña (2026-11-30).
 *
 * La clave junta lo que mueve el cálculo, sin calcularlo: el roster, las
 * atenciones (estado y fecha), las claves de la técnica de cada una
 * (AudiometriaTecnica::claves, EquiposTecnica::claves), los informes, los
 * mensajes y las preguntas del chat del curso, y el día (los avisos de
 * inactividad dependen de la fecha). Los objetivos, el programa y la agenda
 * se arman aparte en cada visita: son livianos y el docente los cambia.
 */
final class CourseAvanceCache
{
    /** Sube si cambia el cálculo de Avance (CourseAvance, CursoEstadisticas): lo guardado se rehace. */
    public const VERSION = 1;

    /**
     * ['alumnos' => CourseAvance::porAlumno sin la técnica completa de cada
     * atención, 'semanas', 'pasos', 'necesitan', 'estadisticas'].
     */
    public static function calculo(int $courseId): array
    {
        $clave = self::clave($courseId);
        self::marca('avance_clave');
        $guardado = self::leer($courseId);
        self::marca('avance_leer');
        if ($guardado !== null && $guardado['clave'] === $clave) {
            return $guardado['datos'];
        }
        $datos = self::calcular($courseId);
        self::guardar($courseId, $clave, $datos);
        return $datos;
    }

    /** Una marca de Tiempos si la página la usa (courses.php). */
    private static function marca(string $etapa): void
    {
        if (class_exists('Tiempos', false)) {
            Tiempos::marca($etapa);
        }
    }

    public static function calcular(int $courseId): array
    {
        $alumnos = CourseAvance::porAlumno($courseId);
        $semanas = CourseAvance::porSemana($alumnos, $courseId);
        $pasos = array_slice(CourseAvance::pasosDelCurso($alumnos), 0, 6);
        $necesitan = CourseAvance::necesitanAtencion($alumnos, date('Y-m-d'));
        // Estadísticas de la audiometría (sin la práctica libre): las mismas
        // del informe PDF del curso. Lo que piden mirar se suma a "Necesitan
        // atención".
        $estadisticas = CursoEstadisticas::calcular(array_map(static function (array $a): array {
            $a['tecnicas'] = array_values(array_filter($a['tecnicas'], static function (array $t): bool { return empty($t['_cita']['practica']); }));
            return $a;
        }, $alumnos));
        foreach ($estadisticas['mirar'] as $uid => $m) {
            foreach ($m['motivos'] as $motivo) {
                if (strpos($motivo, 'logro bajo el del curso') !== false || strpos($motivo, 'viene bajando') !== false) {
                    continue;  // ya lo dicen "técnica bajo 60 %" y "técnica bajando"
                }
                $necesitan[$uid]['nombre'] = $m['nombre'];
                $necesitan[$uid]['motivos'][] = $motivo;
            }
        }
        // la técnica completa de cada atención ya se usó: la vista no la lee
        foreach ($alumnos as &$a) {
            unset($a['tecnicas'], $a['globales']);
        }
        unset($a);
        return ['alumnos' => $alumnos, 'semanas' => $semanas, 'pasos' => $pasos, 'necesitan' => $necesitan, 'estadisticas' => $estadisticas];
    }

    /** Lo que mueve el cálculo, en consultas que usan índices (ver la cabecera). */
    public static function clave(int $courseId): string
    {
        $pdo = Db::get();
        $q = static function (string $sql, array $p) use ($pdo): array {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($p);
            $f = $stmt->fetchAll(PDO::FETCH_NUM);
            $stmt->closeCursor();
            return $f;
        };
        $roster = $q('SELECT u.id, u.display_name, u.username, u.is_demo FROM course_students cs JOIN users u ON u.id = cs.user_id WHERE cs.course_id = ? ORDER BY u.id', [$courseId]);
        $atenciones = $q('SELECT att.id, att.student_id, att.appointment_id, att.estado, att.hora_real, att.updated_at, a.fecha, a.case_id, ' . Practica::marca('a') . '
                            FROM attendances att JOIN appointments a ON a.id = att.appointment_id WHERE a.course_id = ? ORDER BY att.id', [$courseId]);
        $citas = [];
        foreach ($atenciones as $f) {
            $citas[(int) $f[1]][] = (int) $f[2];
        }
        $tecnica = [];
        foreach ($citas as $uid => $aps) {
            $tecnica[$uid] = [AudiometriaTecnica::claves($uid, $aps), EquiposTecnica::claves($uid, $aps)];
        }
        // La fecha de cada informe sale de idx_reports_fechas: en la fila,
        // updated_at va después de data y un ABR pesa ~350 KB, así que leerla
        // de ahí recorre todo el informe (2026-11-30: 7,9 s en frío para los
        // 141 informes del curso 2, 0 ms por el índice). SQLite prefiere
        // recorrer la tabla, así que se le pide el índice; sin él, de la fila.
        $informes = null;
        foreach ([' INDEXED BY idx_reports_fechas', ''] as $indice) {
            try {
                $informes = $q("SELECT r.id, r.attendance_id, r.tipo, r.updated_at FROM appointments a
                                  JOIN attendances att ON att.appointment_id = a.id
                                  JOIN reports r{$indice} ON r.attendance_id = att.id
                                 WHERE a.course_id = ? ORDER BY r.id", [$courseId]);
                break;
            } catch (PDOException $e) {
                // sin el índice (falta "Aplicar schema.sql"): de la fila
            }
        }
        $mensajes = $q("SELECT COUNT(*), MAX(m.id) FROM inbox_messages m JOIN appointments a ON a.id = m.appointment_id WHERE a.course_id = ?", [$courseId]);
        $chat = $q("SELECT COUNT(*), MAX(l.id) FROM llm_chat_logs l JOIN appointments a ON a.id = l.appointment_id WHERE a.course_id = ?", [$courseId]);
        return sha1(json_encode([self::VERSION, date('Y-m-d'), $roster, $atenciones, $tecnica, $informes, $mensajes, $chat]));
    }

    /** @return ?array{clave:string, datos:array} */
    private static function leer(int $courseId): ?array
    {
        try {
            $stmt = Db::get()->prepare('SELECT clave, datos FROM curso_avance_cache WHERE course_id = ?');
            $stmt->execute([$courseId]);
            $f = $stmt->fetch();
            $stmt->closeCursor();
        } catch (PDOException $e) {
            return null;   // sin la tabla (falta aplicar schema.sql): se calcula sin guardar
        }
        if (!$f) {
            return null;
        }
        $datos = json_decode((string) $f['datos'], true);
        return is_array($datos) ? ['clave' => (string) $f['clave'], 'datos' => $datos] : null;
    }

    /** Guardar es un extra: si la base está ocupada o falta la tabla, la página sigue igual. */
    private static function guardar(int $courseId, string $clave, array $datos): void
    {
        try {
            Db::get()->prepare(
                'INSERT INTO curso_avance_cache (course_id, clave, datos) VALUES (?, ?, ?)
                 ON CONFLICT(course_id) DO UPDATE SET clave = excluded.clave, datos = excluded.datos, created_at = CURRENT_TIMESTAMP'
            )->execute([$courseId, $clave, json_encode($datos, JSON_UNESCAPED_UNICODE)]);
        } catch (PDOException $e) {
            // la próxima visita lo intenta de nuevo
        }
    }
}
