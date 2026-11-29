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
