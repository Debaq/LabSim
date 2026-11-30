<?php

declare(strict_types=1);

require_once __DIR__ . '/Db.php';
require_once __DIR__ . '/AtencionTecnica.php';

/**
 * El programa de la asignatura de un curso (tabla course_programa): sus
 * competencias y resultados de aprendizaje, copiados del programa oficial,
 * y para cada uno qué de lo que LabSim mide lo respalda (sus "ámbitos").
 *
 * El texto lo pone el docente (es el del programa: LabSim no propone
 * resultados); el cruce con lo medido también lo decide él, marcando
 * ámbitos. Un ítem sin ámbitos sale en el informe de cierre como "sin
 * medición en LabSim", sin rellenar.
 *
 * Cada paso de la técnica (las reglas de AtencionTecnica, 'sección|texto')
 * cae en un solo ámbito (ambito()); la cobertura de un ítem es el logro
 * ponderado de los pasos de sus ámbitos, igual que el puntaje de la
 * técnica: un paso cuenta una vez aunque el ítem tenga varios ámbitos.
 *
 * Un ítem puede acotarse además a sus exámenes ('examenes'): el resultado
 * de la unidad del PEATC se mide solo con los pasos del PEATC, aunque el
 * curso también haya hecho audiometrías. Sin exámenes marcados cuenta toda
 * la atención. La ficha y la entrevista son de toda atención y entran
 * siempre.
 */
final class ProgramaCurso
{
    public const TIPOS = ['competencia' => 'Competencia', 'resultado' => 'Resultado de aprendizaje'];

    /** Ámbitos de evidencia, en el orden en que se muestran. */
    public const AMBITOS = [
        'informacion' => ['Entrevista y ficha', 'La entrevista al paciente y la revisión de su ficha antes de empezar.'],
        'procedimiento' => ['Técnica de los exámenes', 'Cada examen hecho como manda la técnica: orden, instrucciones, niveles, enmascaramiento, montaje, parámetros.'],
        'calidad' => ['Control de calidad', 'Lo que asegura que el registro sirve: confirmar el umbral, repetir 1 kHz, impedancias, réplicas, rechazo de artefactos, sello de la sonda, registros completos, biocalibraciones.'],
        'identificacion' => ['Resultados y alteraciones', 'Lo obtenido contra el paciente real: umbrales, marcaje de ondas, eventos, hallazgos de la otoscopía, la conclusión de cada oído, y elegir las pruebas que el cuadro pide.'],
        'informe' => ['Informe escrito', 'La conclusión del informe: habla de los dos oídos, usa la unidad y el término que corresponden, describe sin diagnosticar.'],
        'registro' => ['Registro en la ficha', 'Dejar el informe del examen y anotar lo que contestó el paciente.'],
    ];

