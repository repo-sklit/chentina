<?php
// m.php — página pública que se abre al leer el NFC o el QR del regalo
require_once __DIR__ . '/ui.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$code = isset($_GET['c']) ? $_GET['c'] : '';
$row = find_by_code($code);

if (!$row || !is_available($row)) {
    http_response_code($row ? 410 : 404);
    public_head('Mensaje no disponible');
    echo '<div class="wrap"><p class="kicker">Un mensaje para vos</p>';
    echo '<h1>Este mensaje ya no está disponible.</h1>';
    echo '<p class="msg">Puede que el link esté incompleto o que el mensaje haya vencido. Escribile a quien te hizo el regalo.</p>';
    echo '<div class="foot"><div class="small">' . h(BRAND_NAME) . '</div></div></div></body></html>';
    exit;
}

$para = a_quien($row);
$esAdmin = admin_logged_by_cookie();

// ---------- Todavía no es la fecha: cuenta regresiva ----------
if (!is_open($row)) {
    $left = seconds_to_open($row);
    public_head('Un mensaje que todavía no se puede abrir');
    ?>
<div class="wrap">
  <p class="kicker">Un mensaje para <?= $para !== '' ? h($para) : 'vos' ?></p>
  <h1>Todavía no se puede abrir.</h1>
  <svg viewBox="0 0 120 80" width="120" height="80" role="img" aria-label="Sobre cerrado" style="align-self:flex-start">
    <rect x="6" y="10" width="108" height="64" rx="8" fill="#fff" stroke="#1B1A17" stroke-width="3"/>
    <path d="M 8 14 L 60 50 L 112 14" fill="none" stroke="#1B1A17" stroke-width="3" stroke-linejoin="round"/>
    <circle cx="60" cy="48" r="9" fill="#B8321F"/>
  </svg>
  <div class="count" id="count" role="timer" aria-label="Tiempo que falta">
    <div><b id="cd-d">0</b><span>días</span></div>
    <div><b id="cd-h">0</b><span>horas</span></div>
    <div><b id="cd-m">0</b><span>min</span></div>
    <div><b id="cd-s">0</b><span>seg</span></div>
  </div>
  <p class="msg">Se abre el <?= h(fmt_long_date($row['abre'])) ?>. Cuando llegue ese día, vas a escuchar la voz de <?= h($row['de_nombre']) ?>.</p>
  <div class="foot"><div class="small">Hecho con cariño por <?= h(BRAND_NAME) ?></div></div>
</div>
<script>
(function () {
  var left = <?= (int)$left ?>;
  var t0 = Date.now();
  function pad(n) { return String(n); }
  function paint() {
    var s = Math.max(0, left - Math.floor((Date.now() - t0) / 1000));
    document.getElementById('cd-d').textContent = pad(Math.floor(s / 86400));
    document.getElementById('cd-h').textContent = pad(Math.floor(s % 86400 / 3600));
    document.getElementById('cd-m').textContent = pad(Math.floor(s % 3600 / 60));
    document.getElementById('cd-s').textContent = pad(s % 60);
    if (s <= 0) { location.reload(); }
  }
  paint();
  setInterval(paint, 1000);
})();
</script>
</body></html>
<?php
    exit;
}

// ---------- Mensaje abierto ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !$esAdmin) {
    try {
        $up = db()->prepare('UPDATE mensajes SET vistas = vistas + 1 WHERE id = ?');
        $up->execute(array($row['id']));
    } catch (Exception $e) {
        // si falla el contador, la página igual se muestra
    }
}

// Ondas decorativas, distintas para cada mensaje
mt_srand(crc32($code));
$bars = array();
for ($i = 0; $i < 32; $i++) {
    $bars[] = mt_rand(10, 50);
}

public_head('Un mensaje de ' . $row['de_nombre']);
// Rutas absolutas: la página se abre como /m/<código>, así que las relativas fallarían
$root = rtrim(BASE_URL, '/');
$mediaBase = $root . '/media.php';
$audioUrl = $mediaBase . '?c=' . rawurlencode($code) . '&t=audio';
$fotoUrl = $mediaBase . '?c=' . rawurlencode($code) . '&t=foto';
$dlUrl = $audioUrl . '&dl=1';
$playUrl = $root . '/play.php';

