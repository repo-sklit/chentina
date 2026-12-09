<?php
// gestionar.php — link privado de quien hizo el regalo: ver respuestas, moderar voces y (si está habilitado) cambiar el mensaje
require_once __DIR__ . '/ui.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$token = isset($_REQUEST['g']) ? $_REQUEST['g'] : '';
$row = F_GESTION ? find_by_token('gtoken', $token) : null;

if (!$row) {
    http_response_code(404);
    public_head('Link no disponible');
    echo '<div class="wrap"><p class="kicker">Tu regalo</p><h1>Este link no existe.</h1>';
    echo '<p class="msg">Revisá que esté completo. Si lo perdiste, escribinos y te lo volvemos a mandar.</p>';
    echo '<div class="foot"><div class="small">' . h(BRAND_NAME) . '</div></div></div></body></html>';
    exit;
}

$base = rtrim(BASE_URL, '/');
$self = $base . '/g/' . $token;
$puedeEditar = ((int)$row['edicion'] === 1);
$error = '';
$aviso = array(
    'ok1' => 'Guardamos los cambios.',
    'ok2' => 'Listo.',
);

// ---------- Acciones ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    try {
        if ($action === 'aporte_toggle' || $action === 'aporte_borrar') {
            $id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
            $st = db()->prepare('SELECT * FROM aportes WHERE id = ? AND mensaje_id = ?');
            $st->execute(array($id, $row['id']));
            $ap = $st->fetch();
            if ($ap) {
                if ($action === 'aporte_toggle') {
                    $up = db()->prepare('UPDATE aportes SET visible = ? WHERE id = ?');
                    $up->execute(array(((int)$ap['visible'] === 1) ? 0 : 1, $id));
                } else {
                    delete_stored_file($ap['audio_file']);
                    $dl = db()->prepare('DELETE FROM aportes WHERE id = ?');
                    $dl->execute(array($id));
                }
            }
            header('Location: ' . $self . '?ok=ok2');
            exit;
        }

        if ($action === 'cambios') {
            if (!$puedeEditar) {
                throw new Exception('Los cambios de este mensaje se piden por WhatsApp.');
            }
            $de = cut(trim(isset($_POST['de_nombre']) ? $_POST['de_nombre'] : ''), 80);
            $para = cut(trim(isset($_POST['destinatario']) ? $_POST['destinatario'] : ''), 80);
            $texto = cut(trim(isset($_POST['texto']) ? $_POST['texto'] : ''), 600);
            $email = cut(trim(isset($_POST['aviso_email']) ? $_POST['aviso_email'] : ''), 160);
            if ($de === '') throw new Exception('Falta tu nombre.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new Exception('El email no parece válido.');

            // Fecha de apertura: solo se puede cambiar mientras nadie escuchó el mensaje
            $abre = $row['abre'];
            if (F_APERTURA && $row['escuchado'] === null && isset($_POST['abre'])) {
                $d = trim($_POST['abre']);
                if ($d === '') {
                    $abre = null;
                } else {
                    $dt = DateTime::createFromFormat('Y-m-d', $d);
                    if (!$dt || $dt->format('Y-m-d') !== $d) throw new Exception('La fecha de apertura no es válida.');
                    $abre = $d . ' 00:00:00';
                }
            }

            $nuevoAudio = '';
            $nuevaFoto = '';
            $hayAudio = isset($_FILES['audio']) && $_FILES['audio']['error'] !== UPLOAD_ERR_NO_FILE;
            if ($hayAudio) $nuevoAudio = save_audio($_FILES['audio']);
            $hayFoto = isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE;
            if ($hayFoto) $nuevaFoto = process_photo($_FILES['foto']);

            $audio = $nuevoAudio !== '' ? $nuevoAudio : $row['audio_file'];
            $foto = $row['foto_file'];
            if ($nuevaFoto !== '') $foto = $nuevaFoto;
            elseif (!empty($_POST['quitar_foto'])) $foto = '';

            $up = db()->prepare('UPDATE mensajes SET de_nombre = ?, destinatario = ?, texto = ?, aviso_email = ?, abre = ?, audio_file = ?, foto_file = ? WHERE id = ?');
            $up->execute(array($de, $para, $texto, $email, $abre, $audio, $foto, $row['id']));
            if ($nuevoAudio !== '') delete_stored_file($row['audio_file']);
            if ($foto !== $row['foto_file']) delete_stored_file($row['foto_file']);
            header('Location: ' . $self . '?ok=ok1');
            exit;
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
        if (!empty($nuevoAudio)) delete_stored_file($nuevoAudio);
        if (!empty($nuevaFoto)) delete_stored_file($nuevaFoto);
    }
    // recargar la fila por si algo cambió
    $row = find_by_token('gtoken', $token);
}

$okKey = isset($_GET['ok']) ? $_GET['ok'] : '';
$okMsg = isset($aviso[$okKey]) ? $aviso[$okKey] : '';

