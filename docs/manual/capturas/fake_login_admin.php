<?php
// SOLO PARA CAPTURAS: abre la sesión de la docente como admin/login.php, sin
// contraseña, y redirige a admin/<to>.
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
$to = (string) ($_GET['to'] ?? 'dashboard.php');
if (!preg_match('/^[A-Za-z0-9_\/]+\.php(\?[A-Za-z0-9_=&%.\-]*)?(#[a-z0-9\-]+)?$/', $to)) {
    http_response_code(400);
    exit('to inválido');
}
Auth::startSession();
session_regenerate_id(true);
$_SESSION['admin_user_id'] = (int) ($_GET['uid'] ?? 0);
header('Location: admin/' . $to);
