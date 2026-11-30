<?php

declare(strict_types=1);

require_once __DIR__ . '/InformeCierre.php';
require_once __DIR__ . '/ProgramaCurso.php';
require_once __DIR__ . '/EquiposTecnica.php';

/**
 * El texto fijo del informe de cierre: el resumen y los hallazgos armados
 * con las cifras de InformeCierre::calcular. Es lo que sale sin IA (sin
 * api_key, sin red o si el modelo falla) y la base que la IA reescribe
 * (docs/plan_informe_cierre.md, decisión 4).
 *
 * Cada afirmación depende de una cifra: si los datos de otro curso dicen
 * otra cosa, la frase cambia. Nada de lo que no sale de los registros
 * (tiempo docente, percepción de los estudiantes).
 *
 * Texto plano; '**...**' marca el título de cada hallazgo.
 */
final class InformeCierreTexto
{
    /**
     * ['resumen' => párrafo, 'hallazgos' => [['titulo' => ..., 'texto' => ...], ...]].
     */
    public static function fijo(array $inf, string $curso): array
    {
        if (($inf['n'] ?? 0) === 0) {
            return ['resumen' => 'El curso no tiene atenciones cerradas en el periodo.', 'hallazgos' => []];
        }
        $ev = $inf['evolucion'];
        $resumen = sprintf(
            '%s, %d estudiantes de %s atendieron %d pacientes simulados en LabSim, en %d atenciones. '
            . 'Cada atención quedó registrada acción por acción y se comparó con la técnica esperada.',
            self::periodo($inf), $inf['n_estudiantes'], $curso, $inf['n_pacientes'], $inf['n']
        );
        if ($inf['n_pacientes'] > 2 * InformeCierre::BORDE && $ev['pasos'][0] !== null && $ev['pasos'][1] !== null) {
            $d = $ev['pasos'][1] - $ev['pasos'][0];
            if ($d >= 5) {
                $resumen .= sprintf(' Los casos fueron cada vez más exigentes: de %d pasos evaluados por atención en los primeros pacientes a %d en los últimos.',
                    $ev['pasos'][0], $ev['pasos'][1]);
            } elseif ($d <= -5) {
                $resumen .= sprintf(' Los últimos casos pedían menos que los primeros: de %d a %d pasos evaluados por atención.', $ev['pasos'][0], $ev['pasos'][1]);
            } else {
                $resumen .= sprintf(' Los casos pidieron un número parecido de pasos durante todo el periodo (%d al inicio, %d al final).', $ev['pasos'][0], $ev['pasos'][1]);
            }
        }
        $ext = ProgramaCurso::extremos($inf['programa'] ?? []);
        if ($ext !== null && $ext['alto'] !== null) {
            $resumen .= sprintf(' De lo que pide el programa de la asignatura y LabSim mide, el logro fue de %d %% en %s a %d %% en %s.',
                $ext['bajo']['cobertura']['pct'], ProgramaCurso::nombreAmbitos($ext['bajo']['ambitos'], $ext['bajo']['examenes']),
                $ext['alto']['cobertura']['pct'], ProgramaCurso::nombreAmbitos($ext['alto']['ambitos'], $ext['alto']['examenes']));
        }
        $h = array_values(array_filter([
            self::procedimiento($inf['kpis']),
            self::examenes($inf),
            self::programa($ext),
            self::mejoraron($inf),
            self::lugar($inf),
        ]));
        return ['resumen' => $resumen, 'hallazgos' => $h];
    }

    /** "Durante el segundo semestre de 2026" o "Entre el 4 sep y el 27 nov de 2026". */
    public static function periodo(array $inf): string
    {
        $d = $inf['desde'];
        $h = $inf['hasta'];
        $sem = static function (string $f): string { return (int) substr($f, 5, 2) <= 7 ? 'primer' : 'segundo'; };
        if (substr($d, 0, 4) === substr($h, 0, 4) && $sem($d) === $sem($h)) {
            return sprintf('Durante el %s semestre de %s', $sem($h), substr($h, 0, 4));
        }
        return sprintf('Entre el %s de %s y el %s de %s', InformeCierre::fechaTxt($d), substr($d, 0, 4), InformeCierre::fechaTxt($h), substr($h, 0, 4));
    }

    /** "Cierre del segundo semestre 2026". */
    public static function titulo(array $inf): string
    {
        if (($inf['n'] ?? 0) === 0) {
            return 'Cierre del curso';
        }
        $p = self::periodo($inf);
        return strpos($p, 'Durante el ') === 0 ? 'Cierre del ' . str_replace(' de ', ' ', substr($p, strlen('Durante el '))) : 'Cierre del curso';
    }

