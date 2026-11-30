<?php

declare(strict_types=1);

/**
 * Choque de horario entre citas.
 *
 * Un mismo paciente se atiende varias veces el mismo día, y dos alumnos
 * distintos pueden tener cada uno su cita a la misma hora. Lo que no puede
 * pasar es que a un alumno le caigan DOS citas a la misma hora: ahí no sabe
 * a cuál ir. Por eso el choque se evalúa por AUDIENCIA (a quién le toca la
 * cita), no por fecha/hora global. Las citas con duración (agenda relativa)
 * no chocan: su hora solo ordena el día.
 *
 * Audiencia de una cita (sin grupos desde el 2026-11-30):
 *   - assigned_student_id -> ese alumno
 *   - solo course_id      -> todos los matriculados del curso (citas
 *                            "todo el curso")
 *   - sin course_id       -> cola global legado. No se le puede calcular una
 *                            audiencia, así que solo choca con otras citas sin
 *                            curso: no tiene sentido que una fila vieja sin
 *                            dueño bloquee el horario de un curso entero.
 */
class Appointments
{
    /**
     * ¿Se pisan las audiencias de dos citas? Función pura -- el mapa de
     * course_students lo arma el llamador, así se puede testear sin base.
     *
     * @param array $a              ['course_id'=>?int,'assigned_student_id'=>?int]
     * @param array $b              idem
     * @param array $courseStudents [course_id => [user_id, ...]]
     */
    public static function audienciasSePisan(array $a, array $b, array $courseStudents): bool
    {
        $cursoA = self::intOrNull($a['course_id'] ?? null);
        $cursoB = self::intOrNull($b['course_id'] ?? null);

        // Cola global legado: solo choca con otra cola global legado.
        if ($cursoA === null || $cursoB === null) {
            return $cursoA === null && $cursoB === null;
        }
        if ($cursoA !== $cursoB) {
            return false; // cursos distintos = alumnos distintos
        }

        $alumnosA = self::audiencia($a, $courseStudents);
        $alumnosB = self::audiencia($b, $courseStudents);

        return array_intersect($alumnosA, $alumnosB) !== [];
    }

    /** Alumnos a los que les toca una cita. @return int[] */
    public static function audiencia(array $cita, array $courseStudents): array
    {
        $studentId = self::intOrNull($cita['assigned_student_id'] ?? null);
        if ($studentId !== null) {
            return [$studentId];
        }
        $courseId = self::intOrNull($cita['course_id'] ?? null);
        if ($courseId !== null) {
            return array_map('intval', $courseStudents[$courseId] ?? []);
        }
        return [];
    }

    /**
     * Primera cita que choca con la que se está por guardar, o null.
     * $cita = ['fecha','hora','course_id','assigned_student_id','duracion_min'?].
     */
    public static function buscarChoque(PDO $pdo, array $cita, int $excluirId = 0): ?array
    {
        $fecha = (string) ($cita['fecha'] ?? '');
        $hora = (string) ($cita['hora'] ?? '');
        if ($fecha === '' || $hora === '') {
            return null; // sin agendar todavía: no ocupa horario
        }
        // Agenda relativa: la hora de una cita con duración solo ordena el
        // día (el horario real se calcula al ingresar el alumno), así que no
        // ocupa esa hora ni choca con la de otra.
        if (self::intOrNull($cita['duracion_min'] ?? null) !== null) {
            return null;
        }
        $soloFijas = Db::tieneColumna('appointments', 'duracion_min') ? ' AND duracion_min IS NULL' : '';

        $stmt = $pdo->prepare(
            'SELECT id, nombre, apellido, case_id, course_id, assigned_student_id
             FROM appointments WHERE fecha = ? AND hora = ? AND id != ? AND ' . Practica::sinPractica() . $soloFijas
        );
        $stmt->execute([$fecha, $hora, $excluirId]);
        $candidatas = $stmt->fetchAll();
        if (!$candidatas) {
            return null;
        }

        $courseStudents = self::courseStudents($pdo);
        foreach ($candidatas as $otra) {
            if (self::audienciasSePisan($cita, $otra, $courseStudents)) {
                return $otra;
            }
        }
        return null;
    }

    /** Texto del error listo para mostrar, con a quién le choca. */
    public static function textoChoque(PDO $pdo, array $choque): string
    {
        $paciente = trim(($choque['nombre'] ?? '') . ' ' . ($choque['apellido'] ?? ''));
        $quien = self::nombreAudiencia($pdo, $choque);
        return 'Ese horario ya está ocupado' . ($quien !== '' ? ' para ' . $quien : '')
            . ($paciente !== '' ? ' (paciente ' . $paciente . ')' : '')
            . '. Otro horario u otro alumno sí se puede.';
    }

    private static function nombreAudiencia(PDO $pdo, array $cita): string
    {
        $studentId = self::intOrNull($cita['assigned_student_id'] ?? null);
        if ($studentId !== null) {
            $stmt = $pdo->prepare('SELECT display_name FROM users WHERE id = ?');
            $stmt->execute([$studentId]);
            $nombre = $stmt->fetchColumn();
            return $nombre !== false ? 'el alumno ' . (string) $nombre : 'ese alumno';
        }
        $courseId = self::intOrNull($cita['course_id'] ?? null);
        if ($courseId !== null) {
            $stmt = $pdo->prepare('SELECT name FROM courses WHERE id = ?');
            $stmt->execute([$courseId]);
            $nombre = $stmt->fetchColumn();
            return $nombre !== false ? 'todo el curso ' . (string) $nombre : 'ese curso';
        }
        return '';
    }

    /** @return array [course_id => [user_id, ...]] */
    private static function courseStudents(PDO $pdo): array
    {
        $map = [];
        foreach ($pdo->query('SELECT course_id, user_id FROM course_students') as $row) {
            $map[(int) $row['course_id']][] = (int) $row['user_id'];
        }
        return $map;
    }

    private static function intOrNull($valor): ?int
    {
        return ($valor === null || $valor === '' || (int) $valor === 0) ? null : (int) $valor;
    }
}
