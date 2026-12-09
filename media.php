<?php
// media.php — entrega audio, foto y voces de un mensaje (con soporte de Range para iPhone)
// Antes de la fecha de apertura no entrega nada, salvo al panel de admin o al link privado de gestión.
require_once __DIR__ . '/lib.php';

$tipo = isset($_GET['t']) ? $_GET['t'] : 'audio';
$privado = false;

if (isset($_GET['g'])) {
    // Link privado de gestión: puede escuchar todo, incluso lo oculto o lo que todavía no se abrió
    $row = F_GESTION ? find_by_token('gtoken', $_GET['g']) : null;
    $privado = $row ? true : false;
} else {
    $row = find_by_code(isset($_GET['c']) ? $_GET['c'] : '');
    if ($row && admin_logged_by_cookie()) $privado = true;
}

if (!$row || !in_array($tipo, array('audio', 'foto', 'aporte'), true)) {
    http_response_code(404);
    exit;
}
if (!$privado && !can_play($row)) {
    http_response_code(404);
    exit;
}

$file = '';
if ($tipo === 'aporte') {
    $id = isset($_GET['i']) ? (int)$_GET['i'] : 0;
    $st = db()->prepare('SELECT * FROM aportes WHERE id = ? AND mensaje_id = ?');
    $st->execute(array($id, $row['id']));
    $ap = $st->fetch();
    if (!$ap) {
        http_response_code(404);
        exit;
    }
    // Quien abre el link público solo escucha las voces familiares visibles, nunca las respuestas
    if (!$privado && ($ap['tipo'] !== 'aporte' || (int)$ap['visible'] !== 1)) {
        http_response_code(404);
        exit;
    }
    $file = $ap['audio_file'];
} else {
    $file = $tipo === 'audio' ? $row['audio_file'] : $row['foto_file'];
}
if ($file === '' || $file === null) {
    http_response_code(404);
    exit;
}
$path = UPLOAD_DIR . '/' . basename($file);
if (!is_file($path)) {
    http_response_code(404);
    exit;
}

$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$types = array(
    'mp3' => 'audio/mpeg',
    'm4a' => 'audio/mp4',
    'mp4' => 'audio/mp4',
    'aac' => 'audio/aac',
    'wav' => 'audio/wav',
    'webm' => 'audio/webm',
    'ogg' => 'audio/ogg',
    'oga' => 'audio/ogg',
    'opus' => 'audio/ogg',
    'jpg' => 'image/jpeg',
);
$ctype = isset($types[$ext]) ? $types[$ext] : 'application/octet-stream';

$size = filesize($path);
$start = 0;
$end = $size - 1;

while (ob_get_level() > 0) {
    ob_end_clean();
}
@set_time_limit(0);

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-cache');
header('Accept-Ranges: bytes');
header('Content-Type: ' . $ctype);

if (!empty($_GET['dl'])) {
    $base = preg_replace('/[^A-Za-z0-9_-]+/', '-', $row['de_nombre']);
    $base = trim($base, '-');
    if ($base === '') $base = 'mensaje';
    header('Content-Disposition: attachment; filename="mensaje-' . $base . '.' . $ext . '"');
}

if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $m)) {
    if ($m[1] === '' && $m[2] !== '') {
        $start = max(0, $size - (int)$m[2]);
    } else {
        if ($m[1] !== '') $start = (int)$m[1];
        if ($m[2] !== '') $end = min((int)$m[2], $size - 1);
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    http_response_code(206);
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}

$length = $end - $start + 1;
header('Content-Length: ' . $length);

if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
    exit;
}

$fh = fopen($path, 'rb');
if ($fh === false) {
    exit;
}
fseek($fh, $start);
$left = $length;
while ($left > 0 && !feof($fh)) {
    $chunk = fread($fh, min(8192, $left));
    if ($chunk === false || $chunk === '') break;
    echo $chunk;
    $left -= strlen($chunk);
    flush();
}
fclose($fh);