    /**
     * Pasos que caen en un ámbito distinto de 'procedimiento', por un
     * fragmento de su texto (como AudiometriaTecnica::PESOS). Lo que no está
     * acá, de la entrevista y la ficha es 'informacion' y el resto
     * 'procedimiento'.
     */
    private const POR_TEXTO = [
        // control de calidad
        'Se verifica el umbral con 2 de 3' => 'calidad',
        'Se repite 1 kHz al final' => 'calidad',
        'Impedancias en norma' => 'calidad',
        'impedancias bajas' => 'calidad',
        'Replica la curva' => 'calidad',
        'rechazo de artefactos' => 'calidad',
        'Rechazo de artefacto' => 'calidad',
        'la sonda sella' => 'calidad',
        'se deja terminar el registro' => 'calidad',
        'hasta que el registro es concluyente' => 'calidad',
        'cada captura llega al final' => 'calidad',
        'la noche se registra completa' => 'calidad',
        'biocalibraciones' => 'calidad',
        'Antes de anotar el LDL se confirma' => 'calidad',
        'Control de octava' => 'calidad',
        'la piel de cada electrodo se prepara' => 'calidad',
        // resultados contra el paciente
        'Los umbrales obtenidos corresponden' => 'identificacion',
        'Umbral de la onda' => 'identificacion',
        'Marcaje:' => 'identificacion',
        'cada evento marcado existe' => 'identificacion',
        'no se pasa ninguna apnea' => 'identificacion',
        'la gravedad corresponde' => 'identificacion',
        'El informe dice lo que se ve' => 'identificacion',
        'La conclusión de cada oído corresponde' => 'identificacion',
        'La prueba de trompa corresponde' => 'identificacion',
        // informe escrito
        'La conclusión dice el resultado de cada oído' => 'informe',
        'la conclusión dice pasa o refiere' => 'informe',
        'la conclusión habla de función coclear' => 'informe',
        'el informe da los umbrales' => 'informe',
        'el informe describe, sin diagnóstico' => 'informe',
        'el informe dice qué regla' => 'informe',
        'se informa en dB S' => 'informe',
        // registro
        'Se deja el informe de' => 'registro',
        'Lo anotado corresponde a lo que contestó' => 'registro',
    ];

    /** Secciones enteras de un ámbito: elegir las pruebas es leer el cuadro. */
    private const POR_SECCION = ['ficha' => 'informacion', 'entrevista' => 'informacion', 'pertinencia' => 'identificacion'];

    /** Exámenes a los que se acota un ítem: los de la atención menos la ficha y la entrevista. */
    public static function examenes(): array
    {
        return array_diff_key(AtencionTecnica::CORTOS, ['ficha' => true, 'entrevista' => true]);
    }

    /**
     * El examen de un paso ('sección|texto'): su sección, 'audiometria' para
     * las del audiómetro, y '' para la ficha y la entrevista (de toda la atención).
     */
    public static function examen(string $clave): string
    {
        $p = strpos($clave, '|');
        $sec = $p === false ? '' : substr($clave, 0, $p);
        if (in_array($sec, AudiometriaTecnica::SECCIONES, true)) {
            return 'audiometria';
        }
        return $sec === 'ficha' || $sec === 'entrevista' ? '' : $sec;
    }

    /** ¿El paso cuenta para un ítem acotado a $examenes (vacío: a todo)? */
    private static function enExamenes(string $clave, array $examenes): bool
    {
        if ($examenes === []) {
            return true;
        }
        $ex = self::examen($clave);
        return $ex === '' || in_array($ex, $examenes, true);
    }

    /** El ámbito de un paso ('sección|texto'). */
    public static function ambito(string $clave): string
    {
        $p = strpos($clave, '|');
        $sec = $p === false ? '' : substr($clave, 0, $p);
        $texto = $p === false ? $clave : substr($clave, $p + 1);
        foreach (self::POR_TEXTO as $frag => $amb) {
            if (strpos($texto, $frag) !== false) {
                return $amb;
            }
        }
        return self::POR_SECCION[$sec] ?? 'procedimiento';
    }

    // ---- Cobertura (sin base) -------------------------------------------------

    /**
     * Lo medido de cada ámbito en las atenciones (InformeCierre::registro):
     * [ámbito => ['pct', 'atenciones', 'pasos', 'estudiantes' => [min, max]
     * del promedio por estudiante, 'debiles' => los dos pasos de menor logro
     * con al menos MIN_PASO atenciones]]. Un ámbito sin pasos no aparece.
     */
    public static function porAmbito(array $registros, int $minPaso = 10): array
    {
        $out = [];
        foreach (array_keys(self::AMBITOS) as $amb) {
            $c = self::cobertura($registros, [$amb], $minPaso);
            if ($c !== null) {
                $out[$amb] = $c;
            }
        }
        return $out;
    }

