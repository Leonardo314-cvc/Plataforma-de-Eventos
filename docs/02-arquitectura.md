# Documento de Arquitectura de Software y Diseño de Base de Datos

**Proyecto:** Plataforma web de eventos de cualquier categoría (XAMPP local — equipo de 2 desarrolladores)  
**Versión del documento:** 1.5  
**Fuente de verdad:** `docs/01-requisitos.md` (v1.3), `docs/03-diseno.md` (v1.2), `docs/04-api.md` (v1.0) y `AGENTS.md`  
**Cambios v1.5:** Hojas CSS por página, `layout.css` y `theme.css` (apariencia Claro/Oscuro) con su script `theme.js` (§2 y §10.2), alineado con `docs/03-diseno.md` §3.7, §3.8 y §11. Nombres de los JS de página corregidos según los archivos reales (`event.js`, `my-registrations.js`, `organizer-dashboard.js`) y añadidos `event-card.js`, `profile.js` y `my-favorites.js`.  
**Stack:** HTML5, CSS3, JavaScript vanilla (`fetch`), PHP 8 (PDO con sentencias preparadas), MySQL/MariaDB (`InnoDB`, `utf8mb4`).  

---

## 1. Arquitectura general y flujo de una petición

### 1.1 Capas del sistema

El sistema adopta una arquitectura cliente-servidor de **4 capas desacopladas**, sin frameworks externos ni renderizado HTML mezclado con consultas SQL:

1. **Presentación (`public/`):** Páginas PHP livianas (`public/*.php`) que incluyen partials compartidos (`src/partials/header.php`, `src/partials/footer.php`) y guardas de sesión en servidor para páginas privadas (redirección a `login.php`), junto con hojas de estilo CSS3 con variables compartidas (`:root`, sin estilos en línea) y módulos JavaScript vanilla. Todos los datos dinámicos siguen cargándose mediante `fetch` usando el wrapper centralizado `public/assets/js/api.js`, escapando los textos con `textContent` / utilidades de escape antes de insertarlos en el DOM y sin ejecutar consultas SQL de negocio en las vistas.
2. **API JSON (`api/`):** Endpoints HTTP REST-like con rutas `/api/<resource>/<action>.php` que intercambian JSON (sin subida de archivos), invocan validaciones/autorización/servicios de `src/` y devuelven el contrato unificado. Todas las mutaciones usan **`POST`**; un mismo archivo puede atender `GET` y `POST` cuando lista y modera el mismo recurso (`api/admin/*`). **Única excepción de contenido:** `GET /api/organizer/export_csv.php` (V3) devuelve `text/csv; charset=utf-8` (con BOM) en respuesta exitosa `200 OK`, manteniendo siempre el sobre JSON estándar en errores:
   ```json
   {
     "success": true,
     "data": {},
     "error": null
   }
   ```
   O en caso de fallo:
   ```json
   {
     "success": false,
     "data": null,
     "error": {
       "code": "CAPACITY_EXCEEDED",
       "message": "No quedan cupos disponibles para este evento."
     }
   }
   ```
3. **Núcleo de dominio e infraestructura (`src/`):** Contiene configuración (`config/`), conexión PDO singleton (`db/`), gestión de sesión/CSRF/RBAC/propiedad (`auth/`), partials compartidos de presentación (`partials/`), helpers transversales de respuesta, validación y galería de imágenes (`helpers/`), y lógica transaccional crítica (`services/`).
4. **Persistencia (`database/`):** Base de datos MySQL/MariaDB `events_platform` con motor transaccional `InnoDB`, codificación `utf8mb4_unicode_ci`, integridad referencial estricta (`ON DELETE`) e índices diseñados para catálogo, aforo atómico y *short polling*.

```mermaid
flowchart LR
    U["Navegador (public/*.php + CSS3 + Vanilla JS)"] -->|"Navegación HTTP (guardas + partials)"| PHP["Páginas PHP livianas (public/*.php)"]
    PHP -->|"include"| PRT["src/partials/ + auth/guards"]
    U -->|"fetch /api/resource/action.php"| API["Capa API (api/)"]
    API -->|"Auth, CSRF, Validación"| SRC["Capa Dominio y Helpers (src/)"]
    API -->|"Escaneo de galería"| IMG["public/assets/img/"]
    SRC -->|"PDO Prepared Statements + Transacciones"| DB[("MySQL / MariaDB InnoDB (database/)")]
    DB -->|"Filas / Locks FOR UPDATE"| SRC
    SRC -->|"JSON estándar + HTTP status"| API
    API -->|"JSON {success, data, error}"| U
```

### 1.2 Flujo completo de una petición (ejemplo: inscripción a evento)

Ejemplo representativo: `POST /api/registrations/create.php` (inscripción gratuita o con pago simulado).

1. **Cliente (`public/`):** El usuario hace clic en confirmar inscripción. El script de página (`event.js`) llama a `apiRequest('api/registrations/create.php', { method: 'POST', body: { ... } })` en `assets/js/api.js`.
2. **Wrapper `api.js`:** Adjunta credenciales de sesión (`credentials: 'same-origin'`), cabecera `Content-Type: application/json` y la cabecera `X-CSRF-Token` obtenida previamente de `GET /api/auth/me.php`.
3. **Bootstrap en API (`api/registrations/create.php`):** Carga `src/bootstrap.php` (configura cabeceras JSON, zona horaria `date_default_timezone_set('America/Lima')`, manejo controlado de excepciones sin filtrar stack traces en respuesta y sesión segura).
4. **Método HTTP y Auth:** Verifica que el método sea `POST`. Invoca `require_auth($pdo)` para validar que exista `$_SESSION['user_id']` y que el usuario siga en `users.status = 'active'` (RF-02, RNF-06).
5. **Validación CSRF:** Invoca `require_csrf()` comparando `$_SERVER['HTTP_X_CSRF_TOKEN']` contra `$_SESSION['csrf_token']` con `hash_equals()`.
6. **Validación de entrada:** Decodifica el JSON del cuerpo y valida tipos/rangos (`event_id` entero positivo, método/resultado simulado si aplica) antes de tocar la base de datos.
7. **Lógica transaccional (`src/services/registration_service.php`):** Abre transacción PDO (`beginTransaction()`), ejecuta `SELECT ... FOR UPDATE` sobre la fila del evento en `events`, verifica reglas de negocio (`status = 'published'`, `organizer_id !== user_id`, fecha válida, duplicado, cupos disponibles), inserta/reactiva en `registrations`, registra pago simulado en `payments` si `price > 0`, genera `qr_token` (V2) y confirma con `commit()` (o `rollBack()` ante cualquier error).
8. **Respuesta JSON:** `json_success($payload, 201)` o `json_error($code, $message, $httpStatus)` emite el sobre estándar y termina la ejecución.
9. **Actualización de UI:** `api.js` parsea la respuesta; si `success === false`, muestra el mensaje en español escapado con `textContent`; si `success === true`, actualiza cupos y estado en la vista.

### 1.3 Consideraciones de despliegue local en XAMPP

- `[SUPUESTO]` El proyecto se aloja en `htdocs/<nombre-proyecto>/`, por lo que `public/assets/js/api.js` resolverá las rutas de forma relativa a la raíz del proyecto (o mediante un `<meta name="api-base">` / cálculo automático de prefijo) para funcionar sin depender de un VirtualHost dedicado.
- `[SUPUESTO]` Se protegerán los directorios privados (`src/`, `database/`, `docs/`) mediante `.htaccess` con `Require all denied` en Apache 2.4, además de recomendar configurar el `DocumentRoot` de Apache hacia `public/` o usar reescritura limpia si el proyecto se sirve desde subcarpeta.

---

## 2. Estructura final de carpetas y archivos

Las vistas de `public/` son páginas PHP livianas (`public/*.php`) que renderizan el cascarón común mediante `src/partials/header.php` y `src/partials/footer.php` y aplican guardas de sesión en servidor antes de emitir HTML en rutas privadas; todo el contenido dinámico sigue cargándose por `fetch` contra la API JSON (`/api/<resource>/<action>.php`). Esto evita duplicar encabezados/footers HTML, protege rutas privadas antes del renderizado, impide mezclar SQL de negocio en vistas y reduce conflictos Git entre los 2 desarrolladores.

