<?php

declare(strict_types=1);

/**
 * Fin de los grupos de alumnos (2026-11-30). Los prácticos se agendan a
 * todo el curso y la app arma el horario de cada alumno desde que entra
 * (agenda relativa): los grupos se armaban antes del práctico y casi nunca
 * calzaban con quién venía de verdad.
 *
 * Esta migración reparte cada cita que quedó asignada a un grupo en una cita
 * por alumno, así nadie pierde lo que atendió:
 *   - Le tocaba a quien la atendió (attendances, chat, OIRS, bandeja) y a
 *     quien sigue en el grupo. Los grupos 1 a 3 de ETMP176 quedaron sin
 *     miembros: para esas, lo único que dice quién estuvo son las atenciones.
 *   - El primer alumno se queda con la cita original (mismo id); los demás
 *     reciben una copia y se les mueve todo lo suyo: su atención (y con ella
 *     informes y comentarios, que cuelgan de la atención), su chat, OIRS,
 *     mensajes, las continuaciones que nacieron de esa cita y el
 *     appointment_id dentro del payload de sus action_logs.
 *   - Una cita de grupo que nadie atendió ni tenía a quién tocarle se borra.
 *   - Las cachés que dependen de las citas se vacían y se rehacen solas.
 *
 * Idempotente: sin citas de grupo no hace nada. Las tablas student_groups y
 * group_members quedan vacías pero no se borran: appointments.assigned_group_id
 * las referencia y SQLite, con foreign_keys=ON, rechaza cualquier INSERT de
 * citas si la tabla padre no existe (la columna no se puede soltar por el
 * mismo FK).
 */
