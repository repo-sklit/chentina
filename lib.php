<?php
// lib.php — funciones comunes del sistema de cuadros con voz
// Compatible con PHP 7.3 o superior.

require_once __DIR__ . '/config.php';
date_default_timezone_set('America/Argentina/Buenos_Aires');

// ---------- Base de datos ----------
function db() {
    static $pdo = null;
    if ($pdo === null) {
        if (defined('DB_DSN') && DB_DSN) {
            $dsn = DB_DSN;
        } else {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        }
        $pdo = new PDO($dsn, DB_USER, DB_PASS, array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ));
    }
    return $pdo;
}

// ---------- Utilidades ----------
function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cut($s, $n) {
    $s = (string)$s;
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $n, 'UTF-8');
    }
    return substr($s, 0, $n);
}

function https_on() {
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') return true;
    return false;
}

function fmt_date($mysqlDate) {
    if (!$mysqlDate) return '';
    $t = strtotime($mysqlDate);
    return $t ? date('d/m/Y', $t) : '';
}

// ---------- Mensajes ----------
function gen_code($len = 12) {
    // Sin letras ni números que se confunden (0/o, 1/l/i)
    $chars = 'abcdefghjkmnpqrstuvwxyz23456789';
    $max = strlen($chars) - 1;
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $chars[random_int(0, $max)];
    }
    return $out;
}

function valid_code($code) {
    return is_string($code) && preg_match('/^[a-z0-9]{8,32}$/', $code) === 1;
}

function find_by_code($code) {
    if (!valid_code($code)) return null;
    $st = db()->prepare('SELECT * FROM mensajes WHERE code = ?');
    $st->execute(array($code));
    $row = $st->fetch();
    return $row ? $row : null;
}

function is_available($row) {
    if (!$row) return false;
    if ((int)$row['activo'] !== 1) return false;
    if (!empty($row['expira']) && strtotime($row['expira']) < time()) return false;
    return true;
}

function msg_status($row) {
    if ((int)$row['activo'] !== 1) return 'Desactivado';
    if (!empty($row['expira']) && strtotime($row['expira']) < time()) return 'Vencido';
    return 'Activo';
}

function msg_url($code) {
    return rtrim(BASE_URL, '/') . '/m/' . $code;
}

function delete_files($row) {
    foreach (array('audio_file', 'foto_file') as $k) {
        if (!empty($row[$k])) {
            $p = UPLOAD_DIR . '/' . basename($row[$k]);
            if (is_file($p)) @unlink($p);
        }
    }
    // También las respuestas y voces familiares de ese mensaje
    if (isset($row['id'])) {
        $st = db()->prepare('SELECT audio_file FROM aportes WHERE mensaje_id = ?');
        $st->execute(array($row['id']));
        foreach ($st->fetchAll() as $a) {
            $p = UPLOAD_DIR . '/' . basename($a['audio_file']);
            if (is_file($p)) @unlink($p);
        }
        $dl = db()->prepare('DELETE FROM aportes WHERE mensaje_id = ?');
        $dl->execute(array($row['id']));
    }
}

function delete_stored_file($name) {
    if ($name !== '' && $name !== null) {
        $p = UPLOAD_DIR . '/' . basename($name);
        if (is_file($p)) @unlink($p);
    }
}

// ---------- Fecha de apertura, tokens y links (versión 2) ----------
function find_by_token($col, $token) {
    if ($col !== 'ktoken' && $col !== 'gtoken') return null;
    if (!valid_code($token)) return null;
    $st = db()->prepare('SELECT * FROM mensajes WHERE ' . $col . ' = ?');
    $st->execute(array($token));
    $row = $st->fetch();
    return $row ? $row : null;
}

function is_open($row) {
    if (!F_APERTURA) return true;
    if (empty($row['abre'])) return true;
    return strtotime($row['abre']) <= time();
}

// Se puede escuchar: activo, no vencido y ya pasó la fecha de apertura
function can_play($row) {
    return is_available($row) && is_open($row);
}

