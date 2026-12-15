# Documento de Requisitos de Software (SRS) — Plataforma Web de Eventos

**Proyecto:** Plataforma web de eventos de cualquier categoría (Proyecto final universitario — equipo de 2 desarrolladores)  
**Versión del documento:** 1.3  
**Fecha:** 2026-12-12  
**Stack definido:** HTML5, CSS3, JavaScript vanilla (`fetch`), PHP 8 (PDO con sentencias preparadas) y MySQL en XAMPP local (sin frameworks).  
**Regla de idioma:** Toda la interfaz de usuario y mensajes visibles están en **español**; el código fuente, identificadores, tablas/columnas de base de datos, rutas API (`/api/<resource>/<action>.php`), comentarios técnicos y mensajes de commit están en **inglés**.

---

## 1. Objetivo y alcance

### 1.1 Objetivo
Desarrollar una plataforma web local (XAMPP) que permita a usuarios descubrir, explorar, inscribirse, calificar y conversar en torno a eventos de cualquier categoría, así como publicar y administrar sus propios eventos desde una única cuenta de usuario, cumpliendo prácticas sólidas de seguridad web (PDO, CSRF, escape XSS, validación en servidor y control de acceso por propiedad).

### 1.2 Entregables del proyecto
- Aplicación web funcional ejecutándose en entorno local **XAMPP** (Apache + PHP 8 + MySQL/MariaDB).
- Video demostrativo del funcionamiento integral de la plataforma.
- Repositorio Git con historial ordenado y documentación en `/docs`.

### 1.3 Alcance incremental por versión

| Versión | Compromiso | Enfoque | Funcionalidades incluidas |
|---|---|---|---|
| **V1 (MVP)** | **Compromiso** | Núcleo funcional y demostrable de extremo a extremo | Registro, inicio/cierre de sesión y edición de perfil (avatar con iniciales por defecto o elegido de galería `public/assets/img/avatars/`); catálogo de eventos con categorías; búsqueda por texto y filtros (`modality`: `in_person`, `online`, `hybrid`); vista de detalle del evento (`modality` + `online_url` solo para `registrations.status IN ('confirmed', 'checked_in')` y dueño); inscripción gratuita y con **pago simulado** en `S/` (`PEN`) con control de aforo (máx. 1 cupo por usuario y evento); favoritos; CRUD de eventos propios (`draft`, `published`, `cancelled`, portada `events.cover_image` desde galería `public/assets/img/events/` sin subida de archivos); panel del organizador (asistentes e ingresos netos simulados = cobros pagados − reembolsos). |
| **V2** | **Compromiso** | Interacción social y validación presencial | Calificaciones (estrellas) y comentarios de inscritos `confirmed` tras finalizar el evento (exigir check-in QR queda como mejora opcional de V2); chat general en tiempo real mediante *short polling* (`since_id`); salas de chat públicas creadas libremente por cualquier usuario y salas privadas con acceso por código de invitación; generación y validación de entrada digital con código QR. |
| **V3** | **Opcional (por prioridad, hasta donde alcance)** | Administración, utilidades y vistas avanzadas | Orden de prioridad: **1)** Panel de administración (moderación de eventos, usuarios y reseñas `reviews.status`: `visible`/`hidden`; admin sembrado en `database/seed.sql`), **2)** Exportación de asistentes a CSV, **3)** Notificaciones internas (*in-app*, desplegable en el navbar sin página propia ni correo real), **4)** Vista de calendario, **5)** Vista de mapa. Incluye también la creación automática de sala de chat pública por evento (movida desde V2). |

> **Nota crítica sobre pagos:** Todos los pagos de la plataforma son **100 % simulados**. No se integran pasarelas reales, webhooks bancarios ni se capturan, procesan o almacenan datos financieros reales (números de tarjeta, CVV, cuentas bancarias o tokens reales).

---

## 2. Actores y matriz de permisos

### 2.1 Definición de actores

