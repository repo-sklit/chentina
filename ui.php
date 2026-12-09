<?php
// ui.php — piezas de interfaz pública compartidas (cabecera, estilos, grabador de voz)
require_once __DIR__ . '/lib.php';

function public_head($title) {
    echo '<!doctype html><html lang="es"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="robots" content="noindex, nofollow">';
    echo '<title>' . h($title) . '</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">';
    echo '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">';
    echo '<style>
*{box-sizing:border-box}
[hidden]{display:none!important}
body{margin:0;background:#F6F1E7;color:#1B1A17;font-family:"Inter",system-ui,sans-serif;-webkit-text-size-adjust:100%}
.wrap{max-width:460px;margin:0 auto;padding:32px 24px 28px;min-height:100vh;display:flex;flex-direction:column;gap:20px}
.kicker{font-family:"Space Grotesk",sans-serif;font-weight:700;font-size:13px;letter-spacing:.14em;color:#B8321F;margin:0;text-transform:uppercase}
h1{margin:0;font-family:"Space Grotesk",sans-serif;font-weight:700;font-size:38px;line-height:1.02;letter-spacing:-.02em}
h2{margin:0;font-family:"Space Grotesk",sans-serif;font-weight:700;font-size:22px;line-height:1.1}
.photo{width:100%;border-radius:18px;display:block;max-height:340px;object-fit:cover;background:#E6DCC8}
.card{background:#fff;border-radius:20px;padding:20px;display:flex;flex-direction:column;gap:16px}
.wave{position:relative;display:flex;align-items:center;gap:2px;height:56px}
.bar{flex:1 1 0;min-width:0;border-radius:3px;background:#CFC5B0}
.bar.on{background:#B8321F}
.seek{position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer;margin:0}
.seek:focus-visible{opacity:.001;outline:3px solid #1B1A17}
.row{display:flex;align-items:center;gap:14px}
.play{width:64px;height:64px;border-radius:50%;border:0;background:#B8321F;color:#fff;display:flex;align-items:center;justify-content:center;cursor:pointer;padding:0;flex:none}
.play:focus-visible{outline:3px solid #1B1A17;outline-offset:2px}
.play .ic-pause{display:none}
.play.is-playing .ic-pause{display:block}
.play.is-playing .ic-play{display:none}
.plabel{font-weight:600;font-size:17px}
.time{margin-top:2px;font-size:14px;color:#4A463F}
.msg{margin:0;font-size:16px;line-height:1.5;white-space:pre-line}
.foot{margin-top:auto;display:flex;flex-direction:column;gap:12px}
.btn{display:block;text-align:center;padding:14px 16px;border:2px solid #1B1A17;border-radius:999px;color:#1B1A17;font-weight:600;font-size:16px;text-decoration:none;background:transparent;font-family:inherit;cursor:pointer;width:100%}
.btn.fill{background:#B8321F;border-color:#B8321F;color:#fff}
.btn:focus-visible{outline:3px solid #1B1A17;outline-offset:2px}
.btn[disabled]{opacity:.55;cursor:default}
.small{text-align:center;font-size:13px;color:#4A463F}
.count{display:grid;grid-template-columns:1.5fr 1fr 1fr 1fr;gap:10px}
.count div{background:#fff;border-radius:16px;padding:14px 4px;text-align:center}
.count b{display:block;font-family:"Space Grotesk",sans-serif;font-size:32px;line-height:1}
.count span{display:block;margin-top:6px;font-size:12px;color:#4A463F}
.voices{display:flex;flex-direction:column;gap:12px}
.voice{background:#fff;border-radius:16px;padding:14px 16px;display:flex;flex-direction:column;gap:8px}
.voice b{font-weight:600}
.voice audio{width:100%;height:40px}
.rec{background:#fff;border-radius:20px;padding:20px;display:flex;flex-direction:column;gap:14px}
.rec label{font-weight:600;font-size:14px}
.rec input[type=text]{width:100%;padding:12px 14px;border:1px solid #bdb5a3;border-radius:12px;font:inherit;background:#fff}
.rec input[type=text]:focus-visible{outline:3px solid #1B1A17}
.rec-live{display:flex;align-items:center;gap:14px}
.rec-dot{width:14px;height:14px;border-radius:50%;background:#B8321F;animation:pulse 1s infinite}
@keyframes pulse{50%{opacity:.25}}
.rec-timer{font-family:"Space Grotesk",sans-serif;font-weight:700;font-size:26px;flex:1}
.rec-msg{margin:0;font-size:14px;color:#8f1d10}
.rec audio{width:100%}
.rec-or{font-size:13px;color:#4A463F;text-align:center}
.rec-filebtn{display:block;text-align:center;padding:11px 14px;border:2px solid #1B1A17;border-radius:999px;font-weight:600;font-size:15px;cursor:pointer}
.rec-filebtn:focus-within{outline:3px solid #1B1A17;outline-offset:2px}
.rec-ok{margin:0;font-weight:600;line-height:1.4}
.hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
</style></head><body>';
}

// Grabador de voz: graba desde el celular o permite elegir un audio.
// $endpoint: URL que recibe el POST. $fields: campos fijos a enviar. $o: opciones (titulo, ayuda, boton, ok, pedirNombre, nombreObligatorio)
function render_recorder($endpoint, $fields, $o) {
    static $scriptDone = false;
    $titulo = isset($o['titulo']) ? $o['titulo'] : '';
    $ayuda = isset($o['ayuda']) ? $o['ayuda'] : '';
    $boton = isset($o['boton']) ? $o['boton'] : 'Grabar mi voz';
    $ok = isset($o['ok']) ? $o['ok'] : 'Listo, tu audio fue enviado.';
    $pedirNombre = !empty($o['pedirNombre']);
    $obligatorio = !empty($o['nombreObligatorio']);
    $label = isset($o['nombreLabel']) ? $o['nombreLabel'] : 'Tu nombre';
    echo '<div class="rec" data-endpoint="' . h($endpoint) . '" data-fields="' . h(json_encode($fields)) . '" data-max="' . (int)MAX_REC_SECONDS . '" data-need-name="' . ($obligatorio ? '1' : '0') . '" data-state="idle">';
    if ($titulo !== '') echo '<h2>' . h($titulo) . '</h2>';
    if ($ayuda !== '') echo '<p class="msg">' . h($ayuda) . '</p>';
    if ($pedirNombre) {
        echo '<div data-s="idle ready"><label>' . h($label) . ($obligatorio ? '' : ' (opcional)') . '</label>';
        echo '<input class="rec-name" type="text" maxlength="80" autocomplete="name"></div>';
    }
    echo '<div class="hp" aria-hidden="true"><input class="rec-web" type="text" tabindex="-1" autocomplete="off" name="web"></div>';
    echo '<button class="btn fill rec-start" type="button" data-s="idle">' . h($boton) . '</button>';
    echo '<div class="rec-live" data-s="rec" hidden><span class="rec-dot" aria-hidden="true"></span><span class="rec-timer" role="timer" aria-live="off">0:00</span>';
    echo '<button class="btn rec-stop" type="button" style="width:auto;padding:12px 20px">Terminar</button></div>';
    echo '<div data-s="ready" hidden style="display:flex;flex-direction:column;gap:12px"><audio class="rec-preview" controls></audio>';
    echo '<button class="btn fill rec-send" type="button">Enviar</button>';
    echo '<button class="btn rec-again" type="button">Volver a grabar</button></div>';
    echo '<div data-s="idle" class="rec-alt"><div class="rec-or" style="margin-bottom:8px">o elegí un audio que ya tengas</div>';
    echo '<label class="rec-filebtn">Elegir un audio<input class="rec-file" type="file" accept="audio/*" hidden></label></div>';
    echo '<p class="rec-ok" data-s="done" hidden>' . h($ok) . '</p>';
    echo '<p class="rec-msg" role="alert"></p>';
    echo '</div>';
    if (!$scriptDone) {
        $scriptDone = true;
        echo '<script src="' . h(rtrim(BASE_URL, '/') . '/assets/rec.js') . '" defer></script>';
    }
}