function seconds_to_open($row) {
    if (empty($row['abre'])) return 0;
    return max(0, strtotime($row['abre']) - time());
}

function collab_url($token) {
    return rtrim(BASE_URL, '/') . '/a/' . $token;
}

function manage_url($token) {
    return rtrim(BASE_URL, '/') . '/g/' . $token;
}

function whatsapp_url($texto) {
    if (!defined('WHATSAPP_NUMERO') || WHATSAPP_NUMERO === '') return '';
    return 'https://wa.me/' . preg_replace('/\D+/', '', WHATSAPP_NUMERO) . '?text=' . rawurlencode($texto);
}

function fmt_long_date($mysqlDate) {
    if (!$mysqlDate) return '';
    $t = strtotime($mysqlDate);
    if (!$t) return '';
    $meses = array('enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre');
    return (int)date('j', $t) . ' de ' . $meses[(int)date('n', $t) - 1] . ' de ' . date('Y', $t);
}

function aportes_de($mensajeId, $tipo, $soloVisibles) {
    $sql = 'SELECT * FROM aportes WHERE mensaje_id = ? AND tipo = ?' . ($soloVisibles ? ' AND visible = 1' : '') . ' ORDER BY id ASC';
    $st = db()->prepare($sql);
    $st->execute(array($mensajeId, $tipo));
    return $st->fetchAll();
}

function contar_aportes($mensajeId, $tipo) {
    $st = db()->prepare('SELECT COUNT(*) AS n FROM aportes WHERE mensaje_id = ? AND tipo = ?');
    $st->execute(array($mensajeId, $tipo));
    $r = $st->fetch();
    return $r ? (int)$r['n'] : 0;
}

function a_quien($row) {
    return $row['destinatario'] !== '' ? $row['destinatario'] : '';
}

// ---------- Avisos por email ----------
function send_mail($to, $subject, $body) {
    if (!F_AVISO) return false;
    $to = trim((string)$to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $from = (string)MAIL_FROM;
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) return false;
    $subject = preg_replace('/[\r\n]+/', ' ', $subject);
    $headers = 'From: ' . brand_name_mail() . ' <' . $from . ">\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n";
    $enc = function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n") : $subject;
    return @mail($to, $enc, $body, $headers);
}

function brand_name_mail() {
    $n = preg_replace('/[^\p{L}\p{N} .\-]+/u', '', (string)BRAND_NAME);
    $n = trim($n);
    return $n !== '' ? $n : 'Avisos';
}

// ---------- Panel: ¿hay una sesión de admin? (para que tus pruebas no cuenten como escuchas) ----------
function admin_logged_by_cookie() {
    if (!isset($_COOKIE['cuadros_admin'])) return false;
    session_boot();
    return is_logged();
}

function json_out($arr, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($arr);
    exit;
}

// ---------- Sesión y seguridad del panel ----------
function session_boot() {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('cuadros_admin');
    session_set_cookie_params(array(
        'lifetime' => 0,
        'path' => '/',
        'secure' => https_on(),
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    session_start();
}

function is_logged() {
    return !empty($_SESSION['admin']) && $_SESSION['admin'] === true;
}

function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check() {
    $sent = isset($_POST['csrf']) ? (string)$_POST['csrf'] : '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(400);
        exit('Solicitud inválida. Volvé al panel y probá de nuevo.');
    }
}

// ---------- Subidas ----------
function upload_error_text($code) {
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'El archivo es más grande de lo que permite el hosting. Probá con uno más liviano.';
        case UPLOAD_ERR_PARTIAL:
            return 'La subida se cortó. Probá de nuevo.';
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
            return 'El servidor no pudo guardar el archivo (carpeta temporal).';
        default:
            return 'Error al subir el archivo (código ' . (int)$code . ').';
    }
}

