# Regalos con voz — sistema de mensajes (versión 2)

Cada regalo (cuadro, parlante, botella…) tiene un chip NFC y un QR de respaldo que abren una página con la voz del mensaje.
Un solo dominio y un solo hosting sirven a todos los clientes: cada regalo tiene su propio link, por ejemplo
`https://tudominio.com/m/7mpxcn4jx76c`.

## Qué trae la versión 2

Todo se enciende o apaga con `true` / `false` en `config.php`, así podés vender con lo básico y sumar el resto de a poco.

| Función | Qué hace | Interruptor |
|---|---|---|
| **Fecha de apertura** | Hasta esa fecha la página muestra una cuenta regresiva y el servidor **no entrega** el audio ni la foto | `F_APERTURA` |
| **Aviso "ya lo escuchó"** | Email a quien regaló la primera vez que se reproduce el audio, y cada vez que llega una respuesta o una voz nueva | `F_AVISO` |
| **Respuesta de voz** | Quien recibe el regalo graba una respuesta desde la misma página | `F_RESPUESTA` |
| **Voces familiares** | Un link aparte (`/a/…`) para que otras personas sumen su audio; aparecen en la página | `F_FAMILIAR` |
| **Gestión del cliente** | Link privado (`/g/…`): ve respuestas, oculta o borra voces y, si lo habilitás, cambia texto, foto, audio y fecha | `F_GESTION` |
| **Botón "Pedir un cuadro"** | Lleva a tu WhatsApp con el pedido armado. Se oculta si `WHATSAPP_NUMERO` está vacío | `F_CUADRO` |

## Archivos

| Archivo | Para qué sirve |
|---|---|
| `m.php` | Página pública: cuenta regresiva o reproductor, foto, texto, voces familiares, grabador de respuesta |
| `media.php` | Entrega audio, foto y voces (con soporte para iPhone). Respeta fecha de apertura, vencimiento y estado |
| `play.php` | Registra la primera escucha y manda el aviso (una sola vez) |
| `responder.php` | Recibe la respuesta de voz |
| `aporte.php` | Link de colaboración: página y recepción de voces familiares |
| `gestionar.php` | Link privado del cliente |
| `admin/index.php` | Tu panel: pedidos, links, QR, fecha de apertura, vigencia, cambios habilitados |
| `assets/rec.js` | Grabador de voz del navegador |
| `lib.php`, `ui.php`, `config.php` | Funciones, piezas de interfaz y configuración |
| `schema.sql` | Tablas para una instalación nueva (MySQL) |
| `migracion-v2.sql` | Para quien ya tenía la versión 1 instalada |
| `make-hash.php` | Genera la contraseña del panel (se usa una vez y se borra) |
| `uploads/` | Audios y fotos (bloqueada para acceso directo) |

Requiere PHP 7.3 o superior, MySQL y Apache con `mod_rewrite`. **Para grabar con el micrófono el sitio tiene que estar en HTTPS.**

## Instalación (sitio nuevo)

1. **Base de datos.** En phpMyAdmin elegí tu base, "SQL" o "Importar", y ejecutá `schema.sql`.
2. **Subir los archivos** a la raíz del dominio manteniendo las carpetas (incluida `assets/`).
3. **Editar `config.php`:** `BASE_URL` (con https, sin barra final), datos de la base, `ADMIN_USER`, `BRAND_NAME`,
   `WHATSAPP_NUMERO` y `MAIL_FROM` (una casilla real de tu dominio).
4. **Contraseña del panel.** Abrí `https://tudominio.com/make-hash.php`, escribí la contraseña, copiá la línea y reemplazá `ADMIN_HASH`.
   **Después borrá `make-hash.php`.**
5. **Probar:** `https://tudominio.com/admin/`, cargá un pedido de prueba y abrí el link desde tu celular.

## Si ya tenías la versión 1

1. En phpMyAdmin, pestaña "SQL": ejecutá **una sola vez** `migracion-v2.sql`. Los mensajes viejos siguen funcionando.
2. Subí los archivos nuevos. En Ferozo, para reemplazar un archivo ya subido usá "Editar" y pegá el contenido
   (el botón de subir no siempre sobrescribe). Los archivos nuevos (`ui.php`, `play.php`, `responder.php`, `aporte.php`,
   `gestionar.php`, `assets/rec.js`) sí se suben normal.
3. Reemplazá también `.htaccess` y `robots.txt`: traen las rutas nuevas `/a/…` y `/g/…`.
4. Pasá tus datos de la versión 1 a la nueva `config.php`.

## Uso por cada regalo