    /** Llegan al umbral pero no lo confirman (o sí lo confirman). */
    private static function procedimiento(array $k): ?array
    {
        if ($k['a_5db'] === null || $k['verificacion'] === null) {
            return null;
        }
        $dur = $k['duracion_mediana'] !== null
            ? sprintf(', y el tono duró típicamente %s s', InformeCierre::dec((float) $k['duracion_mediana'], 2)) . ($k['duracion_mediana'] < 1 ? ' en vez de 1 a 2 s' : '')
            : '';
        if ($k['a_5db'] - $k['verificacion'] >= 25) {
            return ['titulo' => 'El resultado final se ve bien; lo que falla está en el procedimiento.',
                'texto' => sprintf('El %d %% de los umbrales quedó a ±5 dB del real, pero solo el %d %% se confirmó con 2 respuestas de 3%s. '
                    . 'Un práctico que revisa solo el audiograma terminado no ve estos errores.', $k['a_5db'], $k['verificacion'], $dur)];
        }
        return ['titulo' => 'Umbrales y procedimiento van de la mano.',
            'texto' => sprintf('El %d %% de los umbrales quedó a ±5 dB del real y el %d %% se confirmó con 2 respuestas de 3%s.', $k['a_5db'], $k['verificacion'], $dur)];
    }

    /** Qué examen anda bien y cuál es el débil. */
    private static function examenes(array $inf): ?array
    {
        $ex = [];
        foreach (array_diff(InformeCierre::EXAMENES, ['ficha']) as $x) {
            if ($inf['examenes'][$x] !== null && $inf['examenes_n'][$x] > 0) {
                $ex[$x] = $inf['examenes'][$x];
            }
        }
        if (count($ex) < 2) {
            return null;
        }
        arsort($ex);
        $fmt = static function (array $xs) use ($ex): string {
            $p = array_map(static function ($x) use ($ex) { return InformeCierre::exMin($x) . ' ' . $ex[$x] . ' %'; }, $xs);
            return count($p) > 1 ? implode(', ', array_slice($p, 0, -1)) . ' y ' . end($p) : $p[0];
        };
        $bien = array_keys(array_filter($ex, static function ($v) { return $v >= 80; }));
        $debil = array_keys($ex);
        $peor = array_slice($debil, -2);
        $peorTxt = count($peor) === 2 && $ex[$peor[0]] < 80
            ? sprintf('La parte débil es %s (%d %%), seguida de %s (%d %%).', InformeCierre::exMin($peor[1]), $ex[$peor[1]], InformeCierre::exMin($peor[0]), $ex[$peor[0]])
            : sprintf('La parte más baja es %s (%d %%).', InformeCierre::exMin($peor[count($peor) - 1]), $ex[$peor[count($peor) - 1]]);
        if ($bien && count($bien) < count($ex)) {
            return ['titulo' => count($bien) === 1 ? 'Un examen se hace bien; los demás cuestan más.' : 'Hay exámenes que se hacen bien y otros que cuestan.',
                'texto' => 'Sobre 80 %: ' . $fmt($bien) . '. ' . $peorTxt];
        }
        if ($bien) {
            return ['titulo' => 'Todos los exámenes quedan sobre 80 %.', 'texto' => ucfirst($fmt(array_keys($ex))) . '.'];
        }
        return ['titulo' => 'Ningún examen llega a 80 %.', 'texto' => ucfirst($fmt(array_keys($ex))) . '. ' . $peorTxt];
    }

    /**
     * El programa de la asignatura: lo más bajo y lo más alto de lo que
     * LabSim mide, con los ítems que respaldan (ProgramaCurso::extremos).
     */
    private static function programa(?array $ext): ?array
    {
        if ($ext === null) {
            return null;
        }
        $parte = static function (array $g): string {
            $c = $g['cobertura'];
            return sprintf('%s (%s, %d %%', ProgramaCurso::listaItems($g['items']), ProgramaCurso::nombreAmbitos($g['ambitos'], $g['examenes']), $c['pct'])
                . ($c['estudiantes'][2] > 1 ? sprintf('; entre %d y %d %% por estudiante)', $c['estudiantes'][0], $c['estudiantes'][1]) : ')');
        };
        [$bajo, $alto] = [$ext['bajo'], $ext['alto']];
        if ($alto === null) {
            return ['titulo' => 'Del programa, LabSim respalda una sola parte.',
                'texto' => 'Lo que LabSim mide del programa de la asignatura es ' . $parte($bajo) . '. Lo demás del programa no se mide en LabSim.'];
        }
        $titulo = $alto['cobertura']['pct'] - $bajo['cobertura']['pct'] >= 15
            ? 'Del programa, lo que más cuesta es ' . ProgramaCurso::nombreAmbitos($bajo['ambitos'], $bajo['examenes']) . '.'
            : 'Los resultados del programa quedan parejos.';
        return ['titulo' => $titulo,
            'texto' => 'De lo que el programa de la asignatura pide y LabSim mide, lo más bajo fue ' . $parte($bajo) . ' y lo más alto, ' . $parte($alto) . '. '
                . 'Lo que el programa pide y LabSim no mide queda fuera de estas cifras.'];
    }

