<?php

declare(strict_types=1);

require_once __DIR__ . '/AudiometriaTecnica.php';
require_once __DIR__ . '/EquiposTecnica.php';

/**
 * La técnica de UNA atención completa: lo que se evaluó de la ficha, la
 * entrevista, la otoscopía, los diapasones, la audiometría y la
 * impedanciometría y los potenciales evocados, en un solo puntaje. Es el número "Técnica" del
 * dashboard, la ficha del alumno, Avance y Mis pacientes; el detalle por
 * examen se ve en la atención (AtencionTecnicaVista).
 *
 * El puntaje es el mismo cálculo de cada examen (AudiometriaTecnica::sumar)
 * sobre todos sus pasos juntos: cada paso pesa lo suyo y cuenta una vez, así
 * que un examen con más pasos pesa más. Solo entra lo que el alumno hizo con
 * el paciente: un examen que no hizo no descuenta.
 *
 * Forma del resultado: las secciones de la audiometría (orden, aereos...) y
 * las de los equipos (ficha, entrevista...) en el primer nivel, para que
 * AlumnoIndicadores::conteoPasos las recorra igual; 'puntaje' (todo junto),
 * 'examenes' (puntaje de cada examen, en el orden de EXAMENES) y
 * 'audiometria' (el resultado completo de AudiometriaTecnica, o null).
 */
final class AtencionTecnica
{
    /** Exámenes en el orden de la atención. */
    public const EXAMENES = [
        'ficha' => 'Ficha del paciente',
        'entrevista' => 'Entrevista',
        'otoscopia' => 'Otoscopía',
        'acumetria' => 'Diapasones',
        'audiometria' => 'Audiometría',
        'impedanciometria' => 'Impedanciometría',
        'eoa' => 'Emisiones otoacústicas',
        'peatc' => 'PEATC (ABR)',
        'aabr' => 'AABR',
        'assr' => 'ASSR',
        'ecochg' => 'ECochG',
        'latencia_media' => 'Latencia media (MLR)',
        'latencia_tardia' => 'Corticales (CAEP)',
        'p300' => 'P300',
        'mmn' => 'MMN',
        'cvemp' => 'cVEMP',
        'ovemp' => 'oVEMP',
        'psg' => 'Polisomnografía',
    ];

    /** Nombre corto para las columnas y los chips. */
    public const CORTOS = [
        'ficha' => 'Ficha',
        'entrevista' => 'Entrevista',
        'otoscopia' => 'Otoscopía',
        'acumetria' => 'Diapasones',
        'audiometria' => 'Audiometría',
        'impedanciometria' => 'Z',
        'eoa' => 'EOA',
        'peatc' => 'PEATC',
        'aabr' => 'AABR',
        'assr' => 'ASSR',
        'ecochg' => 'ECochG',
        'latencia_media' => 'MLR',
        'latencia_tardia' => 'CAEP',
        'p300' => 'P300',
        'mmn' => 'MMN',
        'cvemp' => 'cVEMP',
        'ovemp' => 'oVEMP',
        'psg' => 'PSG',
    ];

    /**
     * Junta la audiometría y los equipos de una atención. Null si no hubo
     * nada evaluable en ninguno.
     */
    public static function combinar(?array $audiometria, array $equipos): ?array
    {
        $out = ['examenes' => [], 'audiometria' => null];
        $secciones = [];
        foreach (array_keys(self::EXAMENES) as $k) {
            if ($k === 'audiometria') {
                if ($audiometria === null || ($audiometria['puntaje']['pct'] ?? null) === null) {
                    continue;
                }
                $out['audiometria'] = $audiometria;
                foreach (AudiometriaTecnica::SECCIONES as $s) {
                    if (isset($audiometria[$s])) {
                        $out[$s] = $audiometria[$s];
                        $secciones[] = $audiometria[$s];
                    }
                }
                $out['examenes'][$k] = $audiometria['puntaje'];
                continue;
            }
            $sec = $equipos[$k] ?? null;
            if ($sec === null || ($sec['puntaje']['pct'] ?? null) === null) {
                continue;
            }
            $out[$k] = $sec;
            $secciones[] = $sec;
            $out['examenes'][$k] = $sec['puntaje'];
        }
        if (!$out['examenes']) {
            return null;
        }
        $out['puntaje'] = AudiometriaTecnica::sumar($secciones);
        return $out;
    }

