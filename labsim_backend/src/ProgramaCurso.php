<?php

declare(strict_types=1);

require_once __DIR__ . '/Db.php';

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

    /** La cobertura de un conjunto de ámbitos (un ítem del programa), o null sin pasos medidos. */
    public static function cobertura(array $registros, array $ambitos, int $minPaso = 10): ?array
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
                if (!in_array(self::ambito((string) $k), $ambitos, true)) {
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
            'debiles' => array_slice($debiles, 0, 2),
        ];
    }

    /**
     * Cada ítem del programa con su cobertura (null si no tiene ámbitos o
     * sus ámbitos no se midieron en el periodo).
     */
    public static function cruzar(array $items, array $registros, int $minPaso = 10): array
    {
        return array_map(static function (array $it) use ($registros, $minPaso): array {
            $it['cobertura'] = self::cobertura($registros, $it['evidencia'], $minPaso);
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
        return $f;
    }

    /** null si quedó guardado, o el error. $id 0 = nuevo. */
    public static function guardar(int $courseId, int $id, string $tipo, string $codigo, string $unidad, string $texto, array $evidencia): ?string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto));
        if ($texto === '') {
            return 'Falta el texto.';
        }
        if (!isset(self::TIPOS[$tipo])) {
            return 'Tipo desconocido.';
        }
        $ev = json_encode(array_values(array_intersect(array_keys(self::AMBITOS), $evidencia)));
        $pdo = Db::get();
        if ($id > 0) {
            $pdo->prepare('UPDATE course_programa SET tipo = ?, codigo = ?, unidad = ?, texto = ?, evidencia = ? WHERE id = ? AND course_id = ?')
                ->execute([$tipo, mb_substr(trim($codigo), 0, 20), mb_substr(trim($unidad), 0, 120), mb_substr($texto, 0, 1000), $ev, $id, $courseId]);
            return null;
        }
        $stmt = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) + 1 FROM course_programa WHERE course_id = ?');
        $stmt->execute([$courseId]);
        $orden = (int) $stmt->fetchColumn();
        $stmt->closeCursor();   // ver Db::get: lectura abierta + escritura = "database is locked"
        $pdo->prepare('INSERT INTO course_programa (course_id, tipo, codigo, unidad, texto, evidencia, orden) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$courseId, $tipo, mb_substr(trim($codigo), 0, 20), mb_substr(trim($unidad), 0, 120), mb_substr($texto, 0, 1000), $ev, $orden]);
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