```text
/
├── AGENTS.md                                  # Reglas del proyecto (existente)
├── docs/
│   ├── 01-requisitos.md                       # SRS fuente de verdad (existente)
│   ├── 02-arquitectura.md                     # Arquitectura, diseño BD y diagrama ER (este documento)
│   ├── 03-diseno.md                           # Guía visual, wireframes y tokens CSS (existente)
│   └── 04-api.md                              # Contratos detallados request/response (existente)
├── database/
│   ├── schema.sql                             # DDL MySQL/MariaDB InnoDB utf8mb4 (V1 + V2 + V3 notifications)
│   └── seed.sql                               # [Otra fase] Datos semilla (categorías, sala general, admin V3, demo)
├── src/
│   ├── .htaccess                              # Bloqueo de acceso HTTP directo (Require all denied)
│   ├── bootstrap.php                          # Inicialización común (date_default_timezone_set('America/Lima'), error handler JSON, sesión)
│   ├── config/
│   │   ├── app.php                            # Constantes de entorno (APP_ENV, moneda PEN, límites de polling/paginación)
│   │   └── database.php                       # Parámetros de conexión XAMPP (host, dbname, user, pass, charset)
│   ├── db/
│   │   └── connection.php                     # Singleton PDO (ATTR_ERRMODE_EXCEPTION, ATTR_EMULATE_PREPARES=false, SET time_zone='-05:00')
│   ├── auth/
│   │   ├── session.php                        # Configuración segura de cookie PHP, inicio/cierre de sesión y regeneration
│   │   ├── csrf.php                           # Generación y verificación timing-safe de token CSRF
│   │   └── guards.php                         # Guardas API (require_auth, require_role, require_event_owner) y de página (require_page_auth, require_page_role)
│   ├── partials/
│   │   ├── header.php                         # [V1] Cabecera HTML común, navbar (con botón Claro/Oscuro), meta csrf-token, theme.js en <head>, CSS base y $pageStyles
│   │   └── footer.php                         # [V1] Pie HTML común y carga de scripts base (api.js, layout.js)
│   ├── helpers/
│   │   ├── response.php                       # json_success(), json_error() con códigos HTTP consistentes
│   │   ├── validator.php                      # Validación de strings, emails, fechas, decimales, enums
│   │   ├── gallery.php                        # Escaneo de galerías (events/avatars) y validación basename contra carpeta
│   │   └── csv.php                            # [V3] Exportación UTF-8 con BOM y neutralización contra CSV Injection
│   └── services/
│       ├── registration_service.php           # Transacción atómica FOR UPDATE, pago simulado, cancelación y reembolso
│       ├── revenue_service.php                # Cálculo de ingresos brutos, reembolsos y netos simulados
│       ├── qr_service.php                     # [V2] Generación de qr_token criptográfico y check-in atómico
│       └── notification_service.php           # [V3] Inserción de notificaciones internas en eventos clave
├── api/
│   ├── auth/
│   │   ├── register.php                       # [V1] POST registro de usuario
│   │   ├── login.php                          # [V1] POST login + session_regenerate_id(true)
│   │   ├── logout.php                         # [V1] POST cierre de sesión (requiere CSRF)
│   │   └── me.php                             # [V1] GET estado de sesión actual + csrf_token
│   ├── profile/
│   │   ├── show.php                           # [V1] GET perfil propio
│   │   ├── update.php                         # [V1] POST actualizar nombre, bio, teléfono, avatar
│   │   └── password.php                       # [V1] POST cambio de contraseña validando actual
│   ├── categories/
│   │   └── list.php                           # [V1] GET catálogo de categorías activas
│   ├── events/
│   │   ├── list.php                           # [V1] GET catálogo público paginado con búsqueda y filtros
│   │   ├── show.php                           # [V1] GET detalle del evento (respeta visibilidad draft/suspended y online_url)
│   │   ├── create.php                         # [V1] POST crear evento propio (en V3 dispara RF-33 si status=published)
│   │   ├── update.php                         # [V1] POST editar evento propio (bloqueado si suspended; valida capacity >= confirmed + checked_in)
│   │   ├── delete.php                         # [V1] POST exige action explícito delete|cancel (sin 'auto'): borrar físico (0 inscritos) o cancelar lógico (>= 1)
│   │   ├── gallery.php                        # [V1] GET lista imágenes disponibles en la galería de portadas (y opcionalmente avatares [SUPUESTO])
│   │   └── calendar_map.php                   # [V3] GET eventos filtrados por rango mensual / coordenadas mapa
│   ├── registrations/
│   │   ├── create.php                         # [V1] POST inscripción gratuita o pago simulado (transacción atómica)
│   │   ├── my.php                             # [V1] GET "Mis inscripciones" clasificadas (próximas/pasadas/canceladas)
│   │   ├── cancel.php                         # [V1] POST cancelar inscripción propia antes de start_datetime
│   │   └── qr_validate.php                    # [V2] POST validar entrada QR por el organizador dueño del evento
│   ├── favorites/
│   │   ├── list.php                           # [V1] GET "Mis favoritos"
│   │   └── toggle.php                         # [V1] POST agregar o quitar favorito
│   ├── organizer/
│   │   ├── events.php                         # [V1] GET eventos del organizador autenticado con métricas resumen
│   │   ├── attendees.php                      # [V1] GET asistentes paginados de SU evento (previene IDOR)
│   │   ├── revenue.php                        # [V1] GET ingresos simulados detallados por evento y totales
│   │   ├── reviews.php                        # [V2] GET lista reseñas recibidas en los eventos del organizador (pestaña Reseñas)
│   │   └── export_csv.php                     # [V3] GET descarga CSV segura de asistentes de SU evento
│   ├── reviews/
│   │   ├── list.php                           # [V2] GET reseñas y promedio del evento
│   │   ├── upsert.php                         # [V2] POST crear o editar propia reseña (valida RN-04)
│   │   └── delete.php                         # [V2] POST eliminar propia reseña
│   ├── chat/
│   │   ├── rooms.php                          # [V2] GET listar chat general + salas públicas + salas privadas propias
│   │   ├── room.php                           # [V2] GET detalle de sala (miembros solo para miembros, invite_code solo al dueño)
│   │   ├── create_room.php                    # [V2] POST crear sala pública o privada (genera invite_code)
│   │   ├── join_room.php                      # [V2] POST unirse a sala pública o privada (exclusivamente por invite_code)
│   │   ├── messages.php                       # [V2] GET mensajes por since_id (polling) o before_id (historial)
│   │   ├── send.php                           # [V2] POST enviar mensaje (máx 500 chars; general/public no crean membresía al enviar)
│   │   └── manage_member.php                  # [V2] POST expulsar miembro o regenerar invite_code (creador de sala privada)
│   ├── notifications/
│   │   ├── list.php                           # [V3] GET notificaciones propias y contador de no leídas (desplegable del navbar)
│   │   ├── read.php                           # [V3] POST marcar una notificación propia como leída
│   │   └── read_all.php                       # [V3] POST marcar todas las notificaciones propias como leídas [SUPUESTO]
│   └── admin/
│       ├── summary.php                        # [V3] GET estadísticas globales de plataforma
│       ├── events.php                         # [V3] GET listar eventos y POST suspender/reactivar (mismo recurso/archivo)
│       ├── users.php                          # [V3] GET listar usuarios y POST suspender/reactivar (RN-08, mismo recurso/archivo)
│       └── reviews.php                        # [V3] GET listar reseñas y POST ocultar/mostrar (RF-34: reviews.status, mismo recurso/archivo)
└── public/
    ├── index.php                              # [V1] Pública — Catálogo público, búsqueda y filtros combinables
    ├── event.php                              # [V1/V2] Pública — Detalle del evento, checkout simulado, favoritos y reseñas
    ├── login.php                              # [V1] Pública — Inicio de sesión
    ├── register.php                           # [V1] Pública — Registro de cuenta
    ├── profile.php                            # [V1] Privada (require_page_auth) — Mi perfil y cambio de contraseña
    ├── my-registrations.php                   # [V1/V2] Privada (require_page_auth) — Mis inscripciones, comprobante y QR
    ├── my-favorites.php                       # [V1] Privada (require_page_auth) — Mis eventos favoritos
    ├── organizer-dashboard.php                # [V1/V2/V3] Privada (require_page_auth) — Pestañas: mis eventos, asistentes, ingresos, reseñas (V2), validador QR (V2) y CSV (V3)
    ├── event-form.php                         # [V1] Privada (require_page_auth) — Crear/editar evento propio con selector de galería
    ├── chat.php                               # [V2] Privada (require_page_auth) — Chat general y salas (short polling)
    ├── calendar.php                           # [V3] Pública — Vista de calendario mensual/semanal
    ├── map.php                                # [V3] Pública — Vista de mapa interactivo (Leaflet + OSM)
    ├── admin.php                              # [V3] Privada (require_page_role('admin')) — Panel de administración y moderación
    └── assets/
        ├── css/
        │   ├── variables.css                  # [V1] Tokens :root (colores, tipografía, espaciado, radios)
        │   ├── main.css                       # [V1] Layout global, navbar, grid, botones, alertas, modales
        │   ├── components.css                 # [V1/V2] Tarjetas de evento, tablas, chat, QR, estrellas, galería
        │   │                                  # --- Capa de pulido visual (03-diseno.md §3.7, §3.8, §11) ---
        │   ├── layout.css                     # [Global] Navbar, menú de usuario, menú móvil y footer (todas las páginas)
        │   ├── theme.css                      # [Global] Tema oscuro (tokens [data-theme="dark"]), tokens -strong y botón Claro/Oscuro
        │   ├── catalog.css                    # [Página] index.php
        │   ├── event-detail.css               # [Página] event.php
        │   ├── auth.css                       # [Página] login.php y register.php
        │   ├── my-registrations.css           # [Página] my-registrations.php
        │   ├── my-favorites.css               # [Página] my-favorites.php
        │   ├── profile.css                    # [Página] profile.php
        │   ├── organizer-dashboard.css        # [Página] organizer-dashboard.php y admin.php (clases org-* compartidas)
        │   ├── admin.css                      # [Página] admin.php (después de organizer-dashboard.css)
        │   ├── event-form.css                 # [Página] event-form.php
        │   └── chat.css                       # [Página] chat.php
        ├── img/
        │   ├── events/                        # [V1] Galería preexistente de portadas (<categoria>-NN.ext + default.jpg)
        │   └── avatars/                       # [V1] Galería preexistente opcional de avatares (avatar-NN.ext)
        ├── vendor/                            # [V2/V3] Librerías locales únicamente (sin CDN; ver sección 2.1)
        └── js/
            ├── theme.js                       # [Global] Apariencia Claro/Oscuro: data-theme en <html> + localStorage ('theme'); se carga en <head> sin defer
            ├── api.js                         # [V1] Wrapper centralizado fetch + manejo de CSRF + errores JSON
            ├── layout.js                      # [V1/V3] Interacción navbar, logout CSRF, escape XSS, desplegable notificaciones V3
            ├── event-card.js                  # [V1] Componente compartido window.renderEventCard() (index.php y my-favorites.php)
            ├── catalog.js                     # [V1] Filtros combinables, paginación y favoritos en index.php
            ├── event.js                       # [V1/V2] event.php: detalle, inscripción/pago simulado, favorito y reseñas
            ├── auth-pages.js                  # [V1] Formularios de login.php y register.php
            ├── profile.js                     # [V1] profile.php: datos personales, selector de avatar y cambio de contraseña
            ├── my-registrations.js            # [V1/V2] my-registrations.php: pestañas, cancelación, comprobante y QR
            ├── my-favorites.js                # [V1] my-favorites.php: lista de favoritos (reutiliza event-card.js) y quitar favorito
            ├── organizer-dashboard.js         # [V1/V2/V3] Pestañas de organizer-dashboard.php (mis eventos, asistentes, ingresos, reseñas, QR, CSV)
            ├── event-form.js                  # [V1] Crear/editar evento y selector de galería en event-form.php
            ├── chat.js                        # [V2] Short polling por since_id, visibilitychange y salas
            ├── calendar-map.js                # [V3] Lógica de calendario y mapa
            └── admin.js                       # [V3] Panel de moderación (eventos, usuarios y reseñas)
```