    /** ¿Mejoraron? Pasos comunes, confirmar el umbral y la duración del tono. */
    private static function mejoraron(array $inf): ?array
    {
        $ev = $inf['evolucion'];
        if ($inf['n_pacientes'] <= 2 * InformeCierre::BORDE || $ev['mov'] === null) {
            return null;
        }
        [$a, $b] = $ev['mismos'];
        $partes = [sprintf('En los pasos comunes a todos los pacientes el curso %s (%d %% en los tres primeros, %d %% en los tres últimos).', $ev['mov'], $a, $b)];
        [$va, $vb] = $ev['verif'];
        if ($va !== null && $vb !== null) {
            $partes[] = $vb - $va >= 5
                ? sprintf('Confirmar el umbral mejoró (%d %% al inicio, %d %% al final).', $va, $vb)
                : sprintf('Confirmar el umbral no mejoró (%d %% al inicio, %d %% al final).', $va, $vb);
        }
        if ($ev['dur'] !== null && $ev['dur'][0][0] !== $ev['dur'][1][0]) {
            [[$fa, $da], [$fb, $db]] = $ev['dur'];
            $verbo = $db < $da - 0.05 ? 'se acortó' : ($db > $da + 0.05 ? 'se alargó' : 'no cambió');
            $partes[] = sprintf('El tono %s (%s s el %s, %s s el %s).', $verbo, InformeCierre::dec((float) $da, 2), InformeCierre::fechaTxt($fa),
                InformeCierre::dec((float) $db, 2), InformeCierre::fechaTxt($fb));
        }
        $mejoro = $ev['mov'] === 'subió';
        $titulo = $mejoro ? '¿Mejoraron? En los pasos comunes, sí.' : '¿Mejoraron? En los pasos comunes, no lo suficiente como para notarse.';
        if (!$mejoro && ($va === null || $vb - $va < 5)) {
            $partes[] = 'Sugiere que estos errores no se corrigen solo con más práctica: hay que señalarlos de forma explícita.';
        }
        return ['titulo' => $titulo, 'texto' => implode(' ', $partes)];
    }

    /** Cada estudiante frente a sus compañeros en el mismo paciente. */
    private static function lugar(array $inf): ?array
    {
        if ($inf['con_tendencia'] === 0) {
            return null;
        }
        $e = $inf['estables'];
        $n = $inf['con_tendencia'];
        $txt = sprintf('Comparados con sus compañeros en el mismo paciente, %d de %d estudiantes cambiaron %d puntos o menos entre la primera y la segunda mitad del periodo.',
            $e, $n, InformeCierre::ESTABLE);
        return ['titulo' => 2 * $e > $n ? 'Cada estudiante mantuvo su lugar.' : 'Las posiciones dentro del curso se movieron.', 'texto' => $txt];
    }

    /**
     * Desde cuándo se midió cada cosa, sacado de los datos: la primera
     * atención con otoscopía, diapasones, tinnitumetría y duración del tono.
     * Lo que se midió desde el inicio no aparece. Si hay otoscopías de antes
     * del otoscopio de la app, se avisa desde cuándo se evalúa su técnica.
     *
     * @return array<string,string> [qué => Y-m-d]
     */
    public static function desdeCuando(array $inf): array
    {
        $out = [];
        $primero = $inf['pacientes'][0]['fecha'] ?? null;
        $buscar = static function (callable $f) use ($inf): ?string {
            foreach ($inf['pacientes'] as $p) {
                if ($f($p)) {
                    return $p['fecha'];
                }
            }
            return null;
        };
        $cosas = [
            'la otoscopía' => static function ($p) { return in_array('otoscopia', $p['examenes'], true); },
            'los diapasones' => static function ($p) { return in_array('acumetria', $p['examenes'], true); },
            'la tinnitumetría' => static function ($p) { return in_array('tinnitumetría', $p['exige'], true); },
            'la duración de cada tono' => static function ($p) { return $p['dur'] !== null; },
        ];
        foreach ($cosas as $que => $f) {
            $d = $buscar($f);
            if ($d !== null && $d !== $primero) {
                $out[$que] = $d;
            }
        }
        // Otoscopías del módulo anterior al otoscopio de la app: se evalúan
        // solo por el informe (OtoscopiaTecnica::soloInforme).
        $antes = $buscar(static function ($p) {
            return in_array('otoscopia', $p['examenes'], true) && $p['fecha'] < EquiposTecnica::OTOSCOPIO_DESDE;
        });
        if ($antes !== null && !isset($out['la otoscopía'])) {
            $out['la técnica del otoscopio (antes se evalúa por el informe)'] = EquiposTecnica::OTOSCOPIO_DESDE;
        }
        return $out;
    }
}
