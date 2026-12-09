<?php
// play.php — registra la primera escucha y avisa por email a quien regaló (una sola vez)
require_once __DIR__ . '/lib.php';

header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
$code = isset($_POST['c']) ? $_POST['c'] : '';
$row = find_by_code($code);
if (!$row || !can_play($row) || admin_logged_by_cookie()) {
    http_response_code(204);
    exit;
}

try {
    // La condición "escuchado IS NULL" hace que solo una escucha gane aunque lleguen dos a la vez
    $up = db()->prepare('UPDATE mensajes SET escuchado = ? WHERE id = ? AND escuchado IS NULL');
    $up->execute(array(date('Y-m-d H:i:s'), $row['id']));
    if ($up->rowCount() === 1 && $row['aviso_email'] !== '') {
        $para = a_quien($row);
        $quien = $para !== '' ? $para : 'Tu regalo';
        $body = $quien . ' escuchó tu mensaje por primera vez.' . "\n\n"
            . 'Fecha: ' . date('d/m/Y H:i') . "\n"
            . (F_GESTION && $row['gtoken'] !== '' ? "\n" . 'Tu link privado para ver respuestas y gestionar el mensaje:' . "\n" . manage_url($row['gtoken']) . "\n" : '')
            . "\n" . '— ' . BRAND_NAME;
        send_mail($row['aviso_email'], $quien . ' ya escuchó tu mensaje', $body);
    }
} catch (Exception $e) {
    // no rompe nada si falla el aviso
}
http_response_code(204);
