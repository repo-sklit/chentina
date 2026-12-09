// rec.js — grabador de voz para la página del regalo (sin dependencias)
(function () {
  var TYPES = ['audio/mp4;codecs=mp4a.40.2', 'audio/mp4', 'audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus'];

  function pickType() {
    if (!window.MediaRecorder || !MediaRecorder.isTypeSupported) return '';
    for (var i = 0; i < TYPES.length; i++) {
      if (MediaRecorder.isTypeSupported(TYPES[i])) return TYPES[i];
    }
    return '';
  }
  function extFor(mime, name) {
    mime = (mime || '').toLowerCase();
    if (mime.indexOf('mp4') > -1) return 'm4a';
    if (mime.indexOf('ogg') > -1) return 'ogg';
    if (mime.indexOf('webm') > -1) return 'webm';
    var m = /\.([a-z0-9]+)$/i.exec(name || '');
    return m ? m[1].toLowerCase() : 'm4a';
  }
  function fmt(s) {
    s = Math.floor(s);
    return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2);
  }

  function init(root) {
    function q(s) { return root.querySelector(s); }
    var endpoint = root.getAttribute('data-endpoint');
    var fields = {};
    try { fields = JSON.parse(root.getAttribute('data-fields') || '{}'); } catch (e) {}
    var maxSec = parseInt(root.getAttribute('data-max') || '120', 10);
    var needName = root.getAttribute('data-need-name') === '1';
    var startB = q('.rec-start'), stopB = q('.rec-stop'), timer = q('.rec-timer');
    var prev = q('.rec-preview'), sendB = q('.rec-send'), againB = q('.rec-again');
    var msg = q('.rec-msg'), fileIn = q('.rec-file'), nameIn = q('.rec-name'), hp = q('.rec-web');
    var blob = null, blobName = 'grabacion.m4a', stream = null, recorder = null, chunks = [], t0 = 0, tick = null, previewUrl = null;

    function setState(s) {
      root.setAttribute('data-state', s);
      var els = root.querySelectorAll('[data-s]');
      for (var i = 0; i < els.length; i++) {
        var list = els[i].getAttribute('data-s').split(' ');
        els[i].hidden = list.indexOf(s) === -1;
      }
    }
    function err(t) { msg.textContent = t || ''; }
    function stopTracks() {
      if (stream) { var tr = stream.getTracks(); for (var i = 0; i < tr.length; i++) tr[i].stop(); stream = null; }
    }
    function setBlob(b, name) {
      blob = b; blobName = name;
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      previewUrl = URL.createObjectURL(b);
      prev.src = previewUrl;
      setState('ready');
    }

    startB.addEventListener('click', function () {
      err('');
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || !window.MediaRecorder) {
        err('Este navegador no permite grabar desde acá. Elegí un audio que ya tengas.');
        return;
      }
      navigator.mediaDevices.getUserMedia({ audio: true }).then(function (s) {
        stream = s;
        var type = pickType();
        try { recorder = type ? new MediaRecorder(s, { mimeType: type }) : new MediaRecorder(s); }
        catch (e) { recorder = new MediaRecorder(s); }
        chunks = [];
        recorder.ondataavailable = function (e) { if (e.data && e.data.size) chunks.push(e.data); };
        recorder.onstop = function () {
          clearInterval(tick);
          stopTracks();
          var mime = recorder.mimeType || type || 'audio/mp4';
          var b = new Blob(chunks, { type: mime });
          if (!b.size) { err('No se grabó nada. Probá de nuevo.'); setState('idle'); return; }
          setBlob(b, 'grabacion.' + extFor(mime, ''));
        };
        recorder.start();
        t0 = Date.now();
        timer.textContent = '0:00';
        tick = setInterval(function () {
          var el = (Date.now() - t0) / 1000;
          timer.textContent = fmt(el);
          if (el >= maxSec && recorder && recorder.state === 'recording') recorder.stop();
        }, 250);
        setState('rec');
      }).catch(function () {
        err('No pudimos usar el micrófono. Revisá el permiso del navegador o elegí un audio que ya tengas.');
      });
    });

    stopB.addEventListener('click', function () {
      if (recorder && recorder.state === 'recording') recorder.stop();
    });

    againB.addEventListener('click', function () {
      blob = null; prev.removeAttribute('src'); fileIn.value = ''; err(''); setState('idle');
    });

    fileIn.addEventListener('change', function () {
      err('');
      var f = fileIn.files && fileIn.files[0];
      if (!f) return;
      var ext = extFor(f.type, f.name);
      setBlob(f, 'audio.' + ext);
    });

    sendB.addEventListener('click', function () {
      err('');
      if (needName && (!nameIn || !nameIn.value.replace(/\s+/g, ''))) { err('Escribí tu nombre para que se sepa quién habla.'); if (nameIn) nameIn.focus(); return; }
      if (!blob) return;
      var fd = new FormData();
      for (var k in fields) { if (Object.prototype.hasOwnProperty.call(fields, k)) fd.append(k, fields[k]); }
      if (nameIn) fd.append('nombre', nameIn.value);
      if (hp) fd.append('web', hp.value);
      fd.append('audio', blob, blobName);
      sendB.disabled = true; sendB.textContent = 'Enviando…';
      fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Respuesta inesperada del servidor.' }; }); })
        .then(function (j) {
          sendB.disabled = false; sendB.textContent = 'Enviar';
          if (j && j.ok) { setState('done'); }
          else { err((j && j.error) || 'No se pudo enviar. Probá de nuevo.'); }
        })
        .catch(function () {
          sendB.disabled = false; sendB.textContent = 'Enviar';
          err('Se cortó la conexión. Probá de nuevo.');
        });
    });

    setState('idle');
  }

  function boot() {
    var list = document.querySelectorAll('.rec');
    for (var i = 0; i < list.length; i++) init(list[i]);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