> **Nota sobre endpoints:** En este documento únicamente se listan los nombres de archivo en `api/` y su propósito general; los contratos detallados de parámetros, payloads y respuestas se documentarán en `docs/04-api.md`.

> **Nota sobre la carga de CSS y JS (v1.5):**
> - **Orden en `<head>` (todas las páginas):** `theme.js` (sin `defer`, para aplicar el tema antes de pintar) → `variables.css` → `main.css` → `components.css` → `layout.css` → `theme.css` → hojas propias de la página.
> - **Hojas por página:** cada vista declara `$pageStyles = ['archivo.css'];` antes de incluir `src/partials/header.php`, igual que `$pageScripts` para el JS (que `footer.php` carga con `defer`). Las hojas por página solo cambian apariencia; no alteran la estructura ni dependen de cambios en el JS.
> - **Preferencia de tema:** `localStorage` guarda únicamente `theme` (`light`/`dark`). No contradice §3: el token CSRF sigue sin guardarse nunca en `localStorage`.

### 2.1 Política de librerías locales (`public/assets/vendor/`)

Conforme a `RNF-17` y `R-06` de `docs/01-requisitos.md` (v1.3), el proyecto **prohíbe el uso de CDN** para librerías de terceros. **V1 no utiliza librerías externas.** Para V2 y V3 únicamente se permiten archivos almacenados localmente en `public/assets/vendor/`, documentando nombre, versión y licencia antes de integrarlos:

| Versión | Propósito | Librería prevista | Ruta local en `public/assets/vendor/` | Versión *(por completar)* | Licencia *(por completar)* | Respaldo / Fallback |
|---|---|---|---|---|---|---|
| **V2** | Generación de código QR en `my-registrations.php` | Generador QR JS ligero sin dependencias (ej. `qrcodejs` / `qrcode-generator` `[SUPUESTO]`) | `public/assets/vendor/qrcode/` `[SUPUESTO]` | *Por completar al integrar* | *Por completar (MIT/BSD)* | Código alfanumérico `qr_token` visible e ingreso manual |
| **V2** | Lectura de código QR por cámara web en `organizer-dashboard.php` | Lector QR JS local (ej. `html5-qrcode` / `jsQR` `[SUPUESTO]`) | `public/assets/vendor/qr-scanner/` `[SUPUESTO]` | *Por completar al integrar* | *Por completar (Apache-2.0/MIT)* | Campo de ingreso manual del código `qr_token` (`RF-25`) |
| **V3** | Mapa interactivo en `map.php` (`RF-30`) | Leaflet (CSS + JS + imágenes locales) | `public/assets/vendor/leaflet/` | *Por completar al integrar* | *Por completar (BSD-2-Clause)* | Tiles OpenStreetMap requieren internet; si fallan o no hay conexión, mostrar lista de eventos (`R-06`) |

---

## 3. Estrategia de sesiones, CSRF y control de permisos

### 3.1 Sesiones PHP seguras

En `src/auth/session.php` (cargado por `src/bootstrap.php` antes de cualquier salida):

- **Parámetros de cookie antes de `session_start()`:**
  - `session.use_only_cookies = 1`
  - `session.use_strict_mode = 1` (rechaza IDs de sesión no generados por el servidor)
  - `cookie_httponly = true` (bloquea lectura desde `document.cookie`, mitigando robo por XSS)
  - `cookie_samesite = 'Lax'` (protege contra CSRF en peticiones cross-site de terceros sin romper navegación normal)
  - `cookie_secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')` (se activa automáticamente si se habilita HTTPS local y mantiene compatibilidad con `http://localhost` en XAMPP)
- **Registro e inicio de sesión:**
  - Registro: almacena `password_hash($password, PASSWORD_DEFAULT)` (bcrypt o Argon2id según disponibilidad en el PHP 8 de XAMPP) y asigna siempre `role = 'user'` y `status = 'active'` ignorando cualquier campo de rol enviado por el cliente.
  - Login: verifica credenciales con `password_verify()`; si `users.status === 'suspended'` (V3), rechaza con HTTP `403` (`ACCOUNT_SUSPENDED`) sin abrir sesión. Tras autenticar exitosamente, ejecuta `session_regenerate_id(true)` (RNF-05), guarda en `$_SESSION` únicamente `user_id`, `role`, `full_name` y **regenera** `$_SESSION['csrf_token'] = bin2hex(random_bytes(32))`.
- **Validación en cada petición protegida:** `require_auth($pdo)` no confía ciegamente en la sesión cacheada; consulta `SELECT id, role, status FROM users WHERE id = :id` para verificar en tiempo real que la cuenta exista y siga `active`. Si un administrador suspende al usuario en V3 (RN-08), su sesión activa es destruida de inmediato (`session_destroy()`) y recibe `403` (`ACCOUNT_SUSPENDED`, CA-15.3).
- **Guardas de sesión en servidor para páginas privadas (`public/*.php`):**
  - Las páginas privadas (`profile.php`, `my-registrations.php`, `my-favorites.php`, `organizer-dashboard.php`, `event-form.php`, `chat.php`) invocan `require_page_auth($pdo)` al inicio antes de incluir `src/partials/header.php`: si no existe sesión válida o la cuenta fue suspendida, el servidor limpia la sesión y responde `302 Found` hacia `login.php?next=<ruta_actual>`.
  - `admin.php` invoca `require_page_role($pdo, 'admin')`: redirige a `login.php` si no está autenticado y responde `403 Forbidden` (o redirige con aviso controlado) si el rol no es `admin`.
- **Cierre de sesión:** `POST /api/auth/logout.php` exige token CSRF válido, limpia `$_SESSION`, expira la cookie de sesión y ejecuta `session_destroy()`.

### 3.2 Estrategia CSRF

- **Generación:** Al iniciar la sesión PHP en `src/auth/session.php` —**incluidos los visitantes** para cubrir `POST /api/auth/login.php` y `POST /api/auth/register.php`—, si no existe `$_SESSION['csrf_token']`, el servidor genera un token criptográfico de 64 caracteres hexadecimales (`bin2hex(random_bytes(32))`). Tras cada `login` exitoso, el token **se regenera** junto con `session_regenerate_id(true)`.
- **Entrega al cliente:** `src/partials/header.php` expone `<meta name="csrf-token" content="...">` para toda sesión PHP (visitantes y autenticados), y `GET /api/auth/me.php` devuelve el usuario autenticado (o `null`) junto con `csrf_token`. `assets/js/api.js` lee el token desde el meta tag o desde `/api/auth/me.php` en memoria JS (nunca en `localStorage`).
- **Envío y verificación:** Toda petición que modifique estado (`POST`, verbo único de mutación) envía la cabecera `X-CSRF-Token`. En el servidor, `require_csrf()` verifica que exista sesión, que el método sea `POST` y que `hash_equals($_SESSION['csrf_token'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')` sea `true`; en caso contrario responde `403` (`CSRF_INVALID`).

### 3.3 Control de permisos, propiedad ("organizador de SU evento") y prevención de IDOR

La plataforma **no crea un rol separado para organizador**: todo usuario con `role IN ('user', 'admin')` puede crear eventos, adquiriendo permisos administrativos **exclusivamente** sobre los registros donde `events.organizer_id === $_SESSION['user_id']`. Como regla firme (v1.2, sección 2.1 y 2.2), el `admin` conserva todos los permisos y restricciones de "Organizador de SU evento" sobre sus propios eventos (editar, cancelar/eliminar, ver asistentes/ingresos, validar QR, exportar CSV y prohibición de inscribirse o calificar su propio evento), mientras que sobre eventos ajenos ejerce únicamente moderación V3 (`RF-27`, `RF-34`, `RF-26`).

Capas de autorización en `src/auth/guards.php`:

1. **`require_auth($pdo): array`**: Exige `$_SESSION['user_id']` válido y `status === 'active'`. Devuelve `401` si no hay sesión o `403` si está suspendido.
2. **`require_role(array $user, string $role): void`**: Usado en `/api/admin/*` para exigir `role === 'admin'`. Devuelve `403` a cualquier usuario regular (CA-15.1).
3. **`require_event_owner($pdo, int $eventId, int $userId): array`**: Consulta `SELECT * FROM events WHERE id = :id`. Si no existe, responde `404`. Si `(int)$event['organizer_id'] !== $userId`, responde `403` (`FORBIDDEN_NOT_OWNER`). Aplica por igual a `user` y `admin` sobre `SU` evento en:
   - `api/events/update.php` y `api/events/delete.php`
   - `api/organizer/attendees.php`, `api/organizer/revenue.php`, `api/organizer/reviews.php` y `api/organizer/export_csv.php`
   - `api/registrations/qr_validate.php` (además verifica que la entrada pertenezca al `event_id` que el organizador está validando, rechazando con `403` códigos de eventos ajenos según CA-14.3).
4. **Reglas firmes sobre catálogo público, búsqueda y suspensiones (`RF-05`, `RF-07`, `RF-27`, `RF-28`, `RN-08`, `CA-15.2`–`CA-15.3`):**
   - **Usuario suspendido (`RF-28`, `RN-08`):** al suspender a un usuario (`users.status = 'suspended'`), se bloquea su inicio de sesión y cualquier sesión previa, sus eventos se ocultan del catálogo público y sus filas en `registrations` y `payments` **se conservan intactas** en base de datos **sin reembolso automático**.
   - **Evento suspendido (`RF-27`, `RN-08`):** al suspender un evento (`events.status = 'suspended'`), se oculta automáticamente del catálogo público, **conserva sus inscripciones y pagos simulados íntegros sin reembolso automático**, **el organizador dueño no puede editarlo** mientras permanezca en `suspended` (`api/events/update.php` rechaza con HTTP **`409` `EVENT_SUSPENDED`**), y **el administrador puede reactivarlo** devolviéndolo a estado `published`.
   - **Catálogo público vigente (`RF-05`, `RF-07`):** todas las consultas públicas del catálogo (`events/list.php`, además de calendario y mapa) filtran por defecto con **`events.status = 'published' AND users.status = 'active' AND events.end_datetime >= NOW()`** (evaluado en zona `America/Lima` / `-05:00`) mediante `INNER JOIN users u ON u.id = e.organizer_id`, ocultando automáticamente borradores, cancelados, suspendidos, eventos de organizadores suspendidos y eventos ya finalizados. El catálogo ofrece un filtro opcional **"Incluir pasados"** que omite la condición `events.end_datetime >= NOW()`; en todo caso, los eventos pasados siguen accesibles directamente por su URL (`event.php?id=...`) y desde `my-registrations.php`.
   - **Búsqueda por texto (`RF-07`):** utiliza **`LIKE`** parametrizado en PDO sobre `events.title`, `events.description`, `events.city` y **`events.location_address`** (sin índice `FULLTEXT`), complementado con `KEY idx_events_city (city, status, start_datetime)` para filtros por ciudad y ordenamiento cronológico.