    /**
     * La cobertura de un conjunto de ámbitos (un ítem del programa), acotada
     * a sus exámenes si tiene, o null sin pasos medidos.
     */
    public static function cobertura(array $registros, array $ambitos, int $minPaso = 10, array $examenes = []): ?array
    {
        if ($ambitos === []) {
            return null;
        }
        $num = $den = 0.0;
        $atenciones = 0;
        $porPaso = $porAlumno = [];
        foreach ($registros as $r) {
            $n = $d = 0.0;
            foreach ($r['reglas'] as $k => [$c, $l, $p]) {
                if (!in_array(self::ambito((string) $k), $ambitos, true) || !self::enExamenes((string) $k, $examenes)) {
                    continue;
                }
                $n += $p * $l;
                $d += $p;
                $porPaso[$k][] = $l;
            }
            if ($d <= 0) {
                continue;
            }
            $num += $n;
            $den += $d;
            $atenciones++;
            $porAlumno[$r['uid']][] = $n / $d;
        }
        if ($den <= 0) {
            return null;
        }
        $medias = array_map(static function (array $v): float { return array_sum($v) / count($v); }, $porAlumno);
        $debiles = [];
        foreach ($porPaso as $k => $ls) {
            if (count($ls) >= $minPaso) {
                $debiles[] = ['paso' => substr((string) $k, (int) strpos((string) $k, '|') + 1), 'seccion' => substr((string) $k, 0, (int) strpos((string) $k, '|')),
                    'pct' => (int) round(100 * array_sum($ls) / count($ls)), 'n' => count($ls)];
            }
        }
        usort($debiles, static function ($a, $b) { return [$a['pct'], -$a['n']] <=> [$b['pct'], -$b['n']]; });
        return [
            'pct' => (int) round(100 * $num / $den),
            'atenciones' => $atenciones,
            'pasos' => count($porPaso),
            'estudiantes' => [(int) round(100 * min($medias)), (int) round(100 * max($medias)), count($medias)],
            // el informe muestra 2; las recomendaciones saltan los que ya tienen la suya
            'debiles' => array_slice($debiles, 0, 6),
        ];
    }

    // ---- Lo que el informe dice del programa (sin base) -----------------------

    /** Bajo este logro, lo que respalda un ítem del programa pide su propia recomendación. */
    public const LOGRO_BAJO = 70;
    /** Cuántas recomendaciones del programa, como mucho (las de logro más bajo). */
    public const MAX_RECOMENDACIONES = 3;

    /** "C5", o "el resultado «Ejecutar de forma guiada acciones…»" si no tiene código. */
    public static function etiqueta(array $it, int $largo = 60): string
    {
        if ($it['codigo'] !== '') {
            return $it['codigo'];
        }
        $t = $it['texto'];
        if (mb_strlen($t) > $largo) {
            $corte = mb_substr($t, 0, $largo);
            $esp = mb_strrpos($corte, ' ');
            $t = rtrim(mb_substr($corte, 0, $esp ?: $largo), ' ,;:') . '…';
        }
        return ($it['tipo'] === 'competencia' ? 'la competencia' : 'el resultado') . ' «' . $t . '»';
    }

    /** "control de calidad y registro en la ficha", y " (cVEMP y oVEMP)" si se acota a exámenes. */
    public static function nombreAmbitos(array $ambitos, array $examenes = []): string
    {
        $n = array_map(static function ($k) { return mb_strtolower(self::AMBITOS[$k][0]); }, $ambitos);
        return self::enumerar($n) . ($examenes === [] ? '' : ' (' . self::nombreExamenes($examenes) . ')');
    }

    /** "PEATC, ECochG y ASSR". */
    public static function nombreExamenes(array $examenes): string
    {
        $ex = self::examenes();
        return self::enumerar(array_map(static function ($k) use ($ex) { return $ex[$k] ?? $k; }, $examenes));
    }

    private static function enumerar(array $n): string
    {
        $n = array_values($n);
        return count($n) > 1 ? implode(', ', array_slice($n, 0, -1)) . ' y ' . end($n) : (string) ($n[0] ?? '');
    }