$voces = F_FAMILIAR ? aportes_de($row['id'], 'aporte', true) : array();
$puedeResponder = F_RESPUESTA && contar_aportes($row['id'], 'respuesta') < MAX_RESPUESTAS;
$cuadroUrl = (F_CUADRO) ? whatsapp_url('Hola! Quiero un cuadro con la onda del audio de mi regalo (de ' . $row['de_nombre'] . ').') : '';
?>
<div class="wrap">
  <p class="kicker">Un mensaje para <?= $para !== '' ? h($para) : 'vos' ?></p>
  <h1>De <?= h($row['de_nombre']) ?>,<br>con su voz.</h1>

  <?php if (!empty($row['foto_file'])): ?>
    <img class="photo" src="<?= h($fotoUrl) ?>" alt="Foto del momento">
  <?php endif; ?>

  <div class="card">
    <div class="wave">
      <?php foreach ($bars as $b): ?>
        <div class="bar" style="height:<?= (int)$b ?>px"></div>
      <?php endforeach; ?>
      <input class="seek" id="seek" type="range" min="0" max="1000" value="0" aria-label="Posición del mensaje">
    </div>
    <div class="row">
      <button class="play" id="play" type="button" aria-label="Escuchar mensaje">
        <svg class="ic-play" viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path d="M8 5 L19 12 L8 19 Z" fill="#fff"/></svg>
        <svg class="ic-pause" viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><rect x="6" y="5" width="4" height="14" rx="1" fill="#fff"/><rect x="14" y="5" width="4" height="14" rx="1" fill="#fff"/></svg>
      </button>
      <div>
        <div class="plabel" id="plabel">Escuchar mensaje</div>
        <div class="time" id="time">0:00</div>
      </div>
    </div>
    <audio id="audio" preload="metadata" src="<?= h($audioUrl) ?>"></audio>
  </div>

  <?php if ($row['texto'] !== ''): ?>
    <p class="msg"><?= h($row['texto']) ?></p>
  <?php endif; ?>

  <?php if ($voces): ?>
    <div class="voices">
      <h2>Más voces para vos</h2>
      <?php foreach ($voces as $v): ?>
        <div class="voice">
          <b><?= h($v['autor']) ?></b>
          <audio controls preload="none" src="<?= h($mediaBase . '?c=' . rawurlencode($code) . '&t=aporte&i=' . (int)$v['id']) ?>"></audio>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($puedeResponder): ?>
    <?php render_recorder($root . '/responder.php', array('c' => $code), array(
        'titulo' => 'Contestale con tu voz',
        'ayuda' => 'Grabá una respuesta corta y le llega a ' . $row['de_nombre'] . '.',
        'boton' => 'Grabar mi respuesta',
        'ok' => 'Listo. Tu respuesta ya le llegó a ' . $row['de_nombre'] . '.',
        'pedirNombre' => true,
        'nombreObligatorio' => false,
        'nombreLabel' => 'Tu nombre',
    )); ?>
  <?php endif; ?>

  <?php if ($cuadroUrl !== ''): ?>
    <div class="card">
      <h2>¿Lo querés en la pared?</h2>
      <p class="msg">Podemos hacer un cuadro con la onda de este audio, con el mismo chip para escucharlo.</p>
      <a class="btn" href="<?= h($cuadroUrl) ?>" target="_blank" rel="noopener">Pedir un cuadro con este audio</a>
    </div>
  <?php endif; ?>

  <div class="foot">
    <a class="btn" href="<?= h($dlUrl) ?>" download>Descargar el audio</a>
    <div class="small">Hecho con cariño por <?= h(BRAND_NAME) ?><?php if (!empty($row['expira'])): ?> · Disponible hasta el <?= h(fmt_date($row['expira'])) ?><?php endif; ?></div>
  </div>
</div>

<script>
(function () {
  var a = document.getElementById('audio');
  var btn = document.getElementById('play');
  var seek = document.getElementById('seek');
  var time = document.getElementById('time');
  var label = document.getElementById('plabel');
  var bars = [].slice.call(document.querySelectorAll('.bar'));
  var avisado = false;

  function fmt(s) {
    if (!isFinite(s)) return '0:00';
    s = Math.floor(s);
    return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
  }
  function paint() {
    var d = a.duration || 0;
    var p = d ? a.currentTime / d : 0;
    var n = Math.round(p * bars.length);
    for (var i = 0; i < bars.length; i++) {
      bars[i].className = 'bar' + (i < n ? ' on' : '');
    }
    seek.value = Math.round(p * 1000);
    time.textContent = fmt(a.currentTime) + ' / ' + fmt(d);
  }
  function setPlaying(on) {
    btn.className = 'play' + (on ? ' is-playing' : '');
    var t = on ? 'Pausar mensaje' : 'Escuchar mensaje';
    btn.setAttribute('aria-label', t);
    label.textContent = t;
  }
  function avisar() {
    if (avisado) return;
    avisado = true;
    try {
      var fd = new FormData();
      fd.append('c', <?= json_encode($code) ?>);
      fetch(<?= json_encode($playUrl) ?>, { method: 'POST', body: fd, credentials: 'same-origin' });
    } catch (e) {}
  }
  btn.addEventListener('click', function () {
    if (a.paused) {
      var pr = a.play();
      if (pr && pr.catch) pr.catch(function () { setPlaying(false); });
    } else {
      a.pause();
    }
  });
  a.addEventListener('play', function () { setPlaying(true); avisar(); });
  a.addEventListener('pause', function () { setPlaying(false); });
  a.addEventListener('ended', function () { setPlaying(false); a.currentTime = 0; paint(); });
  a.addEventListener('timeupdate', paint);
  a.addEventListener('loadedmetadata', paint);
  seek.addEventListener('input', function () {
    if (a.duration) {
      a.currentTime = a.duration * seek.value / 1000;
      paint();
    }
  });
})();
</script>
</body></html>
