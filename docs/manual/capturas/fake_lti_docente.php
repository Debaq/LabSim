<?php
// SOLO PARA CAPTURAS: hace de Moodle. Firma un launch LTI 1.1 de la DOCENTE
// sembrada (rol Instructor, clave labsim-demo) desde un curso de Moodle que
// todavía no está vinculado, y lo envía solo a lti/launch.php.
declare(strict_types=1);
require_once __DIR__ . '/../src/OAuth1.php';
$url = 'http://' . $_SERVER['HTTP_HOST'] . '/lti/launch.php';
$p = [
    'lti_message_type' => 'basic-lti-launch-request',
    'lti_version' => 'LTI-1p0',
    'resource_link_id' => 'labsim-actividad-2',
    'resource_link_title' => 'LabSim',
    'user_id' => 'moodle-9001',
    'roles' => 'Instructor',
    'lis_person_name_full' => 'Andrea Soto Vidal',
    'lis_person_contact_email_primary' => 'andrea.soto@ejemplo.cl',
    'context_id' => 'AUD302',
    'context_title' => 'Audiología Clínica II',
    'oauth_consumer_key' => 'labsim-docentes',
    'oauth_nonce' => bin2hex(random_bytes(12)),
    'oauth_signature_method' => 'HMAC-SHA1',
    'oauth_timestamp' => (string) time(),
    'oauth_version' => '1.0',
];
$p['oauth_signature'] = OAuth1::sign($p, 'POST', $url, 'secreto-docentes');
echo '<!doctype html><meta charset="utf-8"><form id="f" method="post" action="lti/launch.php">';
foreach ($p as $k => $v) {
    echo '<input type="hidden" name="' . htmlspecialchars($k) . '" value="' . htmlspecialchars($v) . '">';
}
echo '</form><script>document.getElementById("f").submit();</script>';