5. **Prevención de IDOR y validaciones en recursos personales y privados:**
   - **Inscripciones y QR (`registrations`):** `api/registrations/cancel.php` y `api/registrations/my.php` filtran/verifican siempre `registrations.user_id = $_SESSION['user_id']`. Nunca confían en un `user_id` enviado por el cliente.
   - **Perfil y notificaciones:** `profile/update.php`, `favorites/toggle.php`, `notifications/list.php`, `notifications/read.php` y `notifications/read_all.php` operan exclusivamente sobre `$_SESSION['user_id']` (verificando `notifications.user_id = $_SESSION['user_id']`). Las notificaciones V3 (`RF-31`) se muestran únicamente en un **desplegable del navbar**, sin página propia.
   - **Eventos no publicados o de organizador suspendido (`show.php`):** Si `events.status IN ('draft', 'suspended')` o `organizer.status === 'suspended'`, solo se muestran si el solicitante está autenticado y es el `organizer_id` (y está activo) o tiene `role === 'admin'`; a cualquier otro usuario o visitante se responde `403` o `404` según corresponda sin filtrar detalles privados (CA-04.2).
   - **Enlace virtual (`online_url`) y validación por modalidad (`RF-08`, `RF-13`, `RF-14`, `RN-07.2`):**
     - `online_url` es visible **únicamente** para usuarios con `registrations.status IN ('confirmed', 'checked_in')` y para el organizador dueño del evento.
     - La obligatoriedad condicional por `modality` se valida **en servidor PHP** (`src/helpers/validator.php`, sin `CHECK` condicional en `schema.sql`): `in_person` exige `location_address` y `city`; `online` exige `online_url`; `hybrid` exige las tres (`location_address`, `city` y `online_url`); toda `online_url` debe iniciar con `http://` o `https://`.
   - **Reseñas (`reviews`):** `reviews/upsert.php` valida RN-04: no ser el organizador del evento, contar con inscripción en estado **`confirmed` o `checked_in`** (`status IN ('confirmed', 'checked_in')`) **y** que el evento haya terminado (`now >= end_datetime`); exigir únicamente `checked_in` queda como mejora opcional de V2. Editar o eliminar exige `reviews.user_id === $_SESSION['user_id']`. En consultas públicas (`reviews/list.php`, `events/show.php`) solo se muestran y promedian reseñas con `reviews.status = 'visible'` (V3, RF-34).
   - **Salas de chat privadas y detalle (`chat_rooms`):** El directorio `api/chat/rooms.php` excluye salas con `room_type = 'private'` salvo aquellas donde el usuario figure en `chat_room_members`. **`invite_code` nunca se expone en listados de salas** (`GET /api/chat/rooms.php`); únicamente se entrega al **dueño de la sala** (`chat_room_members.role = 'owner'` / `chat_rooms.created_by === $_SESSION['user_id']`) en `GET /api/chat/room.php`, `create_room.php` y `manage_member.php`. Tanto `chat/room.php`, `chat/messages.php` como `chat/send.php` ejecutan primero `require_room_access($pdo, $roomId, $userId)`: en `general` y `public` basta con que la sala exista y `is_active = 1` (**sin crear fila en `chat_room_members` al enviar** en `chat/send.php`); en `private`, si no existe fila en `chat_room_members` (creador o ingreso previo con `invite_code` válido en `join_room.php`), devuelven siempre `403 Forbidden` sin revelar si la sala existe ni su nombre (RN-05.3–5.4). Además, `GET /api/chat/room.php` lista miembros únicamente si el solicitante es miembro de la sala.

---

## 4. Estrategia de galería de imágenes (sin subida de archivos)

Alineado con `AGENTS.md`, `RF-04`, `RF-13`, `RNF-07`, `RN-07.3` y la Sección 7 (*Fuera de alcance*), **no existe subida de archivos ni carga por URL externa**. Todas las imágenes se eligen de galerías preexistentes dentro del repositorio.

### 4.1 Rutas, convención de nombres e imagen por defecto

- **Portadas de eventos (`events.cover_image`):**
  - Carpeta física: `public/assets/img/events/`
  - Convención de nombres para imágenes seleccionables: **`<categoria>-NN.ext`** (ej.: `tecnologia-01.jpg`, `musica-02.webp`, `deportes-01.png`, minúsculas sin espacios).
  - Imagen por defecto si el organizador no elige portada (`events.cover_image IS NULL`): `public/assets/img/events/default.jpg` `[SUPUESTO]`.
- **Avatares de usuario (`users.avatar`, opcional):**
  - Por defecto (`users.avatar IS NULL`): el frontend renderiza un **avatar circular con iniciales** del `full_name` (sin requerir archivo de imagen, RF-04).
  - Galería opcional: `public/assets/img/avatars/` con archivos preexistentes (convención `[SUPUESTO]` `avatar-NN.ext`, ej. `avatar-01.png`).

### 4.2 Listado dinámico de galería (`GET /api/events/gallery.php`)

Para evitar listas hardcodeadas en JS, el endpoint `GET /api/events/gallery.php` escanea la carpeta de portadas `public/assets/img/events/` (y opcionalmente `avatars/` según parámetro `[SUPUESTO]`; detalle de contrato en `docs/04-api.md`) mediante `scandir()`:
- Filtra únicamente archivos regulares (`is_file()`) cuya extensión en minúsculas pertenezca a la lista blanca **`['jpg', 'png', 'webp']`** (`jpeg` normalizado o evitado en la convención).
- Excluye archivos ocultos y el archivo por defecto `default.jpg` `[SUPUESTO]` del listado seleccionable de portadas.
- Ordena alfabéticamente y devuelve objetos `{ "filename": "tecnologia-01.jpg", "url": "assets/img/events/tecnologia-01.jpg" }`.

### 4.3 Validación estricta en servidor (`src/helpers/gallery.php`)

Al crear/editar un evento (`events/create.php`, `events/update.php`) o actualizar perfil (`profile/update.php`), el campo `cover_image` o `avatar` puede llegar vacío/`null` (usa por defecto) o contener un nombre de archivo:

1. **Solo nombre plano (sin rutas ni *path traversal*):** Verificar que sea una cadena simple sin `/`, `\`, `..`, esquemas `http://`/`https://` ni caracteres de control, y que `basename($filename) === $filename`.
2. **Extensión permitida:** Validar con `pathinfo($filename, PATHINFO_EXTENSION)` que pertenezca a `['jpg', 'png', 'webp']`.
3. **Existencia real dentro de la carpeta:** Resolver `realpath($galleryDir . DIRECTORY_SEPARATOR . $filename)` y confirmar que existe (`is_file()`) y que su ruta real inicia exactamente con `realpath($galleryDir) . DIRECTORY_SEPARATOR`.
4. **Almacenamiento en BD:** Guardar **exclusivamente el nombre de archivo** (ej. `tecnologia-01.jpg`) en `events.cover_image` o `users.avatar` — nunca la ruta completa ni URL. Si falla cualquier validación, devolver `422` (`INVALID_GALLERY_IMAGE`).

---

## 5. Diseño del chat con *short polling* (`since_id`)

Implementa RF-20, RF-21, RF-22, RF-23 y RNF-16 (V2) sin WebSockets ni SSE.

### 5.1 Tablas e índices involucrados

- **`chat_rooms`**: Unifica el chat general (`room_type = 'general'`, `slug = 'general'`, sembrado en `seed.sql`), salas públicas (`room_type = 'public'`, creadas libremente por usuarios en V2) y salas privadas (`room_type = 'private'`, con `invite_code` único exigido a nivel BD por `CHECK (room_type <> 'private' OR invite_code IS NOT NULL)` y visible únicamente para el dueño de la sala). En **V3 opcional (`RF-33`)**, la columna `event_id` (`UNIQUE`) permite crear automáticamente una sala pública por cada evento publicado.
- **`chat_room_members`**: Controla pertenencia en salas privadas (`role`: `owner`/`member`), otorgada únicamente al creador o a quien ingresa con `invite_code` válido (RN-05.3), y membresías explícitas en salas públicas al unirse mediante `join_room.php`. En `general` y `public`, enviar mensajes vía `POST /api/chat/send.php` **no** crea filas en `chat_room_members`. `UNIQUE (room_id, user_id)`.
- **`chat_messages`**: Almacena mensajes de hasta `500` caracteres (`message VARCHAR(500)`).
  - **Índice clave:** `KEY idx_chat_messages_room_id (room_id, id)` — índice compuesto B-Tree que resuelve tanto el *polling* incremental (`room_id = ? AND id > ?`) como la paginación hacia atrás (`room_id = ? AND id < ?`) mediante *range scan* directo sin *filesort*.

### 5.2 Consultas SQL del chat (`api/chat/messages.php`)

**`since_id`** es el **único parámetro incremental** del chat (RF-23, RNF-16, R-02) en `GET /api/chat/messages.php`.

