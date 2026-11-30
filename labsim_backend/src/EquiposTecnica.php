<?php

declare(strict_types=1);

require_once __DIR__ . '/ConclusionTecnica.php';
require_once __DIR__ . '/AudiometriaTecnica.php';
require_once __DIR__ . '/OtoscopiaTecnica.php';
require_once __DIR__ . '/AcumetriaTecnica.php';
require_once __DIR__ . '/ImpedanciometriaTecnica.php';
require_once __DIR__ . '/EntrevistaTecnica.php';
require_once __DIR__ . '/FichaTecnica.php';
require_once __DIR__ . '/PotencialesTecnica.php';
require_once __DIR__ . '/InformeEquiposTecnica.php';
require_once __DIR__ . '/PsgTecnica.php';
require_once __DIR__ . '/ReportVerdad.php';

/**
 * Técnica de la atención fuera del audiómetro: la entrevista (chat con el
 * paciente), otoscopio (ot_), diapasones (ac_) e impedanciómetro (z_). Cada uno se evalúa SOLO si
 * el alumno lo usó con el paciente: no todas las atenciones piden todos los
 * exámenes, así que no hacer uno no descuenta. Lo que sí se mira es que lo
 * que se hizo, se haga bien, y el orden entre equipos (otoscopía antes de la
 * sonda y del diapasón).
 *
 * La técnica es la de los capítulos H1 (otoscopía), H2 (acumetría) y H7
 * (impedanciometría) del libro del curso. Las secciones tienen la misma forma
 * que las de AudiometriaTecnica (reglas con peso y logro, por oído,
 * advertencias) y se pintan con AudiometriaTecnicaVista::seccionEquipo.
 */
final class EquiposTecnica
{
    /**
     * Desde cuándo la app tiene cada cosa (registros de prod): antes no se
     * puede exigir. Instrucciones del impedanciómetro (z_instruccion) desde
     * el 31-10-2026; otoscopio y diapasones en la app desde el 06-11-2026.
     */
    public const Z_INSTRUCCIONES_DESDE = '2026-10-31';
    public const OTOSCOPIO_DESDE = '2026-11-06';

    public const EQUIPOS = [
        'ficha' => 'Ficha del paciente',
        'entrevista' => 'Entrevista',
        'otoscopia' => 'Otoscopía',
        'acumetria' => 'Diapasones',
        'impedanciometria' => 'Impedanciometría',
        'eoa' => 'Emisiones otoacústicas',
        'peatc' => 'PEATC (ABR)',
        'aabr' => 'AABR',
        'assr' => 'ASSR',
        'psg' => 'Polisomnografía',
        'ecochg' => 'ECochG',
        'latencia_media' => 'Latencia media (MLR)',
        'latencia_tardia' => 'Corticales (CAEP)',
        'p300' => 'P300',
        'mmn' => 'MMN',
        'cvemp' => 'cVEMP',
        'ovemp' => 'oVEMP',
    ];

