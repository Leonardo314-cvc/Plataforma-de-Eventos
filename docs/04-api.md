# Especificación de Contratos API — Plataforma Web de Eventos

**Proyecto:** Plataforma web de eventos de cualquier categoría (XAMPP local — equipo de 2 desarrolladores)  
**Versión del documento:** 1.1  
**Fecha:** 2026-12-12  
**Fuentes de verdad:** `AGENTS.md`, `docs/01-requisitos.md` (v1.3), `docs/02-arquitectura.md` (v1.3), `docs/03-diseno.md` (v1.1) y `database/schema.sql`  
**Alcance estricto:** Documento de contratos API. No contiene implementación PHP ni JavaScript. Toda decisión operativa no fijada explícitamente en las fuentes de verdad se marca con `[SUPUESTO]`.

---

## 1. Convenciones globales

### 1.1 Base URL, rutas y cabeceras HTTP

- **Patrón de rutas (`AGENTS.md`):** `/api/<resource>/<action>.php` (en despliegue bajo subcarpeta de XAMPP, ej. `http://localhost/<proyecto>/api/<resource>/<action>.php`, resuelto por `public/assets/js/api.js` sin hardcodear dominio). **Excepción oficial:** en V3, los archivos `api/admin/events.php`, `api/admin/users.php` y `api/admin/reviews.php` atienden tanto `GET` (listado) como `POST` (moderación) en el mismo archivo.
- **Cabeceras de petición (`fetch` desde `assets/js/api.js`):**
  - `credentials: 'same-origin'` (envío automático de cookie de sesión `PHPSESSID`).
  - `Content-Type: application/json; charset=utf-8` en peticiones con cuerpo JSON (`POST`).
  - `Accept: application/json` `[SUPUESTO]`.
  - `X-CSRF-Token: <token>` en toda petición mutadora (todas las mutaciones usan método `POST`).
- **Cabeceras de respuesta del servidor:**
  - `Content-Type: application/json; charset=utf-8` (única excepción oficial documentada en §1.2: `GET /api/organizer/export_csv.php` en respuesta exitosa `200`).
  - `X-Content-Type-Options: nosniff` `[SUPUESTO]`.
  - `Cache-Control: no-store, no-cache, must-revalidate` en endpoints privados, de autenticación y de *short polling* `[SUPUESTO]`.

### 1.2 Formato de respuesta unificado

Conforme a `AGENTS.md` y `docs/02-arquitectura.md` (§1.1), todo endpoint devuelve el siguiente sobre JSON:

**Respuesta exitosa (`200` / `201`):**
```json
{
  "success": true,
  "data": {},
  "error": null
}
```

**Respuesta de error (`4xx` / `5xx`):**
```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Los datos enviados contienen errores de validación.",
    "details": {
      "capacity": "El aforo debe ser al menos 1."
    }
  }
}
```

- `error.message` está siempre en **español claro** listo para mostrarse en UI (escapado con `textContent`).
- `error.details` es un objeto clave-valor opcional `[SUPUESTO]` usado únicamente en `VALIDATION_ERROR` (`422`) para asociar mensajes por campo en formularios.
- **Excepción oficial no JSON:** `GET /api/organizer/export_csv.php` (V3) devuelve `text/csv; charset=utf-8` con BOM y `Content-Disposition: attachment` cuando la respuesta es `200 OK`, y devuelve el sobre JSON estándar en errores (`401`, `403`, `404`, `405`, `422`).

### 1.3 Códigos de estado HTTP utilizados

| Código HTTP | Significado en la API | Uso principal |
|---|---|---|
| `200 OK` | Operación exitosa | Lecturas (`GET`), actualizaciones, cancelaciones, toggle, logout, check-in QR, archivo CSV (V3). |
| `201 Created` | Recurso creado | Registro de usuario, creación de evento, inscripción confirmada, creación de reseña nueva, creación de sala/mensaje de chat. |
| `400 Bad Request` | Petición sintácticamente inválida | Cuerpo JSON malformado o `Content-Type` no parseable `[SUPUESTO]`. |
| `401 Unauthorized` | No autenticado o credenciales inválidas | Sin sesión activa en ruta protegida (`UNAUTHENTICATED`) o login fallido (`INVALID_CREDENTIALS`). |
| `402 Payment Required` | Fallo de pago simulado | Simulación explícita de pago rechazado en `POST /api/registrations/create.php`. |
| `403 Forbidden` | Sin permisos, CSRF inválido o cuenta suspendida | Token CSRF inválido, cuenta suspendida, rol insuficiente, IDOR / no dueño del evento, sala privada sin acceso, intento de calificar o inscribirse en evento propio. |
| `404 Not Found` | Recurso inexistente o oculto | Evento/reseña/notificación/sala inexistente, evento `draft` o `suspended` ajeno en `show.php`, o `qr_token` desconocido. |
| `405 Method Not Allowed` | Verbo HTTP no permitido | Invocar `GET` en endpoint `POST` o viceversa. |
| `409 Conflict` | Conflicto de estado o unicidad | Correo duplicado, cupo agotado, ya inscrito, evento suspendido no editable, borrado físico con inscritos, QR ya usado o cancelado, ventana de cancelación cerrada, autossuspensión admin. |
| `422 Unprocessable Entity` | Error de validación semántica | Campos requeridos faltantes, fechas incoherentes, modalidad sin campos obligatorios, imagen fuera de galería, aforo menor a inscritos confirmados, contraseña actual incorrecta. |
| `500 Internal Server Error` | Error inesperado del servidor | Excepción PDO o error interno controlado sin exponer stack trace ni SQL. |

### 1.4 Catálogo oficial de códigos de error (`error.code`)

> **Nota sobre nomenclatura:** Los códigos oficiales definitivos de la plataforma son **`CAPACITY_EXCEEDED`** y **`SIMULATED_PAYMENT_FAILED`** (definidos en `docs/02-arquitectura.md` §1.1 y §6.1, junto con `ACCOUNT_SUSPENDED`, `CSRF_INVALID`, `FORBIDDEN_NOT_OWNER`, `ALREADY_REGISTERED` e `INVALID_GALLERY_IMAGE`). No se utilizan `EVENT_FULL` ni `PAYMENT_FAILED`.

