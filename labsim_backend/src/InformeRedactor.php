<?php

declare(strict_types=1);

require_once __DIR__ . '/InformeCierre.php';
require_once __DIR__ . '/InformeCierreTexto.php';
require_once __DIR__ . '/ProgramaCurso.php';
require_once __DIR__ . '/LlmChat.php';
require_once __DIR__ . '/AnamnesisDraft.php';

/**
 * La IA del backend redacta el resumen y los hallazgos del informe de
 * cierre (docs/plan_informe_cierre.md, decisión 4). Mismo patrón que
 * EstudioRedactor: no calcula ni decide nada, reescribe el texto fijo
 * (InformeCierreTexto) desde un JSON de hechos ya calculados.
 *
 * - Sin datos de estudiantes: el proveedor es externo, así que hechos()
 *   solo lleva cifras del curso y nombres de los pacientes simulados.
 * - Control de cifras: cada número del texto devuelto tiene que estar en
 *   los hechos (cifrasAjenas). Si aparece uno que no está, se descarta y
 *   queda el texto fijo.
 * - Se guarda por curso y periodo en informe_cierre, con el hash de los
 *   hechos: si cambian los datos se vuelve a redactar solo. El docente
 *   puede editarlo (origen 'docente') y pedir otra redacción.
 */
final class InformeRedactor
{
    public const TAREA = 'informe_cierre';

    /** Tope de caracteres de cada parte devuelta. */
    public const MAX_RESUMEN = 1500;
    public const MAX_HALLAZGO = 900;
    public const MAX_HALLAZGOS = 6;

    /**
     * Números que el método fija y que el texto puede nombrar aunque no
     * estén en los hechos: 2 de 3, 1 a 2 s, ±5 dB, "los tres primeros".
     */
    private const CONSTANTES = [1, 2, 3, 5];