    /** "C5 y el resultado «…»". */
    public static function listaItems(array $items): string
    {
        $e = array_map([self::class, 'etiqueta'], $items);
        return count($e) > 1 ? implode(', ', array_slice($e, 0, -1)) . ' y ' . end($e) : (string) ($e[0] ?? '');
    }

    /**
     * Los ítems medidos del programa (cruzar) agrupados por los mismos
     * ámbitos, que dan las mismas cifras: [['ambitos', 'items', 'cobertura']],
     * del logro más bajo al más alto. Sin programa cargado (o sin nada
     * medido), cada ámbito medido es un grupo sin ítems: así cualquier curso
     * tiene de dónde sacar lo más alto y lo más bajo.
     */
    public static function grupos(array $programa, array $porAmbito = []): array
    {
        $g = [];
        foreach ($programa as $it) {
            if ($it['cobertura'] === null) {
                continue;
            }
            $ex = $it['examenes'] ?? [];
            $k = implode(',', $it['evidencia']) . '|' . implode(',', $ex);
            $g[$k] = $g[$k] ?? ['ambitos' => $it['evidencia'], 'examenes' => $ex, 'items' => [], 'cobertura' => $it['cobertura']];
            $g[$k]['items'][] = $it;
        }
        if ($g === []) {
            foreach ($porAmbito as $amb => $c) {
                $g[$amb] = ['ambitos' => [$amb], 'examenes' => [], 'items' => [], 'cobertura' => $c];
            }
        }
        $g = array_values($g);
        usort($g, static function ($a, $b) { return [$a['cobertura']['pct'], -$a['cobertura']['atenciones']] <=> [$b['cobertura']['pct'], -$b['cobertura']['atenciones']]; });
        return $g;
    }

    /** ¿El paso (de 'debiles') es el de una recomendación? $paso = 'sección|fragmento' (fragmento vacío: toda la sección). */
    private static function cubre(string $paso, array $debil): bool
    {
        [$sec, $frag] = array_pad(explode('|', $paso, 2), 2, '');
        if ($frag === '') {
            return $sec !== '' && $debil['seccion'] === $sec;
        }
        return strpos($debil['paso'], $frag) !== false && ($sec === '' || $debil['seccion'] === $sec);
    }

