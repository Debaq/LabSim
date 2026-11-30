<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

/**
 * Historial de informes (ABR/EOA/VEMP/electrococleo) del alumno logueado --
 * una fila por atención+tipo, más reciente primero. Mismo alcance que
 * my_attendances.php pero para `reports` en vez de `attendances`: el
 * cliente (o el futuro portal web) usa esto para listar "mis informes" y
 * arma la URL de descarga como /api/report_pdf.php?id=<id>.
 */

$user = Auth::requireUser();
$pdo = Db::get();

// Las fechas salen de idx_reports_fechas: en la fila van después de data
// (un ABR pesa ~350 KB) y leerlas de ahí recorre cada informe entero, lento
// con la base fría (2026-11-30). Por eso no trae created_at, que no está en
// el índice. Ningún cliente llama hoy a este endpoint (la app usa
// my_report.php); queda liviano por si se usa.
$filas = null;
foreach ([' INDEXED BY idx_reports_fechas', ''] as $indice) {
    try {
        $stmt = $pdo->prepare(
            "SELECT r.id, r.tipo, r.updated_at,
                    a.id AS attendance_id, a.estado,
                    ap.id AS appointment_id, ap.fecha, ap.nombre, ap.apellido, ap.procedimiento
             FROM attendances a
             JOIN reports r{$indice} ON r.attendance_id = a.id
             JOIN appointments ap ON ap.id = a.appointment_id
             WHERE a.student_id = ?
             ORDER BY r.updated_at DESC"
        );
        $stmt->execute([$user['id']]);
        $filas = $stmt->fetchAll();
        break;
    } catch (PDOException $e) {
        // sin el índice (falta "Aplicar schema.sql"): de la fila
    }
}

Response::json(['reports' => $filas ?? []]);