| `error.code` | HTTP | Mensaje de ejemplo (ES) | Cuándo se emite |
|---|---:|---|---|
| `INVALID_JSON` `[SUPUESTO]` | `400` | `"El cuerpo de la petición no tiene un formato JSON válido."` | JSON inválido o vacío en endpoint `POST`. |
| `UNAUTHENTICATED` | `401` | `"Tu sesión expiró. Por favor, inicia sesión nuevamente."` | Petición a endpoint privado sin `$_SESSION['user_id']` válido. |
| `INVALID_CREDENTIALS` | `401` | `"Correo o contraseña incorrectos."` | Email inexistente o `password_verify()` falso en login. |
| `ACCOUNT_SUSPENDED` | `403` | `"Tu cuenta se encuentra suspendida. Contacta al administrador."` | Usuario con `users.status = 'suspended'` en login o sesión activa (V3). |
| `CSRF_INVALID` | `403` | `"La validación de seguridad (CSRF) falló. Recarga la página e intenta nuevamente."` | Falta `X-CSRF-Token` o no coincide con `$_SESSION['csrf_token']`. |
| `FORBIDDEN` | `403` | `"No tienes permisos para realizar esta acción."` | Usuario sin rol `admin` en `/api/admin/*` o acción prohibida general. |
| `FORBIDDEN_NOT_OWNER` | `403` | `"No eres el organizador propietario de este evento."` | Intento de editar/eliminar/administrar/validar QR/exportar CSV de evento ajeno. |
| `ORGANIZER_CANNOT_REGISTER` `[SUPUESTO]` | `403` | `"No puedes inscribirte en tu propio evento."` | El dueño intenta inscribirse en su evento (`RN-01.5`). |
| `REVIEW_NOT_ELIGIBLE` `[SUPUESTO]` | `403` | `"Solo puedes calificar eventos finalizados a los que estuviste inscrito."` | Incumplimiento de `RN-04` (dueño, sin inscripción activa, evento no terminado o cancelado/suspendido). |
| `INVALID_INVITE_CODE` `[SUPUESTO]` | `403` | `"Código de invitación inválido o sala no disponible."` | `invite_code` incorrecto o sala privada inactiva en `join_room.php` (sin revelar existencia). |
| `ROOM_ACCESS_DENIED` `[SUPUESTO]` | `403` | `"No tienes acceso a esta sala de chat."` | Acceso a sala privada sin membresía en `chat_room_members` o acción exclusiva de `owner`. |
| `QR_EVENT_MISMATCH` `[SUPUESTO]` | `403` | `"Esta entrada QR pertenece a otro evento."` | `qr_token` válido existe en BD pero corresponde a un `event_id` distinto (`CA-14.3`). |
| `NOT_FOUND` | `404` | `"El recurso solicitado no existe o no está disponible."` | ID inexistente, evento `draft`/`suspended` ajeno en `show.php`, o sala/notificación ajena. |
| `QR_INVALID` `[SUPUESTO]` | `404` | `"El código QR o código de respaldo no es válido."` | `qr_token` no existe en `registrations`. |
| `METHOD_NOT_ALLOWED` | `405` | `"Método HTTP no permitido para este endpoint."` | Petición con método distinto al especificado. |
| `EMAIL_ALREADY_EXISTS` | `409` | `"Este correo ya está registrado."` | Correo duplicado en `POST /api/auth/register.php`. |
| `ALREADY_REGISTERED` | `409` | `"Ya tienes una inscripción activa en este evento."` | Usuario ya tiene fila `confirmed` o `checked_in` en el evento. |
| `CAPACITY_EXCEEDED` | `409` | `"No quedan cupos disponibles para este evento."` | `occupied_count >= events.capacity` bajo `SELECT ... FOR UPDATE`. |
| `REGISTRATION_CLOSED` `[SUPUESTO]` | `409` | `"Las inscripciones para este evento no están disponibles."` | Evento no está `published`, organizador suspendido o `start_datetime <= NOW()`. |
| `CANCELLATION_WINDOW_CLOSED` `[SUPUESTO]` | `409` | `"No es posible cancelar una inscripción después del inicio del evento."` | `NOW() >= events.start_datetime` o inscripción ya cancelada/validada. |
| `EVENT_HAS_REGISTRATIONS` | `409` | `"No puedes eliminar ni pasar a borrador un evento que ya tiene inscritos."` | Solicitud de borrado físico (`action = 'delete'`) con `COUNT(registrations) >= 1` (`RN-02.1`), o transición `published -> draft` con inscripciones activas. |
| `EVENT_SUSPENDED` | `409` | `"Este evento está suspendido por moderación y no puede editarse."` | Edición o acción bloqueada sobre evento con `events.status = 'suspended'` (`RN-08`). |
| `EVENT_CANCELLED` `[SUPUESTO]` | `409` | `"Este evento fue cancelado y no admite modificaciones."` | Intento de editar un evento ya en estado `cancelled`. |
| `QR_ALREADY_USED` `[SUPUESTO]` | `409` | `"Esta entrada ya fue validada anteriormente."` | `qr_token` ya tiene `registrations.status = 'checked_in'`. |
| `QR_REGISTRATION_CANCELLED` `[SUPUESTO]` | `409` | `"Esta entrada fue cancelada y ya no es válida."` | `qr_token` (si existiera) o estado `cancelled_by_user`/`cancelled_by_organizer`. |
| `CANNOT_SUSPEND_SELF` `[SUPUESTO]` | `409` | `"No puedes suspender tu propia cuenta de administrador."` | Administrador intenta suspender su propio `user_id` (`RF-28`). |
| `SIMULATED_PAYMENT_FAILED` | `402` | `"El pago simulado fue rechazado. No se reservó ningún cupo ni se realizó cobro."` | Resultado simulado `failure` en evento de pago. |
| `VALIDATION_ERROR` | `422` | `"Los datos enviados contienen errores de validación."` | Validación de tipos, longitudes, fechas, modalidad o reglas de campos. |
| `INVALID_CURRENT_PASSWORD` `[SUPUESTO]` | `422` | `"La contraseña actual no es correcta."` | Fallo de `password_verify()` al cambiar contraseña en perfil. |
| `CAPACITY_BELOW_REGISTERED` `[SUPUESTO]` | `422` | `"El aforo no puede ser menor a los inscritos confirmados actuales."` | `new_capacity < COUNT(confirmed + checked_in)` en `events/update.php`. |
| `INVALID_GALLERY_IMAGE` | `422` | `"La imagen seleccionada no es válida o no pertenece a la galería."` | Nombre con ruta/*path traversal*, extensión prohibida o inexistente en carpeta. |
| `INTERNAL_ERROR` | `500` | `"Ocurrió un error interno. Intenta nuevamente más tarde."` | Error no recuperable de base de datos o servidor. |

### 1.5 Manejo de CSRF

Conforme a `RNF-04`, `docs/02-arquitectura.md` (§3.2) y `AGENTS.md`:

1. **Generación:** El servidor inicializa la sesión PHP en `src/auth/session.php` y genera `$_SESSION['csrf_token'] = bin2hex(random_bytes(32))` (64 caracteres hexadecimales) **tanto para usuarios autenticados como para visitantes**. Tras un `login` exitoso con `session_regenerate_id(true)`, el token CSRF se regenera inmediatamente.
2. **Obtención por el cliente:**
   - En páginas HTML renderizadas por `src/partials/header.php`: mediante `<meta name="csrf-token" content="...">`.
   - En SPA/módulos JS mediante `GET /api/auth/me.php`, que retorna `data.csrf_token` en memoria JS (nunca almacenado en `localStorage` ni `sessionStorage`).
3. **Envío:** `public/assets/js/api.js` adjunta automáticamente la cabecera `X-CSRF-Token: <token>` en toda petición mutadora (`POST`).
4. **Verificación en servidor:** `require_csrf()` compara `$_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''` contra `$_SESSION['csrf_token']` con `hash_equals()`. Si no coincide o falta, responde `403` (`CSRF_INVALID`).
5. **Cobertura en `login.php` y `register.php`:** Cumpliendo `RNF-04`, `header.php` y `GET /api/auth/me.php` entregan el `csrf_token` de sesión también a visitantes, de modo que `POST /api/auth/login.php` y `POST /api/auth/register.php` exigen y validan `X-CSRF-Token` antes de procesar credenciales.

### 1.6 Paginación y ordenamiento

- **Parámetros de entrada por query string (`GET`):**
  - `page`: entero `>= 1` (por defecto `1`). Si supera `total_pages`, devuelve `items: []` con metadatos reales `[SUPUESTO]`.
  - `per_page`: entero `>= 1` y `<= 50` `[SUPUESTO]`. Por defecto: `12` en catálogo (`events/list.php`) y favoritos (`favorites/list.php`), y `20` `[SUPUESTO]` en listados tabulares (inscripciones, asistentes, reseñas, admin).
  - `sort`: cadena validada contra lista blanca cerrada por endpoint (nunca interpolada directamente en SQL).
- **Estructura estándar `pagination` en `data`:**
```json
{
  "pagination": {
    "page": 1,
    "per_page": 12,
    "total": 38,
    "total_pages": 4,
    "has_prev": false,
    "has_next": true
  }
}
```

### 1.7 Formato de fechas y zona horaria

- **Zona horaria única:** `America/Lima` (`UTC-05:00`), fijada en PHP (`date_default_timezone_set('America/Lima')`) y en MySQL (`SET time_zone = '-05:00'`).
- **Formato estándar en JSON (`DATETIME` de `schema.sql`):** `YYYY-MM-DD HH:MM:SS` (24 horas, hora local `America/Lima`, ej. `"2026-12-20 20:00:00"`) `[SUPUESTO]`.
- **Entrada de fechas y horas en formularios (`create.php`, `update.php`):** Se acepta `YYYY-MM-DD HH:MM:SS` o `YYYY-MM-DD HH:MM` (y `YYYY-MM-DDTHH:MM` de `<input type="datetime-local">` normalizado en servidor a `YYYY-MM-DD HH:MM:00`) `[SUPUESTO]`.
- **Filtros por solo fecha (`date_from`, `date_to`):** Formato `YYYY-MM-DD`; `date_from` se evalúa desde `00:00:00` y `date_to` hasta `23:59:59` sobre `start_datetime` `[SUPUESTO]`.

### 1.8 Formato de dinero y moneda

- **Moneda única:** `PEN` (Soles peruanos, símbolo `S/` en UI). Todo evento tiene `currency = "PEN"` fijado por el servidor.
- **Formato en JSON (`DECIMAL(10, 2)`):** Cadena decimal exacta con 2 decimales y punto decimal, sin símbolo ni separador de miles (ej. `"0.00"`, `"45.00"`, `"1890.50"`) `[SUPUESTO]`, evitando imprecisiones binarias de `float` en JS/PHP.
- **Validación en entrada:** Número o cadena decimal `>= 0.00` y `<= 99999999.99`, con máximo 2 decimales (`^\d{1,8}(\.\d{1,2})?$`) `[SUPUESTO]`. `price === "0.00"` representa evento gratuito.

---

## 2. Especificación detallada de endpoints

> **Regla de métodos HTTP y rutas:** Toda operación que modifica estado utiliza exclusivamente el método **`POST`** (incluyendo actualizaciones y eliminaciones). Como **excepción oficial** al patrón `/api/<resource>/<action>.php` de `AGENTS.md`, en V3 los archivos `api/admin/events.php`, `api/admin/users.php` y `api/admin/reviews.php` atienden `GET` (listado) y `POST` (moderación) en el mismo archivo.

### 2.1 Autenticación (`/api/auth/*`)

#### `POST /api/auth/register.php`
- **Versión:** V1
- **Quién puede llamarlo:** Visitante (si ya hay sesión activa, igualmente puede o se recomienda bloquear/redirigir en UI; servidor procesa registro `[SUPUESTO]`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `full_name` | `string` | Sí | `trim()`, longitud `2..120` chars (`VARCHAR(120)`). |
| Body JSON | `email` | `string` | Sí | `filter_var(..., FILTER_VALIDATE_EMAIL)`, normalizado a minúsculas, máx. `191` chars, único en `users.email`. |
| Body JSON | `password` | `string` | Sí | Mínimo `8` caracteres `[SUPUESTO]`; longitud máxima validada en **bytes**: `strlen($password) <= 72` (compatibilidad bcrypt). |
| Body JSON | `password_confirmation` | `string` | Sí `[SUPUESTO]` | Debe coincidir exactamente con `password`. |

- **Respuesta exitosa (`201 Created`):**
```json
{
  "success": true,
  "data": {
    "user": {
      "id": 15,
      "full_name": "Ana María Quispe",
      "email": "ana@ejemplo.com",
      "role": "user",
      "status": "active",
      "avatar": null
    },
    "message": "Cuenta creada correctamente. Ya puedes iniciar sesión."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `403 CSRF_INVALID`, `405 METHOD_NOT_ALLOWED`, `409 EMAIL_ALREADY_EXISTS`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users` · Escritura: `users` (siempre inserta `role = 'user'`, `status = 'active'`, `password_hash`).
- **Reglas de negocio / RF:** `RF-01`, `RNF-01`, `RNF-02`, `RNF-04`, `RNF-07`, `CA-01.1`, `CA-01.2`.

---

#### `POST /api/auth/login.php`
- **Versión:** V1 (en V3 valida `users.status = 'active'`)
- **Quién puede llamarlo:** Visitante.
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `email` | `string` | Sí | Formato email válido, `trim()` + minúsculas, máx. `191` chars. |
| Body JSON | `password` | `string` | Sí | Cadena no vacía; longitud máxima validada en **bytes**: `strlen($password) <= 72`. |

- **Respuesta exitosa (`200 OK`):**
  *(Ejecuta `session_regenerate_id(true)` y genera nuevo `$_SESSION['csrf_token']`.)*
```json
{
  "success": true,
  "data": {
    "user": {
      "id": 15,
      "full_name": "Ana María Quispe",
      "email": "ana@ejemplo.com",
      "role": "user",
      "status": "active",
      "avatar": null
    },
    "csrf_token": "9f2a4c8e1d7b6035a4c2f9e8d1b7a6c5e4f3d2c1b0a9f8e7d6c5b4a3f2e1d0c9"
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 INVALID_CREDENTIALS`, `403 ACCOUNT_SUSPENDED` (V3), `403 CSRF_INVALID`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users` · Escritura: ninguna (actualiza `$_SESSION`).
- **Reglas de negocio / RF:** `RF-02`, `RN-08`, `RNF-01`, `RNF-05`, `CA-01.3`, `CA-15.3`.

---

#### `POST /api/auth/logout.php`
- **Versión:** V1
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`).
- **Requiere CSRF:** Sí.
- **Parámetros:** Sin cuerpo requerido (objeto `{}` opcional).
- **Respuesta exitosa (`200 OK`):**
  *(Limpia `$_SESSION`, expira cookie de sesión y ejecuta `session_destroy()`.)*
```json
{
  "success": true,
  "data": {
    "logged_out": true,
    "message": "Sesión cerrada correctamente."
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 CSRF_INVALID`, `405 METHOD_NOT_ALLOWED`.
- **Tablas que toca:** Lectura: `users` (verificación en `require_auth`) · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-03`, `RNF-04`, `CA-01.4`.

---

#### `GET /api/auth/me.php`
- **Versión:** V1 (en V3 detecta cuenta suspendida)
- **Quién puede llamarlo:** Visitante o Usuario autenticado.
- **Requiere CSRF:** No (`GET`).
- **Parámetros:** Ninguno.
- **Respuesta exitosa (`200 OK` — con sesión activa):**
```json
{
  "success": true,
  "data": {
    "authenticated": true,
    "user": {
      "id": 15,
      "full_name": "Ana María Quispe",
      "email": "ana@ejemplo.com",
      "role": "user",
      "status": "active",
      "avatar": "avatar-02.webp"
    },
    "csrf_token": "9f2a4c8e1d7b6035a4c2f9e8d1b7a6c5e4f3d2c1b0a9f8e7d6c5b4a3f2e1d0c9"
  },
  "error": null
}
```
- **Respuesta exitosa (`200 OK` — visitante sin sesión):**
```json
{
  "success": true,
  "data": {
    "authenticated": false,
    "user": null,
    "csrf_token": "3a1b9c7e5d2f408192837465aabbccdd11223344556677889900aabbccddeeff"
  },
  "error": null
}
```
- **Errores posibles:** `403 ACCOUNT_SUSPENDED` (V3: si tenía sesión previa y fue suspendido, destruye sesión y responde `403` `[SUPUESTO]`), `405 METHOD_NOT_ALLOWED`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users` (si existe `$_SESSION['user_id']`) · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-02`, `RN-08`, `RNF-04`, `RNF-05`.

---

### 2.2 Perfil de usuario (`/api/profile/*`)

#### `GET /api/profile/show.php`
- **Versión:** V1
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:** Ninguno (usa estrictamente `$_SESSION['user_id']` para prevenir IDOR).
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "profile": {
      "id": 15,
      "full_name": "Ana María Quispe",
      "email": "ana@ejemplo.com",
      "bio": "Desarrolladora web y entusiasta de eventos tech.",
      "phone": "987654321",
      "avatar": "avatar-02.webp",
      "avatar_url": "assets/img/avatars/avatar-02.webp",
      "role": "user",
      "status": "active",
      "created_at": "2026-12-01 10:15:00"
    }
  },
  "error": null
}
```
*(Cuando `avatar` es `null`, `avatar_url` es `null` y la UI renderiza iniciales.)*
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `405 METHOD_NOT_ALLOWED`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-04`, `RNF-06`, `CA-02.1`, `CA-02.3`.

---

#### `POST /api/profile/update.php`
- **Versión:** V1
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `full_name` | `string` | Sí | `trim()`, longitud `2..120` chars. |
| Body JSON | `bio` | `string\|null` | No | `trim()`, máx. `500` chars (`VARCHAR(500)`). Cadena vacía se guarda como `NULL`. |
| Body JSON | `phone` | `string\|null` | No | `trim()`, máx. `30` chars (`VARCHAR(30)`), caracteres `[0-9+\-\s()]` `[SUPUESTO]`. Vacío -> `NULL`. |
| Body JSON | `avatar` | `string\|null` | No | `NULL` o vacío (usa iniciales por defecto) o nombre plano máx. `120` chars (`basename($v) === $v`, sin `/`, `\`, `..`, URLs), extensión en `['jpg','png','webp']` y archivo existente en `public/assets/img/avatars/`. |

*(El campo `email` no es editable en V1 `[SUPUESTO]`; si se envía en el payload se ignora.)*
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "profile": {
      "id": 15,
      "full_name": "Ana María Quispe",
      "email": "ana@ejemplo.com",
      "bio": "Organizadora de talleres locales.",
      "phone": "987654321",
      "avatar": null,
      "avatar_url": null
    },
    "message": "Perfil actualizado correctamente."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `405 METHOD_NOT_ALLOWED`, `422 INVALID_GALLERY_IMAGE`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users` · Escritura: `users` (actualiza `$_SESSION['full_name']`).
- **Reglas de negocio / RF:** `RF-04`, `RN-07.3`, `RNF-04`, `RNF-06`, `RNF-07`, `CA-02.1`, `CA-02.3`.

---

#### `POST /api/profile/password.php`
- **Versión:** V1
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `current_password` | `string` | Sí | No vacía, `strlen($current_password) <= 72` (bytes), validada contra `users.password_hash` con `password_verify()`. |
| Body JSON | `new_password` | `string` | Sí | Mínimo `8` caracteres `[SUPUESTO]`; longitud máxima validada en **bytes**: `strlen($new_password) <= 72`; distinta de `current_password` `[SUPUESTO]`. |
| Body JSON | `new_password_confirmation` | `string` | Sí `[SUPUESTO]` | Debe coincidir exactamente con `new_password`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "updated": true,
    "message": "Contraseña actualizada correctamente."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `405 METHOD_NOT_ALLOWED`, `422 INVALID_CURRENT_PASSWORD`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users` · Escritura: `users`.
- **Reglas de negocio / RF:** `RF-04`, `RNF-01`, `RNF-04`, `RNF-06`, `CA-02.2`.

---

### 2.3 Categorías (`/api/categories/*`)

#### `GET /api/categories/list.php`
- **Versión:** V1
- **Quién puede llamarlo:** Visitante, Usuario, Dueño, Admin (público).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:** Ninguno (filtra `is_active = 1`).
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "categories": [
      {
        "id": 1,
        "name": "Tecnología",
        "slug": "tecnologia",
        "description": "Conferencias, talleres de software y charlas técnicas."
      },
      {
        "id": 2,
        "name": "Música",
        "slug": "musica",
        "description": "Conciertos, recitales y festivales."
      }
    ]
  },
  "error": null
}
```
- **Errores posibles:** `405 METHOD_NOT_ALLOWED`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `categories` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-06`, `RNF-02`.

---

### 2.4 Eventos y galería (`/api/events/*`)

#### `GET /api/events/gallery.php`
- **Versión:** V1
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`) `[SUPUESTO]` (usado en `event-form.php` y `profile.php`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `type` | `string` | No | Enum `events` \| `avatars`. Por defecto `events` `[SUPUESTO]`. |

- **Respuesta exitosa (`200 OK` para `type=events`):**
```json
{
  "success": true,
  "data": {
    "type": "events",
    "default_image": "default.jpg",
    "default_url": "assets/img/events/default.jpg",
    "items": [
      {
        "filename": "arte-y-cultura-01.webp",
        "url": "assets/img/events/arte-y-cultura-01.webp"
      },
      {
        "filename": "tecnologia-01.webp",
        "url": "assets/img/events/tecnologia-01.webp"
      }
    ]
  },
  "error": null
}
```
*(Para `type=avatars`, `default_image` y `default_url` son `null` porque el valor por defecto se renderiza con iniciales en UI. Escanea `scandir()` filtrando `is_file()`, extensiones `['jpg','png','webp']`, excluyendo ocultos y `default.jpg` `[SUPUESTO]` en `events/`.)*
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users` (en `require_auth`) y sistema de archivos local (`public/assets/img/events/` o `avatars/`) · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-04`, `RF-13`, `RN-07.3`, `RNF-07`.

---

#### `GET /api/events/list.php`
- **Versión:** V1 (enriquecido con promedio de reseñas en V2 y ocultamiento por moderación en V3)
- **Quién puede llamarlo:** Visitante, Usuario, Dueño, Admin (público).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `q` | `string` | No | `trim()`, máx. `120` chars `[SUPUESTO]`. Búsqueda `LIKE` parametrizada sobre `title`, `description`, `city` y `location_address`. |
| Query | `category_id` | `integer` | No | Entero `>= 1` (`categories.id`). |
| Query | `modality` | `string` | No | Enum `in_person` \| `online` \| `hybrid`. |
| Query | `price_type` | `string` | No | Enum `all` \| `free` \| `paid` `[SUPUESTO]`. Por defecto `all`. |
| Query | `date_from` | `string` | No | Fecha `YYYY-MM-DD` (filtra `start_datetime >= 'YYYY-MM-DD 00:00:00'`). |
| Query | `date_to` | `string` | No | Fecha `YYYY-MM-DD` (`>= date_from`, filtra `start_datetime <= 'YYYY-MM-DD 23:59:59'`). |
| Query | `include_past` | `integer\|boolean` | No | `0` \| `1` (o `false` \| `true`). Por defecto `0`. Si es `0`, exige `events.end_datetime >= NOW()`. |
| Query | `sort` | `string` | No | Whitelist `soonest` \| `price_asc` \| `price_desc`. Por defecto `soonest` (`start_datetime ASC, id ASC`). |
| Query | `page` | `integer` | No | Entero `>= 1`. Por defecto `1`. |
| Query | `per_page` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `12` `[SUPUESTO]`. |

*(Siempre aplica `events.status = 'published' AND users.status = 'active'`. Nunca retorna `events.online_url` en el listado.)*
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 12,
        "title": "Concierto Acústico de Verano",
        "category": {
          "id": 2,
          "name": "Música",
          "slug": "musica"
        },
        "modality": "in_person",
        "city": "Lima",
        "location_address": "Av. Arequipa 1250",
        "start_datetime": "2026-12-20 20:00:00",
        "end_datetime": "2026-12-20 23:00:00",
        "price": "45.00",
        "currency": "PEN",
        "capacity": 50,
        "registered_count": 42,
        "available_spots": 8,
        "cover_image": "musica-01.webp",
        "cover_url": "assets/img/events/musica-01.webp",
        "is_past": false,
        "is_favorite": true,
        "rating_avg": 4.7,
        "reviews_count": 18
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 12,
      "total": 38,
      "total_pages": 4,
      "has_prev": false,
      "has_next": true
    }
  },
  "error": null
}
```
*(Nota: `rating_avg` y `reviews_count` se calculan en V2 solo con `reviews.status = 'visible'`; en V1 pueden omitirse o devolverse `null` / `0` `[SUPUESTO]`.)*
- **Errores posibles:** `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `events`, `users`, `categories`, `registrations`, `favorites` (si hay sesión), `reviews` (V2/V3) · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-05`, `RF-07`, `RF-12`, `RN-01.2`, `RN-08`, `RNF-02`, `RNF-15`, `CA-03.1`, `CA-03.2`.

---

#### `GET /api/events/show.php`
- **Versión:** V1 (enriquecido en V2 con `reviews_summary`/`can_review`, y en V3 con `moderation_reason` y `chat_room_id`)
- **Quién puede llamarlo:** Visitante, Usuario, Dueño, Admin (si `events.status IN ('draft', 'suspended')` o `users.status = 'suspended'`, solo accesible al `organizer_id` activo o a `admin`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `id` | `integer` | Sí | Entero `>= 1`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "event": {
      "id": 12,
      "organizer": {
        "id": 4,
        "full_name": "María López",
        "avatar": null
      },
      "category": {
        "id": 2,
        "name": "Música",
        "slug": "musica"
      },
      "title": "Concierto Acústico de Verano",
      "description": "Noche de música acústica en vivo con artistas invitados.",
      "modality": "hybrid",
      "location_address": "Av. Arequipa 1250",
      "city": "Lima",
      "latitude": "-12.0756000",
      "longitude": "-77.0365000",
      "online_url": null,
      "online_url_locked": true,
      "start_datetime": "2026-12-20 20:00:00",
      "end_datetime": "2026-12-20 23:00:00",
      "capacity": 50,
      "registered_count": 42,
      "available_spots": 8,
      "price": "45.00",
      "currency": "PEN",
      "cover_image": "musica-01.webp",
      "cover_url": "assets/img/events/musica-01.webp",
      "status": "published",
      "cancellation_reason": null,
      "moderation_reason": null,
      "is_past": false,
      "created_at": "2026-12-01 12:00:00",
      "updated_at": "2026-12-05 09:30:00"
    },
    "viewer_context": {
      "is_owner": false,
      "is_favorite": false,
      "can_register": true,
      "can_edit": false,
      "can_review": false,
      "my_registration": null
    },
    "reviews_summary": {
      "average_rating": 4.7,
      "total_reviews": 18
    },
    "chat_room_id": null
  },
  "error": null
}
```
- **Reglas de visibilidad en respuesta:**
  - `online_url`: se entrega la cadena real **únicamente** cuando `modality IN ('online', 'hybrid')` **y** (`viewer_context.is_owner === true`, o `my_registration.status IN ('confirmed', 'checked_in')`, o el solicitante autenticado tiene `role === 'admin'`). En cualquier otro caso (incluido visitante), `online_url` es `null` y `online_url_locked` es `true` (para `online`/`hybrid`, o `false` para `in_person`).
  - `moderation_reason`: se devuelve únicamente si `status === 'suspended'` y el solicitante es `is_owner` o `role === 'admin'`.
  - Si `status === 'cancelled'`: accesible por URL directa para todos mostrando `cancellation_reason` `[SUPUESTO]`.
  - Si `status IN ('draft', 'suspended')` o el organizador está `suspended`, y el solicitante no es `organizer_id` (activo) ni `admin`: responde **`404 NOT_FOUND`** sin filtrar datos privados.
- **Errores posibles:** `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `events`, `users`, `categories`, `registrations`, `favorites` (si hay sesión), `reviews` (V2/V3), `chat_rooms` (V3) · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-08`, `RF-19`, `RF-33`, `RN-04`, `RN-07.2`, `RN-08`, `CA-04.1`–`CA-04.3`.

---

#### `POST /api/events/create.php`
- **Versión:** V1 (en V3 dispara sala automática `RF-33` si `status = 'published'`)
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `title` | `string` | Sí | `trim()`, longitud `3..160` chars (`VARCHAR(160)`). |
| Body JSON | `description` | `string` | Sí | `trim()`, longitud `10..10000` chars `[SUPUESTO]`. |
| Body JSON | `category_id` | `integer` | Sí | Entero `>= 1`, debe existir en `categories` con `is_active = 1`. |
| Body JSON | `modality` | `string` | Sí | Enum `in_person` \| `online` \| `hybrid`. |
| Body JSON | `location_address` | `string\|null` | Condicional | Obligatorio si `modality IN ('in_person', 'hybrid')` (`RN-07.2`); máx. `255` chars. Si `online` y vacío -> `NULL`. |
| Body JSON | `city` | `string\|null` | Condicional | Obligatorio si `modality IN ('in_person', 'hybrid')` (`RN-07.2`); máx. `100` chars. Si `online` y vacío -> `NULL`. |
| Body JSON | `online_url` | `string\|null` | Condicional | Obligatorio si `modality IN ('online', 'hybrid')` (`RN-07.2`); debe iniciar con `http://` o `https://`, `FILTER_VALIDATE_URL`, máx. `500` chars. Si `in_person` y vacío -> `NULL`. |
| Body JSON | `latitude` | `string\|number\|null` | No | Opcional (V3 mapa). Si se envía, exige `longitude`; rango `-90.0000000` a `90.0000000` `[SUPUESTO]`. |
| Body JSON | `longitude` | `string\|number\|null` | No | Opcional (V3 mapa). Si se envía, exige `latitude`; rango `-180.0000000` a `180.0000000` `[SUPUESTO]`. |
| Body JSON | `start_datetime` | `string` | Sí | `YYYY-MM-DD HH:MM:SS` (o `HH:MM`), en `America/Lima`. En creación debe ser `> NOW()` `[SUPUESTO]`. |
| Body JSON | `end_datetime` | `string` | Sí | `YYYY-MM-DD HH:MM:SS`, estrictamente `> start_datetime` (`chk_events_dates`). |
| Body JSON | `capacity` | `integer` | Sí | Entero `>= 1` (`chk_events_capacity`). |
| Body JSON | `price` | `string\|number` | Sí | Decimal `>= 0.00` y `<= 99999999.99`, máx. 2 decimales (`chk_events_price`). Moneda siempre `PEN`. |
| Body JSON | `cover_image` | `string\|null` | No | `NULL`/vacío (usa `default.jpg` al renderizar) o nombre plano máx. `120` chars (`basename`, sin rutas/*path traversal*, extensión `jpg`\|`png`\|`webp`, existente en `public/assets/img/events/` y distinto de `default.jpg` `[SUPUESTO]`). |
| Body JSON | `status` | `string` | No | Enum `draft` \| `published`. Por defecto `published` `[SUPUESTO]`. Nunca `cancelled` ni `suspended` al crear. |

- **Respuesta exitosa (`201 Created`):**
```json
{
  "success": true,
  "data": {
    "event": {
      "id": 25,
      "organizer_id": 15,
      "category_id": 1,
      "title": "Taller de Diseño Web Accesible",
      "modality": "in_person",
      "city": "Lima",
      "location_address": "Jr. Unión 450",
      "online_url": null,
      "start_datetime": "2026-12-28 18:00:00",
      "end_datetime": "2026-12-28 20:00:00",
      "capacity": 30,
      "price": "0.00",
      "currency": "PEN",
      "cover_image": "educacion-01.webp",
      "cover_url": "assets/img/events/educacion-01.webp",
      "status": "published"
    },
    "message": "Evento creado correctamente."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `405 METHOD_NOT_ALLOWED`, `422 INVALID_GALLERY_IMAGE`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `categories` · Escritura: `events`, y en V3 (`RF-33` si `status = 'published'`) `chat_rooms` + `chat_room_members`.
- **Reglas de negocio / RF:** `RF-13`, `RF-33`, `RN-01.1`, `RN-07`, `RNF-04`, `RNF-07`, `CA-09.1`.

---

#### `POST /api/events/update.php`
- **Versión:** V1 (en V3 dispara notificaciones `RF-31` y sala automática `RF-33` al publicar)
- **Quién puede llamarlo:** Organizador dueño del evento (`events.organizer_id === $_SESSION['user_id']`, aplica igual para `user` y `admin` sobre `SU` evento).
- **Requiere CSRF:** Sí.
- **Nota funcional:** Este endpoint también ejecuta la acción de **publicar un borrador** (`status`: `draft` → `published`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `event_id` | `integer` | Sí | Entero `>= 1`. |
| Body JSON | `title`, `description`, `category_id`, `modality`, `location_address`, `city`, `online_url`, `latitude`, `longitude`, `start_datetime`, `end_datetime`, `capacity`, `price`, `cover_image` | *mismos tipos* | Sí / Condicional | Mismas reglas de `create.php`, salvo que `capacity >= COUNT(registrations WHERE status IN ('confirmed','checked_in'))`. |
| Body JSON | `status` | `string` | Sí | Enum permitido: `draft` \| `published`. No permite cambiar a `cancelled` (usar `events/delete.php`) ni `suspended` (solo admin). La transición `published -> draft` está permitida **únicamente si hay `0` inscripciones activas** (`status IN ('confirmed', 'checked_in')`); con `>= 1` inscripción activa responde `409 EVENT_HAS_REGISTRATIONS`. |

*(Si el evento actual está en `status = 'suspended'`, rechaza inmediatamente con `409 EVENT_SUSPENDED`. Si está `cancelled`, rechaza con `409 EVENT_CANCELLED` `[SUPUESTO]`. Cambiar `price` nunca modifica `registrations.amount_paid` ni `payments.amount` ya registrados según `RN-02.3`.)*
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "event": {
      "id": 25,
      "title": "Taller de Diseño Web Accesible (2.ª edición)",
      "status": "published",
      "capacity": 40,
      "price": "25.00",
      "currency": "PEN",
      "updated_at": "2026-12-12 23:25:00"
    },
    "message": "Evento actualizado correctamente."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 FORBIDDEN_NOT_OWNER`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `409 EVENT_SUSPENDED`, `409 EVENT_CANCELLED`, `409 EVENT_HAS_REGISTRATIONS`, `422 CAPACITY_BELOW_REGISTERED`, `422 INVALID_GALLERY_IMAGE`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `categories`, `events`, `registrations` · Escritura: `events`, y en V3 `notifications` (si cambia fecha/lugar/enlace con inscritos activos) y `chat_rooms` + `chat_room_members` (si pasa a `published`).
- **Reglas de negocio / RF:** `RF-14`, `RF-31`, `RF-33`, `RN-02.3`, `RN-07`, `RN-08`, `RNF-04`, `RNF-06`, `RNF-07`, `CA-09.2`, `CA-09.4`, `CA-15.2`.

---

#### `POST /api/events/delete.php`
- **Versión:** V1 (en V3 genera notificación `event_cancelled`)
- **Quién puede llamarlo:** Organizador dueño del evento (`require_event_owner`).
- **Requiere CSRF:** Sí.
- **Nota funcional (`RN-02`):** Centraliza tanto la **eliminación física** (solo si el evento tiene `0` filas en `registrations`) como la **cancelación lógica** (`status = 'cancelled'` si tiene `>= 1` fila histórica o activa en `registrations`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `event_id` | `integer` | Sí | Entero `>= 1`. |
| Body JSON | `action` | `string` | Sí | Enum explícito: `delete` \| `cancel`. `delete` ejecuta borrado físico solo si `COUNT(registrations) === 0` (si hay `>= 1` inscripción histórica o activa responde `409 EVENT_HAS_REGISTRATIONS`). `cancel` ejecuta cancelación lógica en transacción `FOR UPDATE`: pone `events.status = 'cancelled'`, pasa inscripciones activas a `cancelled_by_organizer` (`qr_token = NULL`, `cancelled_at = NOW()`) y reembolsa al 100 % los pagos `completed` (`payments.status = 'refunded'`, `refunded_at = NOW()`, `refund_reason = 'event_cancelled'`). |
| Body JSON | `cancellation_reason` | `string\|null` | No | `trim()`, máx. `255` chars (`VARCHAR(255)`). Aplicado solo cuando `action = 'cancel'`. |

- **Respuesta exitosa (`200 OK` — `action = 'delete'` con `0` inscritos):**
```json
{
  "success": true,
  "data": {
    "event_id": 25,
    "outcome": "deleted",
    "affected_registrations": 0,
    "refunded_payments": 0,
    "message": "Evento eliminado correctamente."
  },
  "error": null
}
```
- **Respuesta exitosa (`200 OK` — `action = 'cancel'`):**
```json
{
  "success": true,
  "data": {
    "event_id": 12,
    "outcome": "cancelled",
    "status": "cancelled",
    "affected_registrations": 42,
    "refunded_payments": 42,
    "message": "Evento cancelado. Se actualizaron las inscripciones y los reembolsos simulados."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 FORBIDDEN_NOT_OWNER`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `409 EVENT_CANCELLED`, `409 EVENT_HAS_REGISTRATIONS`, `409 EVENT_SUSPENDED` *(si está suspendido no se permite modificarlo vía organizador)*, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `registrations`, `payments` · Escritura: `events`, `registrations`, `payments`, `notifications` (V3). *(Si el evento tiene `0` registros en `registrations` pero tuvo intentos fallidos en `payments` con `registration_id IS NULL`, `ON DELETE CASCADE` los limpia al borrar `events`.)*
- **Reglas de negocio / RF:** `RF-15`, `RF-31`, `RN-02.1`, `RN-02.2`, `RNF-04`, `RNF-06`, `CA-09.3`, `CA-09.4`.

---

#### `GET /api/events/calendar_map.php`
- **Versión:** V3 (Opcional #4 Calendario y #5 Mapa)
- **Quién puede llamarlo:** Visitante, Usuario, Dueño, Admin (público).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `view` | `string` | Sí `[SUPUESTO]` | Enum `calendar` \| `map`. |
| Query | `month` | `string` | Condicional | Obligatorio si `view=calendar` `[SUPUESTO]`: formato `YYYY-MM` (devuelve eventos publicados que intersectan ese mes). |
| Query | `category_id` | `integer` | No | Entero `>= 1`. |
| Query | `modality` | `string` | No | Para `calendar`: `in_person` \| `online` \| `hybrid`. Para `map`: `in_person` \| `hybrid` (si `online` en `map`, lista vacía o `422`). |

*(Siempre filtra `events.status = 'published' AND users.status = 'active'`. En `view=map`, filtra además `modality IN ('in_person', 'hybrid') AND latitude IS NOT NULL AND longitude IS NOT NULL` y eventos vigentes `end_datetime >= NOW()` por defecto, con `include_past=1` opcional `[SUPUESTO]`.)*
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "view": "map",
    "items": [
      {
        "id": 12,
        "title": "Concierto Acústico de Verano",
        "category_name": "Música",
        "modality": "in_person",
        "city": "Lima",
        "location_address": "Av. Arequipa 1250",
        "latitude": "-12.0756000",
        "longitude": "-77.0365000",
        "start_datetime": "2026-12-20 20:00:00",
        "end_datetime": "2026-12-20 23:00:00",
        "price": "45.00",
        "currency": "PEN",
        "available_spots": 8
      }
    ]
  },
  "error": null
}
```
- **Errores posibles:** `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `events`, `users`, `categories`, `registrations` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-29`, `RF-30`, `RN-08`, `CA-16.1`, `CA-16.2`.

---

### 2.5 Inscripciones, pago simulado y QR (`/api/registrations/*`)

#### `POST /api/registrations/create.php`
- **Versión:** V1 (en V2 genera `qr_token`; en V3 inserta notificaciones `registration_confirmed` y `new_attendee`)
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`), siempre sobre un evento ajeno (`events.organizer_id !== $_SESSION['user_id']`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `event_id` | `integer` | Sí | Entero `>= 1`. |
| Body JSON | `simulated_method` | `string` | Condicional | Obligatorio si `events.price > 0.00` (ignorado si `price = 0.00`). Enum `simulated_card` \| `simulated_wallet` \| `simulated_transfer`. |
| Body JSON | `simulated_result` | `string` | No | Usado solo si `events.price > 0.00`. Enum `success` \| `failure`. Por defecto `success` `[SUPUESTO]`. |

*(Prohibido aceptar o procesar campos financieros reales como PAN/tarjeta, CVV o credenciales bancarias según `RNF-08`.)*
- **Comportamiento transaccional (`SELECT ... FOR UPDATE`):**
  1. Bloquea la fila del evento y valida `events.status = 'published'`, organizador `active`, `start_datetime > NOW()` `[SUPUESTO]`, `organizer_id !== user_id`, ausencia de inscripción activa (`confirmed`/`checked_in`) y `occupied < capacity`.
  2. Si `price = 0.00`: inserta o reactiva `registrations` (`status = 'confirmed'`, `amount_paid = 0.00`, `qr_token` en V2), sin fila en `payments`.
  3. Si `price > 0.00` y `simulated_result = 'failure'`: hace `ROLLBACK` (sin consumir cupo), inserta fila de auditoría en `payments` (`registration_id = NULL`, `status = 'failed'`, `reference_code = 'SIM-FAIL-...'`) y responde `402 SIMULATED_PAYMENT_FAILED`.
  4. Si `price > 0.00` y `simulated_result = 'success'`: inserta o reactiva `registrations` (`amount_paid = event.price`), crea fila `completed` en `payments` (`SIM-...`), hace `COMMIT`.
- **Respuesta exitosa (`201 Created` — ejemplo evento de pago simulado):**
```json
{
  "success": true,
  "data": {
    "registration": {
      "id": 104,
      "event_id": 12,
      "status": "confirmed",
      "amount_paid": "45.00",
      "currency": "PEN",
      "qr_token": "QRT-9F4K2M8X1P7Z3Q5W",
      "registered_at": "2026-12-12 23:30:00",
      "online_url": "https://meet.ejemplo.local/sala"
    },
    "payment": {
      "id": 88,
      "simulated_method": "simulated_card",
      "status": "completed",
      "amount": "45.00",
      "currency": "PEN",
      "reference_code": "SIM-8F29A10B3C",
      "paid_at": "2026-12-12 23:30:00"
    },
    "available_spots": 7,
    "message": "Inscripción confirmada correctamente."
  },
  "error": null
}
```
*(En evento gratuito, `payment` es `null`. `online_url` se incluye solo si `modality IN ('online', 'hybrid')`, de lo contrario es `null`. En V1 `qr_token` puede ser `null` u omitirse.)*
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `402 SIMULATED_PAYMENT_FAILED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 ORGANIZER_CANNOT_REGISTER`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `409 ALREADY_REGISTERED`, `409 CAPACITY_EXCEEDED`, `409 REGISTRATION_CLOSED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `registrations` · Escritura: `registrations`, `payments`, `notifications` (V3).
- **Reglas de negocio / RF:** `RF-09`, `RF-10`, `RF-24`, `RF-31`, `RN-01`, `RN-03`, `RNF-04`, `RNF-08`, `CA-05.1`–`CA-05.3`, `CA-06.1`–`CA-06.3`.

---

#### `GET /api/registrations/my.php`
- **Versión:** V1 (en V2 devuelve `qr_token` y `checked_in_at`)
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`). Siempre filtra `registrations.user_id = $_SESSION['user_id']`.
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `tab` | `string` | No | Enum `upcoming` \| `past` \| `cancelled` \| `all`. Por defecto `upcoming` `[SUPUESTO]`. |
| Query | `page` | `integer` | No | Entero `>= 1`. Por defecto `1`. |
| Query | `per_page` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `20` `[SUPUESTO]`. |

*(Reglas de clasificación de pestañas `[SUPUESTO]`: `upcoming` = `registrations.status IN ('confirmed','checked_in') AND events.end_datetime >= NOW()`; `past` = `registrations.status IN ('confirmed','checked_in') AND events.end_datetime < NOW()`; `cancelled` = `registrations.status IN ('cancelled_by_user','cancelled_by_organizer')`.)*
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "tab": "upcoming",
    "counts": {
      "upcoming": 2,
      "past": 1,
      "cancelled": 1
    },
    "items": [
      {
        "registration_id": 104,
        "status": "confirmed",
        "amount_paid": "45.00",
        "currency": "PEN",
        "qr_token": "QRT-9F4K2M8X1P7Z3Q5W",
        "checked_in_at": null,
        "registered_at": "2026-12-12 23:30:00",
        "cancelled_at": null,
        "can_cancel": true,
        "event": {
          "id": 12,
          "title": "Concierto Acústico de Verano",
          "cover_image": "musica-01.webp",
          "cover_url": "assets/img/events/musica-01.webp",
          "modality": "hybrid",
          "city": "Lima",
          "location_address": "Av. Arequipa 1250",
          "online_url": "https://meet.ejemplo.local/sala",
          "start_datetime": "2026-12-20 20:00:00",
          "end_datetime": "2026-12-20 23:00:00",
          "status": "published"
        },
        "payment": {
          "status": "completed",
          "simulated_method": "simulated_card",
          "reference_code": "SIM-8F29A10B3C",
          "paid_at": "2026-12-12 23:30:00",
          "refunded_at": null,
          "refund_reason": null
        }
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 20,
      "total": 2,
      "total_pages": 1,
      "has_prev": false,
      "has_next": false
    }
  },
  "error": null
}
```
*(Si `registrations.status` es `cancelled_*`, `qr_token` y `online_url` se devuelven `null`. Para eventos gratuitos, `payment` es `null`.)*
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `registrations`, `events`, `payments` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-08`, `RF-11`, `RF-24`, `RN-07.2`, `RNF-06`, `CA-07.1`, `CA-14.1`.

---

#### `POST /api/registrations/cancel.php`
- **Versión:** V1
- **Quién puede llamarlo:** Usuario autenticado dueño de la inscripción (`registrations.user_id === $_SESSION['user_id']`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `registration_id` | `integer` | Sí | Entero `>= 1`. |

- **Comportamiento transaccional (`SELECT ... FOR UPDATE`):**
  1. Bloquea la inscripción y su evento. Si no existe o `user_id` no coincide -> `404 NOT_FOUND` (o `403 FORBIDDEN_NOT_OWNER`).
  2. Exige `registrations.status = 'confirmed'` `[SUPUESTO]` (no cancelada previamente ni con check-in ya realizado) y `NOW() < events.start_datetime` (`RN-06.1`).
  3. Actualiza `registrations`: `status = 'cancelled_by_user'`, `qr_token = NULL`, `cancelled_at = NOW()`.
  4. Si existe pago `completed` asociado, actualiza `payments`: `status = 'refunded'`, `refunded_at = NOW()`, `refund_reason = 'user_cancelled'` (100 %).
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "registration_id": 104,
    "status": "cancelled_by_user",
    "refunded": true,
    "refund_amount": "45.00",
    "currency": "PEN",
    "cancelled_at": "2026-12-13 10:00:00",
    "message": "Inscripción cancelada. Se liberó tu cupo y se registró el reembolso simulado del 100 %."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 FORBIDDEN_NOT_OWNER`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `409 CANCELLATION_WINDOW_CLOSED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `registrations`, `events`, `payments` · Escritura: `registrations`, `payments`.
- **Reglas de negocio / RF:** `RF-11`, `RN-03.3`, `RN-06.1`, `RN-06.2`, `RNF-04`, `RNF-06`, `CA-07.2`.

---

#### `POST /api/registrations/qr_validate.php`
- **Versión:** V2
- **Quién puede llamarlo:** Organizador dueño del evento (`require_event_owner($pdo, $eventId, $userId)`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `event_id` | `integer` | Sí | Entero `>= 1`. Evento debe pertenecer al usuario autenticado. |
| Body JSON | `qr_token` | `string` | Sí | `trim()`, longitud `8..64` chars `[SUPUESTO]` (`VARCHAR(64)`), caracteres `[A-Za-z0-9\-_]` `[SUPUESTO]`. |

- **Respuesta exitosa (`200 OK`):**
  *(Ejecuta transacción `FOR UPDATE`: valida `registrations.event_id === event_id`, `events.status = 'published'` y `registrations.status === 'confirmed'`, cambiando atómicamente a `checked_in`, `checked_in_at = NOW()`, `checked_in_by = $userId`.)*
```json
{
  "success": true,
  "data": {
    "registration_id": 104,
    "event_id": 12,
    "attendee_name": "Ana María Quispe",
    "attendee_email": "ana@ejemplo.com",
    "status": "checked_in",
    "checked_in_at": "2026-12-20 19:52:10",
    "message": "Entrada válida — Check-in registrado correctamente."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 FORBIDDEN_NOT_OWNER`, `403 QR_EVENT_MISMATCH`, `404 NOT_FOUND` (evento inexistente), `404 QR_INVALID` (`qr_token` inexistente), `405 METHOD_NOT_ALLOWED`, `409 EVENT_CANCELLED` / `409 EVENT_SUSPENDED` (evento no `published`), `409 QR_ALREADY_USED`, `409 QR_REGISTRATION_CANCELLED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `registrations` · Escritura: `registrations`.
- **Reglas de negocio / RF:** `RF-25`, `RN-06.3`, `RNF-04`, `RNF-06`, `CA-14.2`, `CA-14.3`.

---

### 2.6 Favoritos (`/api/favorites/*`)

#### `GET /api/favorites/list.php`
- **Versión:** V1
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`). Filtra por `favorites.user_id = $_SESSION['user_id']`.
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `page` | `integer` | No | Entero `>= 1`. Por defecto `1`. |
| Query | `per_page` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `12` `[SUPUESTO]`. |

*(Excluye eventos `draft`, `suspended` o de organizadores `suspended` `[SUPUESTO]`; ordena por `favorites.created_at DESC` `[SUPUESTO]`.)*
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 12,
        "title": "Concierto Acústico de Verano",
        "category_name": "Música",
        "modality": "in_person",
        "city": "Lima",
        "start_datetime": "2026-12-20 20:00:00",
        "end_datetime": "2026-12-20 23:00:00",
        "price": "45.00",
        "currency": "PEN",
        "capacity": 50,
        "available_spots": 8,
        "cover_image": "musica-01.webp",
        "cover_url": "assets/img/events/musica-01.webp",
        "status": "published",
        "favorited_at": "2026-12-10 18:15:00"
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 12,
      "total": 4,
      "total_pages": 1,
      "has_prev": false,
      "has_next": false
    }
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `favorites`, `events`, `categories`, `registrations` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-12`, `RN-08`, `RNF-06`, `CA-08.1`.

---

#### `POST /api/favorites/toggle.php`
- **Versión:** V1
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `event_id` | `integer` | Sí | Entero `>= 1`. El evento debe existir y ser visible (`published` + organizador `active`). |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "event_id": 12,
    "is_favorite": true,
    "message": "Evento guardado en favoritos."
  },
  "error": null
}
```
*(Si ya existía en `favorites`, lo elimina y retorna `is_favorite: false` con `"Evento quitado de favoritos."`.)*
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `favorites` · Escritura: `favorites`.
- **Reglas de negocio / RF:** `RF-12`, `RNF-04`, `RNF-06`, `CA-08.1`, `CA-08.2`.

---

### 2.7 Panel del organizador (`/api/organizer/*`)

#### `GET /api/organizer/events.php`
- **Versión:** V1 (en V3 expone `moderation_reason` para eventos `suspended`)
- **Quién puede llamarlo:** Usuario autenticado (`user` o `admin`, exclusivamente sobre eventos donde `events.organizer_id === $_SESSION['user_id']`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `status` | `string` | No | Enum `all` \| `draft` \| `published` \| `cancelled` \| `suspended`. Por defecto `all` `[SUPUESTO]`. |
| Query | `page` | `integer` | No | Entero `>= 1`. Por defecto `1`. |
| Query | `per_page` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `20` `[SUPUESTO]`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "summary": {
      "total_events": 4,
      "active_attendees": 54,
      "currency": "PEN",
      "gross_revenue": "2400.00",
      "refunded_amount": "180.00",
      "net_revenue": "2220.00"
    },
    "items": [
      {
        "id": 12,
        "title": "Concierto Acústico de Verano",
        "category_name": "Música",
        "modality": "in_person",
        "start_datetime": "2026-12-20 20:00:00",
        "end_datetime": "2026-12-20 23:00:00",
        "capacity": 50,
        "registered_count": 42,
        "total_registrations_history": 44,
        "price": "45.00",
        "currency": "PEN",
        "net_revenue": "1890.00",
        "status": "published",
        "moderation_reason": null,
        "can_edit": true,
        "can_delete_physically": false
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 20,
      "total": 4,
      "total_pages": 1,
      "has_prev": false,
      "has_next": false
    }
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `categories`, `registrations`, `payments` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-15`, `RF-16`, `RF-17`, `RN-02`, `RN-03`, `RN-08`, `RNF-06`.

---

#### `GET /api/organizer/attendees.php`
- **Versión:** V1 (en V2 incluye `checked_in_at`)
- **Quién puede llamarlo:** Organizador dueño del evento (`require_event_owner`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `event_id` | `integer` | Sí | Entero `>= 1`. |
| Query | `status` | `string` | No | Enum `all` \| `confirmed` \| `checked_in` \| `cancelled_by_user` \| `cancelled_by_organizer`. Por defecto `all` `[SUPUESTO]`. |
| Query | `q` | `string` | No | `trim()`, máx. `120` chars `[SUPUESTO]`. Busca `LIKE` en `users.full_name` o `users.email`. |
| Query | `page` | `integer` | No | Entero `>= 1`. Por defecto `1`. |
| Query | `per_page` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `20` `[SUPUESTO]`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "event": {
      "id": 12,
      "title": "Concierto Acústico de Verano",
      "capacity": 50,
      "confirmed_count": 42,
      "checked_in_count": 15,
      "occupancy_percent": 84.0
    },
    "items": [
      {
        "registration_id": 104,
        "user_id": 15,
        "full_name": "Ana María Quispe",
        "email": "ana@ejemplo.com",
        "registered_at": "2026-12-10 14:20:00",
        "registration_status": "confirmed",
        "amount_paid": "45.00",
        "currency": "PEN",
        "payment_status": "completed",
        "reference_code": "SIM-8F29A10B3C",
        "checked_in_at": null
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 20,
      "total": 44,
      "total_pages": 3,
      "has_prev": false,
      "has_next": true
    }
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 FORBIDDEN_NOT_OWNER`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `registrations`, `payments` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-16`, `RNF-06`, `CA-10.1`, `CA-10.2`.

---

#### `GET /api/organizer/revenue.php`
- **Versión:** V1
- **Quién puede llamarlo:** Organizador dueño del evento (`events.organizer_id === $_SESSION['user_id']`; si envía `event_id`, valida `require_event_owner`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `event_id` | `integer` | No | Entero `>= 1`. Si se omite, devuelve el desglose de todos los eventos propios y los totales. |

- **Respuesta exitosa (`200 OK`):**
  *(Aplica fórmulas de `docs/02-arquitectura.md` §7 sobre `payments.amount` excluyendo `status = 'failed'`.)*
```json
{
  "success": true,
  "data": {
    "currency": "PEN",
    "totals": {
      "confirmed_attendees": 54,
      "gross_revenue": "2400.00",
      "refunded_amount": "180.00",
      "net_revenue": "2220.00"
    },
    "events": [
      {
        "event_id": 12,
        "title": "Concierto Acústico de Verano",
        "capacity": 50,
        "confirmed_attendees": 42,
        "gross_revenue": "1980.00",
        "refunded_amount": "90.00",
        "net_revenue": "1890.00"
      }
    ]
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 FORBIDDEN_NOT_OWNER`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `registrations`, `payments` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-17`, `RN-03`, `RNF-06`, `RNF-08`, `CA-10.1`, `CA-10.2`.

---

#### `GET /api/organizer/reviews.php`
- **Versión:** V2 (en V3 filtra `reviews.status = 'visible'`)
- **Quién puede llamarlo:** Organizador dueño (`events.organizer_id === $_SESSION['user_id']`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `event_id` | `integer` | No | Entero `>= 1`. Si se envía, valida `require_event_owner`; si se omite, lista reseñas de todos sus eventos `[SUPUESTO]`. |
| Query | `page` | `integer` | No | Entero `>= 1`. Por defecto `1`. |
| Query | `per_page` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `20` `[SUPUESTO]`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "summary": {
      "average_rating": 4.7,
      "total_reviews": 18
    },
    "items": [
      {
        "id": 9,
        "event_id": 12,
        "event_title": "Concierto Acústico de Verano",
        "user": {
          "id": 22,
          "full_name": "Carlos Ruiz",
          "avatar": null
        },
        "rating": 5,
        "comment": "Muy puntual y bien organizado.",
        "created_at": "2026-12-21 10:15:00",
        "updated_at": "2026-12-21 10:15:00"
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 20,
      "total": 18,
      "total_pages": 1,
      "has_prev": false,
      "has_next": false
    }
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 FORBIDDEN_NOT_OWNER`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `reviews` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-19`, `RF-34`, `RN-04.4`, `RNF-06`.

---

#### `GET /api/organizer/export_csv.php`
- **Versión:** V3 (Opcional #2)
- **Quién puede llamarlo:** Exclusivamente el organizador dueño del evento (`require_event_owner`; aplica igual para `user` y `admin` únicamente sobre SU evento).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `event_id` | `integer` | Sí | Entero `>= 1`. |

- **Respuesta exitosa (`200 OK` — excepción oficial no JSON, ver §1.2):**
  - Cabeceras: `Content-Type: text/csv; charset=utf-8`, `Content-Disposition: attachment; filename="asistentes-evento-12.csv"`, `X-Content-Type-Options: nosniff`.
  - Cuerpo: UTF-8 con BOM (`\xEF\xBB\xBF`), columnas en español (`Nombre completo,Correo,Fecha inscripcion,Estado inscripcion,Monto pagado (PEN),Estado pago simulado,Codigo referencia,Check-in QR`), y toda celda que inicie con `=`, `+`, `-`, `@`, `\t` o `\r` prefijada con comilla simple `'` (`RNF-09`).
```csv
Nombre completo,Correo,Fecha inscripcion,Estado inscripcion,Monto pagado (PEN),Estado pago simulado,Codigo referencia,Check-in QR
Ana María Quispe,ana@ejemplo.com,2026-12-10 14:20:00,Confirmada,45.00,Pago simulado completado,SIM-8F29A10B3C,Pendiente
'=SUM(A1:A2),malicioso@ejemplo.com,2026-12-11 09:00:00,Validada QR,45.00,Pago simulado completado,SIM-7D11C90E2A,2026-12-20 19:45:00
```
- **Errores posibles (en sobre JSON estándar):** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 FORBIDDEN_NOT_OWNER`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `registrations`, `payments` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-32`, `RNF-06`, `RNF-09`, `CA-16.3`.

---

### 2.8 Reseñas y calificaciones (`/api/reviews/*` — V2)

#### `GET /api/reviews/list.php`
- **Versión:** V2 (en V3 filtra `reviews.status = 'visible'`)
- **Quién puede llamarlo:** Visitante, Usuario, Dueño, Admin (si el evento está `draft`/`suspended` o organizador `suspended`, aplica la misma regla de visibilidad que `events/show.php`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `event_id` | `integer` | Sí | Entero `>= 1`. |
| Query | `page` | `integer` | No | Entero `>= 1`. Por defecto `1`. |
| Query | `per_page` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `10` `[SUPUESTO]`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "event_id": 12,
    "average_rating": 4.7,
    "total_reviews": 18,
    "my_review": null,
    "items": [
      {
        "id": 9,
        "user": {
          "id": 22,
          "full_name": "Carlos Ruiz",
          "avatar": null
        },
        "rating": 5,
        "comment": "Muy puntual y bien organizado.",
        "is_mine": false,
        "created_at": "2026-12-21 10:15:00",
        "updated_at": "2026-12-21 10:15:00"
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 10,
      "total": 18,
      "total_pages": 2,
      "has_prev": false,
      "has_next": true
    }
  },
  "error": null
}
```
- **Errores posibles:** `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `reviews`, `events`, `users` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-19`, `RF-34`, `RN-04.4`.

---

#### `POST /api/reviews/upsert.php`
- **Versión:** V2
- **Quién puede llamarlo:** Usuario autenticado que cumpla `RN-04`: `events.organizer_id !== $_SESSION['user_id']`, `events.status = 'published'`, `NOW() >= events.end_datetime` y tenga inscripción en el evento con `registrations.status IN ('confirmed', 'checked_in')`.
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `event_id` | `integer` | Sí | Entero `>= 1`. |
| Body JSON | `rating` | `integer` | Sí | Entero en rango `1..5` (`chk_reviews_rating`). |
| Body JSON | `comment` | `string\|null` | No | `trim()`, máx. `1000` chars (`VARCHAR(1000)`). Vacío -> `NULL`. |

- **Respuesta exitosa (`201 Created` si es nueva / `200 OK` si actualiza existente):**
```json
{
  "success": true,
  "data": {
    "review": {
      "id": 21,
      "event_id": 12,
      "user_id": 15,
      "rating": 5,
      "comment": "Excelente organización y sonido.",
      "status": "visible",
      "created_at": "2026-12-21 11:00:00",
      "updated_at": "2026-12-21 11:00:00"
    },
    "average_rating": 4.8,
    "total_reviews": 19,
    "message": "Reseña publicada correctamente."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 REVIEW_NOT_ELIGIBLE`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `registrations`, `reviews` · Escritura: `reviews`.
- **Reglas de negocio / RF:** `RF-18`, `RN-04`, `RNF-04`, `RNF-06`, `CA-11.1`, `CA-11.2`.

---

#### `POST /api/reviews/delete.php`
- **Versión:** V2
- **Quién puede llamarlo:** Usuario autenticado autor de la reseña (`reviews.user_id === $_SESSION['user_id']`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `review_id` | `integer` | Sí `[SUPUESTO]` | Entero `>= 1`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "deleted_id": 21,
    "event_id": 12,
    "average_rating": 4.7,
    "total_reviews": 18,
    "message": "Reseña eliminada correctamente."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 FORBIDDEN_NOT_OWNER`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `reviews` · Escritura: `reviews`.
- **Reglas de negocio / RF:** `RF-18`, `RN-04.3`, `RNF-04`, `RNF-06`.

---

### 2.9 Chat y salas (`/api/chat/*` — V2)

#### `GET /api/chat/rooms.php`
- **Versión:** V2 (en V3 incluye salas públicas automáticas vinculadas a `event_id`)
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`). Visitantes no tienen acceso (`RN-05.1`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:** Ninguno (filtra `chat_rooms.is_active = 1`).
- **Regla estricta de seguridad:** Excluye salas `room_type = 'private'` donde el usuario no figure en `chat_room_members`. **`invite_code` nunca se expone en este listado** (`docs/02-arquitectura.md` §3.3).
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "general": {
      "id": 1,
      "name": "Chat general",
      "slug": "general",
      "description": "Conversación abierta de la comunidad.",
      "room_type": "general",
      "event_id": null,
      "is_member": true,
      "my_role": "member"
    },
    "public_rooms": [
      {
        "id": 2,
        "name": "Tech Lima",
        "description": "Comunidad de charlas y talleres tech.",
        "room_type": "public",
        "event_id": null,
        "member_count": 14,
        "is_member": true,
        "my_role": "member",
        "created_at": "2026-12-10 12:00:00"
      }
    ],
    "private_rooms": [
      {
        "id": 5,
        "name": "Equipo Demo",
        "description": "Coordinación interna del evento.",
        "room_type": "private",
        "event_id": null,
        "member_count": 3,
        "is_member": true,
        "my_role": "owner",
        "created_at": "2026-12-11 18:00:00"
      }
    ]
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `405 METHOD_NOT_ALLOWED`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `chat_rooms`, `chat_room_members` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-20`, `RF-21`, `RF-22`, `RF-33`, `RN-05.1`–`RN-05.3`, `CA-13.1`.

---

#### `GET /api/chat/room.php`
- **Versión:** V2
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`). En salas `general` y `public`: cualquier usuario autenticado cuando `is_active = 1`. En salas `private`: únicamente miembros registrados en `chat_room_members`; cualquier otro usuario recibe `403 ROOM_ACCESS_DENIED` sin revelar existencia ni nombre (`RN-05.4`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `room_id` | `integer` | Sí | Entero `>= 1`. |

- **Reglas de exposición de datos:**
  - `members`: arreglo de miembros (`id`, `full_name`, `avatar`, `role`, `joined_at`) devuelto **únicamente si el usuario autenticado es miembro** (`is_member === true`); en caso contrario es `null` (en salas `general` o `public` donde no haya ingresado como miembro).
  - `invite_code`: devuelto **SOLO si el usuario autenticado es dueño (`my_role === 'owner'`) de una sala privada (`room_type === 'private'`)**; en cualquier otro caso es `null`.
- **Respuesta exitosa (`200 OK` — ejemplo dueño de sala privada):**
```json
{
  "success": true,
  "data": {
    "room": {
      "id": 5,
      "name": "Equipo Demo",
      "slug": null,
      "description": "Coordinación interna del evento.",
      "room_type": "private",
      "event_id": null,
      "is_member": true,
      "my_role": "owner",
      "member_count": 2,
      "invite_code": "PRV-7X9K2M",
      "created_at": "2026-12-11 18:00:00"
    },
    "members": [
      {
        "id": 15,
        "full_name": "Ana María Quispe",
        "avatar": "avatar-02.webp",
        "role": "owner",
        "joined_at": "2026-12-11 18:00:00"
      },
      {
        "id": 22,
        "full_name": "Luis Rojas",
        "avatar": null,
        "role": "member",
        "joined_at": "2026-12-11 18:12:00"
      }
    ]
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 ROOM_ACCESS_DENIED`, `404 NOT_FOUND` (sala `general` o `public` inexistente o `is_active = 0`), `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `chat_rooms`, `chat_room_members` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-21`, `RF-22`, `RN-05.3`, `RN-05.4`, `RN-05.5`, `RNF-06`.

---

#### `POST /api/chat/create_room.php`
- **Versión:** V2
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `name` | `string` | Sí | `trim()`, longitud `3..120` chars (`VARCHAR(120)`). |
| Body JSON | `description` | `string\|null` | No | `trim()`, máx. `500` chars (`VARCHAR(500)`). Vacío -> `NULL`. |
| Body JSON | `room_type` | `string` | Sí | Enum `public` \| `private` (nunca `general`). |

*(Si `room_type === 'private'`, genera `invite_code` único criptográfico, ej. `PRV-` + 6 caracteres hex/alfanuméricos en mayúsculas `[SUPUESTO]`, e inserta al creador en `chat_room_members` con `role = 'owner'`. Si es `public`, también lo inserta como `owner` `[SUPUESTO]`.)*
- **Respuesta exitosa (`201 Created`):**
```json
{
  "success": true,
  "data": {
    "room": {
      "id": 5,
      "name": "Equipo Demo",
      "description": "Coordinación interna del evento.",
      "room_type": "private",
      "invite_code": "PRV-7X9K2M",
      "my_role": "owner",
      "created_at": "2026-12-12 23:35:00"
    },
    "message": "Sala creada correctamente."
  },
  "error": null
}
```
*(Para salas `public`, `invite_code` es `null`.)*
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `chat_rooms` · Escritura: `chat_rooms`, `chat_room_members`.
- **Reglas de negocio / RF:** `RF-21`, `RF-22`, `RN-05.2`, `RN-05.3`, `RNF-04`.

---

#### `POST /api/chat/join_room.php`
- **Versión:** V2
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `room_id` | `integer` | Condicional | Obligatorio para unirse a sala `public` (entero `>= 1`). Prohibido usar `room_id` para ingresar a sala `private` (`RN-05.3`). |
| Body JSON | `invite_code` | `string` | Condicional | Obligatorio y único medio de ingreso a sala `private` (`trim()`, máx. `32` chars). |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "room": {
      "id": 5,
      "name": "Equipo Demo",
      "description": "Coordinación interna del evento.",
      "room_type": "private",
      "my_role": "member"
    },
    "already_member": false,
    "message": "Te uniste a la sala correctamente."
  },
  "error": null
}
```
*(Si `invite_code` no existe, corresponde a una sala inactiva o intentan pasar `room_id` de una sala privada sin código, responde siempre `403 INVALID_INVITE_CODE` sin revelar si la sala existe ni su nombre, `RN-05.4`.)*
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 INVALID_INVITE_CODE`, `404 NOT_FOUND` (solo si `room_id` público no existe), `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `chat_rooms`, `chat_room_members` · Escritura: `chat_room_members`.
- **Reglas de negocio / RF:** `RF-21`, `RF-22`, `RN-05.2`, `RN-05.3`, `RN-05.4`, `RNF-04`, `CA-13.3`.

---

#### `GET /api/chat/messages.php`
- **Versión:** V2
- **Quién puede llamarlo:** Usuario autenticado con acceso a la sala (`general` y `public`: cualquier autenticado; `private`: únicamente miembros en `chat_room_members`). **Ejecuta `session_write_close()` inmediatamente después de validar autenticación y acceso.**
- **Requiere CSRF:** No (`GET`).
- **Parámetros y contrato completo de *short polling*:** Ver **Sección 3** (incluye `room_id`, `since_id`, `before_id`, `limit`, respuesta con/sin mensajes nuevos y tabla de errores).
- **Tablas que toca:** Lectura: `users`, `chat_rooms`, `chat_room_members`, `chat_messages` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-20`, `RF-23`, `RN-05`, `RNF-16`, `R-02`, `CA-12.1`, `CA-13.2`.

---

#### `POST /api/chat/send.php`
- **Versión:** V2
- **Quién puede llamarlo:** Usuario autenticado con acceso a la sala (`require_room_access`):
  - En salas `general` y `public`: solo exige usuario autenticado (`active`) y sala activa (`chat_rooms.is_active = 1`); **NO se crea membresía en `chat_room_members` al enviar**.
  - En salas `private`: exige membresía previa en `chat_room_members` (`403 ROOM_ACCESS_DENIED` si no es miembro).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `room_id` | `integer` | Sí | Entero `>= 1`. |
| Body JSON | `message` | `string` | Sí | `trim()`, longitud `1..500` chars (`VARCHAR(500)`, `RF-23`). Rechaza cadenas vacías o solo espacios. |

- **Respuesta exitosa (`201 Created`):**
```json
{
  "success": true,
  "data": {
    "message": {
      "id": 412,
      "room_id": 5,
      "user_id": 15,
      "full_name": "Ana María Quispe",
      "avatar": null,
      "message": "A las 19:30 abrimos puertas.",
      "created_at": "2026-12-12 23:40:00"
    }
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 ROOM_ACCESS_DENIED`, `404 NOT_FOUND` (sala `general`/`public` inexistente o inactiva; si es `private` devuelve `403 ROOM_ACCESS_DENIED` sin revelar existencia), `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `chat_rooms`, `chat_room_members` · Escritura: `chat_messages`.
- **Reglas de negocio / RF:** `RF-20`, `RF-21`, `RF-22`, `RF-23`, `RN-05`, `RNF-04`, `CA-12.1`, `CA-13.2`.

---

#### `POST /api/chat/manage_member.php`
- **Versión:** V2
- **Quién puede llamarlo:** Creador / dueño de sala privada (`chat_room_members.role = 'owner'` y `chat_rooms.room_type = 'private'`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `room_id` | `integer` | Sí | Entero `>= 1`. Debe ser sala `private` donde el usuario es `owner`. |
| Body JSON | `action` | `string` | Sí | Enum `kick_member` \| `regenerate_code`. |
| Body JSON | `target_user_id` | `integer` | Condicional | Obligatorio si `action = 'kick_member'`. Entero `>= 1`, distinto del propio `owner` (`[SUPUESTO]`). |

*(Para consultar la lista actual de miembros y el `invite_code` vigente del dueño al abrir o recargar la sala, la UI consume `GET /api/chat/room.php`.)*
- **Respuesta exitosa (`200 OK` — ejemplo `regenerate_code`):**
```json
{
  "success": true,
  "data": {
    "room_id": 5,
    "action": "regenerate_code",
    "invite_code": "PRV-3M8P1Q",
    "message": "Código de invitación regenerado correctamente."
  },
  "error": null
}
```
- **Respuesta exitosa (`200 OK` — ejemplo `kick_member`):**
```json
{
  "success": true,
  "data": {
    "room_id": 5,
    "action": "kick_member",
    "removed_user_id": 22,
    "message": "Miembro retirado de la sala privada."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 ROOM_ACCESS_DENIED`, `404 NOT_FOUND` (si el `target_user_id` no pertenece a la sala), `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `chat_rooms`, `chat_room_members` · Escritura: `chat_rooms` (`regenerate_code`) o `chat_room_members` (`kick_member`).
- **Reglas de negocio / RF:** `RF-22`, `RN-05.5`, `RNF-04`, `RNF-06`.

---

### 2.10 Notificaciones *in-app* (`/api/notifications/*` — V3, prioridad #3)

#### `GET /api/notifications/list.php`
- **Versión:** V3 (Opcional #3)
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`). Filtra estrictamente `notifications.user_id = $_SESSION['user_id']`.
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `limit` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `20` `[SUPUESTO]` (para el desplegable del navbar). |
| Query | `only_unread` | `integer\|boolean` | No | `0` \| `1`. Por defecto `0`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "unread_count": 2,
    "items": [
      {
        "id": 31,
        "type": "registration_confirmed",
        "title": "Inscripción confirmada",
        "body": "Tu cupo para Taller PHP 8 Seguro ha sido confirmado.",
        "reference_type": "event",
        "reference_id": 10,
        "is_read": false,
        "read_at": null,
        "created_at": "2026-12-12 23:25:00"
      }
    ]
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `notifications` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-31`, `RNF-06`.

---

#### `POST /api/notifications/read.php`
- **Versión:** V3 (Opcional #3)
- **Quién puede llamarlo:** Usuario autenticado dueño de la notificación (`notifications.user_id === $_SESSION['user_id']`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `notification_id` | `integer` | Sí | Entero `>= 1`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "notification_id": 31,
    "is_read": true,
    "read_at": "2026-12-12 23:42:00",
    "unread_count": 1
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `404 NOT_FOUND` (inexistente o de otro usuario para evitar IDOR), `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `notifications` · Escritura: `notifications`.
- **Reglas de negocio / RF:** `RF-31`, `RNF-04`, `RNF-06`.

---

#### `POST /api/notifications/read_all.php`
- **Versión:** V3 (Opcional #3) `[SUPUESTO]` *(marcado así en `docs/02-arquitectura.md` §2; requerido por el botón "Marcar todas como leídas" de `docs/03-diseno.md` §5.10)*
- **Quién puede llamarlo:** Usuario autenticado (`user`, `admin`).
- **Requiere CSRF:** Sí.
- **Parámetros:** Sin cuerpo requerido (`{}` opcional).
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "updated_count": 2,
    "unread_count": 0,
    "message": "Todas las notificaciones fueron marcadas como leídas."
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `405 METHOD_NOT_ALLOWED`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users` · Escritura: `notifications`.
- **Reglas de negocio / RF:** `RF-31`, `RNF-04`, `RNF-06`.

---

### 2.11 Administración y moderación (`/api/admin/*` — V3, prioridad #1)

> Todos los endpoints de `/api/admin/*` invocan `require_auth($pdo)` seguido de `require_role($user, 'admin')`, devolviendo `403 FORBIDDEN` a cualquier cuenta con `role = 'user'` (`CA-15.1`). Como excepción oficial al patrón `/api/<resource>/<action>.php` (ver §1.1), `events.php`, `users.php` y `reviews.php` atienden `GET` (listado) y `POST` (acción de moderación) en el mismo archivo.

#### `GET /api/admin/summary.php`
- **Versión:** V3 (Opcional #1)
- **Quién puede llamarlo:** Administrador (`role = 'admin'`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:** Ninguno.
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "users": {
      "total": 120,
      "active": 117,
      "suspended": 3
    },
    "events": {
      "total": 45,
      "draft": 5,
      "published": 34,
      "cancelled": 4,
      "suspended": 2
    },
    "registrations": {
      "total": 620,
      "confirmed": 490,
      "checked_in": 95,
      "cancelled": 35
    },
    "revenue": {
      "currency": "PEN",
      "gross_revenue": "18450.00",
      "refunded_amount": "920.00",
      "net_revenue": "17530.00"
    }
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 FORBIDDEN`, `405 METHOD_NOT_ALLOWED`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `registrations`, `payments` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-26`, `RN-03`, `RNF-06`, `CA-15.1`.

---

#### `GET /api/admin/events.php`
- **Versión:** V3 (Opcional #1)
- **Quién puede llamarlo:** Administrador (`role = 'admin'`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `q` | `string` | No | `trim()`, máx. `120` chars `[SUPUESTO]`. Busca en `events.title`, `users.full_name` o `users.email`. |
| Query | `status` | `string` | No | Enum `all` \| `draft` \| `published` \| `cancelled` \| `suspended`. Por defecto `all` `[SUPUESTO]`. |
| Query | `category_id` | `integer` | No | Entero `>= 1`. |
| Query | `page` | `integer` | No | Entero `>= 1`. Por defecto `1`. |
| Query | `per_page` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `20` `[SUPUESTO]`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 19,
        "title": "Feria Demo",
        "organizer": {
          "id": 7,
          "full_name": "Luis Vega",
          "email": "luis@ejemplo.com",
          "status": "active"
        },
        "category_name": "Negocios",
        "modality": "in_person",
        "start_datetime": "2026-12-28 10:00:00",
        "capacity": 40,
        "registered_count": 12,
        "status": "suspended",
        "moderation_reason": "Información engañosa en la descripción.",
        "moderated_at": "2026-12-12 18:00:00"
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 20,
      "total": 45,
      "total_pages": 3,
      "has_prev": false,
      "has_next": true
    }
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 FORBIDDEN`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `categories`, `registrations` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-27`, `RNF-06`, `CA-15.1`.

---

#### `POST /api/admin/events.php`
- **Versión:** V3 (Opcional #1)
- **Quién puede llamarlo:** Administrador (`role = 'admin'`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `event_id` | `integer` | Sí | Entero `>= 1`. |
| Body JSON | `action` | `string` | Sí | Enum `suspend` \| `reactivate`. |
| Body JSON | `reason` | `string\|null` | Condicional | Obligatorio si `action = 'suspend'` `[SUPUESTO]`; `trim()`, longitud `5..255` chars (`VARCHAR(255)`). |

*(Reglas firmes `RF-27`, `RN-08`: `suspend` aplica sobre eventos `published` o `draft` `[SUPUESTO]` — no `cancelled` — pasando a `suspended`, conservando `registrations` y `payments` sin reembolso automático y generando notificación `event_moderated` al organizador. `reactivate` aplica sobre eventos `suspended`, devolviéndolos a `published`.)*
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "event_id": 19,
    "status": "suspended",
    "moderation_reason": "Información engañosa en la descripción.",
    "moderated_by": 1,
    "moderated_at": "2026-12-12 23:45:00",
    "message": "Evento suspendido por moderación."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 FORBIDDEN`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `409 EVENT_CANCELLED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events` · Escritura: `events`, `notifications` (`event_moderated`).
- **Reglas de negocio / RF:** `RF-27`, `RF-31`, `RN-07.1`, `RN-08`, `RNF-04`, `CA-15.1`, `CA-15.2`.

---

#### `GET /api/admin/users.php`
- **Versión:** V3 (Opcional #1)
- **Quién puede llamarlo:** Administrador (`role = 'admin'`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `q` | `string` | No | `trim()`, máx. `120` chars `[SUPUESTO]`. Busca en `full_name` o `email`. |
| Query | `role` | `string` | No | Enum `all` \| `user` \| `admin`. Por defecto `all` `[SUPUESTO]`. |
| Query | `status` | `string` | No | Enum `all` \| `active` \| `suspended`. Por defecto `all` `[SUPUESTO]`. |
| Query | `page` | `integer` | No | Entero `>= 1`. Por defecto `1`. |
| Query | `per_page` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `20` `[SUPUESTO]`. |

*(Nunca devuelve `password_hash`.)*
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 7,
        "full_name": "Luis Vega",
        "email": "luis@ejemplo.com",
        "role": "user",
        "status": "active",
        "suspension_reason": null,
        "suspended_at": null,
        "events_count": 3,
        "registrations_count": 5,
        "created_at": "2026-12-01 09:00:00"
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 20,
      "total": 120,
      "total_pages": 6,
      "has_prev": false,
      "has_next": true
    }
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 FORBIDDEN`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `events`, `registrations` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-28`, `RNF-06`, `CA-15.1`.

---

#### `POST /api/admin/users.php`
- **Versión:** V3 (Opcional #1)
- **Quién puede llamarlo:** Administrador (`role = 'admin'`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `user_id` | `integer` | Sí | Entero `>= 1`. No puede coincidir con `$_SESSION['user_id']` al suspender (`RF-28`). |
| Body JSON | `action` | `string` | Sí | Enum `suspend` \| `reactivate`. |
| Body JSON | `reason` | `string\|null` | Condicional | Obligatorio si `action = 'suspend'` `[SUPUESTO]`; `trim()`, longitud `5..255` chars (`VARCHAR(255)`). |

*(Efectos de `suspend` según `RN-08`: actualiza `users.status = 'suspended'`, `suspension_reason`, `suspended_at = NOW()`. Bloquea login y sesiones activas del usuario en `require_auth`, oculta sus eventos en catálogo público por `INNER JOIN users u ON u.id = e.organizer_id`, y conserva inscripciones y pagos previos sin reembolso automático.)*
- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "user_id": 7,
    "status": "suspended",
    "suspension_reason": "Incumplimiento reiterado de normas.",
    "suspended_at": "2026-12-12 23:46:00",
    "message": "Cuenta de usuario suspendida correctamente."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 FORBIDDEN`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `409 CANNOT_SUSPEND_SELF`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users` · Escritura: `users`.
- **Reglas de negocio / RF:** `RF-28`, `RN-08`, `RNF-04`, `CA-15.1`, `CA-15.3`.

---

#### `GET /api/admin/reviews.php`
- **Versión:** V3 (Opcional #1 — `RF-34`)
- **Quién puede llamarlo:** Administrador (`role = 'admin'`).
- **Requiere CSRF:** No (`GET`).
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `status` | `string` | No | Enum `all` \| `visible` \| `hidden`. Por defecto `all` `[SUPUESTO]`. |
| Query | `event_id` | `integer` | No | Entero `>= 1`. |
| Query | `q` | `string` | No | `trim()`, máx. `120` chars `[SUPUESTO]`. Busca en `reviews.comment`, `events.title` o `users.full_name`. |
| Query | `page` | `integer` | No | Entero `>= 1`. Por defecto `1`. |
| Query | `per_page` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `20` `[SUPUESTO]`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 9,
        "event_id": 12,
        "event_title": "Concierto Acústico de Verano",
        "user": {
          "id": 22,
          "full_name": "Carlos Ruiz",
          "email": "carlos@ejemplo.com"
        },
        "rating": 1,
        "comment": "Comentario ofensivo reportado.",
        "status": "hidden",
        "moderated_by": 1,
        "moderated_at": "2026-12-12 22:10:00",
        "created_at": "2026-12-21 10:15:00"
      }
    ],
    "pagination": {
      "page": 1,
      "per_page": 20,
      "total": 18,
      "total_pages": 1,
      "has_prev": false,
      "has_next": false
    }
  },
  "error": null
}
```
- **Errores posibles:** `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 FORBIDDEN`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `reviews`, `events` · Escritura: ninguna.
- **Reglas de negocio / RF:** `RF-34`, `RN-04.4`, `RNF-06`, `CA-15.4`.

---

#### `POST /api/admin/reviews.php`
- **Versión:** V3 (Opcional #1 — `RF-34`)
- **Quién puede llamarlo:** Administrador (`role = 'admin'`).
- **Requiere CSRF:** Sí.
- **Parámetros:**

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Body JSON | `review_id` | `integer` | Sí | Entero `>= 1`. |
| Body JSON | `status` | `string` | Sí | Enum `visible` \| `hidden`. |

- **Respuesta exitosa (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "review_id": 9,
    "status": "hidden",
    "moderated_by": 1,
    "moderated_at": "2026-12-12 23:48:00",
    "message": "Reseña ocultada correctamente."
  },
  "error": null
}
```
- **Errores posibles:** `400 INVALID_JSON`, `401 UNAUTHENTICATED`, `403 ACCOUNT_SUSPENDED`, `403 CSRF_INVALID`, `403 FORBIDDEN`, `404 NOT_FOUND`, `405 METHOD_NOT_ALLOWED`, `422 VALIDATION_ERROR`, `500 INTERNAL_ERROR`.
- **Tablas que toca:** Lectura: `users`, `reviews` · Escritura: `reviews`.
- **Reglas de negocio / RF:** `RF-34`, `RN-04.4`, `RNF-04`, `CA-15.1`, `CA-15.4`.

---

## 3. Contrato del chat con *short polling* (`GET /api/chat/messages.php`)

Implementa `RF-20`, `RF-23`, `RNF-16` y `R-02` sobre el índice compuesto `KEY idx_chat_messages_room_id (room_id, id)` de `database/schema.sql`, sin WebSockets ni SSE. **`since_id`** es el único parámetro incremental del sistema.

### 3.1 Parámetros de entrada (`GET`)

| Ubicación | Nombre | Tipo | Obligatorio | Validación y límites |
|---|---|---|:---:|---|
| Query | `room_id` | `integer` | Sí | Entero `>= 1`. Si la sala es `private`, exige pertenencia en `chat_room_members` (`403 ROOM_ACCESS_DENIED`). |
| Query | `since_id` | `integer` | No | Entero `>= 0`. Modo *short polling* incremental (`m.id > since_id` en orden `ASC`). Mutuamente excluyente con `before_id` (`422` si se envían ambos `[SUPUESTO]`). |
| Query | `before_id` | `integer` | No | Entero `>= 1`. Modo historial anterior (`m.id < before_id` ordenado `DESC` y reordenado `ASC`). |
| Query | `limit` | `integer` | No | Entero `1..50` `[SUPUESTO]`. Por defecto `50` en carga inicial y polling `since_id`; `30` en historial `before_id`. |

### 3.2 Modos de consulta y límites por respuesta

| Modo | Parámetros enviados | Límite por respuesta | Orden de salida |
|---|---|---:|---|
| **Carga inicial** | `room_id` (sin `since_id` ni `before_id`) | Máx. `50` últimos mensajes | Cronológico (`id ASC`) |
| ***Short polling* incremental** | `room_id` + `since_id >= 0` | Máx. `50` mensajes nuevos | Cronológico (`id ASC`) |
| **Historial anterior** | `room_id` + `before_id > 0` | Máx. `30` mensajes previos | Cronológico (`id ASC`) |

### 3.3 Respuesta cuando SÍ hay mensajes nuevos (`200 OK`)

```json
{
  "success": true,
  "data": {
    "room_id": 5,
    "mode": "poll",
    "messages": [
      {
        "id": 411,
        "room_id": 5,
        "user_id": 22,
        "full_name": "Luis Rojas",
        "avatar": null,
        "message": "¿A qué hora empieza el registro?",
        "is_own": false,
        "created_at": "2026-12-12 19:41:00"
      },
      {
        "id": 412,
        "room_id": 5,
        "user_id": 15,
        "full_name": "Ana María Quispe",
        "avatar": "avatar-02.webp",
        "message": "A las 19:30 abrimos puertas.",
        "is_own": true,
        "created_at": "2026-12-12 19:42:00"
      }
    ],
    "last_id": 412,
    "has_more_new": false,
    "has_more_history": null,
    "poll_interval_ms": 3500,
    "server_time": "2026-12-12 19:42:03"
  },
  "error": null
}
```
*(Nota: si `has_more_new` es `true`, el cliente puede lanzar el siguiente poll de inmediato usando el nuevo `last_id` para ponerse al día sin esperar 3.5 s `[SUPUESTO]`. `has_more_history` es `bool` en modo `initial`/`history` y `null` en modo `poll` `[SUPUESTO]`.)*

### 3.4 Comportamiento cuando NO hay mensajes nuevos (`200 OK`)

- El servidor responde **de inmediato** con HTTP `200 OK` (no retiene la conexión / sin *long polling*).
- `messages` viene como arreglo vacío `[]`.
- `last_id` conserva el `since_id` recibido en la petición (para que el cliente no pierda su cursor).
- `has_more_new` es `false`.

```json
{
  "success": true,
  "data": {
    "room_id": 5,
    "mode": "poll",
    "messages": [],
    "last_id": 412,
    "has_more_new": false,
    "has_more_history": null,
    "poll_interval_ms": 3500,
    "server_time": "2026-12-12 19:42:07"
  },
  "error": null
}
```

### 3.5 Reglas de concurrencia en XAMPP y ciclo en `public/assets/js/chat.js`

1. **Liberación inmediata de sesión PHP (`RNF-16`):** Tras validar `require_auth($pdo)` y `require_room_access()`, `api/chat/messages.php` ejecuta `session_write_close()` **antes** de consultar `chat_messages`, evitando que el bloqueo del archivo de sesión serialice múltiples pestañas en XAMPP.
2. **Temporización en cliente:** `setTimeout` recursivo de **`3500 ms`** `[SUPUESTO]` (dentro del rango 3–5 s de `RF-20`; prohibido `setInterval` para evitar peticiones apiladas).
3. **Pausa por visibilidad:** Al dispararse `visibilitychange` con `document.visibilityState === 'hidden'`, se detiene el temporizador y se aborta el `fetch` activo con `AbortController`; al volver a `'visible'`, se dispara un poll inmediato con el último `since_id`.
4. **Deduplicación:** Al enviar vía `POST /api/chat/send.php`, el cliente inserta el mensaje en pantalla y evita duplicarlo si coincide con el siguiente poll de `since_id` comparando por `message.id`.

### 3.6 Errores posibles y reacción del cliente

| HTTP | `error.code` | Causa | Acción esperada en `chat.js` |
|---:|---|---|---|
| `401` | `UNAUTHENTICATED` | Sesión expirada o cerrada | Detener polling y redirigir a `login.php?next=chat.php`. |
| `403` | `ACCOUNT_SUSPENDED` | Cuenta suspendida por admin (V3) | Detener polling y mostrar alerta de cuenta suspendida. |
| `403` | `ROOM_ACCESS_DENIED` | Sala privada sin membresía o usuario expulsado | Detener polling de la sala, quitarla de `Mis salas privadas` y volver a `# Chat general`. |
| `404` | `NOT_FOUND` | Sala `general`/`public` inexistente o `is_active = 0` | Detener polling de esa sala y mostrar aviso en UI. |
| `405` | `METHOD_NOT_ALLOWED` | Verbo distinto de `GET` | Registrar error controlado sin reintentar en bucle. |
| `422` | `VALIDATION_ERROR` | `room_id`, `since_id`, `before_id` o `limit` inválidos, o ambos `since_id` + `before_id` | Corregir parámetros / mostrar error en UI. |
| `500` / red | `INTERNAL_ERROR` | Fallo temporal de BD o conexión local | Reintentar con *backoff* simple (`5000 ms` -> `10000 ms`) `[SUPUESTO]` y mostrar aviso no bloqueante. |

---

## 4. Matriz Pantalla -> Endpoints

Alineada con los **13 archivos de página** definidos en `docs/03-diseno.md` (§4) y `docs/02-arquitectura.md` (§2), más los componentes globales del layout (`src/partials/header.php` + `public/assets/js/layout.js`).

| Pantalla (`public/*.php`) | Versión | Endpoints consumidos | Propósito en la pantalla |
|---|:---:|---|---|
| **Layout global (`header.php` + `layout.js`)** | V1 / V3 | `GET /api/auth/me.php`<br>`POST /api/auth/logout.php`<br>`GET /api/notifications/list.php` (V3)<br>`POST /api/notifications/read.php` (V3)<br>`POST /api/notifications/read_all.php` (V3) | Verificar sesión y `csrf_token`; cerrar sesión; cargar contador y desplegable de notificaciones en navbar (sin página propia). |
| `public/index.php` (Inicio y Catálogo) | V1 | `GET /api/categories/list.php`<br>`GET /api/events/list.php`<br>`POST /api/favorites/toggle.php` | Poblar filtro de categorías; listar eventos vigentes/pasados con filtros combinables y ordenamiento; alternar favorito en tarjetas. |
| `public/event.php` (Detalle del evento) | V1 / V2 / V3 | `GET /api/events/show.php`<br>`POST /api/registrations/create.php`<br>`POST /api/registrations/cancel.php`<br>`POST /api/favorites/toggle.php`<br>`GET /api/reviews/list.php` (V2)<br>`POST /api/reviews/upsert.php` (V2)<br>`POST /api/reviews/delete.php` (V2) | Mostrar ficha completa, `online_url` condicional y enlace a sala automática (V3); inscribirse gratis o con pago simulado; cancelar; favoritos; ver/crear/editar/borrar reseñas (V2). |
| `public/login.php` (Iniciar sesión) | V1 | `GET /api/auth/me.php`<br>`POST /api/auth/login.php` | Obtener `csrf_token` pre-sesión (si no viene en `<meta>`) y autenticar credenciales. |
| `public/register.php` (Crear cuenta) | V1 | `GET /api/auth/me.php`<br>`POST /api/auth/register.php` | Obtener `csrf_token` pre-sesión (si no viene en `<meta>`) y registrar cuenta nueva. |
| `public/profile.php` (Mi perfil) | V1 | `GET /api/profile/show.php`<br>`GET /api/events/gallery.php?type=avatars`<br>`POST /api/profile/update.php`<br>`POST /api/profile/password.php` | Cargar datos del perfil y galería opcional de avatares; actualizar datos personales/avatar y cambiar contraseña. |
| `public/my-registrations.php` (Mis inscripciones) | V1 / V2 | `GET /api/registrations/my.php`<br>`POST /api/registrations/cancel.php` | Listar inscripciones (`Próximas`, `Pasadas`, `Canceladas`), mostrar comprobante simulado y código `qr_token` (V2), y cancelar con reembolso 100 %. |
| `public/my-favorites.php` (Mis favoritos) | V1 | `GET /api/favorites/list.php`<br>`POST /api/favorites/toggle.php` | Listar eventos guardados del usuario y quitar favoritos al instante. |
| `public/organizer-dashboard.php` (Panel del organizador) | V1 / V2 / V3 | `GET /api/organizer/events.php`<br>`POST /api/events/delete.php`<br>`GET /api/organizer/attendees.php`<br>`GET /api/organizer/revenue.php`<br>`GET /api/organizer/reviews.php` (V2)<br>`POST /api/registrations/qr_validate.php` (V2)<br>`GET /api/organizer/export_csv.php` (V3) | Pestaña *Mis eventos* (y eliminar/cancelar); pestaña *Asistentes* (+ descarga CSV en V3); pestaña *Ingresos*; pestaña *Reseñas* (V2); pestaña *Validador QR* (V2). |
| `public/event-form.php` (Crear / Editar evento) | V1 | `GET /api/categories/list.php`<br>`GET /api/events/gallery.php?type=events`<br>`GET /api/events/show.php` *(en modo edición)*<br>`POST /api/events/create.php`<br>`POST /api/events/update.php` | Cargar categorías y galería de portadas; en edición, cargar evento actual (bloqueado si `suspended`); crear, editar o publicar evento (`draft` -> `published`). |
| `public/chat.php` (Chat general y salas) | V2 | `GET /api/chat/rooms.php`<br>`GET /api/chat/room.php`<br>`POST /api/chat/create_room.php`<br>`POST /api/chat/join_room.php`<br>`GET /api/chat/messages.php`<br>`POST /api/chat/send.php`<br>`POST /api/chat/manage_member.php` | Listar chat general, salas públicas y privadas propias; obtener detalle de sala, miembros e `invite_code` (solo dueño); crear salas; unirse por `room_id` o `invite_code`; *short polling* (`since_id`) e historial (`before_id`); enviar mensajes; regenerar código o expulsar miembros. |
| `public/calendar.php` (Calendario) | V3 | `GET /api/categories/list.php` `[SUPUESTO]`<br>`GET /api/events/calendar_map.php?view=calendar` | Cargar eventos publicados por mes (`YYYY-MM`) y filtros opcionales. |
| `public/map.php` (Mapa) | V3 | `GET /api/categories/list.php`<br>`GET /api/events/calendar_map.php?view=map` | Cargar eventos `in_person`/`hybrid` georreferenciados (y renderizar lista fallback sin internet). |
| `public/admin.php` (Panel de administración) | V3 | `GET /api/admin/summary.php`<br>`GET /api/admin/events.php` · `POST /api/admin/events.php`<br>`GET /api/admin/users.php` · `POST /api/admin/users.php`<br>`GET /api/admin/reviews.php` · `POST /api/admin/reviews.php` | Ver estadísticas globales; listar y moderar eventos, usuarios y reseñas (`visible`/`hidden`). |

### 4.1 Detección de pantallas sin endpoint y endpoints sin pantalla

- **Pantallas sin endpoint:** **0 páginas completas y 0 subvistas sin endpoint.** Todas las 13 páginas y sus subpaneles (incluido *"Gestión de sala privada"* en `public/chat.php` mediante `GET /api/chat/room.php`) tienen cobertura completa.
- **Endpoints sin pantalla:** **0 endpoints huérfanos.** Los **43 archivos PHP** en `api/` (**46 operaciones HTTP**) están asignados a al menos una de las 13 páginas de `public/` o al layout global (`header.php`/`layout.js`).

---

## 5. Matriz RF -> Endpoints

| RF | Versión | Descripción resumida | Endpoint(s) | Notas y reglas aplicadas |
|---|:---:|---|---|---|
| **RF-01** | V1 | Registro de usuario | `POST /api/auth/register.php` | Valida email único, contraseña mín. 8 `[SUPUESTO]`, fuerza `role='user'`. |
| **RF-02** | V1 | Inicio de sesión y estado | `POST /api/auth/login.php`, `GET /api/auth/me.php` | `password_verify()`, `session_regenerate_id(true)`, bloquea `suspended` en V3. |
| **RF-03** | V1 | Cierre de sesión | `POST /api/auth/logout.php` | Requiere CSRF, destruye sesión PHP. |
| **RF-04** | V1 | Gestión de perfil y avatar | `GET /api/profile/show.php`, `POST /api/profile/update.php`, `POST /api/profile/password.php`, `GET /api/events/gallery.php?type=avatars` | Avatar por iniciales o galería local validada sin *path traversal*; contraseña actual obligatoria. |
| **RF-05** | V1 | Catálogo público paginado | `GET /api/events/list.php` | Por defecto `status='published'`, organizador `active`, `end_datetime >= NOW()`, 12 por página `[SUPUESTO]`. |
| **RF-06** | V1 | Categorías de eventos | `GET /api/categories/list.php` | Categorías activas en tabla `categories`. |
| **RF-07** | V1 | Búsqueda y filtros combinables | `GET /api/events/list.php` | `LIKE` en `title`, `description`, `city`, `location_address` + `category_id`, fechas, precio, `modality`, `include_past`, `sort`. |
| **RF-08** | V1 | Detalle del evento | `GET /api/events/show.php` | `online_url` visible para `registrations.status IN ('confirmed','checked_in')`, dueño y `admin` (`RN-07.2`). |
| **RF-09** | V1 | Inscripción gratuita | `POST /api/registrations/create.php` | Transacción `FOR UPDATE`, máx. 1 cupo/usuario, sin fila en `payments`. |
| **RF-10** | V1 | Inscripción con pago simulado | `POST /api/registrations/create.php` | Métodos ficticios, simulación éxito/fallo sin datos de tarjeta (`RNF-08`), congela `amount_paid` (`RN-03`). |
| **RF-11** | V1 | Mis inscripciones y cancelación | `GET /api/registrations/my.php`, `POST /api/registrations/cancel.php` | Pestañas próximas/pasadas/canceladas; cancelar antes de `start_datetime` reembolsa 100 % (`RN-06`). |
| **RF-12** | V1 | Favoritos | `GET /api/favorites/list.php`, `POST /api/favorites/toggle.php` | Alta/baja instantánea en `favorites`. |
| **RF-13** | V1 | Crear evento | `POST /api/events/create.php`, `GET /api/events/gallery.php?type=events` | Validación condicional por `modality`, `online_url` `http(s)://`, portada de galería local (`RN-07`). |
| **RF-14** | V1 | Editar y publicar evento propio | `POST /api/events/update.php` | `require_event_owner`, bloqueado si `suspended` (`RN-08`), `published -> draft` solo con `0` inscripciones activas, `capacity >= inscritos`, congela pagos previos (`RN-02.3`). |
| **RF-15** | V1 | Eliminar o cancelar evento | `POST /api/events/delete.php` | `action` explícito (`'delete'` \| `'cancel'`): borrado físico solo con `0` inscritos; cancelación lógica y reembolso 100 % (`refund_reason = 'event_cancelled'`) con `>= 1` (`RN-02`). |
| **RF-16** | V1 | Panel organizador: asistentes | `GET /api/organizer/events.php`, `GET /api/organizer/attendees.php` | Tabla paginada, barra de ocupación, prevención IDOR. |
| **RF-17** | V1 | Panel organizador: ingresos | `GET /api/organizer/revenue.php`, `GET /api/organizer/events.php` | `gross_revenue`, `refunded_amount`, `net_revenue` en `PEN` sobre `payments.amount` (`RN-03`). |
| **RF-18** | V2 | Publicar, editar, borrar reseña | `POST /api/reviews/upsert.php`, `POST /api/reviews/delete.php` | Exige `confirmed`/`checked_in`, evento terminado, `published`, no dueño (`RN-04`). |
| **RF-19** | V2 | Ver reseñas y promedio | `GET /api/reviews/list.php`, `GET /api/organizer/reviews.php`, `GET /api/events/show.php` | Promedio + listado paginado en detalle y pestaña Reseñas del organizador. |
| **RF-20** | V2 | Chat general por *short polling* | `GET /api/chat/messages.php`, `POST /api/chat/send.php` | Sala `slug='general'`, `since_id`, `session_write_close()` (`RNF-16`). |
| **RF-21** | V2 | Salas públicas de chat | `GET /api/chat/rooms.php`, `GET /api/chat/room.php`, `POST /api/chat/create_room.php`, `POST /api/chat/join_room.php` | Directorio público y creación libre por usuarios autenticados (`RN-05.2`). |
| **RF-22** | V2 | Salas privadas por código | `GET /api/chat/room.php`, `POST /api/chat/create_room.php`, `POST /api/chat/join_room.php`, `POST /api/chat/manage_member.php` | Excluidas de directorio público; acceso solo por `invite_code`; `room.php` expone `invite_code` solo al dueño (`RN-05.3`–`5.5`). |
| **RF-23** | V2 | Envío e historial incremental | `POST /api/chat/send.php`, `GET /api/chat/messages.php` | Máx. 500 chars; `since_id` (polling) y `before_id` (historial anterior). |
| **RF-24** | V2 | Entrada digital QR | `GET /api/registrations/my.php`, `POST /api/registrations/create.php` | Genera `qr_token` único en confirmación; entregado solo al asistente dueño. |
| **RF-25** | V2 | Validación QR en acceso | `POST /api/registrations/qr_validate.php` | Transacción `FOR UPDATE`, un solo uso, solo organizador dueño del evento (`RN-06.3`). |
| **RF-26** | V3 (#1) | Resumen global admin | `GET /api/admin/summary.php` | Métricas de usuarios, eventos, inscripciones e ingresos simulados. |
| **RF-27** | V3 (#1) | Moderación de eventos | `GET /api/admin/events.php`, `POST /api/admin/events.php` | Suspender/reactivar (`published`), conserva inscripciones/pagos sin reembolso (`RN-08`). |
| **RF-28** | V3 (#1) | Moderación de usuarios | `GET /api/admin/users.php`, `POST /api/admin/users.php` | Suspender/reactivar bloqueando autossuspensión, oculta eventos y conserva pagos (`RN-08`). |
| **RF-29** | V3 (#4) | Vista de calendario | `GET /api/events/calendar_map.php?view=calendar` | Eventos publicados del mes seleccionado. |
| **RF-30** | V3 (#5) | Vista de mapa | `GET /api/events/calendar_map.php?view=map` | Eventos `in_person`/`hybrid` con coordenadas para Leaflet local + fallback lista. |
| **RF-31** | V3 (#3) | Notificaciones *in-app* | `GET /api/notifications/list.php`, `POST /api/notifications/read.php`, `POST /api/notifications/read_all.php` | Disparadas también internamente en `registrations/create`, `events/update`, `events/delete`, `admin/events`. |
| **RF-32** | V3 (#2) | Exportar asistentes a CSV | `GET /api/organizer/export_csv.php` | Exclusivamente organizador dueño del evento (`require_event_owner`); UTF-8 con BOM y sanitización anti-CSV Injection (`RNF-09`). |
| **RF-33** | V3 | Sala de chat automática | `POST /api/events/create.php`, `POST /api/events/update.php`, `GET /api/events/show.php`, `GET /api/chat/rooms.php` | Crea sala pública (`event_id`) al publicar el evento; `events/show.php` expone `chat_room_id`. |
| **RF-34** | V3 (#1) | Moderación de reseñas | `GET /api/admin/reviews.php`, `POST /api/admin/reviews.php` | Alterna `reviews.status` (`visible`/`hidden`); excluye `hidden` de listados y promedios (`RN-04.4`). |

---

## 6. Reparto de endpoints entre los 2 desarrolladores

Coherente con la regla de cortes verticales de `docs/02-arquitectura.md` (§10):

| Fase / Versión | Desarrollador A (Identidad, Catálogo, Organizador y Admin) | Desarrollador B (Inscripciones, Pagos Simulados, Social y Utilidades) |
|---|---|---|
| **Fase 0 (Base compartida)** | **6 archivos (6 operaciones):**<br>• `POST /api/auth/register.php`, `login.php`, `logout.php`, `GET /api/auth/me.php`<br>• `GET /api/categories/list.php`<br>• `GET /api/events/gallery.php` *(congelados en `main` junto con `public/login.php`, `public/register.php`, `src/bootstrap.php`, `auth/*`, `helpers/*`)* | *(Misma base compartida en `main`)* |
| **V1 (Compromiso)** | **11 archivos (11 operaciones):**<br>• `api/profile/show.php`, `update.php`, `password.php`<br>• `api/events/list.php`, `show.php`, `create.php`, `update.php`, `delete.php`<br>• `api/organizer/events.php`, `attendees.php`, `revenue.php` *(+ 6 archivos de Fase 0 = 17 archivos entre Fase 0 y Dev A V1)* | **5 archivos (5 operaciones):**<br>• `api/registrations/create.php`, `my.php`, `cancel.php`<br>• `api/favorites/list.php`, `toggle.php` |
| **V2 (Compromiso)** | **2 archivos (2 operaciones):**<br>• `api/registrations/qr_validate.php`<br>• `api/organizer/reviews.php` | **10 archivos (10 operaciones):**<br>• `api/reviews/list.php`, `upsert.php`, `delete.php`<br>• `api/chat/rooms.php`, `room.php`, `create_room.php`, `join_room.php`, `messages.php`, `send.php`, `manage_member.php` |
| **V3 (Opcional por prioridad)** | **5 archivos (8 operaciones):**<br>• **#1:** `api/admin/summary.php`, `events.php` (`GET`/`POST`), `users.php` (`GET`/`POST`), `reviews.php` (`GET`/`POST`)<br>• **#2:** `api/organizer/export_csv.php` | **4 archivos (4 operaciones):**<br>• **#3:** `api/notifications/list.php`, `read.php`, `read_all.php`<br>• **#4 y #5:** `api/events/calendar_map.php` |

**Totales consolidados:** **43 archivos PHP** en `api/` que exponen **46 operaciones HTTP** (Fase 0 + V1: 22 archivos / 22 operaciones · V2: 12 archivos / 12 operaciones · V3: 9 archivos / 12 operaciones). Dev A: 24 archivos (27 operaciones) · Dev B: 19 archivos (19 operaciones).

**Puntos de coordinación obligatorios entre Dev A y Dev B:**
1. **`qr_token` (V2):** Dev B genera y expone `qr_token` en `registrations/create.php` y `registrations/my.php`; Dev A lo valida en `registrations/qr_validate.php`.
2. **`online_url` y `reviews_summary` en `events/show.php` (V1/V2):** Dev A mantiene `events/show.php` respetando el contrato de `my_registration` (`registrations` de Dev B) y `reviews_summary` (`reviews` de Dev B).
3. **`RF-33` (V3):** Dev B implementa la creación de sala automática invocable al publicar en `events/create.php` y `events/update.php` (coordinado con Dev A).
4. **Hooks de `notification_service.php` (V3):** Dev B provee el servicio y lo integra en `registrations/create.php`; Dev A lo invoca en `events/update.php`, `events/delete.php` y `admin/events.php`.

---

## 7. Checklist de seguridad por endpoint

| Endpoint | Autenticación | Propiedad / Rol / IDOR | CSRF | Validación en servidor | Escape de salida / Protección de datos |
|---|---|---|:---:|---|---|
| `POST /api/auth/register.php` | Pública | Fuerza `role='user'`, `status='active'` | Sí | Email válido/único, `password >= 8` (`strlen <= 72` bytes), `full_name` | Nunca retorna `password_hash`; escape UI con `textContent`. |
| `POST /api/auth/login.php` | Pública | Bloquea `users.status='suspended'` (V3) | Sí | Email + `strlen(password) <= 72` bytes + `password_verify()`, `session_regenerate_id(true)` | Mensaje genérico sin revelar si existe el correo. |
| `POST /api/auth/logout.php` | `require_auth` | Solo propia sesión | Sí | Método `POST` | Expira cookie `PHPSESSID` y destruye sesión. |
| `GET /api/auth/me.php` | Opcional | Verifica `users.status='active'` si hay sesión | No | Solo lectura | Nunca expone `password_hash`; entrega `csrf_token` en JSON. |
| `GET /api/profile/show.php` | `require_auth` | Solo `$_SESSION['user_id']` (sin parámetro `id`) | No | Solo lectura | Sin `password_hash`; ruta de avatar sanitizada. |
| `POST /api/profile/update.php` | `require_auth` | Solo `$_SESSION['user_id']` | Sí | `full_name`, longitudes, `avatar` `basename` en `avatars/` | Ignora `email`/`role`/`status`; sin *path traversal*. |
| `POST /api/profile/password.php` | `require_auth` | Solo `$_SESSION['user_id']` | Sí | Verifica `current_password` + nueva `>= 8` (`strlen <= 72` bytes) | Nuevo hash con `password_hash()`, sin reflejar contraseñas. |
| `GET /api/categories/list.php` | Pública | Solo `is_active = 1` | No | Solo lectura | JSON UTF-8 con `nosniff`. |
| `GET /api/events/gallery.php` | `require_auth` `[SUPUESTO]` | Ninguna (recurso de catálogo interno) | No | Whitelist `type` (`events`\|`avatars`) y ext `jpg/png/webp` | Excluye archivos ocultos y `default.jpg`; solo nombres planos. |
| `GET /api/events/list.php` | Pública | Solo `events.status='published'` y `users.status='active'` | No | Whitelist `sort`, `modality`, `price_type`, fechas, `per_page <= 50` | **Nunca** expone `online_url` ni datos privados del organizador. |
| `GET /api/events/show.php` | Opcional | `draft`/`suspended` o dueño suspendido -> solo dueño/admin (`404` a otros) | No | `id` entero `>= 1` | `online_url` solo si dueño, `confirmed`/`checked_in` o `admin`; `moderation_reason` solo dueño/admin. |
| `POST /api/events/create.php` | `require_auth` | Asigna `organizer_id = $_SESSION['user_id']` | Sí | Modalidad condicional, `online_url` `http(s)://`, fechas, galería | `currency='PEN'` fijo en servidor; nunca confía en `organizer_id` del body. |
| `POST /api/events/update.php` | `require_auth` | `require_event_owner`; bloquea si `suspended` (`409`) o `cancelled` | Sí | `capacity >= inscritos`, `published -> draft` solo con `0` activos, modalidad, galería | No altera `payments.amount`/`amount_paid` históricos. |
| `POST /api/events/delete.php` | `require_auth` | `require_event_owner`; bloquea si `suspended` | Sí | `action` obligatorio (`delete`\|`cancel`) en `FOR UPDATE`; `delete` solo con `0` inscritos | `cancel` invalida `qr_token` y reembolsa `payments` (`refund_reason='event_cancelled'`). |
| `GET /api/events/calendar_map.php` | Pública | Solo `events.status='published'` y `users.status='active'` | No | `view`, `month` (`YYYY-MM`), `modality`, `category_id` | No expone `online_url` ni correos. |
| `POST /api/registrations/create.php` | `require_auth` | Usa `$_SESSION['user_id']`; prohíbe `organizer_id === user_id` | Sí | Transacción `FOR UPDATE`: cupo, duplicado, `published`, método simulado | **Cero datos de tarjeta/CVV** (`RNF-08`); `402` y rollback en fallo simulado. |
| `GET /api/registrations/my.php` | `require_auth` | Filtra `registrations.user_id = $_SESSION['user_id']` | No | `tab` en whitelist, `page`, `per_page` | `online_url` y `qr_token` ocultos si inscripción cancelada. |
| `POST /api/registrations/cancel.php` | `require_auth` | Verifica `registrations.user_id = $_SESSION['user_id']` | Sí | `NOW() < start_datetime`, `status='confirmed'` en `FOR UPDATE` | Invalida `qr_token` y marca reembolso 100 % en transacción. |
| `POST /api/registrations/qr_validate.php` | `require_auth` | `require_event_owner` + `qr.event_id === event_id` | Sí | `qr_token` string válido, transacción `FOR UPDATE` un solo uso | Rechaza QR de otros eventos (`403`) y duplicados (`409`). |
| `GET /api/favorites/list.php` | `require_auth` | Filtra `favorites.user_id = $_SESSION['user_id']` | No | `page`, `per_page` | Oculta eventos `draft`/`suspended`; sin `online_url`. |
| `POST /api/favorites/toggle.php` | `require_auth` | Opera sobre `$_SESSION['user_id']` | Sí | `event_id` válido y evento visible | JSON simple sin exposición ajena. |
| `GET /api/organizer/events.php` | `require_auth` | Filtra `events.organizer_id = $_SESSION['user_id']` | No | `status` whitelist, paginación | No mezcla eventos de otros organizadores. |
| `GET /api/organizer/attendees.php` | `require_auth` | `require_event_owner` | No | `event_id`, `status` whitelist, paginación | Correos visibles solo al dueño de SU evento (`CA-10.2`). |
| `GET /api/organizer/revenue.php` | `require_auth` | Filtra `organizer_id = $_SESSION['user_id']` / `require_event_owner` | No | `event_id` opcional | Excluye pagos `failed`; usa `payments.amount` congelado. |
| `GET /api/organizer/reviews.php` | `require_auth` | Filtra `organizer_id` / `require_event_owner` | No | `event_id` opcional, paginación | Solo reseñas `visible` (V3); UI escapa `comment`. |
| `GET /api/organizer/export_csv.php` | `require_auth` | `require_event_owner` estricto (solo dueño del evento) | No | `event_id` entero `>= 1` | **Sanitiza CSV Injection** (`=,+,-,@,\t,\r`) + UTF-8 BOM (`RNF-09`). |
| `GET /api/reviews/list.php` | Opcional | Respeta visibilidad de `events.show`; solo `reviews.status='visible'` | No | `event_id`, paginación | Excluye reseñas `hidden` (V3); cliente escapa con `textContent`. |
| `POST /api/reviews/upsert.php` | `require_auth` | `user_id = $_SESSION['user_id']`; prohíbe al dueño | Sí | `RN-04`: `confirmed`/`checked_in`, `now >= end_datetime`, `published`, `rating 1..5`, `comment <= 1000` | Limita 1 reseña por usuario/evento (`uq_reviews_event_user`). |
| `POST /api/reviews/delete.php` | `require_auth` | Verifica `reviews.user_id = $_SESSION['user_id']` | Sí | `review_id` entero `>= 1` | Impide borrar reseñas ajenas (`403 FORBIDDEN_NOT_OWNER`). |
| `GET /api/chat/rooms.php` | `require_auth` | Excluye salas `private` sin membresía en `chat_room_members` | No | Solo `is_active = 1` | **Nunca** expone `invite_code` en el listado. |
| `GET /api/chat/room.php` | `require_auth` | En `private`, exige membresía (`403 ROOM_ACCESS_DENIED`) | No | `room_id` entero `>= 1` | `members` solo si es miembro; `invite_code` **solo si es dueño de sala privada**. |
| `POST /api/chat/create_room.php` | `require_auth` | Creador queda como `owner` en `chat_room_members` | Sí | `name` `3..120`, `description <= 500`, `room_type` (`public`\|`private`) | `invite_code` criptográfico solo en respuesta al creador. |
| `POST /api/chat/join_room.php` | `require_auth` | Privadas solo mediante `invite_code` válido | Sí | `room_id` (pública) o `invite_code` (privada) | Error `403` genérico en código inválido sin filtrar existencia. |
| `GET /api/chat/messages.php` | `require_auth` | `require_room_access` (membresía obligatoria en privadas) | No | `room_id`, `since_id` vs `before_id` excluyentes, `limit <= 50` | `session_write_close()` tras auth; escape `textContent` en UI. |
| `POST /api/chat/send.php` | `require_auth` | `general`/`public`: solo auth + sala activa (sin crear membresía); `private`: exige membresía | Sí | `room_id`, `message` `trim()` `1..500` chars | Nunca expone datos sensibles; escape en cliente. |
| `POST /api/chat/manage_member.php` | `require_auth` | Solo `chat_room_members.role = 'owner'` en sala `private` | Sí | `action` (`kick_member`\|`regenerate_code`), `target_user_id != owner` | `invite_code` nuevo solo al dueño; no permite expulsarse a sí mismo. |
| `GET /api/notifications/list.php` | `require_auth` | Filtra `notifications.user_id = $_SESSION['user_id']` | No | `limit <= 50`, `only_unread` (`0`\|`1`) | Escape `title`/`body` en frontend. |
| `POST /api/notifications/read.php` | `require_auth` | Verifica `notifications.user_id = $_SESSION['user_id']` | Sí | `notification_id` entero `>= 1` | Devuelve `404` si pertenece a otro usuario (anti-IDOR). |
| `POST /api/notifications/read_all.php` | `require_auth` | Actualiza solo `user_id = $_SESSION['user_id']` | Sí | Sin payload requerido | Afecta únicamente filas propias no leídas. |
| `GET /api/admin/summary.php` | `require_auth` | `require_role($user, 'admin')` (`403` a `user`) | No | Solo lectura | Agregaciones numéricas globales sin contraseñas/tokens. |
| `GET /api/admin/events.php` | `require_auth` | `require_role($user, 'admin')` | No | Filtros `status`, `category_id`, `q`, paginación | No expone `password_hash` de organizadores. |
| `POST /api/admin/events.php` | `require_auth` | `require_role($user, 'admin')` | Sí | `event_id`, `action` (`suspend`\|`reactivate`), `reason <= 255` | Registra `moderated_by` de sesión; preserva pagos/inscripciones. |
| `GET /api/admin/users.php` | `require_auth` | `require_role($user, 'admin')` | No | Filtros `role`, `status`, `q`, paginación | **Nunca** expone `password_hash`. |
| `POST /api/admin/users.php` | `require_auth` | `require_role($user, 'admin')`; prohíbe `user_id === admin_id` | Sí | `user_id`, `action` (`suspend`\|`reactivate`), `reason <= 255` | Bloquea autossuspensión (`409`); preserva pagos previos. |
| `GET /api/admin/reviews.php` | `require_auth` | `require_role($user, 'admin')` | No | Filtros `status`, `event_id`, `q`, paginación | Muestra contenido moderable solo al admin. |
| `POST /api/admin/reviews.php` | `require_auth` | `require_role($user, 'admin')` | Sí | `review_id`, `status` (`visible`\|`hidden`) | Registra `moderated_by` y `moderated_at`. |

---

## 8. Conflictos abiertos, sincronización documental y supuestos consolidados

### 8.1 Conflictos abiertos y pendientes de sincronización documental

Todos los conflictos de contrato detectados en la v1.0 (`C-01` a `C-09`, más las reglas de `chat/send.php` y validación de contraseñas en bytes) quedaron **resueltos** en esta v1.1 mediante decisiones cerradas. **No quedan conflictos abiertos sobre los contratos de `docs/04-api.md`.**

Únicamente permanecen **pendientes de sincronización documental** en los documentos previos (que no se modifican en esta fase):

1. **`docs/02-arquitectura.md` (v1.3):**
   - Incorporar `GET /api/chat/room.php` al inventario de `api/chat/` (total `43` archivos PHP) y al reparto de Dev B.
   - Actualizar `refund_reason` en §6.2 de `'organizer_cancelled'` a `'event_cancelled'`.
   - Reflejar `POST` exclusivo para mutaciones en §2, emisión de `csrf_token` pre-sesión a visitantes en §3.1–3.2, y visibilidad de `online_url` para `admin` en `events/show.php` (§3.3).
   - Retirar de §13 la mención al desfase con `docs/03-diseno.md` v1.0, ya que `docs/03-diseno.md` fue actualizado a v1.1.
2. **`docs/01-requisitos.md` (v1.3):**
   - Retirar de la matriz §2.2 la opción `[SUPUESTO]` de que `admin` exporte CSV de eventos ajenos (`RF-32` queda restringido al dueño del evento).
   - Reflejar en `RF-08` / `RN-07.2` que `admin` también visualiza `online_url` en `events/show.php`.

### 8.2 Consolidado de `[SUPUESTO]` activos en `docs/04-api.md`

- Cabeceras `Accept: application/json`, `X-Content-Type-Options: nosniff` y `Cache-Control: no-store` en endpoints privados/polling.
- Campo opcional `error.details` en respuestas `422 VALIDATION_ERROR` para errores por campo.
- En `GET /api/auth/me.php`, respuesta `403 ACCOUNT_SUSPENDED` al detectar sesión previa de cuenta suspendida en V3.
- En `POST /api/auth/register.php`, permitir o redirigir desde UI si ya hay sesión; contraseña mínima de `8` caracteres, `password_confirmation` y `new_password_confirmation` obligatorios en servidor.
- Límites de paginación: `per_page` máximo `50`, default `12` en catálogo/favoritos y `20` en tablas, `10` en `reviews/list.php`, y `limit` máximo `50` (default `20`) en `notifications/list.php`.
- Formato de fechas JSON `YYYY-MM-DD HH:MM:SS` (`America/Lima`), normalización de `datetime-local` (`YYYY-MM-DDTHH:MM`), y rangos `00:00:00`/`23:59:59` en `date_from`/`date_to`.
- Representación monetaria JSON como cadena decimal exacta `"0.00"` (`DECIMAL(10,2)`).
- Longitudes y validaciones no detalladas en `schema.sql`: `description` `10..10000`, `q` máx. `120`, `qr_token` `8..64` alfanumérico, `reason` obligatorio al suspender (`5..255`), coordenadas `latitude`/`longitude` emparejadas, `email` no editable en perfil.
- Códigos de error concretados aún no listados literalmente en `02-arquitectura.md`: `INVALID_JSON` (`400`), `EVENT_CANCELLED` (`409`), `QR_INVALID` (`404`), `QR_ALREADY_USED` (`409`), `QR_EVENT_MISMATCH` (`403`), `QR_REGISTRATION_CANCELLED` (`409`), `INVALID_INVITE_CODE` (`403`), `ROOM_ACCESS_DENIED` (`403`), `CANNOT_SUSPEND_SELF` (`409`), `INVALID_CURRENT_PASSWORD` (`422`), `CAPACITY_BELOW_REGISTERED` (`422`), `ORGANIZER_CANNOT_REGISTER` (`403`), `REGISTRATION_CLOSED` (`409`), `CANCELLATION_WINDOW_CLOSED` (`409`), `REVIEW_NOT_ELIGIBLE` (`403`).
- `GET /api/events/gallery.php` restringido a usuarios autenticados, con `type` default `events` y exclusión de `default.jpg`.
- En `POST /api/registrations/cancel.php`, solo cancelable en estado `confirmed` (no tras `checked_in`).
- En `GET /api/chat/messages.php`, exclusión mutua `since_id`/`before_id`, `limit` `1..50` (default `50`/`30`), `poll_interval_ms: 3500`, `has_more_new`, `has_more_history` y backoff ante fallo temporal (`5000 ms` -> `10000 ms`).
- En `GET /api/events/calendar_map.php`, parámetro `view` (`calendar` | `map`) y `month` (`YYYY-MM`).

---

## 9. Registro de cambios

### Versión 1.2 (2026-12-13)
- **Fase 0b (§6):** Promovidos `api/auth/*`, `api/categories/list.php`, `public/login.php` y `public/register.php` de V1 Dev A a **Fase 0 (Base compartida)** para habilitar sesión y categorías desde el inicio para ambos desarrolladores.

### Versión 1.1 (2026-12-12)
- **Resolución de conflictos y vacíos (`C-01`–`C-09`):**
  - Documentada como excepción oficial la respuesta `text/csv; charset=utf-8` de `GET /api/organizer/export_csv.php` (`C-01`), restringido exclusivamente al organizador dueño (`C-07`).
  - Confirmados `CAPACITY_EXCEEDED` y `SIMULATED_PAYMENT_FAILED` como códigos oficiales (`C-02`), junto con `402` para fallo de pago simulado, `409 EVENT_SUSPENDED` al editar un evento suspendido y `404` en `events/show.php` para borrador/suspendido ajeno (`C-08`).
  - Añadido el nuevo endpoint **`GET /api/chat/room.php` (V2)** para detalle de sala, lista de miembros (solo si es miembro) e `invite_code` (solo si es dueño de sala privada), actualizando totales a **43 archivos / 46 operaciones** (`C-03`).
  - Fijado `POST` como único método para todas las mutaciones y documentada como excepción oficial la atención de `GET` + `POST` en `api/admin/{events,users,reviews}.php` (`C-04`).
  - Exigido `action` explícito (`'delete'` | `'cancel'`) en `POST /api/events/delete.php` eliminando el modo automático previo, y fijado `refund_reason = 'event_cancelled'` al cancelar el evento (`C-05`).
  - Confirmada la emisión de `csrf_token` también a visitantes al iniciar sesión PHP con regeneración tras `login`, retirando el `[SUPUESTO]` (`C-06`).
  - Confirmada la visibilidad de `online_url` para `admin` en `events/show.php` y la transición `published -> draft` en `events/update.php` únicamente con `0` inscripciones activas (`C-09`).
- **Ajustes de validación y chat:**
  - En `POST /api/chat/send.php`, aclarado que en salas `general` y `public` solo se exige usuario autenticado y sala activa sin crear membresía en `chat_room_members`; las salas privadas exigen membresía previa.
  - En `auth/register.php`, `auth/login.php` y `profile/password.php`, especificada la validación máxima de contraseñas en **bytes** (`strlen <= 72`).
- **Correcciones de formato y consistencia:**
  - Reparado el bloque JSON de `pagination` en §1.6 y verificado que todos los bloques ```` ```json ```` del documento parsean con `json.loads()`.
  - Corregido el conteo de archivos de Dev A en V1 (`16` archivos + `1` en Fase 0 = `17`, total V1 = `22`) y Dev B en V2 (`10` archivos), actualizadas las matrices y el checklist de seguridad (`46` filas), y limpiados los conflictos resueltos en §8 (actualizando la referencia a `docs/03-diseno.md` v1.1).

### Versión 1.0 (2026-12-12)
- Versión inicial de contratos API (42 archivos / 45 operaciones HTTP).
