<?php
// admin/index.php — panel para cargar pedidos y obtener el link + QR de cada regalo
require_once __DIR__ . '/../lib.php';

session_boot();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$error = '';
$info = '';

// ---------- Acciones ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'login') {
        $u = trim(isset($_POST['user']) ? $_POST['user'] : '');
        $p = (string)(isset($_POST['pass']) ? $_POST['pass'] : '');
        $okUser = hash_equals((string)ADMIN_USER, $u);
        $okPass = password_verify($p, (string)ADMIN_HASH);
        if ($okUser && $okPass) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            header('Location: index.php');
            exit;
        }
        usleep(700000);
        $error = 'Usuario o contraseña incorrectos.';
    } elseif (is_logged()) {
        csrf_check();

        if ($action === 'logout') {
            $_SESSION = array();
            session_destroy();
            header('Location: index.php');
            exit;
        }

        if ($action === 'pedido_estado') {
            $pid = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
            $est = isset($_POST['estado']) ? $_POST['estado'] : '';
            if ($pid > 0 && in_array($est, array('nuevo', 'contactado', 'listo', 'descartado'), true)) {
                $up = db()->prepare('UPDATE pedidos SET estado = ? WHERE id = ?');
                $up->execute(array($est, $pid));
                $info = 'Pedido #' . $pid . ' marcado como ' . $est . '.';
            }
        }
        if ($action === 'pedido_borrar') {
            $pid = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
            $dl = db()->prepare('DELETE FROM pedidos WHERE id = ?');
            $dl->execute(array($pid));
            $info = 'Pedido eliminado.';
        }

        if ($action === 'crear') {
            $cliente = cut(trim(isset($_POST['cliente']) ? $_POST['cliente'] : ''), 120);
            $de = cut(trim(isset($_POST['de_nombre']) ? $_POST['de_nombre'] : ''), 80);
            $texto = cut(trim(isset($_POST['texto']) ? $_POST['texto'] : ''), 600);
            $para = cut(trim(isset($_POST['destinatario']) ? $_POST['destinatario'] : ''), 80);
            $email = cut(trim(isset($_POST['aviso_email']) ? $_POST['aviso_email'] : ''), 160);
            $abreIn = trim(isset($_POST['abre']) ? $_POST['abre'] : '');
            $edicion = isset($_POST['edicion']) && $_POST['edicion'] === '0' ? 0 : 1;
            $meses = isset($_POST['meses']) ? (int)$_POST['meses'] : (int)DEFAULT_EXPIRY_MONTHS;
            $meses = max(0, min(120, $meses));
            $audio = '';
            $foto = '';
            try {
                if ($de === '') {
                    throw new Exception('Falta el nombre de quien hace el regalo.');
                }
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new Exception('El email de avisos no parece válido.');
                }
                $abre = null;
                if (F_APERTURA && $abreIn !== '') {
                    $dt = DateTime::createFromFormat('Y-m-d', $abreIn);
                    if (!$dt || $dt->format('Y-m-d') !== $abreIn) {
                        throw new Exception('La fecha de apertura no es válida.');
                    }
                    $abre = $abreIn . ' 00:00:00';
                }
                $audio = save_audio(isset($_FILES['audio']) ? $_FILES['audio'] : null);
                $foto = process_photo(isset($_FILES['foto']) ? $_FILES['foto'] : null);

                $code = '';
                for ($i = 0; $i < 6; $i++) {
                    $try = gen_code(12);
                    if (!find_by_code($try)) {
                        $code = $try;
                        break;
                    }
                }
                if ($code === '') {
                    throw new Exception('No se pudo generar un código único. Probá de nuevo.');
                }
                $expira = $meses > 0 ? date('Y-m-d H:i:s', strtotime('+' . $meses . ' months')) : null;
                $st = db()->prepare('INSERT INTO mensajes (code, cliente, de_nombre, destinatario, texto, audio_file, foto_file, creado, expira, abre, activo, vistas, aviso_email, ktoken, gtoken, edicion) VALUES (?,?,?,?,?,?,?,?,?,?,1,0,?,?,?,?)');
                $st->execute(array($code, $cliente, $de, $para, $texto, $audio, $foto, date('Y-m-d H:i:s'), $expira, $abre, $email, gen_code(12), gen_code(12), $edicion));
                $id = (int)db()->lastInsertId();
                $pid = (int)(isset($_POST['pedido_id']) ? $_POST['pedido_id'] : 0);
                if ($pid > 0) {
                    $lk = db()->prepare("UPDATE pedidos SET estado = 'listo', mensaje_id = ? WHERE id = ?");
                    $lk->execute(array($id, $pid));
                }
                header('Location: index.php?ver=' . $id . '&nuevo=1');
                exit;
            } catch (Exception $e) {
                if ($audio !== '') @unlink(UPLOAD_DIR . '/' . $audio);
                if ($foto !== '') @unlink(UPLOAD_DIR . '/' . $foto);
                $error = $e->getMessage();
            }
        }

        if ($action === 'actualizar' || $action === 'reset_stats') {
            $id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
            $st = db()->prepare('SELECT * FROM mensajes WHERE id = ?');
            $st->execute(array($id));
            $row = $st->fetch();
            if ($row) {
                if ($action === 'reset_stats') {
                    $up = db()->prepare('UPDATE mensajes SET vistas = 0, escuchado = NULL WHERE id = ?');
                    $up->execute(array($id));
                    $info = 'Contadores reiniciados: la próxima escucha vuelve a avisar.';
                } else {
                    try {
                        $email = cut(trim(isset($_POST['aviso_email']) ? $_POST['aviso_email'] : ''), 160);
                        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            throw new Exception('El email de avisos no parece válido.');
                        }
                        $abre = $row['abre'];
                        if (F_APERTURA && isset($_POST['abre'])) {
                            $d = trim($_POST['abre']);
                            if ($d === '') {
                                $abre = null;
                            } else {
                                $dt = DateTime::createFromFormat('Y-m-d', $d);
                                if (!$dt || $dt->format('Y-m-d') !== $d) throw new Exception('La fecha de apertura no es válida.');
                                $abre = $d . ' 00:00:00';
                            }
                        }
                        $edicion = (isset($_POST['edicion']) && $_POST['edicion'] === '0') ? 0 : 1;
                        $expira = $row['expira'];
                        $extra = (int)(isset($_POST['extender']) ? $_POST['extender'] : 0);
                        if ($extra > 0 && !empty($row['expira'])) {
                            $extra = min(120, $extra);
                            $desde = (!empty($row['expira']) && strtotime($row['expira']) > time()) ? strtotime($row['expira']) : time();
                            $expira = date('Y-m-d H:i:s', strtotime('+' . $extra . ' months', $desde));
                        }
                        $up = db()->prepare('UPDATE mensajes SET aviso_email = ?, abre = ?, edicion = ?, expira = ? WHERE id = ?');
                        $up->execute(array($email, $abre, $edicion, $expira, $id));
                        $info = 'Cambios guardados.';
                    } catch (Exception $e) {
                        $error = $e->getMessage();
                    }
                }
            }
        }

        if ($action === 'toggle' || $action === 'borrar') {
            $id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
            $st = db()->prepare('SELECT * FROM mensajes WHERE id = ?');
            $st->execute(array($id));
            $row = $st->fetch();
            if ($row) {
                if ($action === 'toggle') {
                    $nuevo = ((int)$row['activo'] === 1) ? 0 : 1;
                    $up = db()->prepare('UPDATE mensajes SET activo = ? WHERE id = ?');
                    $up->execute(array($nuevo, $id));
                    $info = $nuevo ? 'Mensaje activado.' : 'Mensaje desactivado: el link ya no reproduce nada.';
                } else {
                    delete_files($row);
                    $dl = db()->prepare('DELETE FROM mensajes WHERE id = ?');
                    $dl->execute(array($id));
                    $info = 'Mensaje eliminado junto con sus archivos.';
                }
            }
        }
    }
}