$respuestas = aportes_de($row['id'], 'respuesta', false);
$voces = F_FAMILIAR ? aportes_de($row['id'], 'aporte', false) : array();
$mediaG = function ($id) use ($base, $token) {
    return $base . '/media.php?g=' . rawurlencode($token) . '&t=aporte&i=' . (int)$id;
};
$audioG = $base . '/media.php?g=' . rawurlencode($token) . '&t=audio';

$para = a_quien($row);
$wa = whatsapp_url('Hola! Tengo una consulta sobre mi regalo con voz (de ' . $row['de_nombre'] . ').');
$compartir = '';
if (F_FAMILIAR && $row['ktoken'] !== '') {
    $compartir = 'https://wa.me/?text=' . rawurlencode('Sumá tu voz a un regalo muy especial' . ($para !== '' ? ' para ' . $para : '') . ': ' . collab_url($row['ktoken']));
}

public_head('Tu regalo con voz');
?>
<style>
.stat{display:grid;grid-template-columns:1fr 1fr;gap:10px 14px;font-size:15px}
.stat dt{color:#4A463F;font-size:13px}
.stat dd{margin:0;font-weight:600}
.copy{display:flex;gap:8px}
.copy input{flex:1;min-width:0;padding:10px 12px;border:1px solid #bdb5a3;border-radius:12px;font:14px ui-monospace,Menlo,monospace;background:#fff}
.copy button{width:auto;padding:10px 16px}
.f label{display:block;font-weight:600;font-size:14px;margin:12px 0 4px}
.f input[type=text],.f input[type=email],.f input[type=date],.f textarea{width:100%;padding:12px 14px;border:1px solid #bdb5a3;border-radius:12px;font:inherit;background:#fff}
.f textarea{min-height:90px;resize:vertical}
.f input[type=file]{width:100%;font:inherit}
.hint{font-size:13px;color:#4A463F;margin:4px 0 0}
.err{background:#fde8e4;border:1px solid #d97b6c;color:#7a1c10;padding:12px 14px;border-radius:12px;font-size:15px}
.okb{background:#e4f3e6;border:1px solid #7bb585;color:#1c4a26;padding:12px 14px;border-radius:12px;font-size:15px}
.inline{display:flex;gap:8px;flex-wrap:wrap}
.inline form{margin:0}
.btn.mini{width:auto;padding:8px 14px;font-size:14px}
.tagoff{font-size:12px;font-weight:600;background:#eee;color:#555;padding:2px 9px;border-radius:999px;margin-left:6px}
</style>
<div class="wrap">
  <p class="kicker">Tu regalo</p>
  <h1>Gestioná tu mensaje.</h1>
  <p class="msg">Este link es privado: no lo compartas. Desde acá ves las respuestas y decidís qué voces se muestran.</p>

  <?php if ($okMsg): ?><div class="okb" role="status"><?= h($okMsg) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="err" role="alert"><?= h($error) ?></div><?php endif; ?>

  <div class="card">
    <dl class="stat">
      <div><dt>Para</dt><dd><?= $para !== '' ? h($para) : '—' ?></dd></div>
      <div><dt>Estado</dt><dd><?= h(msg_status($row)) ?></dd></div>
      <?php if (F_APERTURA): ?>
        <div><dt>Se abre</dt><dd><?= !empty($row['abre']) ? h(fmt_long_date($row['abre'])) . (is_open($row) ? ' (ya abierto)' : '') : 'Ya está abierto' ?></dd></div>
      <?php endif; ?>
      <div><dt>Primera escucha</dt><dd><?= $row['escuchado'] ? h(date('d/m/Y H:i', strtotime($row['escuchado']))) : 'Todavía no' ?></dd></div>
      <div><dt>Vistas de la página</dt><dd><?= (int)$row['vistas'] ?></dd></div>
      <div><dt>Disponible hasta</dt><dd><?= !empty($row['expira']) ? h(fmt_date($row['expira'])) : 'Sin vencimiento' ?></dd></div>
    </dl>
    <div>
      <p class="hint">Tu audio</p>
      <audio controls preload="none" src="<?= h($audioG) ?>" style="width:100%"></audio>
    </div>
  </div>

  <?php if (F_FAMILIAR && $row['ktoken'] !== ''): ?>
    <div class="card">
      <h2>Sumá voces de otras personas</h2>
      <p class="msg">Mandales este link a familiares y amigos: cada uno graba su mensaje desde el celular y se suma al regalo.</p>
      <div class="copy"><input type="text" id="collab" value="<?= h(collab_url($row['ktoken'])) ?>" readonly aria-label="Link para sumar voces"><button class="btn mini" type="button" id="copiar">Copiar</button></div>
      <a class="btn fill" href="<?= h($compartir) ?>" target="_blank" rel="noopener">Compartir por WhatsApp</a>
    </div>
  <?php endif; ?>

  <?php if (F_RESPUESTA): ?>
    <div class="voices">
      <h2>Respuestas (<?= count($respuestas) ?>)</h2>
      <?php if (!$respuestas): ?><p class="msg">Todavía no hay respuestas.</p><?php endif; ?>
      <?php foreach ($respuestas as $r): ?>
        <div class="voice">
          <b><?= h($r['autor']) ?> <span class="small" style="font-weight:400">· <?= h(date('d/m/Y H:i', strtotime($r['creado']))) ?></span></b>
          <audio controls preload="none" src="<?= h($mediaG($r['id'])) ?>"></audio>
          <div class="inline">
            <form method="post" onsubmit="return confirm('¿Borrar esta respuesta? No se puede deshacer.')"><input type="hidden" name="g" value="<?= h($token) ?>"><input type="hidden" name="action" value="aporte_borrar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn mini" type="submit">Borrar</button></form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (F_FAMILIAR): ?>
    <div class="voices">
      <h2>Voces sumadas (<?= count($voces) ?>)</h2>
      <?php if (!$voces): ?><p class="msg">Todavía nadie sumó su voz.</p><?php endif; ?>
      <?php foreach ($voces as $v): ?>
        <div class="voice">
          <b><?= h($v['autor']) ?><?php if ((int)$v['visible'] !== 1): ?><span class="tagoff">Oculta</span><?php endif; ?></b>
          <audio controls preload="none" src="<?= h($mediaG($v['id'])) ?>"></audio>
          <div class="inline">
            <form method="post"><input type="hidden" name="g" value="<?= h($token) ?>"><input type="hidden" name="action" value="aporte_toggle"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>"><button class="btn mini" type="submit"><?= (int)$v['visible'] === 1 ? 'Ocultar' : 'Mostrar' ?></button></form>
            <form method="post" onsubmit="return confirm('¿Borrar esta voz? No se puede deshacer.')"><input type="hidden" name="g" value="<?= h($token) ?>"><input type="hidden" name="action" value="aporte_borrar"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>"><button class="btn mini" type="submit">Borrar</button></form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="card">
    <h2>Cambiar el mensaje</h2>
    <?php if ($puedeEditar): ?>
      <form class="f" method="post" enctype="multipart/form-data">
        <input type="hidden" name="g" value="<?= h($token) ?>"><input type="hidden" name="action" value="cambios">
        <label for="de">Tu nombre</label><input id="de" type="text" name="de_nombre" maxlength="80" value="<?= h($row['de_nombre']) ?>" required>
        <label for="para">Para quién es</label><input id="para" type="text" name="destinatario" maxlength="80" value="<?= h($row['destinatario']) ?>">
        <label for="txt">Mensaje escrito</label><textarea id="txt" name="texto" maxlength="600"><?= h($row['texto']) ?></textarea>
        <?php if (F_APERTURA): ?>
          <?php if ($row['escuchado'] === null): ?>
            <label for="abre">Fecha de apertura</label><input id="abre" type="date" name="abre" value="<?= !empty($row['abre']) ? h(date('Y-m-d', strtotime($row['abre']))) : '' ?>">
            <p class="hint">Hasta esa fecha se ve una cuenta regresiva y el audio no se puede escuchar. Vacío = se abre ya.</p>
          <?php else: ?>
            <p class="hint">La fecha de apertura ya no se puede cambiar porque el mensaje ya se escuchó.</p>
          <?php endif; ?>
        <?php endif; ?>
        <label for="aud">Cambiar el audio (opcional)</label><input id="aud" type="file" name="audio" accept=".mp3,.m4a,.aac,.wav,audio/*">
        <p class="hint">mp3, m4a, aac o wav, hasta <?= (int)MAX_AUDIO_MB ?> MB.</p>
        <label for="fo">Cambiar la foto (opcional)</label><input id="fo" type="file" name="foto" accept="image/*">
        <?php if (!empty($row['foto_file'])): ?><label style="font-weight:400"><input type="checkbox" name="quitar_foto" value="1"> Quitar la foto actual</label><?php endif; ?>
        <?php if (F_AVISO): ?>
          <label for="em">Tu email para los avisos</label><input id="em" type="email" name="aviso_email" maxlength="160" value="<?= h($row['aviso_email']) ?>" autocomplete="email">
          <p class="hint">Te avisamos cuando lo escuchan y cuando alguien responde.</p>
        <?php endif; ?>
        <p><button class="btn fill" type="submit">Guardar cambios</button></p>
      </form>
    <?php else: ?>
      <p class="msg">Los cambios de audio y texto de este regalo los hacemos nosotros. Escribinos y te lo resolvemos.</p>
      <?php if ($wa !== ''): ?><a class="btn fill" href="<?= h($wa) ?>" target="_blank" rel="noopener">Pedir un cambio por WhatsApp</a><?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="foot"><div class="small"><?= h(BRAND_NAME) ?></div></div>
</div>
<script>
(function () {
  var b = document.getElementById('copiar');
  if (!b) return;
  b.addEventListener('click', function () {
    var i = document.getElementById('collab');
    i.select();
    if (navigator.clipboard) { navigator.clipboard.writeText(i.value); } else { document.execCommand('copy'); }
    b.textContent = 'Copiado';
  });
})();
</script>
</body></html>