final class SinGrupos
{
    /**
     * @return array{citas:int, nuevas:int, borradas:int, logs:int}
     */
    public static function migrar(PDO $pdo): array
    {
        $res = ['citas' => 0, 'nuevas' => 0, 'borradas' => 0, 'logs' => 0];
        if (!self::tieneColumna($pdo, 'appointments', 'assigned_group_id')) {
            return $res;
        }
        $citas = $pdo->query('SELECT * FROM appointments WHERE assigned_group_id IS NOT NULL ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        if (!$citas) {
            self::vaciarGrupos($pdo);
            return $res;
        }
        $columnas = array_values(array_filter(array_keys($citas[0]), static function ($c) { return $c !== 'id'; }));
        $tablas = array_flip(array_column($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(), 'name'));
        $porCita = ['attendances' => 'student_id', 'llm_chat_logs' => 'student_id', 'oirs_feedback' => 'student_id', 'inbox_messages' => 'student_id'];
        $porCita = array_filter($porCita, static function ($t) use ($tablas) { return isset($tablas[$t]); }, ARRAY_FILTER_USE_KEY);

        $pdo->beginTransaction();
        try {
            $cursos = [];
            $tocados = [];
            foreach ($citas as $c) {
                $id = (int) $c['id'];
                $alumnos = self::alumnosDe($pdo, $id, (int) $c['assigned_group_id'], array_keys($porCita));
                $res['citas']++;
                if ($c['course_id'] !== null) {
                    $cursos[(int) $c['course_id']] = true;
                }
                if (!$alumnos) {
                    $pdo->prepare('DELETE FROM appointments WHERE id = ?')->execute([$id]);
                    $res['borradas']++;
                    continue;
                }
                $pdo->prepare('UPDATE appointments SET assigned_student_id = ?, assigned_group_id = NULL WHERE id = ?')
                    ->execute([$alumnos[0], $id]);
                $tocados[$alumnos[0]] = true;
                foreach (array_slice($alumnos, 1) as $uid) {
                    $fila = $c;
                    $fila['assigned_student_id'] = $uid;
                    $fila['assigned_group_id'] = null;
                    $pdo->prepare('INSERT INTO appointments (' . implode(', ', $columnas) . ') VALUES ('
                        . implode(', ', array_fill(0, count($columnas), '?')) . ')')
                        ->execute(array_map(static function ($col) use ($fila) { return $fila[$col]; }, $columnas));
                    $nuevo = (int) $pdo->lastInsertId();
                    $res['nuevas']++;
                    $tocados[$uid] = true;
                    foreach ($porCita as $tabla => $col) {
                        $pdo->prepare("UPDATE {$tabla} SET appointment_id = ? WHERE appointment_id = ? AND {$col} = ?")
                            ->execute([$nuevo, $id, $uid]);
                    }
                    if (array_key_exists('continua_de', $c)) {
                        $pdo->prepare('UPDATE appointments SET continua_de = ? WHERE continua_de = ? AND assigned_student_id = ?')
                            ->execute([$nuevo, $id, $uid]);
                    }
                    $res['logs'] += self::moverLogs($pdo, $uid, $id, $nuevo);
                }
                foreach (['equipos_tecnica_cache', 'audiometria_tecnica_cache', 'atencion_resumen_cache'] as $cache) {
                    if (isset($tablas[$cache])) {
                        $pdo->prepare("DELETE FROM {$cache} WHERE appointment_id = ?")->execute([$id]);
                    }
                }
            }
            if (isset($tablas['alumno_sesiones']) && $tocados) {
                $ids = array_keys($tocados);
                $pdo->prepare('DELETE FROM alumno_sesiones WHERE user_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')
                    ->execute($ids);
            }
            if (isset($tablas['curso_avance_cache']) && $cursos) {
                $ids = array_keys($cursos);
                $pdo->prepare('DELETE FROM curso_avance_cache WHERE course_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')
                    ->execute($ids);
            }
            self::vaciarGrupos($pdo);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return $res;
    }

    /**
     * A quién le tocaba la cita: quien dejó algo en ella (en el orden en que
     * empezó a atenderla) y después los miembros actuales del grupo.
     *
     * @return int[]
     */
    private static function alumnosDe(PDO $pdo, int $citaId, int $grupoId, array $tablas): array
    {
        $out = [];
        $stmt = $pdo->prepare('SELECT student_id FROM attendances WHERE appointment_id = ? ORDER BY id');
        $stmt->execute([$citaId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $u) {
            $out[(int) $u] = true;
        }
        foreach ($tablas as $t) {
            if ($t === 'attendances') {
                continue;
            }
            $stmt = $pdo->prepare("SELECT DISTINCT student_id FROM {$t} WHERE appointment_id = ? ORDER BY student_id");
            $stmt->execute([$citaId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $u) {
                $out[(int) $u] = true;
            }
        }
        $stmt = $pdo->prepare('SELECT user_id FROM group_members WHERE group_id = ? ORDER BY user_id');
        $stmt->execute([$grupoId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $u) {
            $out[(int) $u] = true;
        }
        return array_keys($out);
    }

    /**
     * El appointment_id va dentro del payload JSON de action_logs (a veces
     * como número, a veces como texto): se reescribe con el mismo tipo.
     */
    private static function moverLogs(PDO $pdo, int $uid, int $viejo, int $nuevo): int
    {
        $stmt = $pdo->prepare(
            "UPDATE action_logs
                SET payload = json_set(payload, '$.appointment_id',
                    CASE json_type(payload, '$.appointment_id') WHEN 'text' THEN CAST(? AS TEXT) ELSE ? END)
              WHERE user_id = ? AND json_valid(payload)
                AND json_type(payload, '$.appointment_id') IN ('integer', 'text')
                AND CAST(json_extract(payload, '$.appointment_id') AS INTEGER) = ?"
        );
        $stmt->bindValue(1, (string) $nuevo, PDO::PARAM_STR);
        $stmt->bindValue(2, $nuevo, PDO::PARAM_INT);
        $stmt->bindValue(3, $uid, PDO::PARAM_INT);
        $stmt->bindValue(4, $viejo, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount();
    }

    private static function vaciarGrupos(PDO $pdo): void
    {
        $pdo->exec('DELETE FROM group_members');
        $pdo->exec('DELETE FROM student_groups');
    }

    private static function tieneColumna(PDO $pdo, string $tabla, string $columna): bool
    {
        $stmt = $pdo->query("PRAGMA table_info({$tabla})");
        $cols = array_column($stmt->fetchAll(), 'name');
        $stmt->closeCursor();
        return in_array($columna, $cols, true);
    }
}
