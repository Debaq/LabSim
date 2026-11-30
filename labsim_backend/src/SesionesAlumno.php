<?php

declare(strict_types=1);

require_once __DIR__ . '/Metrics.php';

/**
 * Las sesiones de un alumno (Metrics::buildSessions + summarizeSessions)
 * llevadas al día de a poco, sin releer su historial entero.
 *
 * Por qué: el login desde Moodle (lti/launch.php) y "Mis pacientes" de la app
 * (api/my_attendances.php) leían en cada visita TODOS los registros del alumno
 * con su contenido (18 a 21 mil filas y ~4 MB a fin de semestre), para sacar
 * unas pocas cifras. En la prueba de carga de 2026-11-30 eso tomaba los
 * procesos del hosting: con 25 a la vez hasta la sincronización esperaba 26 s
 * en cola, y con 50 vencían.
 *
 * Cómo: alumno_sesiones guarda por alumno el estado del recorrido de
 * buildSessions: hasta qué registro llegó (ultimo_id), cuántos contó, la
 * sesión que quedó abierta y, de las cerradas, solo los totales que usa
 * summarizeSessions, por cita. Cada visita suma los registros nuevos
 * (id > ultimo_id; los id solo crecen, así que el orden es el mismo de
 * buildSessions). Si se borraron registros ya contados (la cuenta no
 * calza) o cambió VERSION, se rehace desde cero.
 *
 * Da lo mismo que Metrics sobre el historial completo: el resumen por cita,
 * el resumen total, la última atención con paciente y las atenciones
 * distintas (countAttentions, que cuenta también lo que no es del alumno).
 */
final class SesionesAlumno
{
    /** Sube si cambia cómo se arman o resumen las sesiones: lo guardado se rehace. */
    public const VERSION = 1;

    /** Los mismos de Metrics::buildSessions y Metrics::summarizeSessions. */
    private const CORTE_S = 300;
    private const PAUSA_LARGA_S = 30;

    public static function vacio(): array
    {
        return ['ultimo_id' => 0, 'n_logs' => 0, 'actual' => null, 'grupos' => [], 'atenciones' => [], 'ultima' => null];
    }