// $voz = true: audio grabado desde el celular de otra persona (acepta también webm / ogg y usa MAX_REPLY_MB)
function save_audio($f, $voz = false) {
    if (!$f || !isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
        throw new Exception('Falta el archivo de audio.');
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new Exception(upload_error_text($f['error']));
    }
    $maxMb = $voz ? MAX_REPLY_MB : MAX_AUDIO_MB;
    if ($f['size'] > $maxMb * 1024 * 1024) {
        throw new Exception('El audio supera los ' . $maxMb . ' MB.');
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    $allowed = $voz ? array('mp3', 'm4a', 'aac', 'wav', 'mp4', 'webm', 'ogg', 'oga', 'opus') : array('mp3', 'm4a', 'aac', 'wav');
    if (!in_array($ext, $allowed, true)) {
        throw new Exception($voz
            ? 'Formato de audio no soportado.'
            : 'Formato no soportado. Usá mp3, m4a, aac o wav. Si es un audio de WhatsApp (.opus u .ogg), convertilo a mp3 antes de subirlo.');
    }
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $fi ? finfo_file($fi, $f['tmp_name']) : '';
        if ($fi) finfo_close($fi);
        $okMime = ($mime === '' || strpos($mime, 'audio/') === 0 || $mime === 'video/mp4' || $mime === 'application/octet-stream');
        if ($voz && !$okMime) {
            $okMime = in_array($mime, array('video/webm', 'application/ogg', 'video/ogg'), true);
        }
        if (!$okMime) {
            throw new Exception('El archivo no parece ser un audio válido.');
        }
    }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        throw new Exception('No se pudo guardar el audio. Revisá los permisos de la carpeta uploads.');
    }
    return $name;
}

function process_photo($f) {
    if (!$f || !isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new Exception(upload_error_text($f['error']));
    }
    if ($f['size'] > MAX_PHOTO_MB * 1024 * 1024) {
        throw new Exception('La foto supera los ' . MAX_PHOTO_MB . ' MB.');
    }
    $info = @getimagesize($f['tmp_name']);
    if (!$info) {
        throw new Exception('La foto no es una imagen válida.');
    }
    $type = $info[2];
    $webp = defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : -1;
    if (!in_array($type, array(IMAGETYPE_JPEG, IMAGETYPE_PNG, $webp), true)) {
        throw new Exception('La foto tiene que ser JPG, PNG o WEBP.');
    }
    $name = bin2hex(random_bytes(16)) . '.jpg';
    $dest = UPLOAD_DIR . '/' . $name;

    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
        $img = @imagecreatefromstring(file_get_contents($f['tmp_name']));
        if (!$img) {
            throw new Exception('No se pudo leer la foto. Probá con otra.');
        }
        // Respetar la orientación del celular
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data') && function_exists('imagerotate')) {
            $ex = @exif_read_data($f['tmp_name']);
            $o = isset($ex['Orientation']) ? (int)$ex['Orientation'] : 1;
            if ($o === 3) $img = imagerotate($img, 180, 0);
            elseif ($o === 6) $img = imagerotate($img, -90, 0);
            elseif ($o === 8) $img = imagerotate($img, 90, 0);
        }
        $w = imagesx($img);
        $hh = imagesy($img);
        $max = 1400;
        $scale = min(1, $max / max($w, $hh));
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($hh * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        $white = imagecolorallocate($out, 255, 255, 255);
        imagefilledrectangle($out, 0, 0, $nw, $nh, $white);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $hh);
        $ok = imagejpeg($out, $dest, 82);
        imagedestroy($img);
        imagedestroy($out);
        if (!$ok) {
            throw new Exception('No se pudo guardar la foto.');
        }
        return $name;
    }

    // Sin GD: se guarda tal cual (solo JPG)
    if ($type !== IMAGETYPE_JPEG) {
        throw new Exception('Este servidor solo acepta fotos JPG.');
    }
    if (!move_uploaded_file($f['tmp_name'], $dest)) {
        throw new Exception('No se pudo guardar la foto.');
    }
    return $name;
}