    /**
     * Las recomendaciones del informe atadas al programa del curso:
     * - a cada recomendación con 'paso' (InformeCierre::recomendaciones) le
     *   pone 'programa': los ítems que su paso respalda, según lo que el
     *   docente marcó en ese curso;
     * - suma una por cada grupo de ítems (grupos()) bajo LOGRO_BAJO, con sus
     *   pasos más bajos que no tengan ya su recomendación. Si todos la
     *   tienen, no se repite.
     * Sin programa cargado los grupos son los ámbitos: el informe de un curso
     * sin audiometría también recomienda desde sus propios pasos.
     */
    public static function recomendaciones(array $fijas, array $programa, array $porAmbito): array
    {
        $out = [];
        $pasos = [];
        foreach ($fijas as $r) {
            $r['programa'] = [];
            if (($r['paso'] ?? '') !== '') {
                $pasos[] = $r['paso'];
                $amb = self::ambito($r['paso']);
                // las fijas sin sección son del audiómetro (InformeCierre::PASO_RECOMENDACION)
                $paso = strpos($r['paso'], '|') === 0 ? 'aereos' . $r['paso'] : $r['paso'];
                foreach ($programa as $it) {
                    if ($it['cobertura'] !== null && in_array($amb, $it['evidencia'], true) && self::enExamenes($paso, $it['examenes'] ?? [])) {
                        $r['programa'][] = $it;
                    }
                }
            }
            $out[] = $r;
        }
        $n = 0;
        foreach (self::grupos($programa, $porAmbito) as $g) {
            $c = $g['cobertura'];
            if ($n >= self::MAX_RECOMENDACIONES || $c['pct'] >= self::LOGRO_BAJO) {
                break;
            }
            $libres = array_values(array_filter($c['debiles'], static function ($d) use ($pasos) {
                foreach ($pasos as $p) {
                    if (self::cubre($p, $d)) {
                        return false;
                    }
                }
                return true;
            }));
            $libres = array_slice(array_filter($libres, static function ($d) { return $d['pct'] < self::LOGRO_BAJO; }), 0, 2);
            if ($libres === []) {
                continue;
            }
            $nombre = self::nombreAmbitos($g['ambitos'], $g['examenes'] ?? []);
            $quien = $g['items'] ? 'En ' . self::listaItems($g['items']) . ', que LabSim respalda con ' . $nombre . ','
                : 'En ' . $nombre;
            $rango = $c['estudiantes'][2] > 1 ? sprintf(' (entre %d y %d %% por estudiante)', $c['estudiantes'][0], $c['estudiantes'][1]) : '';
            $lp = array_map(static function ($d) { return '«' . rtrim($d['paso'], '.') . '» (' . $d['pct'] . ' %)'; }, array_values($libres));
            $out[] = [
                'titulo' => 'Reforzar ' . $nombre,
                'evidencia' => sprintf('%s el curso logró %d %%%s. Lo más bajo: %s.', $quien, $c['pct'], $rango,
                    count($lp) > 1 ? $lp[0] . ' y ' . $lp[1] : $lp[0]),
                'accion' => count($lp) > 1 ? 'Trabajar esos dos pasos en el práctico y pedirlos en la pauta de evaluación.'
                    : 'Trabajar ese paso en el práctico y pedirlo en la pauta de evaluación.',
                'alumnos' => [], 'motivo' => '', 'paso' => '', 'programa' => $g['items'],
            ];
            $n++;
        }
        return $out;
    }

    /**
     * Lo más alto y lo más bajo del programa, para el texto del informe:
     * ['bajo' => grupo, 'alto' => grupo|null] o null sin nada medido.
     */
    public static function extremos(array $programa): ?array
    {
        $g = self::grupos($programa);
        if ($g === [] || $g[0]['items'] === []) {
            return null;
        }
        return ['bajo' => $g[0], 'alto' => count($g) > 1 ? $g[count($g) - 1] : null];
    }

    /**
     * Cada ítem del programa con su cobertura (null si no tiene ámbitos o
     * sus ámbitos no se midieron en el periodo).
     */
    public static function cruzar(array $items, array $registros, int $minPaso = 10): array
    {
        return array_map(static function (array $it) use ($registros, $minPaso): array {
            $it['cobertura'] = self::cobertura($registros, $it['evidencia'], $minPaso, $it['examenes'] ?? []);
            return $it;
        }, $items);
    }

    // ---- Base -----------------------------------------------------------------

    /** Los ítems del curso, competencias primero, con 'evidencia' decodificada. */
    public static function items(int $courseId): array
    {
        $stmt = Db::get()->prepare("SELECT * FROM course_programa WHERE course_id = ? ORDER BY CASE tipo WHEN 'competencia' THEN 0 ELSE 1 END, orden, id");
        $stmt->execute([$courseId]);
        $out = array_map([self::class, 'decodificar'], $stmt->fetchAll());
        $stmt->closeCursor();
        return $out;
    }

    /** Los ítems, o null si la tabla todavía no existe (falta aplicar schema.sql). */
    public static function itemsSiHay(int $courseId): ?array
    {
        try {
            return self::items($courseId);
        } catch (PDOException $e) {
            return null;
        }
    }