    /**
     * La técnica de varias atenciones de un alumno: [appointment_id =>
     * combinar() o null]. Las dos partes salen guardadas para las cerradas
     * (AudiometriaTecnica::deAtenciones y EquiposTecnica::deAtenciones).
     * $logsAudio: las filas del audiómetro si ya se tienen.
     *
     * @param array<int,int> $appointmentIds
     * @return array<int,?array>
     */
    /**
     * Lo ya calculado en esta petición, [alumno][cita]: el tablero pide la
     * técnica de cada alumno y después TecnicaComparada la vuelve a pedir
     * para compararlo con el curso.
     *
     * @var array<int,array<int,?array>>
     */
    private static $memo = [];

    public static function deAtenciones(int $studentId, array $appointmentIds, ?array $logsAudio = null): array
    {
        $ids = array_values(array_unique(array_map('intval', $appointmentIds)));
        $hay = self::$memo[$studentId] ?? [];
        $faltan = array_values(array_filter($ids, static function ($ap) use ($hay) { return !array_key_exists($ap, $hay); }));
        if ($faltan) {
            self::$memo[$studentId] = $hay + self::calcular($studentId, $faltan, $logsAudio);
        }
        $out = [];
        foreach ($ids as $ap) {
            $out[$ap] = self::$memo[$studentId][$ap] ?? null;
        }
        return $out;
    }

    /** Olvida lo calculado en esta petición (tests, o después de cambiar registros). */
    public static function olvidar(): void
    {
        self::$memo = [];
        self::$memoResumen = [];
    }

    private static function calcular(int $studentId, array $appointmentIds, ?array $logsAudio): array
    {
        $audio = AudiometriaTecnica::deAtenciones($studentId, $appointmentIds, $logsAudio);
        $equipos = EquiposTecnica::deAtenciones($studentId, $appointmentIds);
        $out = [];
        foreach (array_unique(array_map('intval', $appointmentIds)) as $ap) {
            $out[$ap] = self::combinar($audio[$ap] ?? null, $equipos[$ap] ?? EquiposTecnica::vacio());
        }
        return $out;
    }

    /** @var array<int,array<int,?array>> resúmenes ya leídos en esta petición (el dashboard y la comparación piden los mismos) */
    private static array $memoResumen = [];

    /** Sube si cambia lo que guarda resumir(): los resúmenes viejos se rehacen solos. */
    public const RESUMEN_VERSION = 1;

    /**
     * Lo que usan las listas (dashboard, frente al curso): el puntaje y el de
     * cada examen, sin las reglas ni sus detalles. Unos cientos de bytes en
     * vez de 5-9 KB por atención.
     */
    public static function resumir(?array $t): ?array
    {
        return $t === null ? null : ['puntaje' => $t['puntaje'], 'examenes' => $t['examenes']];
    }

