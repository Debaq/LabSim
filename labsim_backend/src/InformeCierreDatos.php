<?php

declare(strict_types=1);

require_once __DIR__ . '/InformeCierre.php';
require_once __DIR__ . '/CourseAvance.php';
require_once __DIR__ . '/Practica.php';
require_once __DIR__ . '/Clock.php';
require_once __DIR__ . '/ProgramaCurso.php';

/**
 * Las consultas del informe de cierre (InformeCierre): las atenciones
 * cerradas de los prácticos del curso, con su técnica guardada
 * (AtencionTecnica::deAtenciones), el cuadro de cada paciente y el nombre de
 * cada estudiante. Las prácticas libres y los estudiantes demo no cuentan.
 */
final class InformeCierreDatos
{
    /** Informes de equipos que LabSim todavía no puntúa, con su nombre en el informe. */
    public const SIN_PUNTAJE = [];

    /**
     * Las cifras del informe del curso entre $desde y $hasta (Y-m-d, por la
     * fecha de la cita). Sin fechas, todo lo cerrado del curso: el curso
     * todavía no tiene fechas propias (TODO 21).
     */
    public static function cargar(int $courseId, ?string $desde = null, ?string $hasta = null): array
    {
        $pdo = Db::get();
        $stmt = $pdo->prepare(
            "SELECT att.id AS attendance_id, att.student_id, att.updated_at, a.id AS appointment_id, a.fecha, a.nombre, a.apellido, a.case_id, u.display_name
               FROM attendances att
               JOIN appointments a ON a.id = att.appointment_id
               JOIN course_students cs ON cs.course_id = a.course_id AND cs.user_id = att.student_id
               JOIN users u ON u.id = att.student_id AND u.is_demo = 0
              WHERE a.course_id = ? AND att.estado = 'atendido' AND a.case_id IS NOT NULL AND " . Practica::sinPractica('a') . '
              ORDER BY att.updated_at'
        );
        $stmt->execute([$courseId]);
        $filas = $stmt->fetchAll();
        $stmt->closeCursor();

        $citas = $nombres = [];
        foreach ($filas as $i => $f) {
            $fecha = self::fecha((string) $f['fecha'], (string) $f['updated_at']);
            if (($desde !== null && $fecha < $desde) || ($hasta !== null && $fecha > $hasta)) {
                unset($filas[$i]);
                continue;
            }
            $filas[$i]['_fecha'] = $fecha;
            $citas[(int) $f['student_id']][] = (int) $f['appointment_id'];
            $nombres[(int) $f['student_id']] = (string) $f['display_name'];
        }
        $tecnicas = [];
        foreach ($citas as $uid => $ids) {
            $tecnicas[$uid] = AtencionTecnica::deAtenciones($uid, $ids);
        }
        $registros = [];
        $casos = [];
        foreach ($filas as $f) {
            $uid = (int) $f['student_id'];
            $t = $tecnicas[$uid][(int) $f['appointment_id']] ?? null;
            if ($t === null || ($t['puntaje']['pct'] ?? null) === null) {
                continue;
            }
            $registros[] = InformeCierre::registro($t, [
                'appt' => $f['appointment_id'], 'uid' => $uid, 'case_id' => $f['case_id'],
                'paciente' => trim($f['nombre'] . ' ' . $f['apellido']), 'fecha' => $f['_fecha'],
            ]);
            $casos[(string) $f['case_id']] = true;
        }
        unset($tecnicas);
        $inf = InformeCierre::calcular($registros, self::cuadros(array_keys($casos)), $nombres);
        // el programa de la asignatura cruzado con lo medido (null sin la tabla)
        $items = ProgramaCurso::itemsSiHay($courseId);
        $inf['programa'] = $items ? ProgramaCurso::cruzar($items, $registros, InformeCierre::MIN_PASO) : [];
        $inf['ambitos'] = ProgramaCurso::porAmbito($registros, InformeCierre::MIN_PASO);
        // cada recomendación dice qué del programa refuerza, y lo bajo del programa suma las suyas
        $inf['recomendaciones'] = ProgramaCurso::recomendaciones($inf['recomendaciones'], $inf['programa'], $inf['ambitos']);
        $inf['sin_puntaje'] = self::sinPuntaje(array_map('intval', array_column($filas, 'attendance_id')));
        return $inf;
    }

    /** [nombre => informes] de los equipos sin puntaje en esas atenciones. */
    private static function sinPuntaje(array $attendanceIds): array
    {
        $n = [];
        if (self::SIN_PUNTAJE === []) {
            return $n;
        }
        $tipos = "'" . implode("', '", array_keys(self::SIN_PUNTAJE)) . "'";
        foreach (array_chunk($attendanceIds, 500) as $parte) {
            $ph = implode(',', array_fill(0, count($parte), '?'));
            $stmt = Db::get()->prepare("SELECT tipo, COUNT(*) FROM reports WHERE tipo IN ({$tipos}) AND attendance_id IN ({$ph}) GROUP BY tipo");
            $stmt->execute($parte);
            foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$tipo, $c]) {
                $n[self::SIN_PUNTAJE[$tipo]] = ($n[self::SIN_PUNTAJE[$tipo]] ?? 0) + (int) $c;
            }
            $stmt->closeCursor();
        }
        return $n;
    }

    /** El nombre del curso, o null si no existe. */
    public static function curso(int $courseId): ?string
    {
        $stmt = Db::get()->prepare('SELECT name FROM courses WHERE id = ?');
        $stmt->execute([$courseId]);
        $n = $stmt->fetchColumn();
        $stmt->closeCursor();
        return $n === false ? null : (string) $n;
    }

    /**
     * La fecha de la cita ('dd-MM-yy' de la agenda) en Y-m-d. Si no es una
     * fecha o el año queda lejos del cierre de la atención (en ETMP176 una
     * cita del 25-09 quedó con año 16), vale el año del cierre; sin fecha
     * legible, el día del cierre (hora de Chile).
     */
    public static function fecha(string $cita, string $cierre): string
    {
        $f = CourseAvance::fechaCita($cita);
        $dia = Clock::fromUtc($cierre)->format('Y-m-d');   // updated_at se guarda en UTC
        $anio = substr($dia, 0, 4);
        if ($f === null) {
            return $dia;
        }
        if (strlen($anio) === 4 && abs((int) substr($f, 0, 4) - (int) $anio) > 1) {
            $f = $anio . substr($f, 4);
        }
        return $f;
    }

    /** [case_id => InformeCierre::cuadroCaso()] de los casos que tienen audiograma. */
    private static function cuadros(array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, 200) as $parte) {
            $ph = implode(',', array_fill(0, count($parte), '?'));
            $stmt = Db::get()->prepare("SELECT id, data FROM cases WHERE id IN ({$ph})");
            $stmt->execute($parte);
            foreach ($stmt->fetchAll() as $c) {
                $data = json_decode((string) $c['data'], true);
                $q = is_array($data) ? InformeCierre::cuadroCaso($data) : null;
                if ($q !== null) {
                    $out[(string) $c['id']] = $q;
                }
            }
            $stmt->closeCursor();
        }
        return $out;
    }
}
