<?php

declare(strict_types=1);

/**
 * La verdad del generador de cada curva de un informe (tabla report_verdad):
 * con ella se corrige el marcaje y el umbral fuera del OSCE (AbrTecnica).
 * Nunca se devuelve a la app ni al alumno.
 */
final class ReportVerdad
{
    /** Correlación mínima entre el trazo regenerado y el guardado para usar una verdad recalculada. */
    public const R_MIN = 0.9;

    /**
     * Guarda la que manda la app al subir el informe, MEZCLADA con la que ya
     * había: al retomar una atención la app solo conoce la verdad de las
     * curvas que registró desde entonces. Si falta la tabla, no pasa nada.
     */
    public static function guardarDeApp(PDO $pdo, int $reportId, array $verdad): void
    {
        try {
            $stmt = $pdo->prepare('SELECT verdad FROM report_verdad WHERE report_id = ?');
            $stmt->execute([$reportId]);
            $antes = json_decode((string) $stmt->fetchColumn(), true);
            $stmt->closeCursor();   // ver Db::get: una lectura abierta hace fallar la escritura que sigue
            if (is_array($antes)) {
                $verdad = array_replace($antes, $verdad);
            }
            $pdo->prepare(
                "INSERT INTO report_verdad (report_id, verdad, origen, updated_at) VALUES (?, ?, 'app', CURRENT_TIMESTAMP)
                 ON CONFLICT(report_id) DO UPDATE SET verdad = excluded.verdad, origen = 'app', updated_at = CURRENT_TIMESTAMP"
            )->execute([$reportId, json_encode($verdad, JSON_UNESCAPED_UNICODE)]);
        } catch (PDOException $e) {
            error_log('[ReportVerdad] no se pudo guardar: ' . $e->getMessage());
        }
    }

    /**
     * Solo las curvas que se pueden usar: las de la app, y las recalculadas
     * cuyo trazo regenerado reproduce el guardado (r >= R_MIN).
     *
     * @return array{curvas: array<string,array>, sin_verificar: int, origen: string}
     */
    public static function utilizable(?array $verdad, string $origen): array
    {
        $out = [];
        $malas = 0;
        foreach ($verdad ?? [] as $curva => $v) {
            if (!is_array($v)) {
                continue;
            }
            if ($origen === 'recalculada' && (float) ($v['r'] ?? 0) < self::R_MIN) {
                $malas++;
                continue;
            }
            $out[(string) $curva] = $v;
        }
        return ['curvas' => $out, 'sin_verificar' => $malas, 'origen' => $origen];
    }
}