    /**
     * El resumen (resumir()) de varias atenciones: [appointment_id => ?array].
     * Se guarda en atencion_resumen_cache con la clave de las dos cachés
     * (AudiometriaTecnica::claves, EquiposTecnica::claves): si cualquiera
     * cambia, el resumen se rehace desde deAtenciones. El dashboard leía y
     * decodificaba la técnica completa de cada atención para mostrar dos
     * porcentajes: con la base fría eran 4 s (2026-11-30). La técnica
     * completa sigue saliendo a pedido (deAtenciones, paraAtencion).
     *
     * @param array<int,int> $appointmentIds
     * @return array<int,?array>
     */
    public static function resumenes(int $studentId, array $appointmentIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $appointmentIds)));
        if (!$ids) {
            return [];
        }
        $hay = self::$memoResumen[$studentId] ?? [];
        if (!array_diff($ids, array_keys($hay))) {
            return array_combine($ids, array_map(static function ($ap) use ($hay) { return $hay[$ap]; }, $ids));
        }
        $ca = AudiometriaTecnica::claves($studentId, $ids);
        $ce = EquiposTecnica::claves($studentId, $ids);
        $claves = [];
        foreach ($ids as $ap) {
            $claves[$ap] = sha1(json_encode([self::RESUMEN_VERSION, $ca[$ap] ?? null, $ce[$ap] ?? null]));
        }
        $guardados = self::leerResumenes($studentId, $ids);
        $out = [];
        $faltan = [];
        foreach ($ids as $ap) {
            if (isset($guardados[$ap]) && $guardados[$ap]['clave'] === $claves[$ap]) {
                $out[$ap] = $guardados[$ap]['resumen'];
            } else {
                $faltan[] = $ap;
            }
        }
        if ($faltan) {
            foreach (self::deAtenciones($studentId, $faltan) as $ap => $t) {
                $out[$ap] = self::resumir($t);
                self::guardarResumen($ap, $studentId, $claves[$ap], $out[$ap]);
            }
        }
        $orden = [];
        foreach ($ids as $ap) {
            $orden[$ap] = $out[$ap] ?? null;
        }
        self::$memoResumen[$studentId] = $orden + $hay;
        return $orden;
    }

    /** @return array<int,array{clave:string, resumen:?array}> */
    private static function leerResumenes(int $studentId, array $ids): array
    {
        try {
            $stmt = Db::get()->prepare('SELECT appointment_id, clave, resumen FROM atencion_resumen_cache WHERE student_id = ? AND appointment_id IN ('
                . implode(',', array_fill(0, count($ids), '?')) . ')');
            $stmt->execute(array_merge([$studentId], $ids));
            $out = [];
            foreach ($stmt->fetchAll() as $f) {
                $r = json_decode((string) $f['resumen'], true);
                $out[(int) $f['appointment_id']] = ['clave' => (string) $f['clave'], 'resumen' => is_array($r) ? $r : null];
            }
            return $out;
        } catch (PDOException $e) {
            return [];   // sin la tabla todavía (falta aplicar schema.sql): se calcula sin guardar
        }
    }

    /** Guardar es un extra: si la base está ocupada o falta la tabla, la página sigue igual. */
    private static function guardarResumen(int $appointmentId, int $studentId, string $clave, ?array $resumen): void
    {
        try {
            Db::get()->prepare(
                'INSERT INTO atencion_resumen_cache (appointment_id, student_id, clave, resumen) VALUES (?, ?, ?, ?)
                 ON CONFLICT(appointment_id, student_id) DO UPDATE SET clave = excluded.clave, resumen = excluded.resumen, created_at = CURRENT_TIMESTAMP'
            )->execute([$appointmentId, $studentId, $clave, json_encode($resumen, JSON_UNESCAPED_UNICODE)]);
        } catch (PDOException $e) {
            // sin la tabla o con la base tomada: la próxima visita lo intenta de nuevo
        }
    }

    public static function paraAtencion(int $appointmentId, int $studentId): ?array
    {
        return self::deAtenciones($studentId, [$appointmentId])[$appointmentId] ?? null;
    }

    /** "Entrevista 57 % · Audiometría 44 %": para el title de un porcentaje. */
    public static function desglose(?array $tecnica): string
    {
        $partes = [];
        foreach ($tecnica['examenes'] ?? [] as $k => $p) {
            $partes[] = self::CORTOS[$k] . ' ' . ($p['pct'] === null ? '—' : $p['pct'] . ' %');
        }
        return implode(' · ', $partes);
    }
}
