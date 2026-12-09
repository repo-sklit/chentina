<?php
// aporte.php — link de colaboración: otras personas suman su voz al regalo
require_once __DIR__ . '/ui.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$token = isset($_REQUEST['k']) ? $_REQUEST['k'] : '';
$row = F_FAMILIAR ? find_by_token('ktoken', $token) : null;

// ---------- Recibir el audio ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST['web'])) json_out(array('ok' => true));
    if (!$row || !is_available($row)) {
        json_out(array('ok' => false, 'error' => 'Este link ya no está disponible.'), 404);
    }
    if (contar_aportes($row['id'], 'aporte') >= MAX_APORTES) {
        json_out(array('ok' => false, 'error' => 'Ya se sumaron todas las voces posibles a este regalo.'), 429);
    }
    $file = '';
    try {
        $autor = cut(trim(isset($_POST['nombre']) ? $_POST['nombre'] : ''), 80);
        if ($autor === '') {
            throw new Exception('Escribí tu nombre para que se sepa quién habla.');
        }
        $file = save_audio(isset($_FILES['audio']) ? $_FILES['audio'] : null, true);
        $st = db()->prepare('INSERT INTO aportes (mensaje_id, tipo, autor, audio_file, creado, visible) VALUES (?,?,?,?,?,1)');
        $st->execute(array($row['id'], 'aporte', $autor, $file, date('Y-m-d H:i:s')));
        if ($row['aviso_email'] !== '') {
            $body = $autor . ' sumó su voz al regalo.' . "\n\n"
                . (F_GESTION && $row['gtoken'] !== '' ? 'Podés escucharla y decidir si se muestra, en tu link privado:' . "\n" . manage_url($row['gtoken']) . "\n" : '')
                . "\n" . '— ' . BRAND_NAME;
            send_mail($row['aviso_email'], $autor . ' sumó su voz al regalo', $body);
        }
        json_out(array('ok' => true));
    } catch (Exception $e) {
        if ($file !== '') delete_stored_file($file);
        json_out(array('ok' => false, 'error' => $e->getMessage()), 400);
    }
}

// ---------- Página ----------
if (!$row || !is_available($row)) {
    http_response_code(404);
    public_head('Link no disponible');
    echo '<div class="wrap"><p class="kicker">Sumá tu voz</p><h1>Este link ya no está disponible.</h1>';
    echo '<p class="msg">Pedile a quien te lo mandó que te pase el link de nuevo.</p>';
    echo '<div class="foot"><div class="small">' . h(BRAND_NAME) . '</div></div></div></body></html>';
    exit;
}

$para = a_quien($row);
public_head('Sumá tu voz al regalo');
?>
<div class="wrap">
  <p class="kicker">Sumá tu voz</p>
  <h1><?= $para !== '' ? 'Un mensaje para ' . h($para) . '.' : 'Dejá tu mensaje.' ?></h1>
  <p class="msg"><?= h($row['de_nombre']) ?> está armando un regalo con muchas voces. Grabá un mensaje cortito o elegí un audio que ya tengas. No hace falta instalar nada.</p>
  <?php if (contar_aportes($row['id'], 'aporte') >= MAX_APORTES): ?>
    <p class="msg">Ya se sumaron todas las voces posibles a este regalo.</p>
  <?php else: ?>
    <?php render_recorder(rtrim(BASE_URL, '/') . '/aporte.php', array('k' => $token), array(
        'boton' => 'Grabar mi mensaje',
        'ok' => 'Listo. Tu voz ya está en el regalo' . ($para !== '' ? ' de ' . $para : '') . '. Gracias.',
        'pedirNombre' => true,
        'nombreObligatorio' => true,
        'nombreLabel' => 'Tu nombre (por ejemplo: Tía Rosa)',
    )); ?>
  <?php endif; ?>
  <div class="foot"><div class="small">Hecho con cariño por <?= h(BRAND_NAME) ?></div></div>
</div>
</body></html>