1. **Carga inicial al entrar a la sala (sin `since_id` ni `before_id`):** Obtiene los últimos 50 mensajes ordenados cronológicamente:
   ```sql
   SELECT sub.id, sub.room_id, sub.user_id, sub.full_name, sub.avatar, sub.message, sub.created_at
   FROM (
     SELECT m.id, m.room_id, m.user_id, u.full_name, u.avatar, m.message, m.created_at
     FROM chat_messages m
     INNER JOIN users u ON u.id = m.user_id
     WHERE m.room_id = :room_id
     ORDER BY m.id DESC
     LIMIT 50
   ) AS sub
   ORDER BY sub.id ASC;
   ```
2. **Short polling incremental (`since_id` >= 0):** Solo trae mensajes posteriores al último `id` recibido por el cliente:
   ```sql
   SELECT m.id, m.room_id, m.user_id, u.full_name, u.avatar, m.message, m.created_at
   FROM chat_messages m
   INNER JOIN users u ON u.id = m.user_id
   WHERE m.room_id = :room_id
     AND m.id > :since_id
   ORDER BY m.id ASC
   LIMIT 50;
   ```
3. **Carga de historial anterior (`before_id` > 0):** Paginación hacia arriba cuando el usuario solicita mensajes antiguos:
   ```sql
   SELECT sub.id, sub.room_id, sub.user_id, sub.full_name, sub.avatar, sub.message, sub.created_at
   FROM (
     SELECT m.id, m.room_id, m.user_id, u.full_name, u.avatar, m.message, m.created_at
     FROM chat_messages m
     INNER JOIN users u ON u.id = m.user_id
     WHERE m.room_id = :room_id
       AND m.id < :before_id
     ORDER BY m.id DESC
     LIMIT 30
   ) AS sub
   ORDER BY sub.id ASC;
   ```

### 5.3 Prevención de saturación en XAMPP

- **Liberación inmediata de bloqueo de sesión PHP:** PHP bloquea el archivo de sesión en disco mientras el script está activo. En `api/chat/messages.php`, inmediatamente después de validar `require_auth($pdo)` y la membresía de la sala, el servidor llama a **`session_write_close()`** antes de ejecutar la consulta de mensajes (RNF-16). Así las pestañas concurrentes en XAMPP nunca se bloquean entre sí.
- **Control en cliente (`public/assets/js/chat.js`):**
  - Usa `setTimeout` recursivo (no `setInterval`) con intervalo `[SUPUESTO]` de **`3500 ms`** (dentro del rango 3–5 s de RF-20) para que la siguiente petición nunca se encole antes de terminar la anterior.
  - Escucha `document.addEventListener('visibilitychange', ...)`: cuando `document.visibilityState === 'hidden'`, detiene el temporizador y cancela peticiones pendientes con `AbortController`; al volver a `'visible'`, ejecuta un poll inmediato por `since_id`.
  - Inserta mensajes en el DOM escapando con `textContent` y deduplicando por `message.id` por si coincide un envío propio con el siguiente ciclo de polling.

---

## 6. Estrategia de aforo atómico (`SELECT ... FOR UPDATE`) y pagos simulados

### 6.1 Garantía de aforo atómico (`src/services/registration_service.php`)

Toda inscripción (`POST /api/registrations/create.php`) ejecuta una **transacción InnoDB** con bloqueo pesimista a nivel de fila sobre el evento, evitando condiciones de carrera cuando dos usuarios disputan el último cupo (CA-05.3, RN-01):

```sql
START TRANSACTION;

-- 1. Bloqueo exclusivo de la fila del evento hasta COMMIT/ROLLBACK
SELECT id, organizer_id, price, currency, capacity, start_datetime, end_datetime, status
FROM events
WHERE id = :event_id
FOR UPDATE;

-- Validaciones en PHP dentro de la transacción:
--   - Evento existe y status = 'published'
--   - start_datetime > NOW() (evento aún no inicia) [SUPUESTO]
--   - organizer_id !== current_user_id (RN-01.5)

-- 2. Revisar inscripción previa del mismo usuario (UNIQUE event_id + user_id)
SELECT id, status
FROM registrations
WHERE event_id = :event_id AND user_id = :user_id
FOR UPDATE;

-- Si existe con status IN ('confirmed', 'checked_in') -> ROLLBACK y error ALREADY_REGISTERED (409).

-- 3. Conteo exacto de cupos ocupados bajo el lock del evento
SELECT COUNT(*) AS occupied_count
FROM registrations
WHERE event_id = :event_id
  AND status IN ('confirmed', 'checked_in');

-- Si occupied_count >= event.capacity -> ROLLBACK y error CAPACITY_EXCEEDED (409).
```

Tras superar el bloqueo y la validación de cupo:

- **Si `event.price == 0.00` (RF-09):**
  - Si no existía fila previa en `registrations`: `INSERT INTO registrations (event_id, user_id, status, amount_paid, qr_token, registered_at) VALUES (:event_id, :user_id, 'confirmed', 0.00, :qr_token, NOW())`.
  - Si existía fila previa cancelada (`cancelled_by_user` o `cancelled_by_organizer`): `UPDATE registrations SET status = 'confirmed', amount_paid = 0.00, qr_token = :qr_token, checked_in_at = NULL, checked_in_by = NULL, cancelled_at = NULL, registered_at = NOW() WHERE id = :reg_id`.
  - No se crea fila en `payments` (RN-03.5).
  - `COMMIT`.

- **Si `event.price > 0.00` (RF-10 — Pago simulado):**
  - El usuario elige en la UI un método ficticio (`simulated_card`, `simulated_wallet` o `simulated_transfer`) y un resultado simulado (`success` o `failure` `[SUPUESTO]`, por defecto `success`).
  - **Caso A — Simulación fallida (`failure`):**
    - No se crea ni reactiva fila en `registrations`, por lo que **no consume cupo**.
    - Se ejecuta **`ROLLBACK`** de la transacción de inscripción (liberando el bloqueo `FOR UPDATE`).
    - **Fuera de la transacción de inscripción (después del `ROLLBACK`)**, se inserta el registro de auditoría en `payments` con `registration_id = NULL`, `status = 'failed'`, `amount = event.price`, `reference_code = 'SIM-FAIL-...'`, `paid_at = NULL`, y se responde JSON **HTTP `402`** (`SIMULATED_PAYMENT_FAILED`) indicando que el pago simulado fue rechazado y puede reintentar (CA-06.3).
  - **Caso B — Simulación exitosa (`success`):**
    - Se inserta o reactiva la fila en `registrations` con `status = 'confirmed'`, `amount_paid = event.price` (monto congelado, RN-03.2) y nuevo `qr_token`.
    - Se inserta en `payments`: `registration_id = :reg_id`, `event_id = :event_id`, `user_id = :user_id`, `amount = event.price`, `currency = event.currency`, `simulated_method = :method`, `status = 'completed'`, `reference_code = 'SIM-' . strtoupper(bin2hex(random_bytes(5)))`, `paid_at = NOW()`.
    - `COMMIT` y devolución del comprobante simulado con `reference_code` y QR (V2).

> **Garantía de aislamiento financiero (RNF-08):** Ni la base de datos ni la API aceptan ni almacenan PAN/número de tarjeta, CVV, fecha de expiración, cuenta bancaria o credenciales de pasarela real.

### 6.2 Otras operaciones atómicas vinculadas

- **Cancelación por el asistente (RN-06):** Transacción con `SELECT ... FOR UPDATE` en `events` y `registrations`: valida `NOW() < start_datetime`, actualiza `registrations.status = 'cancelled_by_user'`, `qr_token = NULL`, `cancelled_at = NOW()`, y si existe pago `completed` asociado a esa inscripción, actualiza `payments.status = 'refunded'`, `refunded_at = NOW()`, `refund_reason = 'user_cancelled'`. Libera 1 cupo de inmediato.
- **Eliminación o cancelación de evento por organizador (`POST /api/events/delete.php`, RN-02):** Exige el parámetro explícito `action` (`delete` o `cancel`, sin modo `'auto'`). Transacción con `SELECT ... FOR UPDATE` en `events`: si `action = 'delete'`, exige `0` filas en `registrations` (si tiene `>= 1` responde `409 EVENT_HAS_REGISTRATIONS`); si `action = 'cancel'`, actualiza `events.status = 'cancelled'`, pasa todas las inscripciones `confirmed`/`checked_in` a `cancelled_by_organizer`, limpia `qr_token = NULL` y cambia todos los `payments` en `completed` de ese evento a `refunded` (`refund_reason = 'organizer_cancelled'`).
- **Edición de aforo (RF-14):** Transacción con `SELECT ... FOR UPDATE` en `events`: verifica que el nuevo aforo no quede por debajo de las inscripciones activas (`new_capacity >= COUNT(registrations WHERE status IN ('confirmed', 'checked_in'))`).
- **Check-in QR (RF-25, V2):** Transacción con `SELECT ... FOR UPDATE` sobre `registrations WHERE qr_token = :token`: valida que pertenezca al `event_id` del organizador, que el evento esté `published`, que `status = 'confirmed'` (si ya es `'checked_in'` retorna conflicto de entrada ya usada) y actualiza atómicamente a `checked_in`, `checked_in_at = NOW()`, `checked_in_by = :organizer_id`.

---

## 7. Cálculo de ingresos del organizador

Alineado con **RN-03**:
- Moneda única firme: **`PEN` (`S/`)**.
- Comisión de plataforma `[SUPUESTO]`: `0 %`.
- Los eventos gratuitos (`price = 0`) no generan filas en `payments`.
- Los pagos simulados rechazados (`status = 'failed'`) se excluyen de todos los totales de ingresos.
- Todo cálculo usa `payments.amount` (monto congelado al momento de pagar) y **nunca** `events.price` actual, evitando distorsiones si el organizador edita el precio después (RF-14, RN-02.3).

### 7.1 Fórmulas

- **Cobros pagados (`gross_revenue`):**
  $$\text{gross\_revenue} = \sum \text{payments.amount} \quad \text{donde } \text{status} \in \{\text{'completed'}, \text{'refunded'}\}$$
- **Reembolsos simulados (`refunded_amount`):**
  $$\text{refunded\_amount} = \sum \text{payments.amount} \quad \text{donde } \text{status} = \text{'refunded'}$$
