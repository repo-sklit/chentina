<?php
// ============================================================
//  CONFIGURACIÓN — completá estos datos antes de usar el sistema
// ============================================================

// Dirección pública del sitio, sin barra final. Los links del NFC/QR salen de acá.
define('BASE_URL', 'https://TU-DOMINIO.com');

// Base de datos MySQL (la que creás en el panel de tu hosting)
define('DB_HOST', 'localhost');
define('DB_NAME', 'TU_BASE');
define('DB_USER', 'TU_USUARIO');
define('DB_PASS', 'TU_CLAVE');

// Acceso al panel /admin/
define('ADMIN_USER', 'admin');
define('ADMIN_HASH', 'PEGAR_AQUI_EL_HASH');   // se genera con make-hash.php

// Marca que aparece al pie de la página del mensaje
define('BRAND_NAME', 'CHENTINA');

// Cuántos meses queda disponible cada mensaje (0 = sin vencimiento)
define('DEFAULT_EXPIRY_MONTHS', 24);

// Límites de subida (el hosting también tiene los suyos en php.ini)
define('MAX_AUDIO_MB', 15);
define('MAX_PHOTO_MB', 10);

// Carpeta donde se guardan audios y fotos (no se sirve directo)
define('UPLOAD_DIR', __DIR__ . '/uploads');

// ------------------------------------------------------------
//  FUNCIONES EXTRA — cada una se enciende o apaga con true / false
// ------------------------------------------------------------

// Fecha de apertura: el mensaje muestra una cuenta regresiva y no entrega el audio antes de esa fecha.
define('F_APERTURA', true);

// Aviso por email a quien regaló: cuando lo escuchan por primera vez y cuando alguien responde o suma su voz.
define('F_AVISO', true);

// Respuesta de voz: quien recibe el regalo puede grabar una respuesta desde la misma página.
define('F_RESPUESTA', true);

// Voces familiares: otras personas suman su audio con un link de colaboración.
define('F_FAMILIAR', true);

// Gestión: quien regaló tiene un link privado para cambiar texto, foto y audio, y moderar las voces.
// Cada pedido puede tener los cambios habilitados o no (lo decidís en el panel). Útil si cobrás los cambios.
define('F_GESTION', true);

// WhatsApp del negocio, con código de país y sin signos: 5491122334455. Vacío = se ocultan los botones que lo usan.
// Se usa para el botón "Pedí tu cuadro con este audio" y para "Pedir un cambio" cuando los cambios están deshabilitados.
define('WHATSAPP_NUMERO', '5491161281740');
define('F_CUADRO', true);

// Email desde el que salen los avisos. Conviene una casilla real de tu dominio (mejora que no caiga en spam).
define('MAIL_FROM', 'avisos@TU-DOMINIO.com');

// Topes para que nadie llene el hosting
define('MAX_RESPUESTAS', 10);     // respuestas de voz por mensaje
define('MAX_APORTES', 20);        // voces familiares por mensaje
define('MAX_REPLY_MB', 8);        // peso máximo de cada respuesta o aporte
define('MAX_REC_SECONDS', 120);   // duración máxima al grabar desde el celular

// ------------------------------------------------------------
//  PEDIDOS DESDE LA WEB (formulario de la página de venta)
// ------------------------------------------------------------
// Páginas autorizadas a enviar pedidos a pedido.php, separadas por coma, sin barra final.
define('PEDIDOS_ORIGENES', 'https://chentina.com.ar,https://www.chentina.com.ar');
// Email donde te llega el aviso de cada pedido nuevo (vacío = sin aviso). Usa MAIL_FROM como remitente y F_AVISO debe estar en true.
define('PEDIDOS_EMAIL', '');
// Máximo de pedidos por persona (misma IP) por hora, para frenar el spam
define('PEDIDOS_POR_HORA', 5);

// Solo para pruebas locales con SQLite (dejar comentado en el hosting):
// define('DB_DSN', 'sqlite:/ruta/prueba.db');