// ---------- Vista ----------
function admin_head($title) {
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="robots" content="noindex, nofollow">';
    echo '<title>' . h($title) . '</title><style>
*{box-sizing:border-box}
body{margin:0;background:#F6F1E7;color:#1B1A17;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;line-height:1.45}
.wrap{max-width:980px;margin:0 auto;padding:20px 16px 60px}
header.top{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px}
h1{margin:0;font-size:24px}
h2{margin:0 0 12px;font-size:19px}
.card{background:#fff;border-radius:14px;padding:18px;margin-bottom:18px}
label{display:block;font-weight:600;font-size:14px;margin:12px 0 4px}
input[type=text],input[type=password],input[type=number],textarea{width:100%;padding:10px 12px;border:1px solid #bdb5a3;border-radius:8px;font:inherit;background:#fff}
input[type=file]{width:100%;font:inherit}
textarea{min-height:80px;resize:vertical}
.hint{font-size:13px;color:#4A463F;margin-top:4px}
.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 16px}
@media(max-width:640px){.grid{grid-template-columns:1fr}}
button,.btn{display:inline-block;background:#B8321F;color:#fff;border:0;border-radius:999px;padding:11px 20px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}
button.sec,.btn.sec{background:#fff;color:#1B1A17;border:2px solid #1B1A17;padding:9px 16px}
button.danger{background:#fff;color:#8f1d10;border:2px solid #8f1d10;padding:6px 12px;font-size:13px}
button.small,.btn.small{padding:6px 12px;font-size:13px}
.err{background:#fde8e4;border:1px solid #d97b6c;color:#7a1c10;padding:10px 12px;border-radius:8px;margin-bottom:14px}
.ok{background:#e4f3e6;border:1px solid #7bb585;color:#1c4a26;padding:10px 12px;border-radius:8px;margin-bottom:14px}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{text-align:left;padding:8px 6px;border-bottom:1px solid #e3dccb;vertical-align:top}
th{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#4A463F}
.tag{display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px;font-weight:600;background:#e4f3e6;color:#1c4a26}
.tag.off{background:#eee;color:#555}
.tag.exp{background:#fde8e4;color:#7a1c10}
.linkbox{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.linkbox input{flex:1 1 280px;font-family:ui-monospace,Menlo,monospace;font-size:14px}
.qrwrap{display:flex;gap:20px;flex-wrap:wrap;align-items:flex-start;margin-top:14px}
canvas{width:260px;height:260px;border:1px solid #e3dccb;border-radius:8px;background:#fff}
.actions form{display:inline}
.scroll{overflow-x:auto}
</style></head><body><div class="wrap">';
}

function admin_foot() {
    echo '</div></body></html>';
}

// ----- Login -----
if (!is_logged()) {
    admin_head('Ingresar');
    echo '<div class="card" style="max-width:380px;margin:60px auto"><h1>Regalos con voz</h1><p class="hint">Panel de pedidos</p>';
    if ($error) echo '<div class="err">' . h($error) . '</div>';
    if (strpos((string)ADMIN_HASH, 'PEGAR') === 0) {
        echo '<div class="err">Todavía no configuraste la contraseña. Generá el hash con make-hash.php y pegalo en config.php.</div>';
    }
    echo '<form method="post"><input type="hidden" name="action" value="login">';
    echo '<label>Usuario</label><input type="text" name="user" autocomplete="username" required>';
    echo '<label>Contraseña</label><input type="password" name="pass" autocomplete="current-password" required>';
    echo '<p><button type="submit">Ingresar</button></p></form></div>';
    admin_foot();
    exit;
}

// ----- Panel -----
$ver = isset($_GET['ver']) ? (int)$_GET['ver'] : 0;
$detalle = null;
if ($ver > 0) {
    $st = db()->prepare('SELECT * FROM mensajes WHERE id = ?');
    $st->execute(array($ver));
    $detalle = $st->fetch();
}

admin_head('Regalos con voz — Panel');
echo '<header class="top"><h1>Regalos con voz</h1>';
echo '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="logout"><button class="sec small" type="submit">Salir</button></form></header>';

if ($error) echo '<div class="err">' . h($error) . '</div>';
if ($info) echo '<div class="ok">' . h($info) . '</div>';

if ($detalle) {
    $url = msg_url($detalle['code']);
    $nuevo = !empty($_GET['nuevo']);
    echo '<div class="card">';
    if ($nuevo) echo '<div class="ok">Pedido cargado. Probá el link en tu celular antes de grabar el chip.</div>';
    echo '<h2>' . h($detalle['de_nombre']) . ($detalle['cliente'] !== '' ? ' <span class="hint">· cliente: ' . h($detalle['cliente']) . '</span>' : '') . '</h2>';
    echo '<label>Link del regalo (esto va en el chip NFC y en el QR)</label>';
    echo '<div class="linkbox"><input type="text" id="url" value="' . h($url) . '" readonly>';
    echo '<button type="button" id="copiar" class="small">Copiar</button>';
    echo '<a class="btn sec small" href="' . h($url) . '" target="_blank" rel="noopener">Abrir</a></div>';
    $len = strlen($url);
    echo '<p class="hint">Largo del link: ' . (int)$len . ' caracteres' . ($len > 120 ? ' — es largo para una etiqueta NTAG213 (máximo ~130). Usá un dominio más corto.' : ' (entra en una etiqueta NTAG213).') . '</p>';
    echo '<div class="qrwrap"><canvas id="qr" width="640" height="640" aria-label="Código QR del mensaje"></canvas><div>';
    echo '<p><button type="button" id="dlqr">Descargar QR (PNG)</button></p>';
    echo '<p class="hint">Estado: ' . h(msg_status($detalle)) . '<br>Visitas: ' . (int)$detalle['vistas'] . '<br>Creado: ' . h(fmt_date($detalle['creado'])) . '<br>Vence: ' . ($detalle['expira'] ? h(fmt_date($detalle['expira'])) : 'no vence') . '</p>';
    echo '<p class="hint">Antes de entregar: leé el chip y el QR con un iPhone y con un Android.</p>';
    echo '<p><a class="btn sec small" href="index.php">Volver al listado</a></p></div></div>';
    echo '</div>';

    // ----- Datos del regalo: apertura, escucha, links para el cliente -----
    echo '<div class="card"><h2>Funciones de este regalo</h2>';
    echo '<p class="hint">Para: <strong>' . ($detalle['destinatario'] !== '' ? h($detalle['destinatario']) : '—') . '</strong>';
    if (F_APERTURA) echo ' · Se abre: <strong>' . (!empty($detalle['abre']) ? h(fmt_long_date($detalle['abre'])) . (is_open($detalle) ? ' (ya abierto)' : '') : 'ya está abierto') . '</strong>';
    echo ' · Primera escucha: <strong>' . ($detalle['escuchado'] ? h(date('d/m/Y H:i', strtotime($detalle['escuchado']))) : 'todavía no') . '</strong>';
    echo ' · Respuestas: <strong>' . contar_aportes($detalle['id'], 'respuesta') . '</strong> · Voces sumadas: <strong>' . contar_aportes($detalle['id'], 'aporte') . '</strong></p>';

    if (F_FAMILIAR && $detalle['ktoken'] !== '') {
        echo '<label>Link para que familiares y amigos sumen su voz</label><div class="linkbox"><input type="text" value="' . h(collab_url($detalle['ktoken'])) . '" readonly onclick="this.select()"></div>';
    }
    if (F_GESTION && $detalle['gtoken'] !== '') {
        echo '<label>Link privado de gestión (se lo das al cliente: ve respuestas, modera voces y cambia el mensaje)</label><div class="linkbox"><input type="text" value="' . h(manage_url($detalle['gtoken'])) . '" readonly onclick="this.select()"><a class="btn sec small" href="' . h(manage_url($detalle['gtoken'])) . '" target="_blank" rel="noopener">Abrir</a></div>';
        $para = $detalle['destinatario'] !== '' ? ' para ' . $detalle['destinatario'] : '';
        $textoCliente = 'Hola! Tu regalo' . $para . ' ya está listo.' . "\n\n"
            . (F_FAMILIAR && $detalle['ktoken'] !== '' ? 'Mandá este link a quienes quieras que sumen su voz: ' . collab_url($detalle['ktoken']) . "\n\n" : '')
            . 'Tu link privado (no lo compartas): ' . manage_url($detalle['gtoken']) . "\n"
            . 'Desde ahí ves las respuestas' . (!empty($detalle['edicion']) ? ' y podés cambiar el mensaje.' : '.');
        echo '<label>Mensaje listo para mandarle al cliente</label><textarea readonly rows="6" onclick="this.select()">' . h($textoCliente) . '</textarea>';
    }

    echo '<form method="post" style="margin-top:14px">' . csrf_field() . '<input type="hidden" name="action" value="actualizar"><input type="hidden" name="id" value="' . (int)$detalle['id'] . '">';
    echo '<div class="grid">';
    if (F_APERTURA) echo '<div><label>Fecha de apertura (vacío = abierto)</label><input type="text" name="abre" placeholder="AAAA-MM-DD" value="' . (!empty($detalle['abre']) ? h(date('Y-m-d', strtotime($detalle['abre']))) : '') . '"></div>';
    if (F_AVISO) echo '<div><label>Email para avisos</label><input type="text" name="aviso_email" maxlength="160" value="' . h($detalle['aviso_email']) . '"></div>';
    echo '<div><label>Extender vigencia (meses)</label><input type="number" name="extender" min="0" max="120" value="0" style="max-width:140px"></div>';
    if (F_GESTION) echo '<div><label>Cambios del cliente</label><select name="edicion" style="width:100%;padding:10px 12px;border:1px solid #bdb5a3;border-radius:8px;font:inherit"><option value="1"' . ((int)$detalle['edicion'] === 1 ? ' selected' : '') . '>Habilitados</option><option value="0"' . ((int)$detalle['edicion'] === 0 ? ' selected' : '') . '>Los hacés vos (el cliente te los pide)</option></select></div>';
    echo '</div><p><button type="submit">Guardar</button></p></form>';
    echo '<form method="post" onsubmit="return confirm(\'¿Reiniciar visitas y primera escucha?\')">' . csrf_field() . '<input type="hidden" name="action" value="reset_stats"><input type="hidden" name="id" value="' . (int)$detalle['id'] . '"><button class="sec small" type="submit">Reiniciar contadores (después de tus pruebas)</button></form>';
    echo '</div>';
    echo '<script src="assets/qrcode.js"></script><script>
(function () {
  var url = ' . json_encode($url) . ';
  var code = ' . json_encode($detalle['code']) . ';
  var qr = qrcode(0, "M");
  qr.addData(url);
  qr.make();
  var n = qr.getModuleCount(), quiet = 4, cell = Math.floor(640 / (n + quiet * 2));
  var total = cell * (n + quiet * 2);
  var c = document.getElementById("qr");
  c.width = total; c.height = total;
  var x = c.getContext("2d");
  x.fillStyle = "#fff"; x.fillRect(0, 0, total, total);
  x.fillStyle = "#000";
  for (var r = 0; r < n; r++) for (var k = 0; k < n; k++) {
    if (qr.isDark(r, k)) x.fillRect((k + quiet) * cell, (r + quiet) * cell, cell, cell);
  }
  document.getElementById("dlqr").addEventListener("click", function () {
    c.toBlob(function (b) {
      var a = document.createElement("a");
      a.href = URL.createObjectURL(b);
      a.download = "qr-" + code + ".png";
      document.body.appendChild(a); a.click(); a.remove();
    });
  });
  document.getElementById("copiar").addEventListener("click", function () {
    var i = document.getElementById("url");
    i.select();
    if (navigator.clipboard) { navigator.clipboard.writeText(url); } else { document.execCommand("copy"); }
    this.textContent = "Copiado";
  });
})();
</script>';
} else {
    // ----- Pedidos que llegaron desde la web -----
    $pedidos = array();
    try {
        $pedidos = db()->query("SELECT * FROM pedidos WHERE estado IN ('nuevo','contactado') ORDER BY id DESC LIMIT 100")->fetchAll();
    } catch (Exception $e) {
        $pedidos = array();
        echo '<div class="err">No se pudo leer la tabla de pedidos web. ¿Ejecutaste migracion-v2.2.sql?</div>';
    }
    $nuevos = 0;
    foreach ($pedidos as $pp) { if ($pp['estado'] === 'nuevo') $nuevos++; }
    echo '<div class="card"><h2>Pedidos de la web (' . (int)$nuevos . ' nuevos)</h2>';
    if (!$pedidos) {
        echo '<p class="hint">No hay pedidos pendientes.</p>';
    } else {
        echo '<div class="scroll"><table><thead><tr><th>#</th><th>Fecha</th><th>Modelo</th><th>De → Para</th><th>Ocasión</th><th>WhatsApp</th><th>Estado</th><th></th></tr></thead><tbody>';
        foreach ($pedidos as $pp) {
            $dig = preg_replace('/\D+/', '', $pp['whatsapp']);
            if (strlen($dig) === 10) $dig = '549' . $dig;
            $saludo = 'Hola ' . $pp['de_nombre'] . '! Soy de ' . BRAND_NAME . '. Recibí tu pedido #' . $pp['id'] . ' (' . $pp['modelo'] . '). Te cuento los próximos pasos: ';
            $wa = 'https://wa.me/' . $dig . '?text=' . rawurlencode($saludo);
            $cls = $pp['estado'] === 'nuevo' ? 'tag' : 'tag off';
            echo '<tr><td>' . (int)$pp['id'] . '</td><td>' . h(date('d/m H:i', strtotime($pp['creado']))) . '</td><td>' . h($pp['modelo']) . ($pp['con_foto'] ? ' + foto' : '') . '</td><td>' . h($pp['de_nombre']) . ($pp['destinatario'] !== '' ? ' → ' . h($pp['destinatario']) : '') . ($pp['notas'] !== '' ? '<br><span class="hint">' . h($pp['notas']) . '</span>' : '') . '</td><td>' . h($pp['ocasion']) . '</td><td>' . h($pp['whatsapp']) . '</td><td><span class="' . $cls . '">' . h($pp['estado']) . '</span></td><td class="actions">';
            echo '<a class="btn small" href="' . h($wa) . '" target="_blank" rel="noopener">WhatsApp</a> ';
            echo '<a class="btn sec small" href="index.php?desde=' . (int)$pp['id'] . '#alta">Cargar audio</a> ';
            echo '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="pedido_estado"><input type="hidden" name="id" value="' . (int)$pp['id'] . '"><input type="hidden" name="estado" value="' . ($pp['estado'] === 'nuevo' ? 'contactado' : 'descartado') . '"><button class="sec small" type="submit">' . ($pp['estado'] === 'nuevo' ? 'Contactado' : 'Descartar') . '</button></form>';
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';

    // ----- Formulario de alta (puede venir prellenado desde un pedido web) -----
    $pre = array('id' => 0, 'de_nombre' => '', 'destinatario' => '', 'cliente' => '');
    $desde = isset($_GET['desde']) ? (int)$_GET['desde'] : 0;
    if ($desde > 0) {
        try {
            $sp = db()->prepare('SELECT * FROM pedidos WHERE id = ?');
            $sp->execute(array($desde));
            $pr = $sp->fetch();
            if ($pr) {
                $pre = array('id' => (int)$pr['id'], 'de_nombre' => $pr['de_nombre'], 'destinatario' => $pr['destinatario'], 'cliente' => 'Web #' . $pr['id'] . ' · ' . $pr['whatsapp']);
            }
        } catch (Exception $e) {}
    }
    echo '<div class="card" id="alta"><h2>Nuevo pedido' . ($pre['id'] ? ' <span class="hint">· desde pedido web #' . (int)$pre['id'] . '</span>' : '') . '</h2>';
    echo '<form method="post" enctype="multipart/form-data">' . csrf_field() . '<input type="hidden" name="action" value="crear"><input type="hidden" name="pedido_id" value="' . (int)$pre['id'] . '">';
    echo '<div class="grid">';
    echo '<div><label>Nombre de quien regala (aparece en la página)</label><input type="text" name="de_nombre" maxlength="80" required value="' . h($pre['de_nombre']) . '"></div>';
    echo '<div><label>Para quién es (opcional)</label><input type="text" name="destinatario" maxlength="80" value="' . h($pre['destinatario']) . '"></div>';
    echo '<div><label>Cliente / referencia interna (opcional)</label><input type="text" name="cliente" maxlength="120" value="' . h($pre['cliente']) . '"></div>';
    if (F_AVISO) echo '<div><label>Email del cliente para avisos (opcional)</label><input type="text" name="aviso_email" maxlength="160" autocomplete="off"></div>';
    echo '</div>';
    echo '<label>Audio del mensaje</label><input type="file" name="audio" accept=".mp3,.m4a,.aac,.wav,audio/*" required>';
    echo '<p class="hint">Formatos: mp3, m4a, aac o wav (máx. ' . (int)MAX_AUDIO_MB . ' MB). Si el cliente manda un audio de WhatsApp (.opus), convertilo a mp3 antes.</p>';
    echo '<label>Foto (opcional)</label><input type="file" name="foto" accept="image/*">';
    echo '<p class="hint">JPG, PNG o WEBP (máx. ' . (int)MAX_PHOTO_MB . ' MB). Se redimensiona sola.</p>';
    echo '<label>Mensaje escrito (opcional)</label><textarea name="texto" maxlength="600"></textarea>';
    echo '<div class="grid"><div><label>Meses disponible (0 = sin vencimiento)</label><input type="number" name="meses" min="0" max="120" value="' . (int)DEFAULT_EXPIRY_MONTHS . '" style="max-width:160px"></div>';
    if (F_APERTURA) echo '<div><label>Fecha de apertura (opcional)</label><input type="text" name="abre" placeholder="AAAA-MM-DD" maxlength="10"><p class="hint">Hasta ese día se ve una cuenta regresiva y no se puede escuchar.</p></div>';
    echo '</div>';
    if (F_GESTION) echo '<label>Cambios del cliente después de la entrega</label><select name="edicion" style="width:100%;max-width:420px;padding:10px 12px;border:1px solid #bdb5a3;border-radius:8px;font:inherit"><option value="1">Habilitados (el cliente cambia desde su link)</option><option value="0">Los hacés vos (el cliente te los pide)</option></select>';
    echo '<p><button type="submit">Crear y obtener link + QR</button></p></form></div>';

    // ----- Listado -----
    $rows = db()->query('SELECT * FROM mensajes ORDER BY id DESC LIMIT 200')->fetchAll();
    echo '<div class="card"><h2>Pedidos (' . count($rows) . ')</h2>';
    if (!$rows) {
        echo '<p class="hint">Todavía no cargaste ninguno.</p>';
    } else {
        echo '<div class="scroll"><table><thead><tr><th>De</th><th>Para</th><th>Cliente</th><th>Se abre</th><th>Escuchó</th><th>Voces</th><th>Vence</th><th>Estado</th><th></th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $est = msg_status($r);
            $cls = $est === 'Activo' ? 'tag' : ($est === 'Vencido' ? 'tag exp' : 'tag off');
            $nResp = contar_aportes($r['id'], 'respuesta');
            $nVoz = contar_aportes($r['id'], 'aporte');
            echo '<tr><td>' . h($r['de_nombre']) . '</td><td>' . h($r['destinatario']) . '</td><td>' . h($r['cliente']) . '</td><td>' . (!empty($r['abre']) ? h(fmt_date($r['abre'])) : '—') . '</td><td>' . ($r['escuchado'] ? 'Sí, ' . h(fmt_date($r['escuchado'])) : '—') . '</td><td>' . ($nResp + $nVoz > 0 ? (int)$nResp . ' resp. / ' . (int)$nVoz . ' voces' : '—') . '</td><td>' . ($r['expira'] ? h(fmt_date($r['expira'])) : '—') . '</td>';
            echo '<td><span class="' . $cls . '">' . h($est) . '</span></td><td class="actions">';
            echo '<a class="btn sec small" href="index.php?ver=' . (int)$r['id'] . '">Link / QR</a> ';
            echo '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><button class="sec small" type="submit">' . ((int)$r['activo'] === 1 ? 'Desactivar' : 'Activar') . '</button></form> ';
            echo '<form method="post" onsubmit="return confirm(\'¿Eliminar este mensaje y sus archivos? No se puede deshacer.\')">' . csrf_field() . '<input type="hidden" name="action" value="borrar"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><button class="danger" type="submit">Eliminar</button></form>';
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</div>';
}
admin_foot();