    public static function decodificar(array $f): array
    {
        $ev = json_decode((string) ($f['evidencia'] ?? '[]'), true);
        $f['evidencia'] = array_values(array_intersect(array_keys(self::AMBITOS), is_array($ev) ? $ev : []));
        $ex = json_decode((string) ($f['examenes'] ?? '[]'), true);
        $f['examenes'] = array_values(array_intersect(array_keys(self::examenes()), is_array($ex) ? $ex : []));
        return $f;
    }

    /** null si quedó guardado, o el error. $id 0 = nuevo. */
    public static function guardar(int $courseId, int $id, string $tipo, string $codigo, string $unidad, string $texto, array $evidencia, array $examenes = []): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto));
        if ($texto === '') {
            return 'Falta el texto.';
        }
        if (!isset(self::TIPOS[$tipo])) {
            return 'Tipo desconocido.';
        }
        $ev = json_encode(array_values(array_intersect(array_keys(self::AMBITOS), $evidencia)));
        $ex = json_encode(array_values(array_intersect(array_keys(self::examenes()), $examenes)));
        $pdo = Db::get();
        Db::migrateProgramaExamenesIfNeeded();
        if ($id > 0) {
            $pdo->prepare('UPDATE course_programa SET tipo = ?, codigo = ?, unidad = ?, texto = ?, evidencia = ?, examenes = ? WHERE id = ? AND course_id = ?')
                ->execute([$tipo, mb_substr(trim($codigo), 0, 20), mb_substr(trim($unidad), 0, 120), mb_substr($texto, 0, 1000), $ev, $ex, $id, $courseId]);
            return null;
        }
        $stmt = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) + 1 FROM course_programa WHERE course_id = ?');
        $stmt->execute([$courseId]);
        $orden = (int) $stmt->fetchColumn();
        $stmt->closeCursor();   // ver Db::get: lectura abierta + escritura = "database is locked"
        $pdo->prepare('INSERT INTO course_programa (course_id, tipo, codigo, unidad, texto, evidencia, examenes, orden) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$courseId, $tipo, mb_substr(trim($codigo), 0, 20), mb_substr(trim($unidad), 0, 120), mb_substr($texto, 0, 1000), $ev, $ex, $orden]);
        return null;
    }

    public static function borrar(int $courseId, int $id): void
    {
        Db::get()->prepare('DELETE FROM course_programa WHERE id = ? AND course_id = ?')->execute([$id, $courseId]);
    }

    /**
     * Varios ítems pegados del programa, uno por línea: "C4: texto" es una
     * competencia con su código; el resto, resultados de aprendizaje de la
     * unidad indicada. Las líneas repetidas (el mismo resultado en varias
     * unidades) se guardan una vez. Devuelve cuántos agregó.
     */
    public static function importar(int $courseId, string $tipo, string $unidad, string $texto): int
    {
        $existentes = array_map(static function ($i) { return mb_strtolower($i['texto']); }, self::items($courseId));
        $n = 0;
        foreach (self::lineas($texto) as [$codigo, $linea]) {
            if (in_array(mb_strtolower($linea), $existentes, true)) {
                continue;
            }
            if (self::guardar($courseId, 0, $tipo, $codigo, $unidad, $linea, []) === null) {
                $existentes[] = mb_strtolower($linea);
                $n++;
            }
        }
        return $n;
    }

    /** [[código, texto]] de un texto pegado: una línea por ítem, sin viñetas. */
    public static function lineas(string $texto): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $texto) as $l) {
            $l = trim(preg_replace('/^\s*(?:[-•*·]|\d+[.)])\s*/u', '', $l));
            $l = trim(preg_replace('/\s+/u', ' ', $l));
            if ($l === '') {
                continue;
            }
            $codigo = '';
            if (preg_match('/^([A-Z]{1,3}\d{1,2}(?:\.\d+)?)\s*[:.\-–]\s*(.+)$/u', $l, $m)) {
                [$codigo, $l] = [$m[1], $m[2]];
            }
            $out[] = [$codigo, $l];
        }
        return $out;
    }
}