    public const SYSTEM_PROMPT = <<<'TXT'
Redactas el resumen de un informe académico de cierre de curso: cómo le fue
a un curso de audiología en un simulador de atención (LabSim). Lo leen el
equipo docente y, en otra versión, las autoridades de la carrera.

Te paso los hechos ya calculados en JSON y un texto base armado con esas
mismas cifras. Tu trabajo es SOLO mejorar la redacción del texto base:
más claro, mejor hilado, sin repetir. No calculas nada y no agregas nada.

Reglas:
- Español de Chile, registro de informe académico, tercera persona, frases
  cortas. Sin jerga del sistema (nada de "T01", "regla", "sección").
- Cada número que escribas tiene que estar tal cual en los hechos. No
  restes, no sumes, no saques promedios ni diferencias: si quieres decir
  que algo bajó, di de cuánto a cuánto con las dos cifras de los hechos.
  Un número que no esté en los hechos invalida todo el texto.
- No agregues hallazgos ni elimines los del texto base; puedes reordenar
  su redacción. Mantén el mismo número de hallazgos.
- Sin adjetivos que las cifras no respalden ("mucho", "notable",
  "excelente", "poco", "apenas"): si una cifra subió 2 puntos, no "mejoró
  mucho". Los títulos dicen lo mismo que los del texto base.
- No quites cifras ni comparaciones del texto base (por ejemplo "en vez
  de 1 a 2 s"): todo lo que dice el texto base sigue en tu versión.
- Nada que no salga de los hechos: ni tiempo del docente, ni opinión de
  los estudiantes, ni causas que los datos no muestran. Nada "por
  completar".
- No nombres a ningún estudiante (no te paso ninguno).
- Si vienen los resultados de aprendizaje del programa, el resumen y un
  hallazgo dicen en qué parte del programa el curso logró más y en cuál
  menos, con su logro y los ítems (como en el texto base): no los quites.
  De los que "no_se_miden_en_labsim" no afirmes nada.
- El resumen: un párrafo de 2 a 4 frases. Cada hallazgo: un título corto
  que sea la conclusión, y un texto de 1 a 3 frases con sus cifras.

Responde SOLO este JSON, sin ```:
{"resumen": "...", "hallazgos": [{"titulo": "...", "texto": "..."}]}
TXT;

    /**
     * Los hechos que ve el modelo: cifras del curso, evolución y pacientes
     * simulados. Nada por estudiante.
     */
    public static function hechos(array $inf, string $curso): array
    {
        $k = $inf['kpis'];
        $pacientes = [];
        foreach ($inf['pacientes'] as $p) {
            $pacientes[] = [
                'fecha' => InformeCierre::fechaTxt($p['fecha']),
                'paciente' => $p['pac'],
                'audicion' => InformeCierre::cuadroTexto($p['cuadro']),
                'que_lo_hacia_dificil' => $p['rasgos'],
                'primera_vez' => $p['nuevo'],
                'exigia' => $p['exige'],
                'atenciones' => $p['n'],
                'pasos_por_atencion' => $p['pasos'],
                'tecnica_pct' => $p['pct'],
                'pasos_comunes_pct' => $p['mismos'],
                'umbral_a_5db_pct' => $p['ok5'],
                'umbral_confirmado_pct' => $p['verif'],
            ];
        }
        $ev = $inf['evolucion'];
        $examenes = [];
        foreach (InformeCierre::EXAMENES as $x) {
            if ($inf['examenes_n'][$x] > 0) {
                $examenes[InformeCierre::EX_T[$x]] = ['pct' => $inf['examenes'][$x], 'atenciones' => $inf['examenes_n'][$x]];
            }
        }
        return [
            'curso' => $curso,
            'periodo' => InformeCierreTexto::periodo($inf),
            'desde' => InformeCierre::fechaTxt($inf['desde']) . ' de ' . substr($inf['desde'], 0, 4),
            'hasta' => InformeCierre::fechaTxt($inf['hasta']) . ' de ' . substr($inf['hasta'], 0, 4),
            'estudiantes' => $inf['n_estudiantes'],
            'pacientes_simulados' => $inf['n_pacientes'],
            'atenciones' => $inf['n'],
            'examenes_promedio_del_curso' => $examenes,
            'audiometria' => [
                'puntaje_pct' => $k['logro'],
                'umbrales_a_5db_pct' => $k['a_5db'],
                'umbral_confirmado_2_de_3_pct' => $k['verificacion'],
                'duracion_tipica_tono_s' => $k['duracion_mediana'] !== null ? InformeCierre::dec((float) $k['duracion_mediana'], 2) : null,
                'tonos_bajo_1s_pct' => $k['bajo_1s'],
                'via_osea_medida' => sprintf('%d de %d atenciones que la pedían', $k['oseos'][0], $k['oseos'][1]),
                'enmascaramiento_pct' => $k['enmascaramiento'],
                'logoaudiometria' => sprintf('%d de %d', $k['logo'][0], $k['logo'][1]),
                'adaptacion_en_asimetricas' => sprintf('%d de %d', $k['adaptacion'][0], $k['adaptacion'][1]),
            ],
            'evolucion' => [
                'pasos_por_atencion_primeros_y_ultimos' => $ev['pasos'],
                'examenes_por_caso_primeros_y_ultimos' => array_map(static function ($v) {
                    return $v === null ? null : InformeCierre::dec((float) $v);
                }, $ev['n_examenes']),
                'pasos_comunes_pct_primeros_y_ultimos' => $ev['mismos'],
                'pasos_comunes_movimiento' => $ev['mov'],
                'umbral_confirmado_pct_primeros_y_ultimos' => $ev['verif'],
                'duracion_tono' => $ev['dur'] === null ? null : array_map(static function ($d) {
                    return ['fecha' => InformeCierre::fechaTxt($d[0]), 's' => InformeCierre::dec((float) $d[1], 2)];
                }, $ev['dur']),
            ],
            // los cortes que usa el texto base ("sobre 80 %", "5 puntos o menos")
            'criterios' => ['examen_bien_desde_pct' => 80, 'estable_si_cambia_hasta_puntos' => InformeCierre::ESTABLE],
            'estudiantes_estables_frente_al_curso' => sprintf('%d de %d cambiaron %d puntos o menos', $inf['estables'], $inf['con_tendencia'], InformeCierre::ESTABLE),
            'pacientes' => $pacientes,
        ] + self::hechosPrograma($inf['programa'] ?? []);
    }

    /**
     * El programa de la asignatura cruzado con lo medido (ProgramaCurso),
     * si el curso lo tiene cargado: el logro de cada ítem y los que LabSim
     * no mide, para que el texto no afirme nada de ellos.
     */
    private static function hechosPrograma(array $items): array
    {
        if ($items === []) {
            return [];
        }
        $medidos = $noMide = [];
        foreach ($items as $it) {
            $nombre = ($it['tipo'] === 'competencia' ? 'Competencia ' . $it['codigo'] : 'Resultado de aprendizaje') . ': ' . $it['texto'];
            if ($it['evidencia'] === []) {
                $noMide[] = $nombre;
            } elseif ($it['cobertura'] !== null) {
                $c = $it['cobertura'];
                $m = ['item' => $nombre, 'lo_respalda' => array_map(static function ($k) { return ProgramaCurso::AMBITOS[$k][0]; }, $it['evidencia']),
                    'logro_pct' => $c['pct'], 'atenciones' => $c['atenciones'],
                    'estudiante_mas_bajo_y_mas_alto_pct' => $c['estudiantes'][2] > 1 ? [$c['estudiantes'][0], $c['estudiantes'][1]] : null];
                // solo si el ítem se acota: sin eso los hechos (y su hash) quedan como antes
                if (!empty($it['examenes'])) {
                    $m['solo_en_los_examenes'] = ProgramaCurso::nombreExamenes($it['examenes']);
                }
                $medidos[] = $m;
            }
        }
        return ['programa_de_la_asignatura' => ['medidos_en_labsim' => $medidos, 'no_se_miden_en_labsim' => $noMide]];
    }

    /**
     * Si cambian los hechos o el texto base, la redacción guardada quedó
     * vieja (el base cambia cuando se agrega un hallazgo, como el del
     * programa). Un cambio del prompt no la invalida: para eso está "Volver
     * a redactar".
     */
    public static function hash(array $hechos, array $base = []): string
    {
        return hash('sha256', (string) json_encode([$hechos, $base], JSON_UNESCAPED_UNICODE));
    }

    /** El mensaje: los hechos y el texto base, sin instrucciones. */
    public static function mensaje(array $hechos, array $base): string
    {
        return (string) json_encode(['hechos' => $hechos, 'texto_base' => $base], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    /** El JSON del modelo como ['resumen', 'hallazgos'], o null si no sirve. */
    public static function parse(string $raw): ?array
    {
        $limpio = trim($raw);
        if (substr($limpio, 0, 3) === '```') {
            $limpio = trim((string) preg_replace('/^```[a-zA-Z]*\n?|```$/', '', $limpio));
        }
        $json = json_decode($limpio, true);
        if (!is_array($json) || !is_array($json['hallazgos'] ?? null)) {
            return null;
        }
        $resumen = trim((string) ($json['resumen'] ?? ''));
        $h = [];
        foreach (array_slice($json['hallazgos'], 0, self::MAX_HALLAZGOS) as $x) {
            $t = trim((string) ($x['titulo'] ?? ''));
            $tx = trim((string) ($x['texto'] ?? ''));
            if ($t !== '' || $tx !== '') {
                $h[] = ['titulo' => mb_substr($t, 0, 200), 'texto' => mb_substr($tx, 0, self::MAX_HALLAZGO)];
            }
        }
        if ($resumen === '' || !$h) {
            return null;
        }
        return ['resumen' => mb_substr($resumen, 0, self::MAX_RESUMEN), 'hallazgos' => $h];
    }

    /**
     * Los números del texto que no están en los hechos (vacío = el texto
     * pasa). Cada número se compara con las cifras de los hechos
     * redondeadas a sus mismos decimales: "4,7" calza con 4.6667.
     *
     * @return array<int,string>
     */
    public static function cifrasAjenas(array $texto, array $hechos): array
    {
        $permitidas = array_map('floatval', self::CONSTANTES);
        // valor por valor: en el JSON entero "[39,61]" se leería como 39,61
        array_walk_recursive($hechos, static function ($v) use (&$permitidas) {
            if (is_int($v) || is_float($v)) {
                $permitidas[] = (float) $v;
            } elseif (is_string($v)) {
                foreach (self::numeros($v) as $n) {
                    $permitidas[] = (float) str_replace(',', '.', $n);
                }
            }
        });
        $escrito = $texto['resumen'] . "\n";
        foreach ($texto['hallazgos'] as $x) {
            $escrito .= $x['titulo'] . "\n" . $x['texto'] . "\n";
        }
        $ajenas = [];
        foreach (self::numeros($escrito) as $n) {
            $dec = strlen((string) strpbrk($n, '.,')) > 0 ? strlen((string) strpbrk($n, '.,')) - 1 : 0;
            $v = (float) str_replace(',', '.', $n);
            $ok = false;
            foreach ($permitidas as $p) {
                if (abs(round($p, $dec) - $v) < 1e-9) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok) {
                $ajenas[] = $n;
            }
        }
        return array_values(array_unique($ajenas));
    }

    /** "0,43", "2026", "89"... (los decimales con coma o punto). */
    private static function numeros(string $s): array
    {
        preg_match_all('/\d+(?:[.,]\d+)?/u', $s, $m);
        return $m[0];
    }

    /**
     * Pide la redacción al modelo y la controla. Devuelve el texto o lanza
     * con el motivo (sin api_key, red, JSON roto, cifra que no está).
     * $llm reemplaza a LlmChat::reply (tests).
     *
     * @throws Throwable
     */
    public static function redactar(array $hechos, array $base, int $courseId, int $usuarioId, ?callable $llm = null): array
    {
        $mensaje = self::mensaje($hechos, $base);
        if ($llm !== null) {
            $raw = $llm(self::SYSTEM_PROMPT, $mensaje);
        } else {
            $presupuesto = AnamnesisDraft::maxTokens();
            $opciones = [
                'model' => AnamnesisDraft::model(),
                'max_tokens' => $presupuesto,
                'timeout' => AnamnesisDraft::TIMEOUT_S,
                'campo_tokens' => 'Máximo de tokens del borrador de anamnesis',
                'tarea' => self::TAREA,
                'course_id' => $courseId,
                'user_id' => $usuarioId,
            ];
            try {
                $raw = LlmChat::reply(self::SYSTEM_PROMPT, [], $mensaje, $opciones);
            } catch (LlmBudgetException $e) {
                $reintento = AnamnesisDraft::retryBudget($presupuesto);
                if ($reintento <= $presupuesto) {
                    throw $e;
                }
                $opciones['max_tokens'] = $reintento;
                $raw = LlmChat::reply(self::SYSTEM_PROMPT, [], $mensaje, $opciones);
            }
        }
        $texto = self::parse((string) $raw);
        if ($texto === null) {
            throw new RuntimeException('La IA no devolvió un texto usable.');
        }
        $ajenas = self::cifrasAjenas($texto, $hechos);
        if ($ajenas) {
            throw new RuntimeException('La redacción de la IA traía cifras que no están en los datos (' . implode(', ', $ajenas) . ').');
        }
        return $texto;
    }

    // ---- Guardado ------------------------------------------------------------

    /**
     * El texto del informe: el guardado si sigue al día, si no una
     * redacción nueva (o el texto fijo si la IA no está o falla).
     * $forzar: "Volver a redactar". Devuelve ['texto', 'origen' =>
     * 'ia'|'fijo'|'docente', 'aviso' => ?string para el docente].
     */
    public static function texto(int $courseId, string $desde, string $hasta, array $inf, string $curso, int $usuarioId, bool $forzar = false): array
    {
        $base = InformeCierreTexto::fijo($inf, $curso);
        if (($inf['n'] ?? 0) === 0) {
            return ['texto' => $base, 'origen' => 'fijo', 'aviso' => null];
        }
        $hechos = self::hechos($inf, $curso);
        $hash = self::hash($hechos, $base);
        try {
            $g = self::leer($courseId, $desde, $hasta);
        } catch (Throwable $e) {
            return ['texto' => $base, 'origen' => 'fijo', 'aviso' => 'Falta la tabla informe_cierre (Base de datos → aplicar schema.sql): se muestra el texto fijo, sin IA ni edición.'];
        }
        $r = self::resolver($g, $hash, $forzar, $base, static function () use ($hechos, $base, $courseId, $usuarioId): array {
            return self::redactar($hechos, $base, $courseId, $usuarioId);
        });
        if ($r['guardar']) {
            self::guardar($courseId, $desde, $hasta, $hash, $r['texto'], $r['origen'], $r['origen'] === 'fijo' ? $r['aviso'] : null, $usuarioId);
        }
        unset($r['guardar']);
        return $r;
    }

    /**
     * Qué texto va, sin base: el guardado si sus hechos siguen iguales; el
     * del docente aunque cambien (con aviso); si no, una redacción nueva, y
     * si la IA falla, el texto fijo. 'guardar' dice si hay que anotarlo (sin
     * api_key no: cuando se configure, se redacta solo).
     *
     * @param ?array $g lo guardado: ['hash', 'texto', 'origen', 'nota']
     * @param callable(): array $redactar
     */
    public static function resolver(?array $g, string $hash, bool $forzar, array $base, callable $redactar): array
    {
        if (!$forzar && $g !== null) {
            if ($g['hash'] === $hash) {
                return ['texto' => $g['texto'], 'origen' => $g['origen'], 'aviso' => $g['origen'] === 'fijo' ? $g['nota'] : null, 'guardar' => false];
            }
            if ($g['origen'] === 'docente') {
                return ['texto' => $g['texto'], 'origen' => 'docente', 'guardar' => false,
                    'aviso' => 'Los datos cambiaron desde que se editó este texto: revisa sus cifras o vuelve a redactar.'];
            }
        }
        try {
            return ['texto' => $redactar(), 'origen' => 'ia', 'aviso' => null, 'guardar' => true];
        } catch (Throwable $e) {
            $m = $e->getMessage();
            if ($g !== null && $g['origen'] === 'docente') {
                // pidió otra redacción y falló: su texto no se pierde
                return ['texto' => $g['texto'], 'origen' => 'docente', 'aviso' => 'No se pudo volver a redactar: ' . $m, 'guardar' => false];
            }
            $sinConfig = strpos($m, 'api_key') !== false || strpos($m, 'base URL') !== false;
            return ['texto' => $base, 'origen' => 'fijo', 'aviso' => 'Texto fijo: ' . $m, 'guardar' => !$sinConfig];
        }
    }

    /** El docente corrige el texto: queda como suyo hasta que pida otra redacción. */
    public static function editar(int $courseId, string $desde, string $hasta, array $inf, string $curso, array $texto, int $usuarioId): void
    {
        self::guardar($courseId, $desde, $hasta, self::hash(self::hechos($inf, $curso), InformeCierreTexto::fijo($inf, $curso)), $texto, 'docente', null, $usuarioId);
    }

    /** @throws PDOException sin la tabla */
    private static function leer(int $courseId, string $desde, string $hasta): ?array
    {
        $stmt = Db::get()->prepare('SELECT hash, texto, origen, nota FROM informe_cierre WHERE course_id = ? AND desde = ? AND hasta = ?');
        $stmt->execute([$courseId, $desde, $hasta]);
        $f = $stmt->fetch();
        $stmt->closeCursor();
        if (!$f) {
            return null;
        }
        $t = json_decode((string) $f['texto'], true);
        if (!is_array($t) || !isset($t['resumen'], $t['hallazgos'])) {
            return null;
        }
        return ['hash' => (string) $f['hash'], 'texto' => $t, 'origen' => (string) $f['origen'], 'nota' => $f['nota'] !== null ? (string) $f['nota'] : null];
    }

    private static function guardar(int $courseId, string $desde, string $hasta, string $hash, array $texto, string $origen, ?string $nota, int $usuarioId): void
    {
        Db::get()->prepare(
            'INSERT INTO informe_cierre (course_id, desde, hasta, hash, texto, origen, nota, updated_by, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
             ON CONFLICT (course_id, desde, hasta) DO UPDATE SET hash = excluded.hash, texto = excluded.texto,
                origen = excluded.origen, nota = excluded.nota, updated_by = excluded.updated_by, updated_at = CURRENT_TIMESTAMP'
        )->execute([$courseId, $desde, $hasta, $hash, json_encode($texto, JSON_UNESCAPED_UNICODE), $origen, $nota, $usuarioId ?: null]);
    }
}