- **Ingreso neto del organizador (`net_revenue`):**
  $$\text{net\_revenue} = \sum_{\text{status}=\text{'completed'}} \text{payments.amount} \quad (= \text{gross\_revenue} - \text{refunded\_amount})$$
  *(Es decir, `SUM(payments.amount)` de los registros del evento con `status = 'completed'`).*

### 7.2 Consultas SQL de referencia (`src/services/revenue_service.php`)

**Por evento específico del organizador (RF-17):**

```sql
SELECT
  e.id AS event_id,
  e.title,
  e.capacity,
  COALESCE(reg.confirmed_count, 0) AS confirmed_attendees,
  COALESCE(pay.gross_revenue, 0.00) AS gross_revenue,
  COALESCE(pay.refunded_amount, 0.00) AS refunded_amount,
  COALESCE(pay.net_revenue, 0.00) AS net_revenue
FROM events e
LEFT JOIN (
  SELECT
    event_id,
    COUNT(*) AS confirmed_count
  FROM registrations
  WHERE status IN ('confirmed', 'checked_in')
  GROUP BY event_id
) reg ON reg.event_id = e.id
LEFT JOIN (
  SELECT
    event_id,
    SUM(CASE WHEN status IN ('completed', 'refunded') THEN amount ELSE 0.00 END) AS gross_revenue,
    SUM(CASE WHEN status = 'refunded' THEN amount ELSE 0.00 END) AS refunded_amount,
    SUM(CASE WHEN status = 'completed' THEN amount ELSE 0.00 END) AS net_revenue
  FROM payments
  GROUP BY event_id
) pay ON pay.event_id = e.id
WHERE e.organizer_id = :organizer_id
  AND e.id = :event_id;
```

*(Para el resumen total del organizador se omite `AND e.id = :event_id` y se agregan los totales en PHP o con `SUM(...)` sobre `e.organizer_id = :organizer_id`; para `api/admin/summary.php` en V3 se consulta sin filtrar por `organizer_id`).*

---

## 8. Diagrama Entidad-Relación (ER)

El esquema consta de **11 tablas**: 6 núcleo **V1** (`users`, `categories`, `events`, `registrations`, `payments`, `favorites`), 4 sociales **V2** (`reviews`, `chat_rooms`, `chat_room_members`, `chat_messages`) y 1 opcional **V3** (`notifications`, aislada y sin impacto sobre V1/V2).

```mermaid
erDiagram
    users {
        bigint id PK
        varchar full_name
        varchar email UK
        varchar password_hash
        enum role "user|admin (V3)"
        enum status "active|suspended (V3)"
        varchar suspension_reason "V3"
        datetime suspended_at "V3"
        varchar bio
        varchar phone
        varchar avatar
        datetime created_at
        datetime updated_at
    }

    categories {
        smallint id PK
        varchar name UK
        varchar slug UK
        varchar description
        tinyint is_active
        datetime created_at
        datetime updated_at
    }

    events {
        bigint id PK
        bigint organizer_id FK
        smallint category_id FK
        varchar title
        text description
        enum modality "in_person|online|hybrid"
        varchar location_address
        varchar city
        decimal latitude "V3"
        decimal longitude "V3"
        varchar online_url
        datetime start_datetime
        datetime end_datetime
        int capacity
        decimal price
        char currency
        varchar cover_image
        enum status "draft|published|cancelled|suspended(V3)"
        varchar cancellation_reason
        datetime cancelled_at
        varchar moderation_reason "V3"
        bigint moderated_by FK "V3"
        datetime moderated_at "V3"
        datetime created_at
        datetime updated_at
    }

    registrations {
        bigint id PK
        bigint event_id FK
        bigint user_id FK
        enum status "confirmed|checked_in|cancelled_by_user|cancelled_by_organizer"
        decimal amount_paid
        varchar qr_token UK "V2"
        datetime checked_in_at "V2"
        bigint checked_in_by FK "V2"
        datetime cancelled_at
        datetime registered_at
        datetime created_at
        datetime updated_at
    }

    payments {
        bigint id PK
        bigint registration_id FK
        bigint event_id FK
        bigint user_id FK
        decimal amount
        char currency
        enum simulated_method "simulated_card|simulated_wallet|simulated_transfer"
        enum status "completed|failed|refunded"
        varchar reference_code UK
        datetime paid_at
        datetime refunded_at
        varchar refund_reason
        datetime created_at
        datetime updated_at
    }

    favorites {
        bigint user_id PK,FK
        bigint event_id PK,FK
        datetime created_at
    }

    reviews {
        bigint id PK
        bigint event_id FK
        bigint user_id FK
        tinyint rating "V2: 1..5"
        varchar comment "V2 (nullable)"
        enum status "V3 (RF-34): visible|hidden"
        bigint moderated_by FK "V3 (RF-34)"
        datetime moderated_at "V3 (RF-34)"
        datetime created_at
        datetime updated_at
    }

    chat_rooms {
        bigint id PK
        varchar name "V2"
        varchar slug UK "V2: general"
        varchar description "V2"
        enum room_type "V2: general|public|private"
        bigint event_id FK,UK "V3 (RF-33)"
        bigint created_by FK "V2"
        varchar invite_code UK "V2 (NOT NULL if private)"
        tinyint is_active "V2"
        datetime created_at
        datetime updated_at
    }

    chat_room_members {
        bigint id PK
        bigint room_id FK "V2"
        bigint user_id FK "V2"
        enum role "V2: owner|member"
        datetime joined_at
    }

    chat_messages {
        bigint id PK
        bigint room_id FK "V2"
        bigint user_id FK "V2"
        varchar message "V2"
        datetime created_at
    }

    notifications {
        bigint id PK
        bigint user_id FK "V3"
        enum type "V3"
        varchar title "V3"
        varchar body "V3"
        enum reference_type "V3"
        bigint reference_id "V3"
        tinyint is_read "V3"
        datetime read_at "V3"
        datetime created_at
    }

    users ||--o{ events : "organizes"
    users ||--o{ events : "moderates_v3"
    categories ||--o{ events : "classifies"
    events ||--o{ registrations : "receives"
    users ||--o{ registrations : "makes"
    users ||--o{ registrations : "validates_qr_v2"
    registrations ||--o{ payments : "paid_by"
    events ||--o{ payments : "records"
    users ||--o{ payments : "executes"
    users ||--o{ favorites : "bookmarks"
    events ||--o{ favorites : "bookmarked_in"
    events ||--o{ reviews : "rated_in_v2"
    users ||--o{ reviews : "writes_v2"
    users ||--o{ reviews : "moderates_v3"
    events ||--o| chat_rooms : "auto_room_v3"
    users ||--o{ chat_rooms : "creates_v2"
    chat_rooms ||--o{ chat_room_members : "contains_v2"
    users ||--o{ chat_room_members : "joins_v2"
    chat_rooms ||--o{ chat_messages : "stores_v2"
    users ||--o{ chat_messages : "sends_v2"
    users ||--o{ notifications : "receives_v3"
```

---

## 9. Tabla de trazabilidad (RF -> Base de datos -> API)