    /**
     * Evalúa los tres equipos sobre las filas de action_logs de UNA atención
     * (payload decodificado, en orden). $extra: 'informe_otoscopia' (data del
     * informe OTOSCOPIA o null) y 'tipos_otoscopia' (['od' => tipo de la
     * biblioteca de otoscopías o null, 'oi' => ...]), 'fecha_otoscopia'
     * (Y-m-d en que se creó ese informe) y 'chat' (mensajes
     * del chat con el paciente, para la entrevista).
     *
     * @return array{entrevista:?array, otoscopia:?array, acumetria:?array, impedanciometria:?array}
     */
    public static function evaluar(array $logs, array $caso, array $extra = []): array
    {
        $logs = array_values(array_filter($logs, static function ($l) {
            return ($l['payload']['con_paciente'] ?? true) !== false;
        }));
        $ficha = FichaTecnica::evaluar($logs, $caso);
        $out = [
            'ficha' => $ficha,
            'entrevista' => EntrevistaTecnica::evaluar($extra['chat'] ?? [], $caso, (bool) ($extra['anamnesis_completa'] ?? true),
                (bool) ($ficha['revisada'] ?? false)),
            'otoscopia' => OtoscopiaTecnica::evaluar($logs, $caso, $extra['informe_otoscopia'] ?? null, $extra['tipos_otoscopia'] ?? [], $extra['chat'] ?? [],
                $extra['fecha_otoscopia'] ?? null),
            'acumetria' => AcumetriaTecnica::evaluar($logs, $caso, $extra['informe_otoscopia'] ?? null, $extra['chat'] ?? []),
            'impedanciometria' => ImpedanciometriaTecnica::evaluar($logs, $caso, $extra['chat'] ?? []),
        ];
        // EOA, AABR y ASSR: desde su informe (InformeEquiposTecnica, T13-T15).
        $ie = $extra['informes_equipos'] ?? [];
        $out['eoa'] = InformeEquiposTecnica::eoa($ie['EOA'] ?? null);
        $out['aabr'] = InformeEquiposTecnica::aabr($ie['AABR'] ?? null);
        $out['assr'] = InformeEquiposTecnica::assr($ie['ASSR'] ?? null);
        // Polisomnografía y poligrafía: el informe y la noche de verdad (T16)
        $out['psg'] = PsgTecnica::evaluar($ie['POLISOMNOGRAFIA'] ?? null, $extra['verdad_psg'] ?? null);
        // Potenciales evocados: un examen por informe (PotencialesTecnica).
        foreach (array_keys(PotencialesTecnica::TITULOS) as $ex) {
            $inf = $extra['potenciales'][$ex] ?? null;
            $out[$ex] = $inf === null ? null : PotencialesTecnica::evaluar($ex, $inf['data'], $inf['verdad']);
            // la conclusión escrita: los dos oídos y, en el PEATC, contra el paciente
            if ($out[$ex] !== null) {
                foreach (ConclusionTecnica::reglas($ex, $inf['data'], $caso) as $r) {
                    $out[$ex]['reglas'][] = $r;
                }
            }
        }
        foreach ($out as $k => $sec) {
            if ($sec !== null) {
                $sec = AudiometriaTecnica::ponderar($sec);
                $sec['puntaje'] = AudiometriaTecnica::sumar([$sec]);
                foreach ($sec['oidos'] ?? [] as $o => $reglas) {
                    $sec['puntaje_oidos'][$o] = AudiometriaTecnica::sumar([['reglas' => $reglas]]);
                }
                $out[$k] = $sec;
            }
        }
        return $out;
    }

    /**
     * Versión del cálculo guardado en equipos_tecnica_cache: subirla cuando
     * cambian las reglas de cualquiera de los equipos, o se siguen mostrando
     * las evaluaciones viejas de las atenciones cerradas.
     * 1: primera versión guardada (2026-11-27).
     * 2: el Rinne va primero (como enseña la autora del capítulo) y sale
     *    "el Rinne parte por el oído del Weber" (2026-11-27).
     * 3: entrevista: lado, ruido, antecedentes otológicos y motivo contado
     *    reconocen más frases del chat real; "oliva", "audífonos" y
     *    "sonidos fuertes" ya no descartan preguntas (2026-11-27).
     * 4: reflejos: subir hasta 80 dB no es salto; un reflejo sobre el tope
     *    (100 dB) se da por buscado si llegó al tope (2026-11-27).
     * 5: PEATC desde el informe ABR, con las reglas del OSCE (2026-11-27).
     * 6: PEATC con ventana, ganancia, transductor, marcaje y umbral (2026-11-27).
     * 7: ECochG, corticales y VEMP con las reglas del OSCE (PotencialesTecnica);
     *    la sección 'abr' pasa a 'peatc' (2026-11-27).
     * 8: explicar el examen también por el chat; en los diapasones la
     *    pregunta cuenta con el diapasón recién retirado (2026-11-27).
     * 9: ficha: el tiempo a la vista se cuenta desde ficha_ver (2026-11-27).
     * 10: EOA, AABR y ASSR desde su informe (InformeEquiposTecnica) (2026-11-28).
     * 11: polisomnografía con la noche de verdad (PsgTecnica) (2026-11-29).
     * 12: la conclusión de los potenciales (ConclusionTecnica) y el informe
     *     de otoscopía como paso (2026-11-29).
     * 13: otoscopía de antes del otoscopio de la app (OTOSCOPIO_DESDE): se
     *     evalúa solo con el informe del módulo anterior (2026-11-30).
     */
    public const CACHE_VERSION = 13;

