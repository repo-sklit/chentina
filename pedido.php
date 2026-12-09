<?php
// pedido.php — recibe los pedidos del formulario de la página de venta (GitHub Pages u otra).
// Responde JSON. Solo acepta POST desde los orígenes de PEDIDOS_ORIGENES.
require_once __DIR__ . '/lib.php';

$origen = isset($_SERVER['HTTP_ORIGIN']) ? rtrim((string)$_SERVER['HTTP_ORIGIN'], '/') : '';
$permitidos = array_filter(array_map('trim', explode(',', (string)PEDIDOS_ORIGENES)));
$origenOk = ($origen !== '' && in_array($origen, $permitidos, true));

header('Vary: Origin');
if ($origenOk) {
    header('Access-Control-Allow-Origin: ' . $origen);
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Max-Age: 600');
}
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code($origenOk ? 204 : 403);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    json_out(array('ok' => false, 'error' => 'Método no permitido'), 405);
}
if (!$origenOk) {
    json_out(array('ok' => false, 'error' => 'Origen no autorizado'), 403);
}

$raw = file_get_contents('php://input');
if (strlen($raw) > 8000) {
    json_out(array('ok' => false, 'error' => 'Pedido demasiado largo'), 413);
}
$in = json_decode($raw, true);
if (!is_array($in)) {
    json_out(array('ok' => false, 'error' => 'Datos inválidos'), 400);
}
function campo($in, $k, $n) {
    return cut(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', isset($in[$k]) ? (string)$in[$k] : '')), $n);
}

// Trampa para robots: este campo tiene que venir vacío
if (campo($in, 'web', 100) !== '') {
    json_out(array('ok' => true, 'ref' => 0));
}

$modelo = campo($in, 'modelo', 20);
if (!in_array($modelo, array('astronauta', 'tele', 'consulta'), true)) $modelo = 'consulta';
$de = campo($in, 'de_nombre', 80);
$para = campo($in, 'destinatario', 80);
$ocasion = campo($in, 'ocasion', 40);
$conFoto = !empty($in['con_foto']) ? 1 : 0;
$wsp = preg_replace('/[^0-9+ ()\-]/', '', campo($in, 'whatsapp', 30));
$notas = campo($in, 'notas', 500);

if ($de === '' || strlen(preg_replace('/\D/', '', $wsp)) < 8) {
    json_out(array('ok' => false, 'error' => 'Faltan tu nombre o tu WhatsApp'), 422);
}

try {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    $iph = hash('sha256', $ip . '|' . DB_NAME);
    $st = db()->prepare('SELECT COUNT(*) FROM pedidos WHERE ip_hash = ? AND creado > ?');
    $st->execute(array($iph, date('Y-m-d H:i:s', time() - 3600)));
    if ((int)$st->fetchColumn() >= (int)PEDIDOS_POR_HORA) {
        json_out(array('ok' => false, 'error' => 'Demasiados pedidos seguidos. Escribinos por WhatsApp.'), 429);
    }
    $ins = db()->prepare('INSERT INTO pedidos (creado, modelo, de_nombre, destinatario, ocasion, con_foto, whatsapp, notas, ip_hash, estado) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $ins->execute(array(date('Y-m-d H:i:s'), $modelo, $de, $para, $ocasion, $conFoto, $wsp, $notas, $iph, 'nuevo'));
    $ref = (int)db()->lastInsertId();
} catch (Exception $e) {
    json_out(array('ok' => false, 'error' => 'No se pudo guardar el pedido'), 500);
}

if (defined('PEDIDOS_EMAIL') && PEDIDOS_EMAIL !== '') {
    $body = "Pedido web #" . $ref . "\n\nModelo: " . $modelo . "\nDe: " . $de . "\nPara: " . $para
        . "\nOcasión: " . $ocasion . "\nFoto: " . ($conFoto ? 'sí' : 'no') . "\nWhatsApp: " . $wsp
        . "\nNotas: " . $notas . "\n\nPanel: " . rtrim(BASE_URL, '/') . "/admin/";
    send_mail(PEDIDOS_EMAIL, 'Pedido web #' . $ref . ' de ' . $de, $body);
}

json_out(array('ok' => true, 'ref' => $ref));