1. **Nuevo pedido:** quién regala, para quién es, audio, foto, texto, meses de vigencia y, si querés, fecha de apertura y email de avisos.
2. En el detalle del pedido tenés tres links:
   - **Link del regalo** → va en el chip NFC y en el QR. Es el que abre el destinatario.
   - **Link de colaboración** → se lo pasa el cliente a familiares y amigos.
   - **Link privado de gestión** → es solo para el cliente. El panel te arma un **mensaje listo para copiar y mandarle por WhatsApp**.
3. **Probá el link del regalo** y leé el chip y el QR con un iPhone y con un Android antes de entregar.
4. Si probaste desde un celular sin haber iniciado sesión en el panel, la prueba cuenta como "escuchado" y manda el aviso.
   Usá **Reiniciar contadores** antes de entregar. Las pruebas que hacés en el mismo navegador donde tenés abierto el panel no cuentan.

### Cambios del cliente: gratis o pagos

Por pedido elegís **"Habilitados"** (el cliente cambia desde su link) o **"Los hacés vos"**. En ese caso el cliente ve un botón para
pedírtelo por WhatsApp. Sirve para cobrar cada cambio o un pack anual.

### Vigencia

Cada mensaje vence a los meses que definas (por defecto 24; 0 = sin vencimiento). Para **vender una renovación**, en el detalle usá
"Extender vigencia (meses)": suma a la fecha de vencimiento actual.

## Audios

- El audio principal que subís vos: **mp3, m4a, aac o wav** (los de WhatsApp vienen en `.opus`: convertilos).

      ffmpeg -i audio.opus -codec:a libmp3lame -q:a 4 audio.mp3

- Las respuestas y voces familiares grabadas desde el celular se guardan en el formato que genera el navegador
  (m4a en iPhone, y m4a o webm en Android/Chrome). Si un iPhone muy viejo no reproduce un webm, se puede descargar.
- Si algo no sube, el hosting puede tener un límite bajo (`upload_max_filesize` / `post_max_size`).

## Seguridad y privacidad

- Antes de la fecha de apertura el audio y la foto no salen del servidor (se prueba en `media.php`), no solo se esconden en la página.
- Los tres links son largos y aleatorios, y distintos entre sí: el link del regalo no sirve para gestionar ni para sumar voces.
- Las respuestas del destinatario nunca se muestran en la página pública: solo las ve el cliente en su link de gestión.
- Hay topes (`MAX_RESPUESTAS`, `MAX_APORTES`, `MAX_REPLY_MB`) y un campo trampa contra robots.
- Son **voces de personas, a veces de menores**. Conviene escribir en tu sitio qué se guarda, por cuánto tiempo y cómo se borra
  (al eliminar un pedido se borran también sus respuestas y voces).
- Los links los puede abrir cualquiera que los tenga. Las páginas no se indexan en buscadores.

## Cosas para tener presentes

- **Emails.** Se envían con la función `mail()` de PHP. En algunos hostings llegan a spam: usá una casilla real en `MAIL_FROM`
  y probalo con tu propio email antes de vender. Si no llegan, el panel y el link de gestión muestran lo mismo.
- **Copias de seguridad.** Hacé copia periódica de la base de datos y de la carpeta `uploads/`.
- **Si `/m/código` da 404:** puede que el hosting no tenga `mod_rewrite`. Probá `m.php?c=código`
  (`aporte.php?k=` y `gestionar.php?g=` para los otros) y cambiá `msg_url()`, `collab_url()` y `manage_url()` en `lib.php`.
- Probá un pedido completo de punta a punta en tu hosting real antes de usarlo en serio.

## Pendientes posibles

Transcripción automática del audio, video, aviso por WhatsApp en vez de email (requiere la API de WhatsApp Business),
pago online de renovaciones y cambios.

## Novedad v2.2: pedidos desde la web

La página de venta (GitHub Pages) manda cada pedido a `pedido.php`; aparece en tu panel en **"Pedidos de la web"** con botón de WhatsApp al cliente, y **"Cargar audio"** abre el alta con los datos ya completos. Al crear el regalo, el pedido pasa solo a "listo".

1. En phpMyAdmin ejecutá **una vez** `migracion-v2.2.sql` (instalación nueva: ya viene en `schema.sql`).
2. Subí `pedido.php` y reemplazá `admin/index.php` y `config.php` (o copiale a tu config las líneas nuevas: `PEDIDOS_ORIGENES`, `PEDIDOS_EMAIL`, `PEDIDOS_POR_HORA`).
3. En `config.php`: `PEDIDOS_ORIGENES` con la dirección de tu web (`https://chentina.com.ar`); `PEDIDOS_EMAIL` si querés aviso por mail.
4. En el `index.html` de la web, completá `var PEDIDO_URL="https://TU-DOMINIO/pedido.php";`.
5. Probá un pedido desde la web y verificá que aparezca en `/admin/`.

Protecciones: solo acepta pedidos de los orígenes autorizados, tope por IP por hora, trampa anti-robots y límites de tamaño.