| RF | Versión | Tablas y columnas que lo soportan | Endpoint(s) principal(es) |
|---|:---:|---|---|
| **RF-01** | V1 | `users` (`full_name`, `email`, `password_hash`, `role`, `status`, `created_at`) | `POST /api/auth/register.php` |
| **RF-02** | V1 | `users` (`id`, `email`, `password_hash`, `role`, `status`) | `POST /api/auth/login.php`, `GET /api/auth/me.php` |
| **RF-03** | V1 | Sesión PHP en servidor (`$_SESSION`) | `POST /api/auth/logout.php` |
| **RF-04** | V1 | `users` (`full_name`, `bio`, `phone`, `avatar`, `password_hash`, `updated_at`) | `GET /api/profile/show.php`, `POST /api/profile/update.php`, `POST /api/profile/password.php`, `GET /api/events/gallery.php` `[SUPUESTO]` |
| **RF-05** | V1 | `events` (`id`, `title`, `category_id`, `start_datetime`, `end_datetime >= NOW()`, `modality`, `city`, `price`, `capacity`, `cover_image`, `status = 'published'`), `users` (`status = 'active'`), `categories` (`name`), `registrations` (`status`) | `GET /api/events/list.php` |
| **RF-06** | V1 | `categories` (`id`, `name`, `slug`, `description`, `is_active`), `events.category_id` | `GET /api/categories/list.php` |
| **RF-07** | V1 | `events` (`title`, `description`, `city`, `location_address`, `category_id`, `start_datetime`, `end_datetime`, `price`, `modality` [`in_person`/`online`/`hybrid`], `status = 'published'`), `users` (`status = 'active'`) + búsqueda `LIKE` (`title`, `description`, `city`, `location_address`), filtro "Incluir pasados" e índice `idx_events_city (city, status, start_datetime)` | `GET /api/events/list.php` |
| **RF-08** | V1 | `events` (todos los campos de detalle + `online_url`), `users.full_name`, `categories.name`, `registrations.status` (`confirmed`, `checked_in`), `favorites`, `reviews` (`rating`, `status`) (V2/V3) | `GET /api/events/show.php` |
| **RF-09** | V1 | `events` (`id`, `organizer_id`, `capacity`, `price`, `start_datetime`, `status`), `registrations` (`event_id`, `user_id`, `status`, `amount_paid`, `registered_at`) | `POST /api/registrations/create.php` |
| **RF-10** | V1 | `events` (`price`, `currency`, `capacity`, `status`), `registrations` (`status`, `amount_paid`), `payments` (`registration_id`, `event_id`, `user_id`, `amount`, `currency`, `simulated_method`, `status`, `reference_code`, `paid_at`) | `POST /api/registrations/create.php` |
| **RF-11** | V1 | `registrations` (`id`, `event_id`, `user_id`, `status`, `amount_paid`, `cancelled_at`, `registered_at`), `events` (`title`, `start_datetime`, `end_datetime`), `payments` (`status`, `reference_code`, `refunded_at`, `refund_reason`) | `GET /api/registrations/my.php`, `POST /api/registrations/cancel.php` |
| **RF-12** | V1 | `favorites` (`user_id`, `event_id`, `created_at`), `events` | `GET /api/favorites/list.php`, `POST /api/favorites/toggle.php` |
| **RF-13** | V1 | `events` (`organizer_id`, `category_id`, `title`, `description`, `modality`, `location_address`, `city`, `latitude`, `longitude`, `online_url`, `start_datetime`, `end_datetime`, `capacity`, `price`, `cover_image`, `status`) + validación por modalidad en PHP | `POST /api/events/create.php`, `GET /api/events/gallery.php` |
| **RF-14** | V1 | `events` (campos editables + `organizer_id`, `capacity`, `status <> 'suspended'`), `registrations` (`event_id`, `status` [`confirmed` + `checked_in`]), `payments` (`amount` congelado) | `POST /api/events/update.php` |
| **RF-15** | V1 | `events` (`id`, `organizer_id`, `status`, `cancellation_reason`, `cancelled_at`), `registrations` (`status`, `qr_token`, `cancelled_at`), `payments` (`status`, `refunded_at`, `refund_reason`) | `POST /api/events/delete.php` *(exige `action`: `delete` \| `cancel`)* |
| **RF-16** | V1 | `events` (`id`, `organizer_id`, `capacity`), `registrations` (`user_id`, `status`, `registered_at`, `checked_in_at`), `users` (`full_name`, `email`), `payments` (`status`) | `GET /api/organizer/events.php`, `GET /api/organizer/attendees.php` |
| **RF-17** | V1 | `events` (`id`, `organizer_id`), `registrations` (`status`), `payments` (`event_id`, `amount`, `status`, `paid_at`, `refunded_at`) | `GET /api/organizer/revenue.php` |
| **RF-18** | V2 | `reviews` (`id`, `event_id`, `user_id`, `rating`, `comment` [`NULL` opcional], `status`, `created_at`, `updated_at`), `registrations` (`status` [`confirmed` + `checked_in`]), `events` (`organizer_id`, `end_datetime`, `status`) | `POST /api/reviews/upsert.php`, `POST /api/reviews/delete.php` |
| **RF-19** | V2 | `reviews` (`rating`, `comment`, `status`, `created_at`, `updated_at`), `users` (`full_name`, `avatar`), `events` (`organizer_id`) | `GET /api/reviews/list.php`, `GET /api/organizer/reviews.php`, `GET /api/events/show.php` |
| **RF-20** | V2 | `chat_rooms` (`slug = 'general'`, `room_type = 'general'`), `chat_messages` (`id`, `room_id`, `user_id`, `message`, `created_at`) | `GET /api/chat/messages.php?room_id=...&since_id=...` |
| **RF-21** | V2 | `chat_rooms` (`id`, `name`, `description`, `room_type`, `created_by`, `is_active`), `chat_room_members` (`room_id`, `user_id`, `role`) | `GET /api/chat/rooms.php`, `GET /api/chat/room.php`, `POST /api/chat/create_room.php`, `POST /api/chat/join_room.php` |
| **RF-22** | V2 | `chat_rooms` (`room_type = 'private'`, `invite_code` `NOT NULL` por `CHECK` y expuesto solo al dueño), `chat_room_members` (`room_id`, `user_id`, `role`, `joined_at`) | `GET /api/chat/room.php`, `POST /api/chat/create_room.php`, `POST /api/chat/join_room.php`, `POST /api/chat/manage_member.php` |
| **RF-23** | V2 | `chat_messages` (`id`, `room_id`, `user_id`, `message`, `created_at`), índice `(room_id, id)` (`since_id`) | `POST /api/chat/send.php`, `GET /api/chat/messages.php?since_id=...` |
| **RF-24** | V2 | `registrations` (`id`, `event_id`, `user_id`, `status`, `qr_token`) | `GET /api/registrations/my.php` |
| **RF-25** | V2 | `registrations` (`id`, `event_id`, `qr_token`, `status`, `checked_in_at`, `checked_in_by`), `events` (`organizer_id`, `status`) | `POST /api/registrations/qr_validate.php` |
| **RF-26** | V3 (Opcional #1) | `users` (`status`), `events` (`status`), `registrations` (`status`), `payments` (`amount`, `status`) | `GET /api/admin/summary.php` |
| **RF-27** | V3 (Opcional #1) | `events` (`status` [`published`/`suspended`], `moderation_reason`, `moderated_by`, `moderated_at`), `registrations`, `payments` *(conservados sin reembolso automático)* | `GET /api/admin/events.php`, `POST /api/admin/events.php` |
| **RF-28** | V3 (Opcional #1) | `users` (`id`, `role`, `status`, `suspension_reason`, `suspended_at`), `events` (`organizer_id`, `status`), `registrations`, `payments` | `GET /api/admin/users.php`, `POST /api/admin/users.php` |
| **RF-29** | V3 (Opcional #4) | `events` (`id`, `title`, `start_datetime`, `end_datetime`, `status`, `category_id`), `users` (`status`) | `GET /api/events/calendar_map.php` |
| **RF-30** | V3 (Opcional #5) | `events` (`id`, `title`, `modality`, `location_address`, `city`, `latitude`, `longitude`, `start_datetime`, `status`), `users` (`status`) | `GET /api/events/calendar_map.php` |
| **RF-31** | V3 (Opcional #3) | `notifications` (`id`, `user_id`, `type`, `title`, `body`, `reference_type`, `reference_id`, `is_read`, `read_at`, `created_at`) | `GET /api/notifications/list.php`, `POST /api/notifications/read.php`, `POST /api/notifications/read_all.php` |
| **RF-32** | V3 (Opcional #2) | `events` (`id`, `organizer_id`), `registrations` (`status`, `amount_paid`, `registered_at`, `checked_in_at`), `users` (`full_name`, `email`), `payments` (`status`, `reference_code`) | `GET /api/organizer/export_csv.php` |
| **RF-33** | V3 (Opcional) | `chat_rooms` (`name`, `room_type = 'public'`, `event_id`, `created_by`, `is_active`), `events` (`id`, `status`, `organizer_id`) | `POST /api/events/create.php`, `POST /api/events/update.php` *(crea sala al publicar)* |
| **RF-34** | V3 (Opcional #1) | `reviews` (`id`, `status`, `moderated_by`, `moderated_at`) | `GET /api/admin/reviews.php`, `POST /api/admin/reviews.php` |

---

## 10. Reparto sugerido de módulos entre 2 desarrolladores

### 10.1 Regla de oro para evitar conflictos Git

Antes de desarrollar funcionalidades en paralelo, ambos integrantes acuerdan y congelan en `main`:
- **Fase 0 (Base compartida):** `database/schema.sql`, `database/seed.sql`, `src/bootstrap.php`, `src/config/*`, `src/db/connection.php`, `src/auth/*`, `src/partials/*` (`header.php`, `footer.php`), `src/helpers/response.php`, `src/helpers/validator.php`, `src/helpers/gallery.php`, `api/auth/*` (`register.php`, `login.php`, `logout.php`, `me.php`), `api/categories/list.php`, `api/events/gallery.php`, `public/login.php`, `public/register.php`, `public/assets/img/events/`, `public/assets/img/avatars/`, `public/assets/css/variables.css`, `public/assets/js/api.js`, `public/assets/js/layout.js` y `public/assets/js/auth-pages.js` (login/registro).

A partir de ahí, se trabaja por **cortes verticales completos (API + servicio + página PHP + JS específico)** con archivos disjuntos por desarrollador, priorizando cerrar **V1 + V2 (compromiso)** antes de abordar **V3 (opcional, por orden de prioridad)**:

| Versión | Desarrollador A (Identidad, Catálogo, Organizador y Admin) | Desarrollador B (Inscripciones, Pagos Simulados, Social y Utilidades) |
|---|---|---|
| **V1 (Compromiso)** | • `api/profile/*`<br>• `api/events/*` (`list`, `show`, `create`, `update`, `delete`)<br>• `api/organizer/*` (`events`, `attendees`, `revenue`)<br>• `src/services/revenue_service.php`<br>• `public/profile.php`, `index.php`, `organizer-dashboard.php` (pestañas mis eventos/asistentes/ingresos), `event-form.php`<br>• `assets/js/profile.js`, `event-card.js` (componente compartido), `catalog.js`, `organizer-dashboard.js`, `event-form.js` | • `api/registrations/*` (`create`, `my`, `cancel`)<br>• `api/favorites/*` (`list`, `toggle`)<br>• `src/services/registration_service.php`<br>• `public/event.php`, `my-registrations.php`, `my-favorites.php`<br>• `assets/js/event.js`, `my-registrations.js`, `my-favorites.js` (reutiliza `event-card.js` de Dev A sin modificarlo) |
| **V2 (Compromiso)** | • `api/registrations/qr_validate.php`, `api/organizer/reviews.php` y `src/services/qr_service.php`<br>• Pestañas *Reseñas* y *Validador QR* dentro de `organizer-dashboard.php` + `organizer-dashboard.js`<br>• Bloque visualización QR dentro de `my-registrations.php` + `my-registrations.js` *(coordinado con Dev B)* | • `api/reviews/*` (`list`, `upsert`, `delete`) + bloque reseñas en `event.php`/`event.js`<br>• `api/chat/*` (`rooms`, `room`, `create_room`, `join_room`, `messages`, `send`, `manage_member`)<br>• `public/chat.php` + `assets/js/chat.js` |
| **V3 (Opcional, por prioridad)** | • **Prioridad #1:** `api/admin/*` (`summary`, `events`, `users`, `reviews`) + `public/admin.php` + `assets/js/admin.js`<br>• **Prioridad #2:** `api/organizer/export_csv.php` + `src/helpers/csv.php` | • **Prioridad #3:** `api/notifications/*` (`list`, `read`, `read_all`) + `src/services/notification_service.php` + desplegable de notificaciones en navbar (`header.php`/`layout.js`, coordinado)<br>• **Prioridad #4 y #5:** `api/events/calendar_map.php` + `public/calendar.php`, `map.php` + `assets/js/calendar-map.js`<br>• **Adicional V3 (`RF-33`):** creación automática de sala pública en `events/create.php` y `update.php` *(coordinado con Dev A)* |

**Capa de pulido visual (v1.5):** `layout.css`, `theme.css` y `theme.js` se cargan en todas las páginas, igual que los archivos de Fase 0, así que cualquier cambio en ellos se coordina entre ambos integrantes. Cada hoja por página (`catalog.css`, `chat.css`, etc.) pertenece a quien es dueño de esa página en la tabla anterior. `organizer-dashboard.css` es compartida por `organizer-dashboard.php` (Dev A) y `admin.php` (Dev A), por lo que la mantiene Dev A.

**Prácticas Git:** ramas cortas `feat/<modulo>`, nunca modificar archivos de otro módulo sin coordinar, nunca reescribir `schema.sql` sin migración acordada y cerrar **V1 + V2 completas y probadas** antes de abrir ramas de V3 (R-01).

---

## 11. Decisiones técnicas importantes y justificación

1. **Reactivación de fila en `registrations` con `UNIQUE (event_id, user_id)` + `payments` `1:N`:**
   - *Por qué:* Garantiza a nivel de motor MySQL que un usuario nunca tenga 2 inscripciones activas simultáneas en el mismo evento (RN-01.4, R-03). Al mismo tiempo, mantener `payments` como relación `1:N` hacia `registrations` (con `registration_id NULL` para intentos fallidos) preserva el historial completo de reembolsos simulados y reintentos sin perder trazabilidad contable.
2. **`ON DELETE RESTRICT` en `registrations.event_id` y `ON DELETE CASCADE` en `payments.event_id`:**
   - *Por qué:* Refuerza RN-02.1 directamente en la base de datos: un evento con al menos 1 registro en `registrations` no puede eliminarse físicamente ni por error de aplicación. Si un evento tuvo 0 inscripciones (aunque haya tenido algún intento de pago simulado fallido con `registration_id IS NULL`), `CASCADE` en `payments.event_id` permite eliminarlo limpiamente.
3. **Unificación del chat general y salas en `chat_rooms` (`room_type = 'general' | 'public' | 'private'`):**
   - *Por qué:* Evita duplicar tablas y endpoints para el chat general vs. salas. El chat general es una fila sembrada con `slug = 'general'` y `room_type = 'general'` que usa exactamente el mismo índice `(room_id, id)` y endpoint `messages.php?since_id=...`. En V3 (`RF-33`), `UNIQUE KEY uq_chat_rooms_event (event_id)` permite ligar como máximo 1 sala automática por evento sin afectar las salas libres de V2 (`event_id IS NULL`).
4. **Campo `qr_token` único en `registrations` en lugar de tabla separada:**
   - *Por qué:* La relación entrada-inscripción es estrictamente 1:1 (regla firme de máximo 1 cupo por usuario/evento). Guardar `qr_token`, `checked_in_at` y `checked_in_by` en `registrations` simplifica el check-in atómico en una sola consulta `SELECT ... FOR UPDATE`.
5. **Tabla `notifications` como única tabla adicional de V3:**
   - *Por qué:* Calendario, mapa y exportación CSV no requieren tablas nuevas (`events` ya contempla `latitude`/`longitude`, `users`/`events` contemplan moderación y `reviews` incluye `status` para `RF-34`). Mantener `notifications` aislada y claramente marcada permite omitirla si no se implementa V3 sin afectar V1 ni V2.
6. **`DATETIME` en lugar de `TIMESTAMP` + zona horaria `America/Lima` (`-05:00`):**
   - *Por qué:* Evita el límite del año 2038 en entornos de 32 bits y evita conversiones implícitas de zona horaria por sesión MySQL en XAMPP. Para garantizar consistencia absoluta entre comparaciones de fechas en PHP (`now >= end_datetime`, `now < start_datetime`) y consultas MySQL (`NOW()`), `src/bootstrap.php` fija `date_default_timezone_set('America/Lima')` y `src/db/connection.php` ejecuta `SET time_zone = '-05:00'` inmediatamente al abrir la conexión PDO.
7. **Páginas `public/*.php` livianas con partials y guardas en servidor + API JSON pura:**
   - *Por qué:* Permite reutilizar `src/partials/header.php` y `footer.php` y proteger rutas privadas antes de servir HTML (`require_page_auth()`, `require_page_role()`), mientras todo el flujo de datos sigue desacoplado vía `fetch` contra `/api/<resource>/<action>.php` sin mezclar SQL en las vistas.
8. **Galería preexistente de imágenes sin subida de archivos:**
   - *Por qué:* Elimina riesgos y complejidad de almacenamiento de binarios (`$_FILES`, MIME spoofing, límites de PHP/Apache) guardando únicamente el nombre de archivo (`cover_image`, `avatar`) validado contra `public/assets/img/events/` y `public/assets/img/avatars/`.
9. **Uso obligatorio de `session_write_close()` en `api/chat/messages.php`:**
   - *Por qué:* Mitiga el cuello de botella clásico de XAMPP donde el bloqueo del archivo de sesión PHP serializa las peticiones concurrentes durante pruebas multi-pestaña (R-02, RNF-16).
10. **Validación condicional por `modality` en PHP (sin `CHECK` en SQL) y librerías locales sin CDN:**
   - *Por qué:* Mantener `location_address`, `city` y `online_url` como `NULL` en `schema.sql` permite que `src/helpers/validator.php` valide cada combinación de modalidad (`in_person`, `online`, `hybrid`) con mensajes claros por campo en español y sin incompatibilidades de `CHECK` en MariaDB antiguo. Asimismo, alojar librerías de V2/V3 únicamente en `public/assets/vendor/` garantiza funcionamiento sin internet en XAMPP (salvo tiles de mapa que cuentan con fallback a lista de eventos).

---

## 12. Datos requeridos en `seed.sql`

El script `database/seed.sql` (fase posterior) deberá ser idempotente (`INSERT IGNORE` o verificación previa) y poblar como mínimo los siguientes conjuntos de datos base para que la aplicación funcione desde el primer arranque:

1. **Categorías predefinidas (`categories`, V1 — RF-06):**
   - Lista inicial activa (`is_active = 1`) con `name` y `slug` únicos (ej. `[SUPUESTO]` `Tecnología`/`tecnologia`, `Música`/`musica`, `Deportes`/`deportes`, `Educación`/`educacion`, `Arte y Cultura`/`arte-y-cultura`, `Gastronomía`/`gastronomia`, `Negocios`/`negocios`, `Otros`/`otros`).
2. **Sala de chat general (`chat_rooms`, V2 — RF-20):**
   - Registro obligatorio con `slug = 'general'`, `room_type = 'general'`, `name = 'Chat general'`, `invite_code = NULL`, `event_id = NULL`, `is_active = 1`.
3. **Cuenta de administrador (`users`, V3 — RF-26/27/28/34):**
   - Cuenta inicial sembrada directamente con `role = 'admin'`, `status = 'active'` y `password_hash` generado con `password_hash()` (no existe registro público para el rol `admin`).
4. **Eventos de ejemplo y cuentas demo (`users`, `events`, V1–V3):**
   - `[SUPUESTO]` Al menos 1–2 cuentas demo `role = 'user'` (`status = 'active'`) como organizadores/asistentes y un conjunto representativo de eventos de ejemplo que cubran: gratuitos (`price = 0.00`) y de pago simulado (`price > 0.00` en `PEN`), las 3 modalidades (`in_person`, `online` con `online_url`, `hybrid`), estados `published` y `draft`, fechas futuras y pasadas (para probar inscripciones, cancelaciones y reseñas V2), coordenadas válidas en `latitude`/`longitude` (para mapa V3) y valores de `cover_image` existentes en `public/assets/img/events/`.

---

## 13. Conflictos y vacíos aún abiertos

Tras la actualización a `docs/01-requisitos.md` (v1.3), `docs/03-diseno.md` (v1.1) y `AGENTS.md`, quedan resueltos los puntos de arquitectura y diseño previos (incluida la sincronización de `docs/03-diseno.md`, las reglas de verbos HTTP/admin/CSV, CSRF para visitantes, `api/chat/room.php`, `action` explícito en `events/delete.php`, envío en salas públicas sin crear membresía, y códigos `402` / `409 EVENT_SUSPENDED`). **No quedan conflictos abiertos contra `docs/01-requisitos.md` (v1.3) ni `docs/03-diseno.md` (v1.1).**

Únicamente se reportan los **ajustes de sincronización pendientes en `docs/04-api.md` (v1.0)** (fuera del alcance editable de esta tarea) y los puntos menores que siguen abiertos en su Sección 8:

1. **Sincronización pendiente en `docs/04-api.md` (v1.0):**
   - Documentar el contrato detallado de `GET /api/chat/room.php`.
   - En `POST /api/events/delete.php`, exigir `action` explícito `delete` | `cancel` (retirar `'auto'` por defecto).
   - En `POST /api/chat/send.php`, retirar la escritura opcional en `chat_room_members` para salas `public`.
   - Limpiar de su Sección 8 los conflictos ya cerrados (`C-01`, `C-03`, `C-04`, `C-06`, `C-08` parcial y la nota de `03-diseno.md` v1.0 en `C-09`).
2. **Puntos menores abiertos heredados de `docs/04-api.md` §8 (`C-07`, `C-08` parcial, `C-09` parcial):**
   - `C-07`: `docs/01-requisitos.md` (§2.2) marca opcionalmente que `admin` pueda exportar CSV de eventos ajenos `[SUPUESTO]`, mientras esta arquitectura exige `require_event_owner` estricto.
   - `C-08` (residuo): elección entre `403` o `404` (`NOT_FOUND` `[SUPUESTO]` en `04-api.md`) cuando un usuario ajeno consulta un evento `draft` o `suspended` en `events/show.php`.
   - `C-09` (residuo): visibilidad de `online_url` cuando un `admin` inspecciona un evento ajeno en `events/show.php`, y si un evento `published` con `0` inscritos puede volver a `draft` en `events/update.php`.

---

## 14. Registro de cambios

- **2026-12-13 (Fase 0b):** Promovidos `api/auth/*`, `api/categories/list.php`, `public/login.php` y `public/register.php` de V1 Dev A a **Fase 0 (Base compartida)** en §10.1 para habilitar pruebas de sesión desde el inicio para ambos desarrolladores.
