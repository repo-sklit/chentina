<?php
// responder.php — recibe la respuesta de voz de quien recibió el regalo
require_once __DIR__ . '/lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(array('ok' => false, 'error' => 'Método no permitido.'), 405);
}
if (!F_RESPUESTA) {
    json_out(array('ok' => false, 'error' => 'Las respuestas están desactivadas.'), 403);
}
if (!empty($_POST['web'])) {
    // Campo trampa para robots: respondemos "ok" sin guardar nada
    json_out(array('ok' => true));
}

$row = find_by_code(isset($_POST['c']) ? $_POST['c'] : '');
if (!$row || !can_play($row)) {
    json_out(array('ok' => false, 'error' => 'Este mensaje no está disponible.'), 404);
}
if (contar_aportes($row['id'], 'respuesta') >= MAX_RESPUESTAS) {
    json_out(array('ok' => false, 'error' => 'Ya se recibieron todas las respuestas posibles para este mensaje.'), 429);
}

$file = '';
try {
    $file = save_audio(isset($_FILES['audio']) ? $_FILES['audio'] : null, true);
    $autor = cut(trim(isset($_POST['nombre']) ? $_POST['nombre'] : ''), 80);
    if ($autor === '') $autor = a_quien($row) !== '' ? a_quien($row) : 'Respuesta';
    $st = db()->prepare('INSERT INTO aportes (mensaje_id, tipo, autor, audio_file, creado, visible) VALUES (?,?,?,?,?,1)');
    $st->execute(array($row['id'], 'respuesta', $autor, $file, date('Y-m-d H:i:s')));

    if ($row['aviso_email'] !== '') {
        $body = $autor . ' te respondió con su voz.' . "\n\n"
            . (F_GESTION && $row['gtoken'] !== '' ? 'Escuchala acá (link privado):' . "\n" . manage_url($row['gtoken']) . "\n" : 'Escribinos y te la hacemos llegar.' . "\n")
            . "\n" . '— ' . BRAND_NAME;
        send_mail($row['aviso_email'], $autor . ' te respondió con su voz', $body);
    }
    json_out(array('ok' => true));
} catch (Exception $e) {
    if ($file !== '') delete_stored_file($file);
    json_out(array('ok' => false, 'error' => $e->getMessage()), 400);
}