    /**
     * El estado al día del alumno: lo guardado más los registros nuevos. Lo
     * deja guardado si cambió (guardar es un extra: si la base está ocupada o
     * falta la tabla, la página sale igual).
     */
    public static function deAlumno(int $userId, ?PDO $pdo = null): array
    {
        $pdo = $pdo ?? Db::get();
        $e = self::leer($pdo, $userId);
        $vigente = $e !== null;
        if ($e !== null && $e['ultimo_id'] > 0) {
            // nadie borró registros ya contados (Courses al quitar un alumno,
            // el dashboard al borrar un intento, la consola)
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM action_logs WHERE user_id = ? AND id <= ?');
            $stmt->execute([$userId, $e['ultimo_id']]);
            $n = (int) $stmt->fetchColumn();
            $stmt->closeCursor();
            if ($n !== $e['n_logs']) {
                $e = null;
                $vigente = false;
            }
        }
        $e = $e ?? self::vacio();
        $antes = $e['n_logs'];
        $stmt = $pdo->prepare('SELECT id, user_id, client_ts, action, payload FROM action_logs WHERE user_id = ? AND id > ? ORDER BY id');
        $stmt->execute([$userId, $e['ultimo_id']]);
        while (($fila = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            self::uno($e, Metrics::decodeLog($fila));
        }
        $stmt->closeCursor();   // ver Db::get: una lectura abierta hace fallar la escritura que sigue
        if (!$vigente || $e['n_logs'] !== $antes) {
            self::guardar($pdo, $userId, $e);
        }
        return $e;
    }

    /**
     * Suma registros ya decodificados (Metrics::decodeLog), en orden de id.
     * Público para los tests: lo que hace deAlumno sin la base.
     */
    public static function avanzar(array $e, array $logs): array
    {
        foreach ($logs as $log) {
            self::uno($e, $log);
        }
        return $e;
    }

    private static function uno(array &$e, array $log): void
    {
        $e['n_logs']++;
        if (isset($log['id'])) {
            $e['ultimo_id'] = max($e['ultimo_id'], (int) $log['id']);
        }
        // countAttentions mira todos los registros, también los del paciente
        if ($log['con_paciente'] ?? false) {
            $e['atenciones'][($log['case_id'] ?? '') . '|' . ($log['appointment_id'] ?? '')] = $log['appointment_id'] ?? null;
        }
        if (in_array($log['action'], Metrics::NO_SON_DEL_ALUMNO, true)) {
            return;
        }
        $ts = strtotime((string) $log['client_ts']) ?: 0;
        $a = $e['actual'];
        if ($a !== null && $a['appointment_id'] === $log['appointment_id'] && $a['case_id'] === $log['case_id']
            && ($ts - $a['last_ts']) <= self::CORTE_S) {
            $d = $ts - $a['last_ts'];
            $a['n_delta']++;
            $a['suma'] += $d;
            if ($d >= self::PAUSA_LARGA_S) {
                $a['largas']++;
            } elseif ($d === 0) {
                $a['sin_pausa']++;
            }
            $a['end'] = $log['client_ts'];
            $a['last_ts'] = $ts;
            $e['actual'] = $a;
            return;
        }
        if ($a !== null) {
            self::cerrar($e, $a);
        }
        $e['actual'] = [
            'appointment_id' => $log['appointment_id'],
            'case_id' => $log['case_id'],
            'con_paciente' => $log['con_paciente'],
            'start' => $log['client_ts'],
            'end' => $log['client_ts'],
            'last_ts' => $ts,
            'n_delta' => 0, 'suma' => 0, 'largas' => 0, 'sin_pausa' => 0,
        ];
    }

    /** Una sesión terminada pasa a los totales de su cita y, si fue con paciente, a la última atención. */
    private static function cerrar(array &$e, array $s): void
    {
        $k = self::clave($s['appointment_id']);
        $g = $e['grupos'][$k] ?? ['n' => 0, 'dur' => 0, 'suma' => 0, 'n_delta' => 0, 'largas' => 0, 'sin_pausa' => 0, 'fin' => null];
        $g['n']++;
        $g['dur'] += max(0, (strtotime((string) $s['end']) ?: 0) - (strtotime((string) $s['start']) ?: 0));
        $g['suma'] += $s['suma'];
        $g['n_delta'] += $s['n_delta'];
        $g['largas'] += $s['largas'];
        $g['sin_pausa'] += $s['sin_pausa'];
        if ($g['fin'] === null || $s['end'] > $g['fin']) {
            $g['fin'] = $s['end'];
        }
        $e['grupos'][$k] = $g;
        if ($s['con_paciente'] && ($e['ultima'] === null || $s['end'] > $e['ultima']['end'])) {
            $e['ultima'] = ['appointment_id' => $s['appointment_id'], 'case_id' => $s['case_id'], 'end' => $s['end']];
        }
    }

    /** Las citas como buildSessions las agrupa en my_attendances: (int), y '' sin cita. */
    private static function clave($appointmentId): string
    {
        return $appointmentId === null ? '' : (string) (int) $appointmentId;
    }

    /** El estado con la sesión abierta contada como cerrada (sin tocar el guardado). */
    private static function conActual(array $e): array
    {
        if ($e['actual'] !== null) {
            self::cerrar($e, $e['actual']);
            $e['actual'] = null;
        }
        return $e;
    }

    /** Lo de Metrics::summarizeSessions a partir de los totales. */
    public static function resumir(?array $g): array
    {
        return [
            'n_sessions' => $g['n'] ?? 0,
            'total_duration_s' => $g['dur'] ?? 0,
            'avg_delta_s' => !empty($g['n_delta']) ? round($g['suma'] / $g['n_delta'], 1) : null,
            'long_pauses' => $g['largas'] ?? 0,
            'no_pause_actions' => $g['sin_pausa'] ?? 0,
            'last_activity' => $g['fin'] ?? null,
        ];
    }

    /** [appointment_id => summarizeSessions de sus sesiones]; las sesiones sin cita no entran. */
    public static function porCita(array $e): array
    {
        $out = [];
        foreach (self::conActual($e)['grupos'] as $k => $g) {
            if ((string) $k !== '') {
                $out[(int) $k] = self::resumir($g);
            }
        }
        return $out;
    }

    /** summarizeSessions de todas las sesiones del alumno. */
    public static function resumen(array $e): array
    {
        $t = null;
        foreach (self::conActual($e)['grupos'] as $g) {
            if ($t === null) {
                $t = $g;
                continue;
            }
            foreach (['n', 'dur', 'suma', 'n_delta', 'largas', 'sin_pausa'] as $c) {
                $t[$c] += $g[$c];
            }
            if ($t['fin'] === null || ($g['fin'] !== null && $g['fin'] > $t['fin'])) {
                $t['fin'] = $g['fin'];
            }
        }
        return self::resumir($t);
    }

    /** La última sesión con paciente: ['appointment_id', 'case_id'] o null (como en lti/launch.php). */
    public static function ultimaAtencion(array $e): ?array
    {
        $u = self::conActual($e)['ultima'];
        return $u === null ? null : ['appointment_id' => $u['appointment_id'], 'case_id' => $u['case_id']];
    }

    /**
     * Metrics::countAttentions separado en [fuera de la práctica libre, de
     * práctica libre], según $citasPractica [appointment_id => true].
     *
     * @return array{0:int, 1:int}
     */
    public static function atenciones(array $e, array $citasPractica): array
    {
        $normales = 0;
        $practica = 0;
        foreach ($e['atenciones'] as $ap) {
            if (isset($citasPractica[(int) ($ap ?? 0)])) {
                $practica++;
            } else {
                $normales++;
            }
        }
        return [$normales, $practica];
    }

    private static function leer(PDO $pdo, int $userId): ?array
    {
        try {
            $stmt = $pdo->prepare('SELECT version, estado FROM alumno_sesiones WHERE user_id = ?');
            $stmt->execute([$userId]);
            $f = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
        } catch (PDOException $e) {
            return null;   // sin la tabla (falta aplicar schema.sql): se arma desde cero, sin guardar
        }
        if (!$f || (int) $f['version'] !== self::VERSION) {
            return null;
        }
        $e = json_decode((string) $f['estado'], true);
        return is_array($e) && isset($e['ultimo_id'], $e['n_logs']) ? $e + self::vacio() : null;
    }

    private static function guardar(PDO $pdo, int $userId, array $e): void
    {
        try {
            $pdo->prepare(
                'INSERT INTO alumno_sesiones (user_id, version, estado) VALUES (?, ?, ?)
                 ON CONFLICT(user_id) DO UPDATE SET version = excluded.version, estado = excluded.estado, updated_at = CURRENT_TIMESTAMP'
            )->execute([$userId, self::VERSION, json_encode($e, JSON_UNESCAPED_UNICODE)]);
        } catch (PDOException $ex) {
            // la próxima visita lo intenta de nuevo
        }
    }
}