    /** Los equipos de una atención, leyendo de la base lo que hace falta. */
    public static function paraAtencion(int $appointmentId, int $studentId): array
    {
        return self::deAtenciones($studentId, [$appointmentId])[$appointmentId] ?? self::vacio();
    }

    /** Ningún equipo evaluado. */
    public static function vacio(): array
    {
        return array_fill_keys(array_keys(self::EQUIPOS), null);
    }

    /**
     * Los equipos de varias atenciones de un alumno: [appointment_id =>
     * resultado de evaluar()]. Como AudiometriaTecnica::deAtenciones: las
     * cerradas se guardan en equipos_tecnica_cache con una clave que resume
     * lo que mueve el resultado (CACHE_VERSION, la ficha, la atención, el
     * informe de otoscopía y la anamnesis del curso); lo que falta se calcula
     * leyendo los registros del alumno UNA vez. Sin la tabla se calcula igual.
     *
     * @param array<int,int> $appointmentIds
     * @return array<int,array>
     */
    public static function deAtenciones(int $studentId, array $appointmentIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $appointmentIds)));
        if (!$ids) {
            return [];
        }
        $citas = self::citas($studentId, $ids);
        $out = [];
        $guardadas = self::leerCache($studentId, array_keys($citas));
        $faltan = [];
        foreach ($citas as $ap => $c) {
            if (!$c['hay_caso']) {
                $out[$ap] = self::vacio();
            } elseif (isset($guardadas[$ap]) && $guardadas[$ap]['clave'] === $c['clave']) {
                $out[$ap] = $guardadas[$ap]['resultado'];
            } else {
                $faltan[] = $ap;
            }
        }
        if (!$faltan) {
            return $out;
        }
        return self::calcularFaltan($studentId, $citas, $faltan, $out);
    }

    /**
     * La clave de la caché de cada cita ([appointment_id => clave], null sin
     * caso), sin calcular nada. La usa el resumen guardado de AtencionTecnica.
     *
     * @return array<int,?string>
     */
    public static function claves(int $studentId, array $appointmentIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $appointmentIds)));
        return array_map(static function ($c) { return $c['hay_caso'] ? $c['clave'] : null; }, $ids ? self::citas($studentId, $ids) : []);
    }

    private static function citas(int $studentId, array $ids): array
    {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Db::get()->prepare(
            "SELECT a.id, a.case_id, a.course_id,
                    att.id AS attendance_id, att.estado, att.updated_at AS att_at
               FROM appointments a
               LEFT JOIN attendances att ON att.appointment_id = a.id AND att.student_id = ?
              WHERE a.id IN ({$ph})"
        );
        $stmt->execute(array_merge([$studentId], $ids));
        $filas = $stmt->fetchAll();
        $stmt->closeCursor();
        $fechasCaso = Db::fechasCasos(array_column($filas, 'case_id'));
        foreach ($filas as &$f) {
            $f['hay_caso'] = $f['case_id'] !== null && isset($fechasCaso[(string) $f['case_id']]) ? true : null;
            $f['caso_at'] = $f['hay_caso'] ? $fechasCaso[(string) $f['case_id']] : null;
        }
        unset($f);

        // La clave de la caché sale de las FECHAS de los informes: leer y
        // decodificar su contenido (un ABR pesa ~350 KB de JSON) solo hace
        // falta para las atenciones que se recalculan (2026-11-29: el tablero
        // decodificaba ~25 MB de informes en cada visita, con todo guardado).
        $fechas = self::informes(array_values(array_filter(array_map(static function ($f) {
            return $f['attendance_id'] !== null ? (int) $f['attendance_id'] : null;
        }, $filas))), false);
        $completa = [];
        $citas = [];
        foreach ($filas as $f) {
            $curso = $f['course_id'] !== null ? (int) $f['course_id'] : null;
            if (!array_key_exists((string) $curso, $completa)) {
                $completa[(string) $curso] = self::anamnesisCompleta($curso);
            }
            $inf = $f['attendance_id'] !== null ? ($fechas[(int) $f['attendance_id']] ?? []) : [];
            ksort($inf);
            $citas[(int) $f['id']] = [
                'hay_caso' => $f['hay_caso'] !== null,
                'case_id' => (string) $f['case_id'],
                'attendance_id' => $f['attendance_id'] !== null ? (int) $f['attendance_id'] : null,
                'completa' => $completa[(string) $curso],
                'cerrada' => $f['estado'] === 'atendido',
                // abierta: además, lo último que registró (ver Db::rastroAtencion)
                'clave' => sha1(json_encode(array_merge([self::CACHE_VERSION, $f['caso_at'], $f['att_at'], array_map(static function ($i) { return $i['updated_at']; }, $inf), $completa[(string) $curso]],
                    $f['estado'] === 'atendido' ? [] : ['abierta', Db::rastroAtencion($studentId, (int) $f['id'])]))),
            ];
        }
        return $citas;
    }

    /** Lo que no estaba guardado: informes, registros y chat de esas citas, evaluar y guardar. */
    private static function calcularFaltan(int $studentId, array $citas, array $faltan, array $out): array
    {

        $informes = self::informes(array_values(array_filter(array_map(static function ($ap) use ($citas) {
            return $citas[$ap]['attendance_id'];
        }, $faltan))));
        $logs = self::logsPorCita($studentId, $faltan);
        // el caso entero solo para las que se recalculan (ver Db::datosCasos)
        $datosCaso = Db::datosCasos(array_map(static function ($ap) use ($citas) { return $citas[$ap]['case_id']; }, $faltan));
        $chats = self::chats($studentId, $faltan);
        $tiposPorCaso = [];
        foreach ($faltan as $ap) {
            $c = $citas[$ap];
            $caso = json_decode($datosCaso[(string) $c['case_id']] ?? '', true);
            if (!is_array($caso)) {
                $out[$ap] = self::vacio();
                continue;
            }
            $inf = $c['attendance_id'] !== null ? ($informes[$c['attendance_id']] ?? []) : [];
            if (!isset($tiposPorCaso[$c['case_id']])) {
                $tiposPorCaso[$c['case_id']] = self::tiposOtoscopia($c['case_id']);
            }
            $res = self::evaluar($logs[$ap] ?? [], $caso, [
                'informe_otoscopia' => $inf['OTOSCOPIA']['data'] ?? null, 'tipos_otoscopia' => $tiposPorCaso[$c['case_id']],
                'fecha_otoscopia' => $inf['OTOSCOPIA']['creado'] ?? null,
                'chat' => $chats[$ap] ?? [], 'anamnesis_completa' => $c['completa'], 'potenciales' => self::potenciales($inf),
                'informes_equipos' => array_filter([
                    'EOA' => $inf['EOA']['data'] ?? null, 'AABR' => $inf['AABR']['data'] ?? null, 'ASSR' => $inf['ASSR']['data'] ?? null,
                    'POLISOMNOGRAFIA' => $inf['POLISOMNOGRAFIA']['data'] ?? null,
                ]),
                'verdad_psg' => $inf['POLISOMNOGRAFIA']['verdad']['curvas']['noche'] ?? null,
            ]);
            $out[$ap] = $res;
            self::guardarCache($ap, $studentId, $c['clave'], $res);
        }
        return $out;
    }

    /** Filas de los equipos del alumno repartidas por cita (solo las pedidas). */
    private static function logsPorCita(int $studentId, array $citas): array
    {
        $quiero = array_flip($citas);
        $stmt = Db::get()->prepare(
            "SELECT client_ts, action, payload FROM action_logs WHERE user_id = ?
                AND (action LIKE 'z\\_%' ESCAPE '\\' OR action LIKE 'ot\\_%' ESCAPE '\\' OR action LIKE 'ac\\_%' ESCAPE '\\'
                     OR action LIKE 'ficha\\_%' ESCAPE '\\' OR action = 'atencion_inicio')
              ORDER BY id"
        );
        $stmt->execute([$studentId]);
        $out = [];
        while (($l = $stmt->fetch()) !== false) {
            if (!preg_match('/"appointment_id":"?(\d+)/', (string) $l['payload'], $m) || !isset($quiero[(int) $m[1]])) {
                continue;
            }
            $p = json_decode((string) $l['payload'], true);
            if (is_array($p)) {
                $out[(int) $m[1]][] = ['client_ts' => $l['client_ts'], 'action' => $l['action'], 'payload' => $p];
            }
        }
        $stmt->closeCursor();   // antes de guardar (ver Db::get)
        return $out;
    }

    /** Informes OTOSCOPIA y ABR de cada atención: [attendance_id => [tipo => ['data' => array, 'updated_at' => string]]]. */
    private static function informes(array $attendanceIds, bool $completos = true): array
    {
        if (!$attendanceIds) {
            return [];
        }
        if (!$completos) {
            return self::fechasInformes($attendanceIds);
        }
        try {
 $ph = implode(',', array_fill(0, count($attendanceIds), '?'));
            $tipos = "'" . implode("', '", array_keys(PotencialesTecnica::EXAMEN_DE_INFORME)) . "'";
            $sql = "SELECT r.attendance_id, r.tipo, r.data, r.created_at, r.updated_at%s FROM reports r%s
                     WHERE r.tipo IN ('OTOSCOPIA', 'EOA', 'AABR', 'ASSR', 'POLISOMNOGRAFIA', {$tipos}) AND r.attendance_id IN ({$ph})";
            try {
                // Con la verdad del generador (report_verdad), si ya está la tabla.
                $stmt = Db::get()->prepare(sprintf($sql, ', v.verdad, v.origen, v.updated_at AS verdad_at',
                    ' LEFT JOIN report_verdad v ON v.report_id = r.id'));
                $stmt->execute($attendanceIds);
            } catch (PDOException $e) {
                $stmt = Db::get()->prepare(sprintf($sql, '', ''));
                $stmt->execute($attendanceIds);
            }
            $out = [];
            foreach ($stmt->fetchAll() as $r) {
                $d = json_decode((string) $r['data'], true);
                $v = isset($r['verdad']) ? json_decode((string) $r['verdad'], true) : null;
                $out[(int) $r['attendance_id']][(string) $r['tipo']] = [
                    'data' => is_array($d) ? $d : null,
                    'creado' => substr((string) $r['created_at'], 0, 10),
                    'updated_at' => (string) $r['updated_at'] . '|' . (string) ($r['verdad_at'] ?? ''),
                    'verdad' => is_array($v) ? ReportVerdad::utilizable($v, (string) $r['origen']) : null,
                ];
            }
            return $out;
        } catch (PDOException $e) {
            return [];
        }
    }

    /**
     * Solo las fechas de los informes ([attendance_id => [tipo =>
     * ['updated_at' => 'informe|verdad']]]): lo que entra en la clave de la
     * caché, sin traer el contenido.
     */
    private static function fechasInformes(array $attendanceIds): array
    {
        $ph = implode(',', array_fill(0, count($attendanceIds), '?'));
        $tipos = "'" . implode("', '", array_keys(PotencialesTecnica::EXAMEN_DE_INFORME)) . "'";
        $sql = "SELECT r.attendance_id, r.tipo, r.updated_at%s FROM reports r%s
                 WHERE r.tipo IN ('OTOSCOPIA', 'EOA', 'AABR', 'ASSR', 'POLISOMNOGRAFIA', {$tipos}) AND r.attendance_id IN ({$ph})";
        try {
            // la fecha de la verdad sale de su índice, sin leer la verdad (ver
            // Db::fechasCasos); sin el índice, de la fila; sin la tabla, sin ella
            $stmt = null;
            foreach ([' INDEXED BY idx_report_verdad_fecha', ''] as $indice) {
                try {
                    $stmt = Db::get()->prepare(sprintf($sql, ', v.updated_at AS verdad_at', " LEFT JOIN report_verdad v{$indice} ON v.report_id = r.id"));
                    $stmt->execute($attendanceIds);
                    break;
                } catch (PDOException $e) {
                    $stmt = null;
                }
            }
            if ($stmt === null) {
                $stmt = Db::get()->prepare(sprintf($sql, '', ''));
                $stmt->execute($attendanceIds);
            }
            $out = [];
            foreach ($stmt->fetchAll() as $r) {
                $out[(int) $r['attendance_id']][(string) $r['tipo']] = [
                    'updated_at' => (string) $r['updated_at'] . '|' . (string) ($r['verdad_at'] ?? ''),
                ];
            }
            return $out;
        } catch (PDOException $e) {
            return [];
        }
    }

    /** Los informes de potenciales de una atención: [examen => ['data' =>, 'verdad' =>]]. */
    private static function potenciales(array $informes): array
    {
        $out = [];
        foreach ($informes as $tipo => $i) {
            $ex = PotencialesTecnica::examen((string) $tipo, $i['data']);
            if ($ex !== null) {
                $out[$ex] = ['data' => $i['data'], 'verdad' => $i['verdad'] ?? null];
            }
        }
        return $out;
    }

    /** ['od' => tipo de la biblioteca de otoscopías o nada, 'oi' => ...] del caso. */
    private static function tiposOtoscopia(string $caseId): array
    {
        $tipos = [];
        try {
            $stmt = Db::get()->prepare(
                "SELECT u.side, b.tipo FROM otoscopia_biblioteca_uso u JOIN otoscopia_biblioteca b ON b.id = u.biblioteca_id
                  WHERE u.case_id = ? ORDER BY u.fase"
            );
            $stmt->execute([$caseId]);
            foreach ($stmt->fetchAll() as $f) {
                $tipos[strtolower((string) $f['side'])] = $tipos[strtolower((string) $f['side'])] ?? $f['tipo'];
            }
        } catch (PDOException $e) {
            $tipos = [];
        }
        return $tipos;
    }

    /** Mensajes del chat con el paciente de cada cita: [appointment_id => [[role, content], ...]]. */
    private static function chats(int $studentId, array $citas): array
    {
        try {
            $ph = implode(',', array_fill(0, count($citas), '?'));
            $stmt = Db::get()->prepare("SELECT appointment_id, role, content, created_at FROM llm_chat_logs WHERE student_id = ? AND appointment_id IN ({$ph}) ORDER BY id");
            $stmt->execute(array_merge([$studentId], $citas));
            $out = [];
            foreach ($stmt->fetchAll() as $m) {
                $out[(int) $m['appointment_id']][] = ['role' => $m['role'], 'content' => $m['content'], 'created_at' => $m['created_at']];
            }
            return $out;
        } catch (PDOException $e) {
            return [];
        }
    }

    /** ¿El curso exige la anamnesis completa? (entrevista.anamnesis, por defecto sí). */
    private static function anamnesisCompleta(?int $courseId): bool
    {
        try {
            $cfg = AppConfig::getEffective('entrevista.anamnesis', $courseId);
            return (float) ($cfg['anamnesis']['general']['completa'] ?? 1) >= 1;
        } catch (Throwable $e) {
            return true;
        }
    }

    /** @return array<int,array{clave:string, resultado:array}> */
    private static function leerCache(int $studentId, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        try {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $stmt = Db::get()->prepare("SELECT appointment_id, clave, resultado FROM equipos_tecnica_cache WHERE student_id = ? AND appointment_id IN ({$ph})");
            $stmt->execute(array_merge([$studentId], $ids));
            $out = [];
            foreach ($stmt->fetchAll() as $f) {
                $res = json_decode((string) $f['resultado'], true);
                if (is_array($res)) {
                    $out[(int) $f['appointment_id']] = ['clave' => (string) $f['clave'], 'resultado' => $res + self::vacio()];
                }
            }
            return $out;
        } catch (PDOException $e) {
            return [];   // sin la tabla todavía: se calcula sin guardar
        }
    }

    /** Guardar es un extra: si la base está ocupada o falta la tabla, la página sigue igual. */
    private static function guardarCache(int $appointmentId, int $studentId, string $clave, array $resultado): void
    {
        try {
            Db::get()->prepare(
                'INSERT INTO equipos_tecnica_cache (appointment_id, student_id, clave, resultado) VALUES (?, ?, ?, ?)
                 ON CONFLICT(appointment_id, student_id) DO UPDATE SET clave = excluded.clave, resultado = excluded.resultado, created_at = CURRENT_TIMESTAMP'
            )->execute([$appointmentId, $studentId, $clave, json_encode($resultado, JSON_UNESCAPED_UNICODE)]);
        } catch (PDOException $e) {
            error_log('[EquiposTecnica] no se pudo guardar la evaluación: ' . $e->getMessage());
        }
    }

    // ---- ayudas comunes ------------------------------------------------------

    /** Segundos desde la hora del cliente (con milisegundos si los trae). */
    public static function t(array $l): float
    {
        return AudiometriaRegistro::segundos((string) $l['client_ts']);
    }

    /** 'od'/'OD' -> 0, 'oi'/'OI' -> 1, otra cosa -> null. */
    public static function oido($o): ?int
    {
        $o = strtolower((string) $o);
        return $o === 'od' ? 0 : ($o === 'oi' ? 1 : null);
    }

    /** Las filas de una acción (o de varias), en orden. */
    public static function filas(array $logs, $acciones): array
    {
        $acciones = (array) $acciones;
        return array_values(array_filter($logs, static function ($l) use ($acciones) {
            return in_array($l['action'], $acciones, true);
        }));
    }

    /**
     * Lo que el alumno escribió en la conversación con el paciente que
     * explica un examen, según el patrón: en esas palabras también se le
     * explica al paciente (no solo con el botón del equipo). Para cada
     * examen, la explicación por botón y por chat cuentan igual. Piden una
     * frase que explique, no la palabra suelta: un alumno se apellida Oliva
     * y "Otoscopía, impedanciometría y una audiometría" responde qué
     * exámenes son, no los explica (chat real de ETMP176, 2026-11-27).
     */
    public const EXPLICA_CHAT = [
        'otoscopia' => '/otoscopio|(realiz|har|hacer|proceder)\\w*[^.]{0,20}otoscop|revis\\w* (su|sus|el|los|tus|tu) o[ií]do|mirar\\w* (su|sus|el|los|dentro)|o[ií]dos? por dentro|conducto|examinar\\w* (su|sus|el|los) o[ií]do|evaluar\\w* (su|sus|el|los) o[ií]do/iu',
        'acumetria' => '/diapas|vibra/iu',
        'impedanciometria' => '/(la|una|esta|unas|estas) olivas?|gomita|tapa y destapa|o[ií]do medio|\\bsonda\\b|timpanometr|(realiz|har|hacer|proceder|voy a|vamos a)\\w*[^.]{0,30}impedanci/iu',
        'sonidos_fuertes' => '/(sonid|pit|ruid)\w*[^.?¿]{0,30}fuert|fuert\w*[^.?¿]{0,30}(sonid|pit|ruid)/iu',
    ];
    /** Lo que con esas palabras no es explicar ("¿ha estado expuesto a ruidos fuertes?"). */
    private const EXPLICA_CHAT_NO = '/expuest|exposici|trabaj|alguna vez|ha (estado|tenido)/iu';

    /**
     * Segundos (como t()) del primer mensaje del alumno en el chat que
     * calza con EXPLICA_CHAT[$que], o null. El chat guarda created_at en UTC
     * (llm_chat_logs) y el registro la hora del equipo en la zona de la app
     * (Clock::ZONA): los dos se pasan a segundos absolutos.
     */
    public static function explicoEnChat(array $chat, string $que): ?float
    {
        foreach ($chat as $m) {
            $texto = (string) ($m['content'] ?? '');
            if (($m['role'] ?? '') !== 'user' || empty($m['created_at'])
                    || !preg_match(self::EXPLICA_CHAT[$que], $texto) || preg_match(self::EXPLICA_CHAT_NO, $texto)) {
                continue;
            }
            $t = strtotime((string) $m['created_at'] . ' UTC');
            if ($t !== false) {
                return (float) $t;
            }
        }
        return null;
    }

    /** La primera de dos horas (null = no hubo). */
    public static function antes(?float $a, ?float $b): ?float
    {
        return $a === null ? $b : ($b === null ? $a : min($a, $b));
    }

    /** Hora de la primera fila que cumple, o null. */
    public static function primera(array $logs, callable $f): ?float
    {
        foreach ($logs as $l) {
            if ($f($l)) {
                return self::t($l);
            }
        }
        return null;
    }

    public static function lista(array $items): string
    {
        $items = array_values($items);
        if (count($items) <= 1) {
            return implode('', $items);
        }
        $ultimo = array_pop($items);
        return implode(', ', $items) . ' y ' . $ultimo;
    }
}
