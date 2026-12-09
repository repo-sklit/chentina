<?php
// make-hash.php — genera el "hash" de la contraseña del panel.
// USO: subilo, abrilo en el navegador, escribí tu contraseña, copiá el resultado en config.php
// (ADMIN_HASH) y BORRÁ ESTE ARCHIVO del hosting.
header('X-Robots-Tag: noindex, nofollow');
$hash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pass']) && strlen($_POST['pass']) >= 8) {
    $hash = password_hash($_POST['pass'], PASSWORD_DEFAULT);
}
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Generar hash</title>
<style>body{font-family:system-ui,sans-serif;max-width:560px;margin:40px auto;padding:0 16px}input,button{font:inherit;padding:10px}input{width:100%}code{word-break:break-all;display:block;background:#f1ece0;padding:12px;border-radius:8px;margin:10px 0}</style></head>
<body>
<h1>Generar hash de contraseña</h1>
<form method="post">
  <label>Contraseña nueva (mínimo 8 caracteres)<br><input type="password" name="pass" minlength="8" required autocomplete="new-password"></label>
  <p><button type="submit">Generar</button></p>
</form>
<?php if ($hash): ?>
  <p>Copiá esta línea en <strong>config.php</strong>, reemplazando el valor de ADMIN_HASH:</p>
  <code>define('ADMIN_HASH', '<?= htmlspecialchars($hash, ENT_QUOTES, 'UTF-8') ?>');</code>
  <p><strong>Después borrá make-hash.php del hosting.</strong></p>
<?php endif; ?>
</body></html>