1. **Visitante (`guest`):** Persona no autenticada que accede a la plataforma para explorar eventos públicos, buscar y filtrar el catálogo y consultar la ficha de detalle.
2. **Usuario autenticado (`user`):** Cuenta única de usuario en la plataforma. Puede inscribirse a eventos de terceros (gratuitos o de pago simulado), guardar favoritos, gestionar su perfil, calificar eventos a los que asistió, participar en chats y, a la vez, crear sus propios eventos.
3. **Organizador de SU evento (contexto de propiedad sobre `user`):** No es un rol separado en base de datos ni requiere una cuenta distinta; representa los permisos administrativos que adquiere un `user` **exclusivamente** sobre los eventos donde es propietario (`events.organizer_id = current_user_id`). No puede gestionar eventos ajenos.
4. **Administrador (`admin`) *(opcional, V3 — prioridad #1 de V3)*:** Usuario con privilegios globales de moderación sobre eventos, usuarios y reseñas. La cuenta inicial se siembra en `database/seed.sql`, puede usar funciones normales de usuario autenticado y conserva todos los permisos y restricciones de dueño sobre los eventos donde `events.organizer_id` es el propio administrador.

### 2.2 Matriz de permisos

Leyenda: **Sí** = Permitido · **No** = Denegado (`401`/`403`) · **Condicional** = Sujeto a regla de negocio explícita.  
*Nota de propiedad para Administrador:* Sobre los eventos donde `events.organizer_id` coincide con su cuenta, el administrador conserva todos los permisos y restricciones de dueño (Organizador de SU evento), además de sus facultades de moderación en V3.

| Acción / Funcionalidad | Versión | Visitante | Usuario (evento ajeno) | Usuario (Organizador de SU evento) | Administrador |
|---|:---:|:---:|:---:|:---:|:---:|
| Explorar catálogo de eventos publicados | V1 | Sí | Sí | Sí | Sí |
| Buscar y filtrar eventos por categoría/fecha/precio/modalidad | V1 | Sí | Sí | Sí | Sí |
| Ver detalle de un evento publicado | V1 | Sí | Sí | Sí | Sí |
| Ver detalle de un evento en borrador o suspendido | V1/V3 | No | No | Sí (propio) | Sí |
| Registrarse, iniciar sesión y cerrar sesión | V1 | Sí (registro/login) | Sí (logout) | Sí (logout) | Sí (logout) |
| Ver y editar perfil propio | V1 | No | Sí | Sí | Sí |
| Agregar/quitar eventos de "Mis favoritos" | V1 | No | Sí | Sí | Sí |
| Inscribirse a un evento gratuito o de pago simulado | V1 | No | Sí | No `[SUPUESTO]` | Sí |
| Ver "Mis inscripciones" y comprobante simulado | V1 | No | Sí (propias) | N/A | Sí (propias) |
| Cancelar propia inscripción antes del evento | V1 | No | Sí (propia) | N/A | Sí (propia) |
| Crear un nuevo evento | V1 | No | Sí | Sí | Sí |
| Editar evento (datos, aforo, estado) | V1 | No | No | Sí | Sí en SU evento / No en ajenos (solo modera en V3) `[SUPUESTO]` |
| Eliminar físicamente evento sin inscritos / cancelar evento con inscritos | V1 | No | No | Sí | Sí en SU evento / No en ajenos (suspende en V3) |
| Ver panel del organizador (asistentes e ingresos simulados) | V1 | No | No | Sí | Sí en SU evento / Métricas globales (V3) |
| Calificar y comentar un evento | V2 | No | Condicional (RN-04) | No (prohibido en evento propio) `[SUPUESTO]` | Condicional en ajenos (RN-04) / No en SU evento `[SUPUESTO]` |
| Editar o eliminar calificación/comentario propio | V2 | No | Sí (propio) | N/A | Sí (propio) |
| Participar en el chat general | V2 | No `[SUPUESTO]` | Sí | Sí | Sí |
| Listar y participar en salas de chat públicas | V2 | No `[SUPUESTO]` | Sí | Sí | Sí |
| Crear sala de chat pública o privada | V2 | No | Sí | Sí | Sí |
| Entrar y escribir en sala de chat privada | V2 | No | Condicional (código de invitación, RN-05) | Condicional (creador/miembro) | Condicional (si es miembro) `[SUPUESTO]` |
| Ver y descargar entrada digital con código QR | V2 | No | Sí (propia) | N/A | Sí (propia) |
| Validar/escanear código QR de asistentes | V2 | No | No | Sí (solo de SU evento) `[SUPUESTO]` | Sí (solo de SU evento) `[SUPUESTO]` |
| Ver vista de calendario y mapa de eventos | V3 | Sí `[SUPUESTO]` | Sí | Sí | Sí |
| Ver y marcar notificaciones internas propias | V3 | No | Sí (propias) | Sí (propias) | Sí (propias) |
| Exportar lista de asistentes a CSV | V3 | No | No | Sí (solo de SU evento) | Sí en SU evento / Sí en ajenos (opcional soporte) `[SUPUESTO]` |
| Acceder al panel de administración | V3 | No | No | No | Sí |
| Moderar eventos (suspender / reactivar cualquier evento) | V3 | No | No | No | Sí |
| Moderar usuarios (suspender / reactivar cuentas) | V3 | No | No | No | Sí |
| Moderar reseñas (ocultar / mostrar: `reviews.status` `visible`/`hidden`) | V3 | No | No | No | Sí |

---

## 3. Requisitos funcionales

### 3.1 Autenticación y perfil (V1 — Compromiso)

| ID | Requisito funcional | Prioridad | Versión |
|---|---|---|---|
| **RF-01** | **Registro de usuario:** Permitir crear una cuenta ingresando nombre completo, correo electrónico único y contraseña (mínimo 8 caracteres `[SUPUESTO]`), validando formato y unicidad en servidor. | Alta | V1 |
| **RF-02** | **Inicio de sesión:** Permitir autenticarse con correo electrónico y contraseña, iniciando sesión PHP segura y rechazando cuentas inactivas o suspendidas (V3). | Alta | V1 |
| **RF-03** | **Cierre de sesión:** Permitir cerrar la sesión activa destruyendo la sesión del servidor y redirigiendo al inicio. | Alta | V1 |
| **RF-04** | **Gestión de perfil:** Permitir al usuario autenticado consultar y actualizar su nombre, biografía/teléfono opcional, avatar (con iniciales por defecto y opción de elegir un archivo de la galería preexistente `public/assets/img/avatars/`, guardando solo el nombre de archivo y validando su existencia en esa carpeta en servidor sin rutas ni *path traversal*; sin subida de archivos ni URL externa) y contraseña (exigiendo contraseña actual para el cambio). | Alta | V1 |

### 3.2 Catálogo, búsqueda y detalle de eventos (V1 — Compromiso)

| ID | Requisito funcional | Prioridad | Versión |
|---|---|---|---|
| **RF-05** | **Catálogo público paginado:** Mostrar por defecto únicamente eventos en estado `published` cuyo `end_datetime >= ahora`, con un filtro opcional **"Incluir pasados"**, en tarjetas resumen con imagen de portada, título, categoría, fecha/hora, modalidad/ubicación, precio o etiqueta "Gratis" y cupos disponibles, con paginación de 12 elementos por página `[SUPUESTO]`. Un evento pasado sigue siendo accesible directamente por su URL y desde "Mis inscripciones". | Alta | V1 |
| **RF-06** | **Categorías de eventos:** Clasificar cada evento en una categoría predefinida administrada en base de datos (ej.: Tecnología, Música, Deportes, Educación, Arte y Cultura, Gastronomía, Negocios, Otros `[SUPUESTO]`). | Alta | V1 |
| **RF-07** | **Búsqueda y filtros combinables:** Permitir buscar por palabra clave sobre `title`, `description`, `city` y `location_address`, y filtrar simultáneamente por categoría, rango de fechas, tipo de acceso (gratuito / pago), filtro de modalidad con los valores de `modality` (`in_person`, `online`, `hybrid`), opción "Incluir pasados" y ordenamiento (fecha próxima, menor precio, mayor precio). | Alta | V1 |
| **RF-08** | **Detalle del evento:** Mostrar descripción completa, fecha/hora de inicio y fin, `modality` (`in_person`, `online`, `hybrid`), ubicación física (`location_address`, `city`) y/o campo `online_url` (visible **únicamente** para usuarios con `registrations.status IN ('confirmed', 'checked_in')` y para el organizador dueño del evento), nombre del organizador, categoría, precio en `S/` (`PEN`), aforo total, cupos disponibles, estado del evento, calificación promedio (V2) y acciones según sesión (inscribirse, cancelar inscripción, agregar/quitar favorito). | Alta | V1 |

### 3.3 Inscripciones, pago simulado y favoritos (V1 — Compromiso)

| ID | Requisito funcional | Prioridad | Versión |
|---|---|---|---|
| **RF-09** | **Inscripción gratuita:** Permitir al usuario autenticado inscribirse a un evento con precio `0` (máximo `1` cupo por usuario y evento), validando en transacción atómica que existan cupos disponibles y que no tenga una inscripción activa previa en ese evento. | Alta | V1 |
| **RF-10** | **Inscripción con pago simulado:** Para eventos con precio `> 0` en `S/` (`PEN`, máximo `1` cupo por usuario y evento), mostrar un flujo de **pago simulado** con resumen del evento, monto total, selección de método ficticio (ej.: "Tarjeta simulada", "Billetera simulada", "Transferencia simulada" `[SUPUESTO]`) y opción explícita para simular pago exitoso o pago rechazado `[SUPUESTO]`. Si resulta exitoso, registrar la inscripción confirmada y el comprobante simulado con código de referencia sin solicitar ni almacenar datos reales de tarjetas. | Alta | V1 |
| **RF-11** | **Mis inscripciones y cancelación:** Mostrar al usuario sus inscripciones clasificadas (próximas, pasadas y canceladas) con estado de pago simulado y permitirle cancelar su inscripción antes de la fecha/hora de inicio del evento, generando reembolso simulado del 100 % si el evento era de pago. | Alta | V1 |
| **RF-12** | **Favoritos:** Permitir a cualquier usuario autenticado guardar y quitar eventos de su lista de favoritos desde las tarjetas o el detalle, y consultar la sección "Mis favoritos". | Alta | V1 |

### 3.4 Gestión de eventos propios y panel del organizador (V1 — Compromiso)

| ID | Requisito funcional | Prioridad | Versión |
|---|---|---|---|
| **RF-13** | **Crear evento:** Permitir a cualquier usuario autenticado crear un evento indicando título, descripción, categoría, fecha/hora de inicio y fin, campo `modality` (`in_person`, `online`, `hybrid`) validado en servidor (`in_person` exige `location_address` y `city`; `online` exige `online_url`; `hybrid` exige las tres: `location_address`, `city` y `online_url`; `online_url` debe iniciar con `http://` o `https://`), coordenadas opcionales para V3, aforo máximo (`>= 1`), precio en `S/` (`PEN`, `>= 0`), portada (`events.cover_image`) elegida de la galería de imágenes preexistentes en `public/assets/img/events/` (guardando solo el nombre de archivo y validando en servidor que exista en esa carpeta, sin rutas ni *path traversal*; sin subida de archivos ni URL externa; imagen por defecto si no se elige) y estado del evento (`draft`, `published`, `cancelled`; estado inicial `draft` o `published`). | Alta | V1 |
| **RF-14** | **Editar evento propio:** Permitir al organizador dueño editar los campos de SU evento (salvo si está en estado `suspended` por el administrador, ver `RN-08`), aplicando las mismas validaciones por `modality`, impidiendo reducir el aforo por debajo del número de inscritos confirmados y manteniendo intacto el monto pagado histórico de inscripciones existentes. | Alta | V1 |
| **RF-15** | **Cancelar o eliminar evento propio:** Permitir al organizador eliminar físicamente SU evento únicamente si tiene `0` inscritos históricos; si tiene `1` o más inscritos, solo permitir cancelación lógica (`cancelled`) con motivo opcional `[SUPUESTO]`. | Alta | V1 |
| **RF-16** | **Panel del organizador — Asistentes:** Proveer una vista privada para el organizador con el listado de sus eventos creados y, por cada evento, la tabla paginada de inscritos (nombre, correo, fecha de inscripción, estado de inscripción, estado de pago simulado, indicador de asistencia en V2) y barra de ocupación (`confirmados / aforo`). | Alta | V1 |
| **RF-17** | **Panel del organizador — Ingresos simulados:** Mostrar métricas financieras simuladas en `S/` (`PEN`) por evento y resumen total del organizador: total de inscritos confirmados, cobros pagados simulados, reembolsos simulados e ingreso neto (`cobros pagados - reembolsos`). | Alta | V1 |

### 3.5 Calificaciones y comentarios (V2 — Compromiso)

| ID | Requisito funcional | Prioridad | Versión |
|---|---|---|---|
| **RF-18** | **Publicar, editar y eliminar reseña:** Permitir al usuario autenticado con inscripción `confirmed` en un evento ya terminado (ver RN-04; exigir check-in QR queda como mejora opcional de V2) asignar una calificación entera de 1 a 5 estrellas y un comentario textual por evento, pudiendo editar o eliminar su propia reseña `[SUPUESTO]`. | Media | V2 |
| **RF-19** | **Visualización de calificaciones y comentarios:** Mostrar el promedio de estrellas, el total de reseñas y la lista cronológica de comentarios en el detalle del evento y en una pestaña dedicada de reseñas dentro del panel del organizador. | Media | V2 |

### 3.6 Chat en tiempo real por short polling y salas (V2 — Compromiso)

| ID | Requisito funcional | Prioridad | Versión |
|---|---|---|---|
| **RF-20** | **Chat general por short polling:** Proveer una sala de chat general para usuarios autenticados que consulte mensajes nuevos automáticamente mediante *short polling* cada 3 a 5 segundos `[SUPUESTO]`. | Media | V2 |
| **RF-21** | **Salas de chat públicas:** Permitir a usuarios autenticados listar, crear libremente y unirse a salas públicas sobre cualquier tema (la creación automática de sala por evento pasa a V3 opcional en `RF-33`). | Media | V2 |
| **RF-22** | **Salas de chat privadas:** Permitir a usuarios autenticados crear salas privadas no listadas en el directorio público, con ingreso exclusivo mediante código de invitación único. | Media | V2 |
| **RF-23** | **Envío e historial incremental de mensajes:** Permitir enviar mensajes de texto (con límite de longitud, ej. 500 caracteres `[SUPUESTO]`) y cargar mensajes nuevos por identificador incremental (`since_id`) más carga de historial anterior paginado. | Media | V2 |

### 3.7 Entrada digital con código QR (V2 — Compromiso)

| ID | Requisito funcional | Prioridad | Versión |
|---|---|---|---|
| **RF-24** | **Generación y visualización de entrada QR:** Generar un token criptográficamente aleatorio y único por cada inscripción confirmada, renderizarlo como código QR en la sección "Mis inscripciones" y permitir su descarga o vista imprimible. | Media | V2 |
| **RF-25** | **Validación de entrada QR:** Permitir al organizador de SU evento validar entradas mediante lectura por cámara web o ingreso manual del código `[SUPUESTO]`, registrando fecha/hora de check-in (`checked_in`) e impidiendo doble uso o validación de entradas canceladas o de otros eventos. | Media | V2 |

### 3.8 Panel de administración y moderación (V3 — Opcional, prioridad #1 de V3)

| ID | Requisito funcional | Prioridad | Versión |
|---|---|---|---|
| **RF-26** | **Resumen global de administración:** Mostrar al administrador (cuya cuenta inicial se siembra en `database/seed.sql`) estadísticas generales de la plataforma (total de usuarios activos/suspendidos, eventos por estado, inscripciones totales e ingresos simulados acumulados). | Baja (Opcional V3 #1) | V3 |
| **RF-27** | **Moderación de eventos:** Permitir al administrador listar y filtrar todos los eventos y suspender o reactivar un evento (registrando motivo de moderación). Un evento suspendido (`suspended`) se oculta del catálogo público, conserva sus inscripciones y pagos simulados sin reembolso automático, no puede ser editado por su dueño y al reactivarlo vuelve a estado `published` (ver `RN-08`). | Baja (Opcional V3 #1) | V3 |
| **RF-28** | **Moderación de usuarios:** Permitir al administrador listar usuarios, consultar su estado y suspender o reactivar cuentas. Al suspender un usuario: no puede iniciar sesión (y sus sesiones activas quedan bloqueadas), sus eventos publicados se ocultan del catálogo público y sus inscripciones y pagos previos se conservan sin reembolso automático (ver `RN-08`). Se impide que el administrador se suspenda a sí mismo `[SUPUESTO]`. | Baja (Opcional V3 #1) | V3 |
| **RF-34** | **Moderación de reseñas:** Permitir al administrador ocultar o volver a mostrar cualquier reseña cambiando `reviews.status` (`visible` / `hidden`). Las reseñas con estado `hidden` se ocultan del detalle del evento y no se incluyen en el promedio de calificación. | Baja (Opcional V3 #1) | V3 |

### 3.9 Exportación CSV, notificaciones, calendario, mapa y sala automática (V3 — Opcional, prioridades #2 a #5)

| ID | Requisito funcional | Prioridad | Versión |
|---|---|---|---|
| **RF-29** | **Vista de calendario:** Mostrar los eventos publicados en una vista mensual/semanal navegable por mes, con acceso directo al detalle de cada evento. | Baja (Opcional V3 #4) | V3 |
| **RF-30** | **Vista de mapa:** Mostrar los eventos `in_person` e `hybrid` con coordenadas registradas en un mapa interactivo mediante Leaflet alojado localmente en `public/assets/vendor/` (sin CDN) con marcador y tarjeta resumen hacia su detalle; los tiles del mapa requieren conexión a internet y, ante fallo o ausencia de conexión, el fallback muestra la lista de eventos. | Baja (Opcional V3 #5) | V3 |
| **RF-31** | **Notificaciones internas (*in-app*):** Generar y mostrar notificaciones exclusivamente dentro de un desplegable en el navbar (sin página propia ni correo real; con contador de no leídas y marcado individual/masivo como leídas) ante eventos clave: confirmación de inscripción, cancelación o edición de fecha/lugar de un evento inscrito y nuevos inscritos para el organizador. | Baja (Opcional V3 #3) | V3 |
| **RF-32** | **Exportar asistentes a CSV:** Permitir al organizador de SU evento descargar un archivo `.csv` (UTF-8 con BOM y protección contra *CSV Injection*) con los datos de los inscritos del evento seleccionado. | Baja (Opcional V3 #2) | V3 |
| **RF-33** | **Sala de chat automática por evento:** Crear automáticamente una sala de chat pública vinculada a cada evento publicado (funcionalidad trasladada desde V2). | Baja (Opcional V3) | V3 |

---

## 4. Requisitos no funcionales

### 4.1 Seguridad
- **RNF-01 (Hashing de contraseñas):** Toda contraseña debe almacenarse usando `password_hash()` (algoritmo por defecto o Argon2id si está disponible en el PHP de XAMPP) y verificarse exclusivamente con `password_verify()`.
- **RNF-02 (Prevención de SQL Injection):** Todas las consultas a MySQL deben ejecutarse mediante PHP **PDO** con sentencias preparadas (`prepare` / `execute`) y `ATTR_EMULATE_PREPARES => false`. Queda prohibido concatenar variables en SQL.
- **RNF-03 (Prevención de XSS):** Toda salida dinámica en HTML o DOM debe escaparse (`htmlspecialchars` en servidor o `textContent` / utilidades de escape en JavaScript). Prohibido insertar texto de usuario con `innerHTML` sin escape o usar estilos en línea.
- **RNF-04 (Protección CSRF):** Toda petición que modifique estado (`POST`, `PUT`, `PATCH`, `DELETE`) debe incluir y validar un token CSRF vinculado a la sesión PHP.
- **RNF-05 (Seguridad de sesión):** Al iniciar sesión exitosamente se debe invocar `session_regenerate_id(true)`. Las cookies de sesión usarán `HttpOnly = true` y `SameSite = Lax`.
- **RNF-06 (Control de acceso y prevención de IDOR):** En cada endpoint protegido el servidor debe verificar sesión válida, estado activo de la cuenta, rol requerido y propiedad del recurso (`organizer_id` o `user_id` coincidente con el usuario en sesión).
- **RNF-07 (Validación en servidor):** Todas las entradas (tipos, longitudes, fechas coherentes, precios `>= 0`, aforos `>= 1`) deben validarse en el servidor sin confiar en validaciones de HTML/JS. Para las imágenes seleccionadas de galería (`events.cover_image` desde `public/assets/img/events/` y avatares opcionales desde `public/assets/img/avatars/`), el servidor debe aceptar únicamente el nombre de archivo simple y validar que exista en la carpeta correspondiente (sin rutas, sin *path traversal* y sin URLs externas). No existe subida de archivos.
- **RNF-08 (Aislamiento de pagos reales):** Ningún formulario, endpoint, log o tabla almacenará ni transmitirá números reales de tarjetas, CVV ni credenciales bancarias.
- **RNF-09 (Exportación CSV segura, V3):** Las celdas exportadas que inicien con `=`, `+`, `-`, `@`, `\t` o `\r` deben neutralizarse con prefijo seguro para evitar *CSV Injection* al abrir en hojas de cálculo.

### 4.2 Usabilidad e interfaz
- **RNF-10 (Idioma único en UI):** El 100 % de textos visibles, etiquetas, botones, mensajes de error y notificaciones al usuario estarán en español claro y consistente.
- **RNF-11 (Estilos y accesibilidad básica):** CSS organizado mediante variables compartidas (`:root`), sin estilos en línea, contraste legible entre texto y fondo, formularios con `<label>` asociados y mensajes claros de carga, error y estado vacío.

### 4.3 Diseño *responsive* y compatibilidad
- **RNF-12 (Responsive):** La interfaz debe adaptarse correctamente a móvil (`>= 360 px`), tablet (`>= 768 px`) y escritorio (`>= 1280 px`) sin desbordamientos horizontales no deseados.
- **RNF-13 (Navegadores soportados):** Compatibilidad verificada en versiones modernas de Google Chrome, Mozilla Firefox y Microsoft Edge.

### 4.4 Rendimiento y compatibilidad en XAMPP local
- **RNF-14 (Tiempos de respuesta):** En entorno XAMPP local, los endpoints estándar del catálogo, detalle e inscripciones deben responder en menos de 500 ms con un volumen de prueba de al menos 500 eventos y 5 000 inscripciones `[SUPUESTO]`.
- **RNF-15 (Base de datos y paginación):** Tablas MySQL con motor `InnoDB`, codificación `utf8mb4_unicode_ci`, llaves foráneas con `ON DELETE` explícito, índices en columnas de búsqueda/filtro y paginación obligatoria en listados.
- **RNF-16 (Eficiencia del *short polling*, V2):** El *short polling* del chat debe usar un intervalo `>= 3 s` `[SUPUESTO]`, consultar solo mensajes nuevos mediante el parámetro `since_id` (`id > since_id`), pausarse automáticamente cuando la pestaña del navegador pierda foco (`document.visibilityState === 'hidden'`) y liberar rápidamente la sesión PHP (`session_write_close()` tras validar autenticación) para evitar bloqueo de peticiones simultáneas en XAMPP durante la demostración (5–10 pestañas/sesiones activas `[SUPUESTO]`).

### 4.5 Mantenibilidad y arquitectura de proyecto
- **RNF-17 (Convenciones del proyecto y librerías locales):** Cumplir la estructura definida en `AGENTS.md` (`public/`, `api/`, `src/`, `database/`, `docs/`), formato JSON unificado `{ "success": bool, "data": ..., "error": { "code": "...", "message": "..." } }` y wrapper centralizado de `fetch` en `assets/js/api.js`. Las librerías de terceros se permiten **solo** como archivos locales en `public/assets/vendor/` (sin CDN), documentando nombre, versión y licencia (V2: librería de QR; V3: Leaflet con fallback a lista de eventos si no hay conexión para tiles).

---

## 5. Historias de usuario y criterios de aceptación

### HU-01 (V1) — Registro, inicio y cierre de sesión
**Como** visitante o usuario, **quiero** registrarme con mi correo y contraseña e iniciar/cerrar sesión, **para** acceder a inscripciones, favoritos y publicación de eventos.
- **CA-01.1:** Dado un visitante en el formulario de registro, cuando envía nombre, correo válido no registrado y contraseña de al menos 8 caracteres `[SUPUESTO]`, entonces se crea la cuenta con contraseña hasheada, se muestra confirmación en español y puede iniciar sesión.
- **CA-01.2:** Dado un correo ya existente, cuando intenta registrarse con ese correo, entonces el servidor responde error controlado en JSON y la interfaz muestra un mensaje claro sin revelar datos de otros usuarios.
- **CA-01.3:** Dado un usuario que inicia sesión con credenciales válidas, cuando el servidor valida `password_verify()`, entonces regenera el ID de sesión (`session_regenerate_id(true)`) y habilita las opciones de usuario autenticado.
- **CA-01.4:** Dado un usuario autenticado que hace clic en "Cerrar sesión", cuando se procesa la petición con token CSRF válido, entonces se destruye la sesión y al intentar acceder a rutas protegidas recibe error de no autenticado.

### HU-02 (V1) — Edición de perfil propio
**Como** usuario autenticado, **quiero** editar mi información personal, avatar de galería y contraseña, **para** mantener mis datos actualizados en la plataforma.
- **CA-02.1:** Dado un usuario autenticado en "Mi perfil", cuando modifica su nombre o datos opcionales y guarda con token CSRF válido, entonces los cambios persisten en MySQL y se reflejan en el encabezado y eventos futuros.
- **CA-02.2:** Dado un usuario que desea cambiar su contraseña, cuando ingresa una contraseña actual incorrecta, entonces el cambio es rechazado y la contraseña anterior permanece vigente.
- **CA-02.3:** Dado un usuario en "Mi perfil", si no elige avatar se muestra el avatar por defecto con sus iniciales; si elige uno de la galería `public/assets/img/avatars/`, el servidor valida que el nombre de archivo exista en esa carpeta (sin rutas ni *path traversal*) y guarda solo el nombre de archivo; no existe subida de archivos ni URL externa.

### HU-03 (V1) — Exploración, búsqueda y filtros del catálogo
**Como** visitante o usuario, **quiero** explorar el catálogo, buscar por palabras clave y filtrar por categoría, fecha, precio y modalidad, **para** encontrar eventos de mi interés.
- **CA-03.1:** Dado un usuario en la página principal, cuando carga el catálogo sin filtros, entonces solo se listan eventos en estado `published` con `end_datetime >= ahora` paginados (excluyendo borradores, cancelados, suspendidos y eventos ya finalizados). Si activa el filtro opcional "Incluir pasados", también se muestran eventos `published` con `end_datetime < ahora`; además, todo evento pasado sigue siendo accesible directamente por su URL y desde "Mis inscripciones".
- **CA-03.2:** Dado un usuario que combina búsqueda por texto, una categoría, filtro de modalidad (`in_person`, `online` o `hybrid`) y filtro "Gratis", cuando aplica filtros, entonces se muestran únicamente los eventos que cumplen todas las condiciones simultáneamente.
- **CA-03.3:** Dado un criterio sin coincidencias, cuando se ejecuta la búsqueda, entonces la interfaz muestra un estado vacío amigable en español y opción para limpiar filtros.

### HU-04 (V1) — Consulta de detalle del evento
**Como** visitante o usuario, **quiero** ver toda la información de un evento, **para** decidir si me inscribo o lo guardo en favoritos.
- **CA-04.1:** Dado un evento publicado, cuando se abre su página de detalle, entonces muestra título, descripción, categoría, organizador, fecha/hora de inicio y fin, `modality` (`in_person`, `online`, `hybrid`), ubicación física (si aplica), precio en `S/` (`PEN`), aforo total y cupos restantes exactos.
- **CA-04.2:** Dado un evento marcado como `draft` o `suspended`, cuando un visitante o usuario ajeno intenta abrir su URL/API, entonces el sistema deniega el acceso (`403`/`404`).
- **CA-04.3:** Dado un evento `online` o `hybrid` con `online_url`, cuando lo consulta un visitante o un usuario sin inscripción activa (`registrations.status` distinto de `confirmed` y `checked_in`), entonces `online_url` permanece oculta; cuando lo consulta un usuario con `registrations.status IN ('confirmed', 'checked_in')` o el organizador dueño del evento, entonces `online_url` es visible.

### HU-05 (V1) — Inscripción a evento gratuito con control de aforo
**Como** usuario autenticado, **quiero** inscribirme a un evento gratuito con cupos disponibles, **para** asegurar mi lugar como asistente.
- **CA-05.1:** Dado un evento gratuito publicado con cupos > 0 y fecha futura, cuando el usuario confirma su inscripción, entonces se registra la inscripción en estado `confirmed` dentro de una transacción y el contador de cupos disponibles disminuye en 1.
- **CA-05.2:** Dado un usuario ya inscrito activamente en ese evento (límite de `1` cupo por usuario y evento), cuando intenta inscribirse nuevamente (incluso enviando peticiones directas al API), entonces el servidor rechaza el duplicado.
- **CA-05.3:** Dado un evento con `0` cupos disponibles (o el último cupo disputado por dos peticiones simultáneas), cuando ambos usuarios intentan inscribirse, entonces exactamente uno obtiene confirmación y el segundo recibe aviso de aforo agotado sin sobrepasar `capacity`.

### HU-06 (V1) — Inscripción a evento de pago simulado
**Como** usuario autenticado, **quiero** inscribirme a un evento de pago mediante un simulador de pago, **para** completar el flujo de compra sin usar dinero ni tarjetas reales.
- **CA-06.1:** Dado un evento con precio `> 0` en `S/` (`PEN`) y cupo disponible, cuando el usuario accede al checkout simulado, entonces visualiza el monto exacto en `S/`, un aviso claro de "Pago simulado de demostración" y métodos ficticios sin campos de tarjeta real.
- **CA-06.2:** Dado un pago simulado con resultado "Exitoso", cuando el servidor confirma la transacción, entonces crea la inscripción `confirmed`, crea el registro de pago simulado `completed` con el monto congelado y emite un comprobante simulado con código de referencia.
- **CA-06.3:** Dado un pago simulado con resultado "Fallido" `[SUPUESTO]`, cuando el usuario lo selecciona para probar error, entonces no se consume cupo del evento, se informa el fallo en español y puede reintentar.

### HU-07 (V1) — Cancelación de inscripción propia y "Mis inscripciones"
**Como** usuario autenticado, **quiero** ver mis inscripciones y cancelar mi asistencia si no podré ir, **para** consultar mi historial y liberar mi cupo.
- **CA-07.1:** Dado un usuario en "Mis inscripciones", cuando consulta la sección, entonces ve sus eventos inscritos con fecha, estado de inscripción y referencia de pago simulado si aplica.
- **CA-07.2:** Dado una inscripción confirmada de un evento que aún no inicia, cuando el usuario cancela su inscripción, entonces su estado pasa a cancelada, el cupo disponible del evento aumenta en 1 y, si fue evento de pago, se registra un reembolso simulado del 100 % según RN-06.

### HU-08 (V1) — Gestión de eventos favoritos
**Como** usuario autenticado, **quiero** guardar y quitar eventos de favoritos, **para** revisarlos más tarde rápidamente.
- **CA-08.1:** Dado un usuario autenticado, cuando marca un evento como favorito, entonces se guarda la relación en base de datos y persiste al recargar la página; si vuelve a hacer clic, se elimina de favoritos.
- **CA-08.2:** Dado un visitante no autenticado que pulsa el botón de favorito, cuando realiza la acción, entonces es redirigido o invitado a iniciar sesión.

### HU-09 (V1) — CRUD de eventos propios
**Como** usuario autenticado (organizador de SU evento), **quiero** crear, editar, cancelar o eliminar mis eventos, **para** publicar actividades y administrar su ciclo de vida.
- **CA-09.1:** Dado un usuario autenticado que completa el formulario de creación con fecha de fin posterior a la de inicio, `modality` (`in_person`, `online`, `hybrid`) validada en servidor (`in_person` exige `location_address` y `city`; `online` exige `online_url`; `hybrid` exige `location_address`, `city` y `online_url`; `online_url` debe iniciar con `http://` o `https://`), estado (`draft` o `published`), aforo `>= 1`, precio en `S/` (`>= 0`) y selección opcional de portada desde la galería `public/assets/img/events/` (validada contra la carpeta sin *path traversal*, guardando solo el nombre de archivo en `events.cover_image` o usando imagen por defecto si no elige; sin subida de archivos ni URL externa), cuando guarda, entonces el evento queda asociado a su `organizer_id`.
- **CA-09.2:** Dado un evento propio con 10 inscritos confirmados, cuando su organizador intenta reducir el aforo a 8, entonces el servidor rechaza la edición explicando que el aforo no puede ser menor que los inscritos confirmados.
- **CA-09.3:** Dado un evento con `0` inscritos, cuando su organizador lo elimina, entonces se elimina; pero si tiene `>= 1` inscrito, el sistema impide el borrado físico y ofrece únicamente cancelarlo (`cancelled`), actualizando las inscripciones afectadas según RN-02.
- **CA-09.4:** Dado un usuario B que intenta editar, cancelar o eliminar un evento creado por el usuario A mediante llamada directa al API, entonces el servidor retorna HTTP `403 Forbidden`.

### HU-10 (V1) — Panel del organizador (asistentes e ingresos simulados)
**Como** organizador de SU evento, **quiero** ver la lista de asistentes y los ingresos simulados de mis eventos, **para** controlar la asistencia y el rendimiento económico simulado.
- **CA-10.1:** Dado un organizador en su panel, cuando selecciona uno de sus eventos, entonces visualiza la tabla paginada de inscritos, cupos ocupados vs. totales y cifras en `S/` (`PEN`): cobros pagados simulados, reembolsos simulados e ingreso neto (`cobros pagados - reembolsos`).
- **CA-10.2:** Dado un usuario que solicita el endpoint de asistentes o ingresos de un evento ajeno, entonces el servidor responde `403 Forbidden` y no filtra correos ni métricas.

### HU-11 (V2) — Calificaciones y comentarios de asistentes
**Como** asistente que participó en un evento, **quiero** calificarlo del 1 al 5 y dejar un comentario, **para** compartir mi experiencia con otros usuarios.
- **CA-11.1:** Dado un usuario con inscripción `confirmed` en un evento ya terminado (`now >= end_datetime`, según RN-04), cuando envía puntuación (1–5) y comentario, entonces la reseña se publica, se escapa contra XSS y recalcula el promedio del evento.
- **CA-11.2:** Dado el organizador del evento o un usuario que no estuvo inscrito (o cuyo evento no cumple RN-04), cuando intenta enviar una calificación, entonces el servidor rechaza la operación (`403`).

### HU-12 (V2) — Chat general y salas públicas con short polling
**Como** usuario autenticado, **quiero** conversar en el chat general y en salas públicas actualizadas automáticamente, **para** interactuar en casi tiempo real con otros participantes.
- **CA-12.1:** Dado dos usuarios conectados en la misma sala pública o en el chat general, cuando el usuario A envía un mensaje, entonces el usuario B lo recibe automáticamente en el siguiente ciclo de *short polling* sin recargar la página.
- **CA-12.2:** Dado un usuario cuya pestaña está en segundo plano (`hidden`), cuando transcurre el tiempo, entonces el cliente pausa el *polling* y lo reanuda al volver a enfocar la pestaña.

### HU-13 (V2) — Salas de chat privadas con acceso por código de invitación
**Como** usuario autenticado, **quiero** crear salas privadas y compartir un código de invitación, **para** coordinar conversaciones solo con personas autorizadas.
- **CA-13.1:** Dado una sala privada creada por el usuario A, cuando el usuario B consulta la lista pública de salas, entonces la sala privada **no** aparece en el directorio público.
- **CA-13.2:** Dado un usuario C que no es miembro de la sala privada, cuando intenta leer mensajes o enviar un mensaje al endpoint de la sala, entonces el servidor responde `403 Forbidden`.
- **CA-13.3:** Dado un usuario B que ingresa el código de invitación válido de la sala privada, cuando se registra su membresía, entonces accede al historial y puede enviar mensajes.

### HU-14 (V2) — Entrada digital con QR y validación por el organizador
**Como** asistente y como organizador de SU evento, **quiero** obtener un QR por mi inscripción y validarlo en el acceso, **para** agilizar el control de entrada y evitar duplicados.
- **CA-14.1:** Dado una inscripción confirmada en V2, cuando el asistente abre su entrada digital, entonces ve un código QR único asociado a su inscripción y su código alfanumérico de respaldo.
- **CA-14.2:** Dado el organizador en el validador QR de SU evento, cuando escanea o ingresa un código válido por primera vez, entonces marca la inscripción como `checked_in` y muestra confirmación visual verde; si se vuelve a escanear, muestra alerta de entrada ya utilizada.
- **CA-14.3:** Dado un organizador intentando validar un QR perteneciente al evento de otro organizador, entonces el sistema rechaza la validación (`403`).

### HU-15 (V3 — Opcional, prioridad #1) — Panel de administración y moderación
**Como** administrador, **quiero** revisar métricas globales y moderar eventos, usuarios o reseñas problemáticas, **para** mantener segura y ordenada la plataforma.
- **CA-15.1:** Dado un usuario con rol `user` que intenta acceder al panel o endpoints `/api/admin/*`, entonces recibe `403 Forbidden`.
- **CA-15.2:** Dado un administrador que suspende un evento (`status = 'suspended'`) con motivo registrado, cuando se aplica la suspensión, entonces el evento desaparece del catálogo público, conserva todas sus inscripciones y pagos simulados previos sin reembolso automático y su organizador dueño no puede editarlo; cuando el administrador lo reactiva, el evento vuelve al estado `published`.
- **CA-15.3:** Dado un administrador que suspende a un usuario, cuando el cambio se aplica, entonces el usuario no puede iniciar sesión (y cualquier sesión previa queda bloqueada), sus eventos se ocultan del catálogo público y sus inscripciones y pagos simulados previos se conservan sin reembolso automático.
- **CA-15.4:** Dado un administrador que cambia `reviews.status` a `hidden` en una reseña, cuando un usuario consulta el detalle del evento, entonces la reseña ocultada no se muestra ni entra en el cálculo del promedio; si el administrador la cambia nuevamente a `visible`, vuelve a mostrarse y promediarse.

### HU-16 (V3 — Opcional, prioridades #2 a #5) — Calendario, mapa, notificaciones y exportar CSV
**Como** usuario u organizador, **quiero** ver eventos en calendario y mapa, recibir notificaciones internas y exportar asistentes a CSV, **para** planificar y gestionar mejor la asistencia.
- **CA-16.1:** Dado un usuario en la vista de calendario, cuando cambia de mes, entonces ve los eventos publicados ubicados en sus fechas correspondientes y puede navegar a su detalle.
- **CA-16.2:** Dado un evento presencial con latitud/longitud, cuando un usuario abre la vista de mapa, entonces aparece su marcador interactivo con enlace al detalle.
- **CA-16.3:** Dado un organizador en SU evento, cuando pulsa "Exportar asistentes (CSV)", entonces descarga un `.csv` UTF-8 con los asistentes donde ningún campo puede ejecutarse como fórmula en Excel/Calc.

---

## 6. Reglas de negocio

### RN-01 — Control de aforo y concurrencia en inscripciones
1. Todo evento debe tener `capacity >= 1` (entero positivo).
2. `cupos_disponibles = capacity - COUNT(inscripciones con estado IN ('confirmed', 'checked_in'))`.
3. La reserva de cupo debe ejecutarse dentro de una **transacción InnoDB** bloqueando la fila del evento (`SELECT ... FOR UPDATE`) antes de insertar la inscripción, garantizando que nunca se exceda `capacity`.
4. Cada usuario puede tener como máximo **1 cupo (1 inscripción activa)** por evento (si canceló previamente y vuelve a inscribirse antes del cierre, puede reactivarse o crear un nuevo registro respetando restricción de unicidad activa).
5. `[SUPUESTO]` El organizador **no** puede inscribirse a su propio evento.
6. `[SUPUESTO]` No se permiten nuevas inscripciones si el evento está en estado `draft`, `cancelled`, `suspended`, si ya alcanzó `capacity`, o si su fecha de inicio ya pasó (o finalizó, según ventana de inscripción).

### RN-02 — Cancelación y edición de eventos con inscritos
1. **Eliminación vs. cancelación:** Si un evento tiene `0` registros de inscripción asociados, su organizador puede eliminarlo físicamente (o archivarlo). Si tiene `>= 1` inscripción asociada (histórica o activa), **está prohibida la eliminación física**; solo procede la **cancelación lógica** (`status = 'cancelled'`).
2. **Efecto sobre inscritos al cancelar el evento:** Todas las inscripciones activas pasan automáticamente a estado `cancelled_by_organizer`, los códigos QR asociados quedan invalidados y, en eventos de pago simulado, los pagos en estado `completed` pasan automáticamente a `refunded` (reembolso simulado) `[SUPUESTO]`. En V3 se genera una notificación *in-app* para cada afectado.
3. **Edición con inscritos:** Si el evento ya tiene inscritos confirmados, el organizador no puede reducir `capacity` por debajo del conteo de inscritos activos, ni cambiar un evento ya pagado alterando retroactivamente el `amount_paid` registrado de quienes ya se inscribieron `[SUPUESTO]`.

### RN-03 — Cálculo de ingresos (pagos simulados)
1. Toda la plataforma opera exclusivamente en moneda **Soles peruanos `S/` (`PEN`)**.
2. Al confirmarse una inscripción de pago simulado, el monto vigente del evento en ese instante se congela en la inscripción/pago (`amount_paid`).
3. Fórmulas del panel del organizador (solo con datos simulados):
   - `Cobros pagados` = suma de `amount_paid` de pagos simulados completados (incluyendo los que luego pasaron a `refunded` para reflejar el total cobrado histórico).
   - `Reembolsos simulados` = suma de `amount_paid` de pagos en estado `refunded` (100 % cuando el asistente cancela antes del inicio del evento o el organizador cancela el evento).
   - `Ingreso neto del organizador` = `Cobros pagados - Reembolsos simulados`.
4. `[SUPUESTO]` La comisión de plataforma es `0 %` (no se descuentan comisiones ficticias salvo que se indique lo contrario).
5. Eventos gratuitos (`price = 0`) no generan registros de pago ni suman ingresos.

### RN-04 — Elegibilidad para calificar y comentar (V2)
1. Puede calificar y comentar todo usuario autenticado cuya inscripción en el evento tenga estado `confirmed` (incluye `checked_in` si se usa QR) **y** el evento ya haya terminado (`now >= end_datetime`). Exigir check-in por QR (`checked_in`) para poder calificar queda como **mejora opcional de V2**.
2. `[SUPUESTO]` El organizador tiene **prohibido** calificar o dejar reseña en su propio evento; tampoco se permiten nuevas reseñas en eventos `cancelled` o `suspended`.
3. `[SUPUESTO]` Se permite máximo **1 calificación (entero de 1 a 5)** y 1 comentario por usuario y evento, con opción de que el autor edite o elimine su propia reseña.
4. En V3 opcional, únicamente las reseñas con `reviews.status = 'visible'` se muestran en el detalle del evento y participan en el promedio; las marcadas como `hidden` por el administrador permanecen ocultas y excluidas del cálculo.

### RN-05 — Privacidad y control de acceso en salas de chat (V2)
1. `[SUPUESTO]` El chat general y las salas públicas requieren sesión iniciada (los visitantes no autenticados no leen ni escriben mensajes).
2. Las **salas públicas** aparecen en el directorio de salas, son creadas libremente por cualquier usuario autenticado y cualquiera autenticado puede unirse y participar. La sala automática por evento pasa a V3 opcional (`RF-33`).
3. Las **salas privadas** quedan excluidas del directorio público de salas; su acceso se otorga **únicamente mediante código de invitación válido** y se valida en el servidor en cada petición (`GET` de mensajes y `POST` de envío) verificando que el usuario autenticado figure como miembro autorizado (creador o usuario que ingresó con el código).
4. Todo acceso no autorizado a una sala privada devuelve `403 Forbidden` sin revelar existencia ni mensajes de la sala.
5. `[SUPUESTO]` El creador de una sala privada puede regenerar/revocar su código de invitación o expulsar miembros de la sala.

### RN-06 — Cancelación por parte del asistente y validez del QR
1. Un asistente puede cancelar su inscripción únicamente antes de la fecha/hora de inicio del evento (`now < start_datetime`).
2. Al cancelar el asistente antes del inicio: se libera 1 cupo de inmediato, su QR pasa a estado inválido y, si hubo pago simulado, el estado del pago cambia a `refunded` con **reembolso simulado del 100 %**.
3. En V2, el código QR es de **un solo uso**: al validarse cambia la inscripción a `checked_in` con marca de tiempo, y solo el organizador propietario del evento puede ejecutar la validación.

### RN-07 — Estados de evento, modalidad (`modality`), `online_url` e imágenes de galería
1. **Estados de evento:** Los eventos utilizan los estados base `draft`, `published` y `cancelled`; en V3 opcional, la moderación administrativa puede suspender eventos (`suspended`) y reactivarlos devolviéndolos a `published` (ver `RN-08`).
2. **Modalidad (`modality`) y `online_url`:** Todo evento define el campo `modality` con valores `in_person`, `online` o `hybrid`. En servidor, `in_person` exige `location_address` y `city`; `online` exige `online_url`; y `hybrid` exige `location_address`, `city` y `online_url`. Toda `online_url` debe iniciar con `http://` o `https://` y es visible únicamente para usuarios con `registrations.status IN ('confirmed', 'checked_in')` y para el organizador dueño del evento.
3. **Imágenes de galería y avatar (sin subida de archivos):** Las imágenes de portada de eventos se eligen de una galería de imágenes preexistentes en `public/assets/img/events/`, guardando únicamente el nombre de archivo en `events.cover_image`. El servidor valida que el nombre exista en esa carpeta (sin rutas, sin *path traversal* y sin URL externa); si no se elige imagen, se muestra una imagen por defecto. Para el perfil se muestra un avatar con iniciales por defecto y, opcionalmente, el usuario puede elegir un archivo de la galería preexistente `public/assets/img/avatars/` bajo la misma validación. No hay subida de archivos.

### RN-08 — Efectos de la suspensión de usuarios y eventos (V3)
**Suspensión de usuario (`RF-28`):**
1. Un usuario suspendido por el administrador no puede iniciar sesión y cualquier sesión activa previa queda bloqueada en el servidor.
2. Todos los eventos pertenecientes al usuario suspendido se ocultan automáticamente del catálogo público mientras dure la suspensión.
3. Las inscripciones y pagos simulados previos del usuario suspendido se conservan en base de datos **sin reembolso automático**.

**Suspensión de evento (`RF-27`):**
1. Un evento suspendido por el administrador (`status = 'suspended'`) se oculta automáticamente del catálogo público.
2. Sus inscripciones y pagos simulados previos se conservan íntegros **sin reembolso automático**.
3. El organizador dueño no puede editar el evento mientras permanezca en estado `suspended`.
4. El administrador puede reactivar el evento suspendido, momento en el que vuelve a estado `published`.

---

## 7. Fuera de alcance

Quedan explícitamente **fuera de alcance** para las versiones V1, V2 y V3 de este proyecto:

1. **Pagos reales:** Integración con pasarelas reales (Stripe, PayPal, MercadoPago, Culqi, Niubiz, Yape/Plin reales), cobros reales, captura de tarjetas/CVV o facturación electrónica SUNAT/fiscal.
2. **Comunicación en tiempo real persistente por sockets:** WebSockets, Server-Sent Events (SSE), Node.js, Redis o servicios push externos (el chat en V2 usa exclusivamente *short polling* sobre PHP/MySQL).
3. **Frameworks y librerías pesadas prohibidas:** Frameworks backend/frontend (Laravel, Symfony, React, Vue, Angular, Bootstrap completo si no se aprueba, ORMs como Doctrine/Eloquent).
4. **Correos electrónicos reales y mensajería externa:** Envío de emails reales por SMTP/SendGrid (confirmaciones, recuperación de contraseña por email), SMS o notificaciones push nativas del navegador/móvil (las notificaciones de V3 son únicamente *in-app*).
5. **Autenticación federada y avanzada:** Login con Google/Facebook/GitHub (OAuth2), autenticación en dos factores (2FA).
6. **Aplicaciones móviles nativas o modo offline:** Apps Android/iOS o sincronización offline tipo PWA.
7. **Comercio avanzado de entradas:** Múltiples tipos de entrada por evento (VIP/General), compra de múltiples cupos en una sola orden, códigos promocionales/descuentos o lista de espera automática.
8. **Despliegue en nube pública / producción:** Configuración de servidores cloud, Docker, CI/CD productivo o dominio público (el proyecto corre y se demuestra en XAMPP local).
9. **Streaming de video integrado:** Transmisión en vivo alojada dentro de la plataforma (los eventos `online` e `hybrid` solo muestran su `online_url` externa a inscritos confirmados).
10. **Subida de archivos e imágenes por URL externa:** No existe subida de archivos al servidor (incluidas validaciones de tipo MIME real, límite de 2 MB o renombrado de archivos cargados) ni carga de imágenes por URL externa; `events.cover_image` y los avatares opcionales se eligen únicamente de galerías preexistentes (`public/assets/img/events/` y `public/assets/img/avatars/`).

---

## 8. Riesgos y supuestos

### 8.1 Riesgos del proyecto

| ID | Riesgo | Probabilidad | Impacto | Mitigación |
|---|---|---|---|---|
| **R-01** | **Sobrecarga de alcance (V1+V2 compromiso + V3 opcional) para equipo de 2** sin fecha de entrega fija, pero con esfuerzo acotado | Alta | Alto | Asegurar el cierre completo, seguro y probado del compromiso **V1 (MVP) + V2** primero; abordar **V3** por prioridad (`admin`, `CSV`, `notificaciones in-app`, `calendario`, `mapa`) hasta donde alcance. |
| **R-02** | **Saturación de Apache/PHP en XAMPP por *short polling*** durante la demo multi-pestaña | Media | Alto | Usar intervalo `>= 3 s`, consultar solo `id > since_id` (parámetro `since_id`), llamar `session_write_close()` tras autenticar en PHP y pausar el polling con `visibilitychange`. |
| **R-03** | **Condición de carrera en control de aforo** (sobreventa de cupos) | Media | Alto | Usar transacciones InnoDB con `SELECT ... FOR UPDATE` sobre la fila del evento y clave única de inscripción activa por `(event_id, user_id)`. |
| **R-04** | **Vulnerabilidades de seguridad** (SQLi, XSS, CSRF, IDOR, CSV Injection) | Media | Alto | Estandarizar helper PDO, helper CSRF, helper de respuesta JSON, escape estricto en JS/PHP, validación de propiedad en cada endpoint y sanitización de celdas CSV. |
| **R-05** | **Conflictos de integración entre los 2 desarrolladores** | Media | Medio | Congelar contratos de base de datos (`schema.sql`) y API (`/docs`) antes de programar; usar ramas Git por funcionalidad y revisar PRs mutuamente. |
| **R-06** | **Dependencia de internet durante el video demo y uso de librerías externas** | Media | Medio | Las librerías de terceros se permiten **solo** como archivos locales en `public/assets/vendor/` (sin CDN), documentando nombre, versión y licencia (V2: librería de QR; V3: Leaflet). Los tiles del mapa de Leaflet requieren internet; ante falta de conexión, aplicar fallback mostrando la lista de eventos. |

### 8.2 Consolidado de supuestos activos `[SUPUESTO]`

> **Nota v1.1 / v1.3:** En v1.1 se retiraron `SUP-01`, `SUP-06` y `SUP-13`, y en v1.3 se promovieron a reglas firmes `SUP-07` (`RF-27`/`RN-08`) y `SUP-12` (`RF-30`/`RNF-17`/`R-06`). En los restantes se conservan únicamente los puntos secundarios aún no confirmados.

1. **`[SUPUESTO]` SUP-02 (Comisión de plataforma):** La comisión simulada de la plataforma es `0 %` (la moneda `S/` PEN y la fórmula de ingreso neto ya son reglas firmes).
2. **`[SUPUESTO]` SUP-03 (Exclusión del organizador):** El organizador no puede inscribirse ni calificar su propio evento (el límite de 1 cupo por usuario y evento ya es regla firme).
3. **`[SUPUESTO]` SUP-04 (Política de contraseña):** La contraseña mínima para registro/cambio es de 8 caracteres.
4. **`[SUPUESTO]` SUP-05 (Lista de categorías):** El catálogo maneja categorías predefinidas en tabla maestra (la modalidad `in_person`/`online`/`hybrid` y `online_url` ya son reglas firmes).
5. **`[SUPUESTO]` SUP-08 (Simulación de fallo y reembolso por organizador):** El checkout simulado permite probar éxito y fallo; si el organizador cancela un evento, los pagos completados pasan a `refunded` (el reembolso del 100 % por cancelación del asistente ya es regla firme).
6. **`[SUPUESTO]` SUP-09 (Edición/eliminación de reseñas en V2):** Se permite 1 reseña editable/eliminable por su autor y evento (la elegibilidad `confirmed` + evento terminado ya es regla firme).
7. **`[SUPUESTO]` SUP-10 (Parámetros de chat y short polling en V2):** Chat general y salas solo para usuarios autenticados; intervalo de polling de 3–5 s; mensajes hasta 500 caracteres; el creador puede regenerar código o retirar miembros en salas privadas (salas públicas libres y privadas por código ya son reglas firmes).
8. **`[SUPUESTO]` SUP-11 (Validación QR en V2):** El validador QR permite cámara web o ingreso manual de código alfanumérico, y solo lo opera el organizador dueño del evento.
9. **`[SUPUESTO]` SUP-14 (Métricas de rendimiento en XAMPP):** Se toma como línea base de prueba local 500 eventos, 5 000 inscripciones, paginación de 12 tarjetas y 5–10 sesiones concurrentes de chat para demostración.

---

## 9. Preguntas abiertas para el usuario

Las preguntas **PA-01 a PA-10** quedaron cerradas e incorporadas en el documento (ver sección 10). **No quedan preguntas abiertas bloqueantes pendientes:**
- **PA-10 (Plazo y corte de versiones — cerrada):** No hay fecha de entrega fija. **V1** y **V2** constituyen el **compromiso**, y **V3** se desarrolla **por prioridad hasta donde alcance** (`admin`, `CSV`, `notificaciones in-app`, `calendario`, `mapa`).

---

## 10. Registro de cambios

### Versión 1.3 (2026-12-12) — Cierre de reglas de suspensión de eventos, catálogo, modalidades, librerías y UI
- **Suspensión de eventos como regla firme (`RF-27`, `RF-14`, `CA-15.2`, `RN-07.1`, `RN-08`):** Un evento suspendido (`suspended`) por el administrador se oculta del catálogo público, conserva sus inscripciones y pagos simulados sin reembolso automático, no puede ser editado por su dueño y al reactivarlo vuelve a estado `published`. Retirado `[SUPUESTO]` de `RF-27` y retirado `SUP-07`.
- **Visibilidad ampliada de `online_url` (`1.3`, `RF-08`, `CA-04.3`, `RN-07.2`):** `online_url` es visible para `registrations.status IN ('confirmed', 'checked_in')` y para el organizador dueño del evento.
- **Vigencia por defecto en catálogo (`RF-05`, `RF-07`, `CA-03.1`):** El catálogo muestra por defecto solo eventos `published` con `end_datetime >= ahora`, incorporando un filtro opcional "Incluir pasados"; los eventos pasados siguen siendo accesibles directamente por su URL y desde "Mis inscripciones".
- **Alcance de búsqueda de texto (`RF-07`):** Explicitado que la búsqueda cubre `title`, `description`, `city` y `location_address`.
- **Validación por modalidad en servidor (`RF-13`, `RF-14`, `CA-09.1`, `RN-07.2`):** `in_person` exige `location_address` y `city`; `online` exige `online_url`; `hybrid` exige las tres; y `online_url` debe iniciar con `http://` o `https://`.
- **Librerías de terceros locales (`RNF-17`, `RF-30`, `R-06`):** Permitidas únicamente como archivos locales en `public/assets/vendor/` (sin CDN), documentando nombre, versión y licencia (V2: librería de QR; V3: Leaflet con tiles que requieren internet y fallback a lista de eventos). Retirado `[SUPUESTO]` de `RF-30` y retirado `SUP-12`.
- **Ubicación de reseñas y notificaciones en UI (`1.3`, `RF-19`, `RF-31`):** Reseñas mostradas en una pestaña dedicada del panel del organizador (`RF-19`); notificaciones V3 mostradas en un desplegable del navbar sin página propia (`RF-31`).

### Versión 1.2 (2026-12-12) — Galería de imágenes sin subida de archivos, cierre de PA-10 y ajustes V1–V3
- **PA-04 reemplazada (Imágenes de galería sin subida de archivos):** Eliminada la subida de archivos y las validaciones de MIME/2 MB (movidas a Sección 7 *Fuera de alcance*). Las portadas (`events.cover_image`) se eligen de la galería `public/assets/img/events/` guardando solo el nombre de archivo validado contra la carpeta (sin rutas ni *path traversal*), sin URL externa y con imagen por defecto. El avatar usa iniciales por defecto y selección opcional desde `public/assets/img/avatars/` (`1.3`, `RF-04`, `RF-13`, `RNF-07`, `HU-02`, `CA-02.3`, `HU-09`, `CA-09.1`, `RN-07`, Sección 7).
- **PA-10 cerrada:** Sin fecha de entrega fija; **V1** y **V2** son compromiso y **V3** se ejecuta por prioridad hasta donde alcance (`1.3`, `R-01`, Sección 9).
- **Parámetro incremental del chat unificado:** Reemplazados `after_id` y `last_id` por `since_id` en todo el documento (`1.3`, `RF-23`, `RNF-16`, `R-02`).
- **Filtro de modalidad en `RF-07`:** Explicitado que el filtro de modalidad cubre `in_person`, `online` y `hybrid` (`RF-07`, `CA-03.2`).
- **Unificación de `online_url`:** Estandarizado el nombre `online_url` para el enlace de eventos virtuales/híbridos (`RN-07`, Sección 7).
- **Moderación de reseñas (nuevo `RF-34`, V3):** El administrador puede ocultar o mostrar reseñas mediante `reviews.status` (`visible`/`hidden`); las ocultas no se muestran ni entran en el promedio (`1.3`, matriz `2.2`, `RF-34`, `HU-15`, `CA-15.4`, `RN-04`).
- **Permisos de dueño del administrador:** Explicitado en `2.1` y matriz `2.2` que el administrador conserva permisos y restricciones de dueño sobre los eventos donde `events.organizer_id` es él.
- **Usuario suspendido como regla firme (`RF-28`, `RN-08`, `CA-15.3`):** Fijado que el usuario suspendido no puede iniciar sesión (y se bloquean sesiones activas), sus eventos se ocultan del catálogo y sus inscripciones y pagos previos se conservan sin reembolso automático. *(Nota de trazabilidad: en este documento la moderación de usuarios es `RF-28`, mientras `RF-27` corresponde a moderación de eventos).*
- **Actualización paralela en `AGENTS.md`:** Corregida la ruta API a `` `/api/<resource>/<action>.php` `` y añadida la regla de galería de imágenes sin subida de archivos.

### Versión 1.1 (2026-12-12) — Cierre de decisiones PA-01 a PA-09 y priorización de versiones
- **Alcance y prioridades (Sección 1.3, 3, 5, 8.1):** Se marcaron **V1** y **V2** como **compromiso**, y **V3** como **opcional por prioridad** en este orden: 1) Panel de administración (`RF-26`–`RF-28`), 2) Exportar asistentes a CSV (`RF-32`), 3) Notificaciones *in-app* (`RF-31`), 4) Calendario (`RF-29`), 5) Mapa (`RF-30`). Además se trasladó la sala automática por evento a V3 (`RF-33`).
- **PA-01 (Moneda, reembolsos e ingreso neto):** Fijada moneda `S/` (`PEN`), reembolso simulado del 100 % cuando el asistente cancela antes del inicio del evento, e `ingreso neto = cobros pagados - reembolsos` (`RF-10`, `RF-11`, `RF-17`, `HU-06`, `HU-07`, `HU-10`, `RN-03`, `RN-06`).
- **PA-02 (Límite por usuario):** Confirmado máximo `1` cupo por usuario y evento (`RF-09`, `RF-10`, `HU-05`, `RN-01`, sección 7).
- **PA-03 (Estados de evento):** Fijados estados `draft`, `published`, `cancelled` (`RF-13`, `HU-09`, `RN-07`).
- **PA-04 (Imágenes locales y avatar):** Fijada subida local únicamente (`JPG`/`PNG`/`WEBP`, máx. `2 MB`, validación de MIME real y renombrado de archivo), prohibición de URL externa y avatar por defecto con iniciales (`RF-04`, `RF-13`, `RNF-07`, `HU-02`, `HU-09`, `RN-07`, sección 7).
- **PA-05 (Modalidad y enlace virtual):** Definido campo `modality` (`in_person`, `online`, `hybrid`) y visibilidad de `online_url` exclusivamente para inscritos `confirmed` y organizador dueño (`RF-07`, `RF-08`, `RF-13`, `HU-04`, `HU-09`, `RN-07`).
- **PA-06 (Elegibilidad para calificar):** Definido que califica quien tiene inscripción `confirmed` en evento ya terminado; exigir check-in QR queda como mejora opcional de V2 (`RF-18`, `HU-11`, `RN-04`).
- **PA-07 (Salas de chat):** Salas públicas creadas libremente por cualquier usuario autenticado; salas privadas solo mediante código de invitación; sala automática por evento movida a V3 (`RF-21`, `RF-22`, `RF-33`, `HU-13`, `RN-05`, matriz 2.2).
- **PA-08 (Administrador):** Cuenta admin sembrada en `database/seed.sql` y habilitada para usar funciones normales de usuario (`2.1`, matriz 2.2, `RF-26`).
- **PA-09 (Sin correo real):** Confirmada ausencia de correo real, sin recuperación de contraseña por email y notificaciones únicamente *in-app* en V3 (`RF-31`, sección 7).
- **Limpieza de `[SUPUESTO]`:** Retiradas las etiquetas `[SUPUESTO]` en todos los puntos cerrados (retirados `SUP-01`, `SUP-06` y `SUP-13` y acotados `SUP-02`, `SUP-03`, `SUP-05`, `SUP-07`, `SUP-08`, `SUP-09`, `SUP-10`).
- **Pendiente:** Mantenida únicamente **PA-10** (fecha límite de entrega) como pregunta abierta en la sección 9.
