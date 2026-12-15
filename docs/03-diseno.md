# Documento de Diseño UI/UX — Plataforma Web de Eventos

**Proyecto:** Plataforma web de eventos de cualquier categoría (XAMPP local — equipo de 2 desarrolladores)  
**Versión del documento:** 1.2  
**Fecha:** 2026-12-14  
**Cambios v1.2:** Capa de pulido visual (degradados decorativos y animaciones CSS, §1.1 y §3.7), hojas de estilo por página y `layout.css` (§11), panel lateral decorativo en login/registro (§5.3), apariencia Claro/Oscuro (§3.8).  
**Fuentes de verdad:** `AGENTS.md`, `docs/01-requisitos.md` (v1.3), `docs/02-arquitectura.md` (v1.5) y `database/schema.sql`  
**Restricción técnica:** HTML5, CSS3 (variables `:root`, sin estilos en línea, sin frameworks), JavaScript vanilla (`fetch`) y PHP 8 en XAMPP local sin CDN; V1 sin librerías de terceros; V2 y V3 solo librerías locales en `public/assets/vendor/` (QR en V2; Leaflet en V3 con fallback a lista de eventos sin internet).

---

## 1. Dirección visual y contraste WCAG AA

### 1.1 Tono de marca

La plataforma alberga eventos de cualquier categoría (tecnología, música, deportes, educación, arte y cultura, gastronomía, negocios y otros), por lo que la identidad visual debe ser **neutra en sus superficies** para que destaquen las fotografías de portada y **enérgica en sus acentos** para guiar las acciones clave (descubrir, inscribirse, crear evento, validar entrada y conversar).

Principios visuales:
- **Claridad multicategoría:** Fondo general claro ligeramente tintado (`#F8FAFC`) y tarjetas blancas (`#FFFFFF`) con bordes sutiles que ordenan información densa (fecha, modalidad, precio `S/`, cupos).
- **Jerarquía de acciones:** Un solo color primario (índigo) para acciones principales (`Inscribirme`, `Publicar evento`, `Guardar`), un acento coral reservado para destaques de energía/urgencia (`Gratis`, últimas plazas, insignias destacadas) y colores semánticos estrictos para estados. Desde v1.2 el primario y el acento pueden aplicarse como **degradado decorativo** que siempre parte del token (`--color-primary` → violeta, `--color-accent` → `--color-accent-hover`) en banners de cabecera, botones principales y franjas de tarjeta; las reglas están en §3.7. Los colores semánticos de estado (éxito, error, advertencia, info) nunca se usan en degradado.
- **Movimiento con propósito:** Animaciones CSS breves (entrada suave de bloques, elevación al pasar el mouse, aparición de modales y menús) que orientan sin distraer; todas se desactivan con `prefers-reduced-motion` (§10.2).
- **Legibilidad inmediata:** Tipografía del sistema nítida, espaciado generoso y separación clara entre bloques funcionales y formularios.

### 1.2 Propuestas de paleta de color

#### Propuesta A (Elegida): "Pulso Índigo & Coral"

| Rol | Color | Hex | Intención |
|---|---|---|---|
| Primario | Índigo vibrante | `#4338CA` | Botones principales, enlaces activos, foco, pestaña activa |
| Primario hover | Índigo profundo | `#3730A3` | Estado `:hover` / `:active` del botón primario |
| Primario suave | Lavanda pálida | `#EEF2FF` | Fondo de etiquetas seleccionadas y avisos informativos de marca |
| Acento energético | Coral terracota | `#C2410C` | Acento de marca, insignia de pocos cupos, destaques |
| Acento hover | Terracota oscuro | `#9A3412` | Estado `:hover` en botones/enlaces de acento |
| Acento suave | Durazno muy claro | `#FFF7ED` | Fondo de avisos de demostración o alerta leve de marca |
| Fondo de página | Gris pizarra claro | `#F8FAFC` | Fondo base de todas las vistas |
| Superficie principal | Blanco puro | `#FFFFFF` | Tarjetas, modales, barra de navegación y formularios |
| Superficie secundaria | Gris hielo | `#F1F5F9` | Cabeceras de tabla, mensajes recibidos de chat, badges neutros |
| Pie de página | Pizarra oscuro | `#0F172A` | Contraste de cierre en `footer` |
| Texto principal | Pizarra 900 | `#0F172A` | Títulos, cuerpo principal, etiquetas de formulario |
| Texto secundario | Pizarra 600 | `#475569` | Descripciones, subtítulos, metadatos |
| Texto atenuado | Pizarra 500 | `#64748B` | Placeholders, marcas de tiempo y texto auxiliar |
| Éxito | Verde bosque | `#15803D` / `#166534` sobre `#DCFCE7` | Confirmado, publicado, QR válido, pago completado |
| Advertencia | Ámbar tostado | `#92400E` sobre `#FEF3C7` | Pocos cupos, pendiente/simulación, advertencias |
| Error / Peligro | Carmesí | `#B91C1C` sobre `#FEE2E2` | Cancelado, fallido, suspendido, eliminar/expulsar |
| Información | Azul cobalto | `#1D4ED8` sobre `#DBEAFE` | Modalidad Online, reembolso simulado, estado informativo |
| Híbrido | Violeta | `#6D28D9` sobre `#EDE9FE` | Modalidad Híbrido |
| Estrella activa | Ámbar dorado | `#D97706` | Icono de calificación en reseñas (V2) |

#### Propuesta B (Descartada): "Esmeralda & Ámbar"

- **Primario:** Verde esmeralda profundo `#0F766E` (`#FFFFFF` sobre `#0F766E` = `5.47:1`).
- **Acento:** Ámbar oscuro `#B45309` (`#FFFFFF` sobre `#B45309` = `5.02:1`).
- **Superficies:** Fondo `#F8FAFC`, tarjeta `#FFFFFF`, texto `#0F172A`.

#### Justificación de la elección (Propuesta A sobre Propuesta B)

1. **Versatilidad temática:** El verde esmeralda de la Propuesta B evoca aplicaciones financieras, de salud o ecología; el índigo + coral de la Propuesta A es neutro frente a categorías dispares (conciertos, hackatones, torneos deportivos, talleres gastronómicos).
2. **Mayor margen de contraste:** `#4338CA` con texto blanco alcanza **`7.90:1`** (nivel AAA), frente a `5.47:1` de `#0F766E`, garantizando legibilidad incluso en pantallas de proyector o monitores de bajo brillo durante la demostración en XAMPP.
3. **Separación semántica sin confusión:** Al no usar verde como color primario de marca, el verde (`#15803D`) queda reservado exclusivamente para estados positivos reales (`Confirmada`, `Publicado`, `Entrada QR válida`, `Pago exitoso`).

### 1.3 Verificación de contraste mínimo WCAG 2.1 AA

Criterio: **>= 4.5:1** para texto normal, **>= 3.0:1** para texto grande (>= 18 pt / 24 px o >= 14 pt / 18.67 px en negrita) y componentes gráficos/bordes de interfaz.

| Combinación | Primer plano | Fondo | Ratio | Nivel WCAG 2.1 |
|---|---|---|---|---|
| Texto principal sobre fondo de página | `#0F172A` | `#F8FAFC` | `17.06:1` | AA / AAA ✓ |
| Texto principal sobre tarjeta/modal | `#0F172A` | `#FFFFFF` | `17.85:1` | AA / AAA ✓ |
| Texto secundario sobre tarjeta | `#475569` | `#FFFFFF` | `7.58:1` | AA / AAA ✓ |
| Texto secundario sobre fondo de página | `#475569` | `#F8FAFC` | `7.24:1` | AA / AAA ✓ |
| Texto atenuado / placeholder sobre blanco | `#64748B` | `#FFFFFF` | `4.76:1` | AA ✓ |
| Texto atenuado sobre fondo de página | `#64748B` | `#F8FAFC` | `4.55:1` | AA ✓ |
| Texto blanco en botón primario | `#FFFFFF` | `#4338CA` | `7.90:1` | AA / AAA ✓ |
| Texto blanco en botón primario hover | `#FFFFFF` | `#3730A3` | `9.93:1` | AA / AAA ✓ |
| Enlace o icono primario sobre blanco | `#4338CA` | `#FFFFFF` | `7.90:1` | AA / AAA ✓ |
| Texto primario sobre superficie suave | `#4338CA` | `#EEF2FF` | `7.07:1` | AA / AAA ✓ |
| Texto blanco en botón/insignia acento | `#FFFFFF` | `#C2410C` | `5.18:1` | AA ✓ |
| Texto acento sobre superficie acento suave | `#C2410C` | `#FFF7ED` | `4.88:1` | AA ✓ |
| Insignia de éxito (Publicado / Confirmada) | `#166534` | `#DCFCE7` | `6.49:1` | AA ✓ |
| Texto blanco en botón éxito (Validar QR) | `#FFFFFF` | `#15803D` | `5.02:1` | AA ✓ |
| Insignia de advertencia | `#92400E` | `#FEF3C7` | `6.37:1` | AA ✓ |
| Insignia de error / cancelado / suspendido | `#B91C1C` | `#FEE2E2` | `5.30:1` | AA ✓ |
| Texto blanco en botón peligro | `#FFFFFF` | `#B91C1C` | `6.47:1` | AA ✓ |
| Insignia informativa / Online / Reembolsado | `#1D4ED8` | `#DBEAFE` | `5.49:1` | AA ✓ |
| Insignia modalidad Híbrido | `#6D28D9` | `#EDE9FE` | `5.98:1` | AA ✓ |
| Insignia neutra (Borrador / Presencial) | `#334155` | `#F1F5F9` | `9.45:1` | AA / AAA ✓ |
| Texto claro en footer oscuro | `#E2E8F0` | `#0F172A` | `14.48:1` | AA / AAA ✓ |
| Texto secundario en footer oscuro | `#94A3B8` | `#0F172A` | `6.96:1` | AA ✓ |
| Borde de campo de formulario sobre blanco (UI 3:1) | `#64748B` | `#FFFFFF` | `4.76:1` | AA UI ✓ |
| Anillo de foco visible sobre blanco (UI 3:1) | `#4338CA` | `#FFFFFF` | `7.90:1` | AA UI ✓ |
| Estrella activa sobre blanco (UI 3:1) | `#D97706` | `#FFFFFF` | `3.19:1` | AA UI ✓ |

---

## 2. Tipografía e iconografía (100 % offline en XAMPP)

### 2.1 Estrategia tipográfica sin internet

La aplicación corre en **XAMPP local sin depender de CDN externos** (sin Google Fonts ni kits de fuentes externos; V1 no utiliza librerías de terceros).

- **Fuente principal (UI y lectura):** Pila nativa del sistema operativo (`system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif`). Carga en 0 ms, soporta tildes y `ñ` del español de forma nativa en Windows, Linux y macOS y no agrega peso de red.
- **Fuente monoespaciada (códigos y cifras alineadas):** Pila monoespaciada nativa (`ui-monospace, 'Cascadia Code', 'Source Code Pro', Consolas, monospace`) para `payments.reference_code` (`SIM-A1B2C3D4E5`), `chat_rooms.invite_code`, respaldo alfanumérico de `registrations.qr_token` y tabulación numérica (`font-variant-numeric: tabular-nums`) en montos `S/` y tablas de asistentes.
- **Decisión sobre fuentes locales `.woff2`:** `[SUPUESTO]` No se empaquetan archivos `.woff2` en `public/assets/fonts/` para mantener el proyecto liviano y sin mantenimiento adicional para 2 desarrolladores; las fuentes nativas cubren el requisito de legibilidad offline.

### 2.2 Jerarquía tipográfica

| Nivel | Tamaño | Peso | Interlineado | Uso principal |
|---|---|---|---|---|
| **H1 (Título de página / detalle)** | `1.875rem` (30 px) | `700` | `1.2` | Título principal de `event.php` y encabezados de página |
| **H2 (Sección)** | `1.5rem` (24 px) | `700` | `1.25` | Subtítulos de sección (`Mis inscripciones`, `Reseñas`, `Asistentes`) |
| **H3 (Tarjeta / Subtítulo)** | `1.125rem` (18 px) | `600` | `1.35` | Título de tarjeta de evento, títulos de modales y tarjetas KPI |
| **H4 (Etiqueta de grupo)** | `1rem` (16 px) | `600` | `1.4` | Títulos de paneles laterales o bloques de formulario |
| **Cuerpo base** | `1rem` (16 px) | `400` | `1.55` | Descripciones (`max-width: 70ch`), mensajes de chat, formularios |
| **Cuerpo compacto / tabla** | `0.875rem` (14 px) | `400` / `500` | `1.45` | Metadatos de tarjeta, celdas de tabla, texto de ayuda |
| **Microtexto / badges** | `0.75rem` (12 px) | `600` | `1.3` | Insignias de estado, contadores, marcas de tiempo |

### 2.3 Estrategia de iconografía

- **Formato obligatorio:** **SVG inline** embebido en el HTML/plantillas JS (`viewBox="0 0 24 24"`, `width="20"`, `height="20"`, `fill="none"`, `stroke="currentColor"`, `stroke-width="2"`, `stroke-linecap="round"`, `stroke-linejoin="round"`). Para estrellas rellenas y corazón activo se usa `fill="currentColor"`.
- **Sin librerías externas de iconos:** No se carga FontAwesome, Bootstrap Icons ni sprites externos.
- **Accesibilidad en SVG:** Si el icono acompaña a un texto visible (`Cerrar sesión`, `Favorito`), lleva `aria-hidden="true" focusable="false"`. Si el botón es solo icono (cerrar modal, campana V3, botón favorito en tarjeta), el `<button>` padre lleva `aria-label` descriptivo en español.
- **Inventario base de íconos SVG:**
  - **V1:** búsqueda (lupa), calendario/fecha, reloj, ubicación/pin, enlace online (globo/video), corazón (favorito vacío/lleno), usuario/perfil, candado, ojo (mostrar contraseña), más (`+`), editar (lápiz), eliminar (basura), advertencia, éxito (check), error (`x`), menú hamburguesa, flechas izquierda/derecha (paginación), filtro.
  - **V2:** estrella (vacía/llena), chat (burbuja), enviar (avión), código QR, cámara/escáner, llave/código de invitación, salir/expulsar.
  - **V3 (opcional):** campana (notificaciones), descarga CSV, escudo (admin), mapa/cuadrícula calendario.

### 2.4 Librerías locales permitidas (`public/assets/vendor/`) y fallbacks

Conforme a `RNF-17` y `R-06` de `docs/01-requisitos.md` (v1.3) y la Sección 2.1 de `docs/02-arquitectura.md` (v1.3), **no se usan CDN** y **V1 no utiliza ninguna librería de terceros**. Para V2 y V3 se permiten únicamente archivos estáticos alojados localmente en `public/assets/vendor/` (documentando nombre, versión y licencia al integrarlos):

| Versión | Uso en interfaz | Ruta local en `public/assets/vendor/` | Fallback sin cámara o sin internet |
|---|---|---|---|
| **V2** | Generación visual de código QR en `public/my-registrations.php` | `public/assets/vendor/qrcode/` `[SUPUESTO]` | Código alfanumérico `registrations.qr_token` visible e imprimible en el modal |
| **V2** | Lectura de código QR por cámara web en `public/organizer-dashboard.php` (pestaña *Validador QR*) | `public/assets/vendor/qr-scanner/` `[SUPUESTO]` | Campo de ingreso manual del código `qr_token` (`RF-25`) |
| **V3** | Mapa interactivo con marcadores en `public/map.php` (Leaflet JS + CSS + iconos locales) | `public/assets/vendor/leaflet/` | Los tiles de OpenStreetMap requieren internet; si no hay conexión o fallan los tiles, `public/map.php` muestra aviso claro y renderiza la **lista de eventos** (`in_person` / `hybrid`) con ciudad, dirección, fecha, precio y enlace a `event.php` |

---

## 3. Design tokens

Todos los tokens viven en `:root` dentro de `public/assets/css/variables.css`. No se usa CSS completo aquí; solo la especificación nominal.

### 3.1 Colores

| Token CSS | Valor | Uso |
|---|---|---|
| `--color-primary` | `#4338CA` | Acción principal, enlaces destacados, foco |
| `--color-primary-hover` | `#3730A3` | Hover y active de botones primarios |
| `--color-primary-soft` | `#EEF2FF` | Fondo suave de selecciones y badges de categoría |
| `--color-accent` | `#C2410C` | Acento energético (destaques, últimos cupos) |
| `--color-accent-hover` | `#9A3412` | Hover de elementos con color acento |
| `--color-accent-soft` | `#FFF7ED` | Fondo de aviso de pago simulado |
| `--color-bg-page` | `#F8FAFC` | Fondo general de la aplicación |
| `--color-bg-surface` | `#FFFFFF` | Tarjetas, modales, inputs y barra superior |
| `--color-bg-subtle` | `#F1F5F9` | Superficies secundarias, cabeceras de tabla, burbujas ajenas |
| `--color-bg-dark` | `#0F172A` | Fondo del footer |
| `--color-text-primary` | `#0F172A` | Texto principal y títulos |
| `--color-text-secondary` | `#475569` | Descripciones y metadatos |
| `--color-text-muted` | `#64748B` | Placeholders, horas y texto auxiliar |
| `--color-text-inverse` | `#FFFFFF` | Texto sobre botones oscuros/primarios |
| `--color-text-footer` | `#E2E8F0` | Texto principal sobre `--color-bg-dark` |
| `--color-text-footer-muted` | `#94A3B8` | Texto secundario sobre `--color-bg-dark` |
| `--color-border` | `#CBD5E1` | Divisores, bordes de tarjeta y tabla |
| `--color-border-strong` | `#64748B` | Bordes de inputs y controles (contraste >= 3:1) |
| `--color-success` | `#15803D` | Borde/botón de éxito (check-in QR válido) |
| `--color-success-text` | `#166534` | Texto de insignia de éxito |
| `--color-success-soft` | `#DCFCE7` | Fondo de insignia/alerta de éxito |
| `--color-warning-text` | `#92400E` | Texto de insignia/alerta de advertencia |
| `--color-warning-soft` | `#FEF3C7` | Fondo de insignia/alerta de advertencia |
| `--color-danger` | `#B91C1C` | Botón destructivo, borde de input inválido |
| `--color-danger-hover` | `#991B1B` | Hover de botón destructivo |
| `--color-danger-soft` | `#FEE2E2` | Fondo de alerta/insignia de error o cancelación |
| `--color-info-text` | `#1D4ED8` | Texto de insignia informativa / Online / Reembolsado |
| `--color-info-soft` | `#DBEAFE` | Fondo de insignia informativa |
| `--color-hybrid-text` | `#6D28D9` | Texto de insignia modalidad Híbrido |
| `--color-hybrid-soft` | `#EDE9FE` | Fondo de insignia modalidad Híbrido |
| `--color-neutral-text` | `#334155` | Texto de insignia Borrador / Presencial |
| `--color-star-active` | `#D97706` | Estrellas llenas de calificación (V2) |
| `--color-star-empty` | `#CBD5E1` | Estrellas vacías de calificación (V2) |
| `--color-overlay` | `rgba(15, 23, 42, 0.6)` | Fondo semitransparente detrás de modales |

### 3.2 Tipografía

| Token CSS | Valor | Uso |
|---|---|---|
| `--font-sans` | `system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif` | Texto general de UI |
| `--font-mono` | `ui-monospace, 'Cascadia Code', 'Source Code Pro', Consolas, monospace` | Códigos de referencia, QR e invitación |
| `--text-xs` | `0.75rem` | Badges, notas al pie, horas de chat (12 px) |
| `--text-sm` | `0.875rem` | Metadatos, tablas, etiquetas auxiliares (14 px) |
| `--text-base` | `1rem` | Párrafos, inputs, botones estándar (16 px) |
| `--text-lg` | `1.125rem` | Títulos de tarjeta y modal (18 px) |
| `--text-xl` | `1.25rem` | Subtítulos destacados (20 px) |
| `--text-2xl` | `1.5rem` | Títulos de sección H2 (24 px) |
| `--text-3xl` | `1.875rem` | Título principal de página H1 (30 px) |
| `--leading-tight` | `1.2` | Títulos H1 y métricas KPI |
| `--leading-snug` | `1.35` | Títulos de tarjeta H3 y botones |
| `--leading-normal` | `1.55` | Párrafos y descripciones |
| `--weight-regular` | `400` | Texto corriente |
| `--weight-medium` | `500` | Etiquetas de navegación y tablas |
| `--weight-semibold` | `600` | Labels de formulario, botones, badges |
| `--weight-bold` | `700` | Encabezados principales y precios |

### 3.3 Espaciado y dimensiones de layout

| Token CSS | Valor | Uso |
|---|---|---|
| `--space-1` | `0.25rem` (4 px) | Separación mínima icono-texto / padding interno mínimo |
| `--space-2` | `0.5rem` (8 px) | Gap entre badges, separación label-input |
| `--space-3` | `0.75rem` (12 px) | Padding vertical de botones/inputs |
| `--space-4` | `1rem` (16 px) | Padding estándar de tarjeta móvil, gap de formularios |
| `--space-5` | `1.25rem` (20 px) | Padding interno de tarjeta en escritorio |
| `--space-6` | `1.5rem` (24 px) | Gap de grilla de tarjetas, padding de modales |
| `--space-8` | `2rem` (32 px) | Separación entre secciones internas |
| `--space-12` | `3rem` (48 px) | Separación entre bloques principales de página |
| `--space-16` | `4rem` (64 px) | Aire superior/inferior de hero o páginas de error |
| `--container-max` | `75rem` (1200 px) | Ancho máximo del contenedor principal centrado |
| `--navbar-height` | `4rem` (64 px) | Altura fija de la barra de navegación superior |
| `--touch-min` | `2.75rem` (44 px) | Altura/ancho mínimo táctil en botones e ítems móviles |

### 3.4 Radios de borde

| Token CSS | Valor | Uso |
|---|---|---|
| `--radius-sm` | `0.375rem` (6 px) | Inputs, botones pequeños, badges cuadrados |
| `--radius-md` | `0.625rem` (10 px) | Botones estándar, alertas, ítems de galería |
| `--radius-lg` | `0.875rem` (14 px) | Tarjetas de evento, paneles y tablas |
| `--radius-xl` | `1.25rem` (20 px) | Modales y hero destacado |
| `--radius-full` | `9999px` | Píldoras (badges), avatares circulares y botones icono |

### 3.5 Sombras, foco, capas y transiciones

| Token CSS | Valor | Uso |
|---|---|---|
| `--shadow-xs` | `0 1px 2px rgba(15, 23, 42, 0.05)` | Inputs y botones secundarios |
| `--shadow-sm` | `0 2px 6px rgba(15, 23, 42, 0.07)` | Tarjetas en reposo |
| `--shadow-md` | `0 8px 20px rgba(15, 23, 42, 0.10)` | Tarjetas en hover, dropdowns |
| `--shadow-lg` | `0 18px 40px rgba(15, 23, 42, 0.18)` | Modales y toasts |
| `--focus-ring` | `0 0 0 3px rgba(67, 56, 202, 0.35)` | Sombra externa de foco accesible |
| `--z-dropdown` | `100` | Menús desplegables y panel de notificaciones (V3) |
| `--z-sticky` | `200` | Navbar superior fijo y barra de compra móvil |
| `--z-modal` | `300` | Modales de confirmación, pago simulado y QR |
| `--z-toast` | `400` | Notificaciones toast flotantes |
| `--transition-fast` | `150ms ease` | Hover de botones, bordes e insignias |
| `--transition-base` | `220ms ease` | Apertura de modales y transiciones de tarjeta |

### 3.6 Breakpoints de referencia

> **Nota técnica CSS:** Las media queries en CSS estándar no admiten `var(...)`; estos tokens actúan como referencia documental y de diseño alineada con `RNF-12` (`docs/01-requisitos.md`).

| Nombre lógico | Valor (min-width) | Uso en layout |
|---|---|---|
| Móvil base | `360px` | 1 columna por defecto (*mobile-first*), sin scroll horizontal |
| Tablet (`bp-md`) | `768px` | Grilla de 2 columnas, filtros en fila, chat en 2 paneles opcionales |
| Escritorio compacto (`bp-lg`) | `1024px` | Grilla de 3 columnas, detalle en 2 columnas (`8/4`), navbar completo |
| Escritorio amplio (`bp-xl`) | `1280px` | Contenedor máximo `1200px`, grilla de 3–4 columnas `[SUPUESTO]` en catálogo |

### 3.7 Colores decorativos y animaciones (v1.2)

`variables.css` sigue congelado (Fase 0). Los colores siguientes **no son tokens**: solo aparecen dentro de degradados y fondos decorativos en las hojas por página (§11), siempre combinados con un token de §3.1.

| Color | Hex | Dónde se usa | Contraste con texto blanco |
|---|---|---|---|
| Índigo noche | `#312E81` | Inicio de degradados de banners y franjas (`#312E81 → --color-primary → #7C3AED`) | `11.4:1` |
| Violeta | `#7C3AED` | Final de degradados de banners, botones principales, avatares, burbujas de chat propias | `5.70:1` |
| Índigo medianoche | `#1E1B4B` | Banner del panel admin y fondo degradado del footer (junto a `--color-bg-dark`) | `> 15:1` |
| Rosa intenso / Granate | `#BE123C` / `#9F1239` | Banner de `my-favorites.php` (tema "corazón") | `6.29:1` / `8.5:1` |
| Ámbar | `#F59E0B` | Solo franjas decorativas de 4–6 px (tarjeta de contraseña y de portada); nunca lleva texto | — |
| Rojo muy claro | `#FEF2F2` | Fondo de la nota "motivo de suspensión" en el panel admin (texto `--color-text-secondary`, `6.9:1`) | — |
| Lila muy claro | `#F5F3FF` | Fondo degradado del resumen de perfil | — |

Reglas:
- El degradado de acento es `--color-accent → --color-accent-hover` (ambos tokens, `5.18:1` y `7.31:1` con blanco).
- Todo texto sobre un degradado es blanco y cumple `>= 4.5:1` en **ambos extremos** del degradado.
- Los estados semánticos (`Confirmada`, `Cancelado`, QR válido/ inválido…) siguen usando únicamente sus tokens de §3.1.

Animaciones (solo CSS, `@keyframes` y `transition`, sin librerías):

| Patrón | Duración | Uso |
|---|---|---|
| Entrada suave (`fade-up`) escalonada | `0.3–0.6s` | Banners, tarjetas, filas de tabla y bloques de detalle al cargar o al mostrarse tras quitar `.is-hidden` |
| Elevación al pasar el mouse | `--transition-fast` / `--transition-base` | Tarjetas, botones y miniaturas (`translateY(-2px…-4px)` + sombra) |
| Aparición de modales y menús | `0.2–0.3s` | Modales (escala + fondo con `backdrop-filter: blur`), menú de usuario y menú móvil |
| Sacudida corta | `0.4s` | Alertas de error de formularios |
| Decorativas en bucle | `6–9s` | Círculos de luz que flotan en banners (`pointer-events: none`) |

Todas quedan anuladas por la regla global `prefers-reduced-motion` de `main.css` (§10.2).

### 3.8 Apariencia Claro / Oscuro (v1.2)

- **Cómo se elige:** Botón redondo con icono de luna/sol en el navbar (`#theme-toggle`, `aria-label="Modo oscuro"` + `aria-pressed`), visible siempre, también sin sesión y en móvil junto al botón `≡`. La elección se guarda en `localStorage` (clave `theme`, valores `light` / `dark`; no es dato sensible). Si el usuario nunca eligió, se sigue `prefers-color-scheme` del sistema operativo.
- **Sin parpadeo:** `assets/js/theme.js` se carga en el `<head>` **sin** `defer` y pone `data-theme` en `<html>` antes de pintar la página.
- **Cómo funciona el CSS:** `assets/css/theme.css` redefine los **valores** de los tokens de §3.1 bajo `[data-theme="dark"]`; no duplica estilos de componentes y `variables.css` no cambia. También fija `color-scheme: dark` para que fechas, selects y barras de scroll nativas sean oscuras.
- **Tokens de fondo "fuertes":** En oscuro el índigo de texto debe ser claro (`#818CF8`), pero un botón de ese color con texto blanco no alcanza `4.5:1`. Por eso los fondos con texto blanco (botones, degradados, avatares, burbuja propia del chat, paginación activa) usan `--color-primary-strong`, `--color-accent-strong`, `--color-success-strong` y `--color-danger-strong`, definidos en `theme.css`. En tema claro valen igual que los tokens normales.

| Token | Claro | Oscuro | Contraste en oscuro |
|---|---|---|---|
| `--color-bg-page` / `--color-bg-surface` / `--color-bg-subtle` | `#F8FAFC` / `#FFFFFF` / `#F1F5F9` | `#0B1120` / `#111827` / `#1E293B` | — |
| `--color-text-primary` / `--color-text-secondary` / `--color-text-muted` | `#0F172A` / `#475569` / `#64748B` | `#F1F5F9` / `#CBD5E1` / `#94A3B8` | `16:1` / `12:1` / `6.9:1` |
| `--color-primary` (texto, enlaces, foco) | `#4338CA` | `#818CF8` | `5.95:1` |
| `--color-primary-strong` (fondo con texto blanco) | `#4338CA` | `#4F46E5` | `6.29:1` (blanco) |
| `--color-accent` | `#C2410C` | `#FB923C` | `7.8:1` |
| `--color-border` / `--color-border-strong` | `#CBD5E1` / `#64748B` | `#334155` / `#64748B` | — / `3.7:1` |
| Estados (`success`, `warning`, `danger`, `info`, `hybrid`) | Texto oscuro sobre fondo pastel | Texto pastel claro sobre fondo oscuro tintado | `>= 7:1` |

- **Excepciones:** El recuadro del código QR (`.qr-ticket__canvas-wrap`) sigue blanco en ambos temas para que el QR se pueda escanear. Las portadas se oscurecen levemente (`brightness(0.92)`) para no deslumbrar.
- **Transición:** Al pulsar el botón, los colores cambian con una transición de `0.35s` (clase temporal `.is-theme-changing`), solo si el usuario no pidió movimiento reducido.

---

## 4. Mapa del sitio

Alineado exactamente con los **13 archivos** definidos en `public/` en `docs/02-arquitectura.md` (v1.3, §2). No se agregan páginas adicionales.

| Archivo `.php` en `public/` | Nombre de pantalla | Acceso (Visitante / Usuario / Dueño / Admin) | Guarda en servidor | Versión | Subvistas o funcionalidades integradas |
|---|---|---|---|---|---|
| `public/index.php` | Inicio y Catálogo de eventos | Todos (`Visitante`, `Usuario`, `Dueño`, `Admin`) | Pública | **V1** | Hero compacto, buscador (título, descripción, ciudad y dirección), filtros combinables (incluye `"Incluir pasados"` desactivado por defecto), grilla paginada (12 ítems `[SUPUESTO]`), toggle de favoritos (autenticados) |
| `public/event.php` | Detalle del evento | Todos (`draft`/`suspended` solo `Dueño` o `Admin`) | Pública (visibilidad validada por estado) | **V1 / V2** | Ficha completa, `online_url` solo para `confirmed`/`checked_in` y dueño (estado bloqueado `"Inscríbete para ver el enlace"`), aviso `"Suspendido por moderación"`, modal de pago simulado, favoritos, promedio y reseñas (V2) |
| `public/login.php` | Iniciar sesión | `Visitante` (redirige si ya hay sesión `[SUPUESTO]`) | Pública | **V1** | Formulario de acceso con soporte a `?next=` tras redirección |
| `public/register.php` | Crear cuenta | `Visitante` (redirige si ya hay sesión `[SUPUESTO]`) | Pública | **V1** | Formulario de registro de nueva cuenta (`role = 'user'`) |
| `public/profile.php` | Mi perfil | `Usuario`, `Dueño`, `Admin` | `require_page_auth` | **V1** | Datos personales, avatar por iniciales o galería `avatars/`, cambio de contraseña |
| `public/my-registrations.php` | Mis inscripciones | `Usuario`, `Dueño`, `Admin` | `require_page_auth` | **V1 / V2** | Pestañas (Próximas, Pasadas, Canceladas), comprobante simulado, cancelar inscripción (reembolso 100 %), entrada digital QR (V2) |
| `public/my-favorites.php` | Mis favoritos | `Usuario`, `Dueño`, `Admin` | `require_page_auth` | **V1** | Grilla paginada de eventos guardados con acción rápida para quitar |
| `public/organizer-dashboard.php` | Panel del organizador | `Usuario` (como `Dueño` de SUS eventos), `Admin` (sobre SUS eventos) | `require_page_auth` | **V1 / V2 / V3** | **5 pestañas:** `Mis eventos` (enlaza a `event-form.php`, edición bloqueada si `suspended`), `Asistentes` (tabla paginada + CSV en V3), `Ingresos` (métricas en `S/`), `Reseñas` (V2) y `Validador QR` (V2) |
| `public/event-form.php` | Crear / Editar evento | `Usuario` (creación y `Dueño` al editar SU evento no suspendido), `Admin` (sobre SUS eventos) | `require_page_auth` | **V1** | Formulario de alta (`event-form.php`) y edición (`event-form.php?id=...`), campos obligatorios condicionales por `modality`, selector visual de galería `public/assets/img/events/` + `default.jpg`, bloqueo `"Suspendido por moderación"` si el evento está `suspended` |
| `public/chat.php` | Chat general y salas | `Usuario`, `Dueño`, `Admin` | `require_page_auth` | **V2** | Chat general, directorio de salas públicas, acceso/gestión de salas privadas por código de invitación, *short polling* (`since_id`) |
| `public/calendar.php` | Calendario de eventos | Todos | Pública | **V3** | Vista mensual/semanal navegable de eventos publicados |
| `public/map.php` | Mapa de eventos | Todos | Pública | **V3** | Mapa interactivo (Leaflet local en `public/assets/vendor/leaflet/` + OSM) para eventos `in_person` / `hybrid` con coordenadas y fallback a lista de eventos sin internet |
| `public/admin.php` | Panel de administración | `Admin` exclusivamente | `require_page_role('admin')` | **V3** | Estadísticas globales y pestañas de moderación de eventos, usuarios y reseñas (`visible`/`hidden`) |

> **Nota sobre vistas integradas:**
> - **Inicio + Catálogo** comparten `public/index.php` (no existe una página separada `catalog.php`).
> - **Crear/Editar evento** vive en su página dedicada `public/event-form.php`, enlazada desde `public/organizer-dashboard.php`.
> - **Notificaciones *in-app* (V3)** se muestran exclusivamente en un panel desplegable desde el icono de campana del navbar común (`header.php` / `layout.js`), sin página propia (`RF-31`).

---

## 5. Wireframes en texto (ASCII)

### 5.1 Inicio y Catálogo con filtros (`public/index.php`) — V1

#### Escritorio (>= 1024 px)

```text
+----------------------------------------------------------------------------------+
| [Logo Eventos]   Explorar   Calendario(V3)  Mapa(V3)   |  [Iniciar sesión] [Crear cuenta] |
|  (Si autenticado: Explorar | Mis inscripciones | Favoritos | Mis eventos | Chat(V2) | [Campana(V3)] [AVATAR v])
+----------------------------------------------------------------------------------+
| HERO COMPACTO                                                                    |
| Descubre eventos cerca de ti o en línea                                          |
| Publica tus propios eventos, inscríbete gratis o con pago simulado en S/         |
| [ Buscar por título, descripción, ciudad o dirección...             ] [ Buscar ]   |
+----------------------------------------------------------------------------------+
| BARRA DE FILTROS COMBINABLES                                                     |
| [Categoría: Todas v] [Modalidad: Todas v] [Precio: Todos v]                      |
| [Desde: dd/mm/aaaa ] [Hasta: dd/mm/aaaa ] [Orden: Próximos v]                    |
| [ ] Incluir pasados  (desactivado por defecto)                 [Limpiar filtros] |
+----------------------------------------------------------------------------------+
| Mostrando 1–12 de 38 eventos vigentes                                            |
| (Si se activa "Incluir pasados", los eventos terminados muestran [Finalizado])   |
|                                                                                  |
| +----------------------+  +----------------------+  +----------------------+     |
| | [IMG 16:9]       [♥] |  | [IMG 16:9]       [♥] |  | [IMG 16:9]       [♥] |     |
| | [Tecnología] [Online]|  | [Música] [Presencial]|  | [Negocios] [Híbrido] |     |
| | Taller PHP 8 Seguro  |  | Concierto Acústico   |  | Foro Emprendimiento  |     |
| | 18 dic · 18:00       |  | 20 dic · 20:30       |  | 22 dic · 09:00       |     |
| | Online               |  | Lima                 |  | Arequipa + Online    |     |
| | Gratis   · 14 cupos  |  | S/ 45.00 · 3 cupos!  |  | S/ 80.00 · Agotado   |     |
| +----------------------+  +----------------------+  +----------------------+     |
|                                                                                  |
| +----------------------+  +----------------------+  +----------------------+     |
| | ...                  |  | ...                  |  | ...                  |     |
| +----------------------+  +----------------------+  +----------------------+     |
|                                                                                  |
|                  [ < Anterior ]  [1] [2] [3] [4]  [ Siguiente > ]                |
+----------------------------------------------------------------------------------+
| FOOTER OSCURO: Plataforma de Eventos (XAMPP Demo) · Pagos 100% simulados (PEN)   |
+----------------------------------------------------------------------------------+
```

#### Móvil (360 px)

```text
+-------------------------------+
| [Eventos]             [ ≡ ]   |
+-------------------------------+
| Descubre eventos cerca de ti  |
| [ Buscar título/ciudad/dir.][Ir] |
| [ ≡ Filtros (2 activos) ]     |
+-------------------------------+
| (Al expandir Filtros:)        |
| Categoría:  [ Todas       v ] |
| Modalidad:  [ Todas       v ] |
| Precio:     [ Todos       v ] |
| Desde:      [ dd/mm/aaaa    ] |
| Hasta:      [ dd/mm/aaaa    ] |
| Orden:      [ Próximos    v ] |
| [ ] Incluir pasados           |
| [ Aplicar ]  [ Limpiar ]      |
+-------------------------------+
| 38 eventos vigentes           |
| +---------------------------+ |
| | [IMG 16:9]            [♥] | |
| | [Tecnología] [Online]     | |
| | Taller PHP 8 Seguro       | |
| | 18 dic · 18:00 · Online   | |
| | Gratis · 14 cupos         | |
| +---------------------------+ |
| +---------------------------+ |
| | [IMG 16:9]            [♥] | |
| | ...                       | |
| +---------------------------+ |
|   [ < Ant ]  1 / 4  [ Sig > ] |
+-------------------------------+
```

---

### 5.2 Detalle del evento + Modal de pago simulado + Calificaciones (`public/event.php`) — V1 / V2

#### Escritorio (>= 1024 px)

```text
+----------------------------------------------------------------------------------+
| < Volver al catálogo                                                             |
| +------------------------------------------------+  +--------------------------+ |
| | [ PORTADA 16:9 (events.cover_image / default)] |  | TARJETA DE ACCIÓN (sticky)| |
| +------------------------------------------------+  | S/ 45.00  (o "Gratis")   | |
| [Música]  [Presencial]  [Publicado]                 | [ 8 cupos de 50 ]        | |
| (Si dueño ve evento suspendido en V3:               | ------------------------ | |
|  [! Suspendido] "Suspendido por moderación"         | [ Inscribirme ]  [ ♥ ]   | |
|  Motivo: ... · No editable mientras esté suspendido)| (Si inscrito confirmado: | |
|                                                     |  [✓ Estás inscrito]      | |
| Título completo del evento                          |  [Ver mi entrada / QR]   | |
| Organizado por: María López · ★ 4.7 (18 reseñas V2) |  [Cancelar inscripción]) | |
|                                                     | (Si es dueño y editable: | |
| DETALLES DEL EVENTO                                 |  [Editar evento]         | |
| • Inicio: Vie 20 dic 2026, 20:00                    |  [Panel organizador])    | |
| • Fin:    Vie 20 dic 2026, 23:00                    | (Si suspendido: acciones | |
| • Lugar:  Av. Arequipa 1250, Lima                   |  deshabilitadas)         | |
| • Enlace virtual (solo si modality online/hybrid):  +--------------------------+ |
|   - Desbloqueado (registrations.status IN ('confirmed', 'checked_in') o dueño):  |
|     [🔗 https://meet.ejemplo.local/sala]  [Copiar enlace]                        |
|   - Bloqueado (visitante o usuario sin inscripción activa):                      |
|     [🔒 Inscríbete para ver el enlace]                                           |
|                                                                                  |
| DESCRIPCIÓN                                                                      |
| Texto completo del evento escapado de forma segura...                            |
|----------------------------------------------------------------------------------|
| CALIFICACIONES Y COMENTARIOS (V2)                                                |
| ★ 4.7 de 5 · Basado en 18 reseñas                                                |
| +------------------------------------------------------------------------------+ |
| | (Visible solo si usuario cumplió RN-04: inscrito confirmed + evento terminó) | |
| | Tu calificación: [★][★][★][★][☆]                                             | |
| | Comentario (opcional, máx. 1000 caracteres):                                 | |
| | [ Excelente organización y sonido...                                       ] | |
| | [ Publicar reseña ]   (si ya tiene reseña: [Actualizar] [Eliminar reseña])   | |
| +------------------------------------------------------------------------------+ |
| • [AV] Carlos Ruiz · ★★★★★ · 21 dic 2026                                         |
|   "Muy puntual y bien organizado."                                               |
| • [AV] Ana Torres  · ★★★★☆ · 21 dic 2026                                         |
|   "Buen ambiente, aunque faltó señalización en la entrada."                       |
+----------------------------------------------------------------------------------+
```

#### Sub-wireframe: Modal de Pago Simulado (V1 — en `event.php`)

```text
+----------------------------------------------------------+
| Confirmar inscripción (Pago simulado)                [X] |
+----------------------------------------------------------+
| [!] PAGO SIMULADO DE DEMOSTRACIÓN                        |
| No ingreses datos reales de tarjetas ni cuentas reales.  |
|                                                          |
| Evento: Concierto Acústico de Verano                     |
| Fecha:  20 dic 2026 · 20:00                              |
| Cupos:  1 cupo por usuario                               |
| Total a pagar: S/ 45.00 (PEN)                            |
|                                                          |
| Método ficticio de pago:                                 |
| (•) Tarjeta simulada                                     |
| ( ) Billetera simulada                                   |
| ( ) Transferencia simulada                               |
|                                                          |
| Resultado a simular (modo demo):                         |
| (•) Simular pago exitoso                                 |
| ( ) Simular pago rechazado (probar error)                |
|                                                          |
| [ Cancelar ]             [ Confirmar pago simulado ]     |
+----------------------------------------------------------+
```

#### Móvil (360 px)

```text
+-------------------------------+
| < Volver al catálogo          |
| [ PORTADA 16:9              ] |
| [Música] [Presencial]         |
| (Si suspendido para dueño:    |
|  [!] Suspendido por moderación|
|  No editable)                 |
| Título completo del evento    |
| Por: María López · ★ 4.7 (18) |
| ----------------------------- |
| Inicio: 20 dic 2026, 20:00    |
| Fin:    20 dic 2026, 23:00    |
| Lugar:  Av. Arequipa 1250     |
| Enlace virtual:               |
| [🔒 Inscríbete para ver el    |
|     enlace]  (o URL si insc.) |
| ----------------------------- |
| Descripción del evento...     |
| ----------------------------- |
| CALIFICACIONES (V2)           |
| ★ 4.7 (18 reseñas)            |
| [Formulario RN-04 si aplica]  |
| • Carlos Ruiz ★★★★★           |
|   "Muy puntual..."            |
+-------------------------------+
| BARRA FIJA INFERIOR (sticky)  |
| S/ 45.00 · 8 cupos  [Inscribirme] [♥] |
+-------------------------------+
```

---

### 5.3 Login y Registro (`public/login.php` y `public/register.php`) — V1

#### Escritorio (>= 768 px)

```text
+----------------------------------------------------------------------------------+
| Navbar estándar                                                                  |
+----------------------------------------------------------------------------------+
|                                                                                  |
|                  +------------------------------------------+                    |
|                  | Iniciar sesión                           |  (En register.php: |
|                  | Accede para inscribirte y crear eventos  |   "Crear cuenta")  |
|                  |                                          |                    |
|                  | [Alerta de error si credenciales fallan] |                    |
|                  |                                          |                    |
|                  | (Solo en register.php:)                  |                    |
|                  | Nombre completo *                        |                    |
|                  | [ Ana María Quispe                     ] |                    |
|                  |                                          |                    |
|                  | Correo electrónico *                     |                    |
|                  | [ correo@ejemplo.com                   ] |                    |
|                  |                                          |                    |
|                  | Contraseña * (mín. 8 caracteres)         |                    |
|                  | [ ••••••••••••                  ] [Ver]  |                    |
|                  |                                          |                    |
|                  | (Solo en register.php:)                  |                    |
|                  | Confirmar contraseña *                   |                    |
|                  | [ ••••••••••••                  ] [Ver]  |                    |
|                  |                                          |                    |
|                  | [         Iniciar sesión        ]        |                    |
|                  |                                          |                    |
|                  | ¿No tienes cuenta? Regístrate aquí       |                    |
|                  +------------------------------------------+                    |
+----------------------------------------------------------------------------------+
```

> **v1.2:** A partir de `900px` el formulario se acompaña de un panel decorativo a la izquierda (`<aside class="auth-showcase" aria-hidden="true">`) con banner degradado, título de bienvenida y 3 beneficios. Es puramente visual (`aria-hidden`), no contiene enlaces ni campos y se oculta en móvil; el formulario, sus `id` y el flujo no cambian.

#### Móvil (360 px)

```text
+-------------------------------+
| [Eventos]             [ ≡ ]   |
+-------------------------------+
| Iniciar sesión                |
| Accede para inscribirte...    |
|                               |
| Correo electrónico *          |
| [ correo@ejemplo.com        ] |
| Contraseña *                  |
| [ •••••••••••••      ] [Ver]  |
|                               |
| [      Iniciar sesión       ] |
|                               |
| ¿No tienes cuenta? Regístrate |
+-------------------------------+
```

---

### 5.4 Perfil de usuario (`public/profile.php`) — V1

#### Escritorio (>= 1024 px)

```text
+----------------------------------------------------------------------------------+
| Mi perfil                                                                        |
+----------------------------------------+  +--------------------------------------+ |
| DATOS PERSONALES Y AVATAR              |  | CAMBIAR CONTRASEÑA                   | |
|                                        |  |                                      | |
| ( [AQ] )  Ana Quispe                   |  | Contraseña actual *                  | |
|           ana@ejemplo.com              |  | [ ••••••••••••              ] [Ver]  | |
|           Miembro desde dic 2026       |  |                                      | |
|                                        |  | Nueva contraseña * (mín. 8 caract.)  | |
| Avatar de galería (opcional):          |  | [ ••••••••••••              ] [Ver]  | |
| (•) Usar mis iniciales por defecto     |  |                                      | |
| +----+ +----+ +----+ +----+ +----+     |  | Confirmar nueva contraseña *         | |
| |av01| |av02| |av03| |av04| |av05|     |  | [ ••••••••••••              ] [Ver]  | |
| +----+ +----+ +----+ +----+ +----+     |  |                                      | |
|                                        |  | [     Actualizar contraseña     ]    | |
| Nombre completo *                      |  +--------------------------------------+ |
| [ Ana Quispe                         ] |                                           |
| Teléfono (opcional)                    |                                           |
| [ 987654321                          ] |                                           |
| Biografía (opcional, máx. 500 caract.) |                                           |
| [ Desarrolladora y fan de tech...    ] |                                           |
|                                        |                                           |
| [          Guardar cambios           ] |                                           |
+----------------------------------------+-------------------------------------------+
```

#### Móvil (360 px)

```text
+-------------------------------+
| Mi perfil                     |
| ( [AQ] ) Ana Quispe           |
|          ana@ejemplo.com      |
| Avatar de galería:            |
| (•) Iniciales por defecto     |
| [av01] [av02] [av03] [av04]   |
| Nombre completo *             |
| [ Ana Quispe                ] |
| Teléfono                      |
| [ 987654321                 ] |
| Biografía                     |
| [ ...                       ] |
| [      Guardar cambios      ] |
| ----------------------------- |
| Cambiar contraseña            |
| Contraseña actual *           |
| [ ••••••••••                ] |
| Nueva contraseña *            |
| [ ••••••••••                ] |
| Confirmar nueva *             |
| [ ••••••••••                ] |
| [   Actualizar contraseña   ] |
+-------------------------------+
```

---

### 5.5 Mis inscripciones + Modal Entrada QR (`public/my-registrations.php`) — V1 / V2

#### Escritorio (>= 1024 px)

```text
+----------------------------------------------------------------------------------+
| Mis inscripciones                                                                |
| [ Próximas (2) ]   [ Pasadas (1) ]   [ Canceladas (1) ]                          |
+----------------------------------------------------------------------------------+
| +------------------------------------------------------------------------------+ |
| | [IMG] | Concierto Acústico de Verano          | [Confirmada] [Pago completado]| |
| | 16:9  | 20 dic 2026 · 20:00 · Lima · Presencial                              | |
| |       | Monto: S/ 45.00 · Ref: SIM-8F29A10B3C · Método: Tarjeta simulada     | |
| |       | [Ver evento]  [Ver comprobante y QR (V2)]  [Cancelar inscripción]    | |
| +------------------------------------------------------------------------------+ |
| +------------------------------------------------------------------------------+ |
| | [IMG] | Taller PHP 8 Seguro                   | [Confirmada] [Gratuito]      | |
| | 16:9  | 18 dic 2026 · 18:00 · Online                                         | |
| |       | Enlace de acceso: https://meet.ejemplo.local/sala [Copiar]           | |
| |       | [Ver evento]  [Ver entrada QR (V2)]        [Cancelar inscripción]    | |
| +------------------------------------------------------------------------------+ |
+----------------------------------------------------------------------------------+
```

#### Sub-wireframe: Modal Entrada Digital QR y Comprobante (V1/V2)

```text
+--------------------------------------------------+
| Entrada digital y comprobante                [X] |
+--------------------------------------------------+
| Concierto Acústico de Verano                     |
| 20 dic 2026 · 20:00 · Av. Arequipa 1250, Lima    |
| Asistente: Ana Quispe                            |
|                                                  |
|             +--------------------+               |
|             |  [][][]  [][]  []  |               |
|             |  []  []  [][][]    |  (QR V2)      |
|             |  [][][]    []  []  |               |
|             +--------------------+               |
|         Código respaldo: QRT-9F4K2M8X1P          |
|                                                  |
| Comprobante simulado:                            |
| Estado: Pago simulado completado · S/ 45.00      |
| Referencia: SIM-8F29A10B3C                       |
|                                                  |
| [ Imprimir / Guardar vista ]        [ Cerrar ]   |
+--------------------------------------------------+
```

#### Móvil (360 px)

```text
+-------------------------------+
| Mis inscripciones             |
| [Próximas][Pasadas][Cancel.]  |
| +---------------------------+ |
| | Concierto Acústico        | |
| | [Confirmada] [Pagado]     | |
| | 20 dic · 20:00 · Lima     | |
| | S/ 45.00 · SIM-8F29A10B3C | |
| | [Ver entrada / QR]        | |
| | [Ver evento] [Cancelar]   | |
| +---------------------------+ |
+-------------------------------+
```

---

### 5.6 Mis favoritos (`public/my-favorites.php`) — V1

#### Escritorio (>= 1024 px)

```text
+----------------------------------------------------------------------------------+
| Mis eventos favoritos (4)                                                        |
+----------------------------------------------------------------------------------+
| +----------------------+  +----------------------+  +----------------------+     |
| | [IMG 16:9]       [♥] |  | [IMG 16:9]       [♥] |  | [IMG 16:9]       [♥] |     |
| | [Tecnología] [Online]|  | [Arte] [Presencial]  |  | [Deportes] [Presen.] |     |
| | Taller PHP 8 Seguro  |  | Expo Fotografía      |  | Carrera 10K Costanera|     |
| | 18 dic · 18:00       |  | 27 dic · 11:00       |  | 03 ene · 07:00       |     |
| | Gratis · 14 cupos    |  | Gratis · 40 cupos    |  | S/ 35.00 · 12 cupos  |     |
| | [Quitar de favoritos]|  | [Quitar de favoritos]|  | [Quitar de favoritos]|     |
| +----------------------+  +----------------------+  +----------------------+     |
+----------------------------------------------------------------------------------+
```

#### Móvil (360 px)

```text
+-------------------------------+
| Mis favoritos (4)             |
| +---------------------------+ |
| | [IMG 16:9]            [♥] | |
| | [Tecnología] [Online]     | |
| | Taller PHP 8 Seguro       | |
| | 18 dic · 18:00 · Gratis   | |
| | [ Quitar de favoritos ]   | |
| +---------------------------+ |
+-------------------------------+
```

---

### 5.7 Panel del organizador (`public/organizer-dashboard.php`) — V1 / V2 / V3

Organizado en **5 pestañas** principales: **Mis eventos**, **Asistentes**, **Ingresos**, **Reseñas (V2)** y **Validador QR (V2)**. El botón `+ Crear nuevo evento` y los botones `Editar` navegan a la página propia `public/event-form.php`.

#### Escritorio (>= 1024 px) — Pestaña "Mis eventos" + Selector de evento

```text
+----------------------------------------------------------------------------------+
| Panel del organizador                              [ + Crear nuevo evento ]      |
| [ Mis eventos ] [ Asistentes ] [ Ingresos ] [ Reseñas (V2) ] [ Validador QR (V2)]|
+----------------------------------------------------------------------------------+
| RESUMEN GENERAL DEL ORGANIZADOR                                                  |
| +--------------------+ +--------------------+ +--------------------+ +---------+ |
| | Eventos creados: 4 | | Cobros pagados:    | | Reembolsos simul.: | | Neto:   | |
| | Inscritos act.: 52 | | S/ 2,400.00        | | S/ 180.00          | |S/2,220.00|
| +--------------------+ +--------------------+ +--------------------+ +---------+ |
+----------------------------------------------------------------------------------+
| LISTADO DE MIS EVENTOS                                                           |
| +------------------------------------------------------------------------------+ |
| | Concierto Acústico [Publicado]    | 20 dic · 42/50 cupos · Neto: S/ 1,890.00 | |
| | [Ver detalle] [Editar -> event-form.php] [Cancelar]                          | |
| +------------------------------------------------------------------------------+ |
| | Taller PHP 8 [Borrador]           | 18 dic · 0/30 cupos  · Gratis            | |
| | [Ver detalle] [Editar -> event-form.php] [Eliminar]                          | |
| +------------------------------------------------------------------------------+ |
| | Feria Demo [Suspendido]           | 28 dic · 12/40 cupos · Neto: S/ 330.00   | |
| | [! Suspendido por moderación] Motivo: ... (No editable mientras esté susp.)  | |
| | [Ver detalle] [Editar (deshabilitado)]                                       | |
| +------------------------------------------------------------------------------+ |
+----------------------------------------------------------------------------------+
```

#### Sub-wireframes: Pestañas Asistentes, Ingresos, Reseñas (V2) y Validador QR (V2)

```text
PESTAÑA "ASISTENTES" (V1 / V3 CSV)
+----------------------------------------------------------------------------------+
| Evento: [ Concierto Acústico (42/50) v ]  Ocupación: [████████░░] 42 / 50 (84 %) |
|                                                        [ Exportar CSV (V3) ]     |
| Nombre       | Correo  | Fecha inscr. | Estado       | Pago simulado | QR (V2)   |
| Ana Quispe   | a@x.pe  | 10/12 14:20  | Confirmada   | Completado    | Pendiente |
| Luis Vega    | l@x.pe  | 11/12 09:10  | Validada QR  | Completado    | 12/12 20h |
|                                [ < Anterior ]  1 / 5  [ Siguiente > ]            |
+----------------------------------------------------------------------------------+

PESTAÑA "INGRESOS" (V1)
+----------------------------------------------------------------------------------+
| Evento: [ Todos mis eventos (o evento específico) v ]                            |
| Evento             | Confirmados | Cobros pagados | Reembolsos | Ingreso neto    |
| Concierto Acústico | 42          | S/ 1,980.00    | S/ 90.00   | S/ 1,890.00     |
| Feria Demo         | 12          | S/ 420.00      | S/ 90.00   | S/ 330.00       |
| TOTAL              | 54          | S/ 2,400.00    | S/ 180.00  | S/ 2,220.00     |
+----------------------------------------------------------------------------------+

PESTAÑA "RESEÑAS" (V2)
+----------------------------------------------------------------------------------+
| Evento: [ Concierto Acústico v ]        Promedio: ★ 4.7 de 5 (18 reseñas)        |
| • Carlos Ruiz · ★★★★★ · 21 dic 2026: "Muy puntual y bien organizado."            |
| • Ana Torres  · ★★★★☆ · 21 dic 2026: "Buen ambiente..."                          |
+----------------------------------------------------------------------------------+

PESTAÑA "VALIDADOR QR" (V2)
+----------------------------------------------------------------------------------+
| Validar entrada QR — Evento: [ Concierto Acústico v ]                            |
| LECTOR DE CÁMARA WEB              | INGRESO MANUAL DE CÓDIGO                     |
| +-------------------------------+ | Código de respaldo / token QR *              |
| |   [ Vista de cámara web ]     | | [ QRT-9F4K2M8X1P                 ]           |
| |   (librería local en vendor/) | | [ Validar entrada ]                          |
| +-------------------------------+ | -------------------------------------------- |
| [ Activar cámara ] [ Detener ]    | RESULTADO: [✓ ENTRADA VÁLIDA — CHECK-IN OK]  |
|                                   | (o [! Entrada ya utilizada / Otro evento])   |
+----------------------------------------------------------------------------------+
```

#### Móvil (360 px)

```text
+-------------------------------+
| Panel del organizador         |
| [ + Crear nuevo evento ]      |
| [Mis ev.|Asist.|Ingr.|Res.|QR]|  (barra de pestañas desplazable)
| +-------------+ +-----------+ |
| | Cobrado:    | | Neto:     | |
| | S/ 2,400.00 | |S/ 2,220.00| |
| +-------------+ +-----------+ |
| (En "Mis eventos":)           |
| +---------------------------+ |
| | Concierto Acústico [Publ.]| |
| | 20 dic · 42/50 · S/1,890  | |
| | [Editar] [Cancelar]       | |
| +---------------------------+ |
| +---------------------------+ |
| | Feria Demo [Suspendido]   | |
| | [! Suspendido por mod.]   | |
| | [Editar deshabilitado]    | |
| +---------------------------+ |
| (En "Asistentes": selector +  |
|  tarjetas apiladas + pagin.)  |
+-------------------------------+
```

---

### 5.8 Crear / Editar evento con selector de galería (`public/event-form.php`) — V1

Página dedicada (`require_page_auth`), con navbar estándar y footer. En modo edición (`event-form.php?id=...`), si el evento está en `status = 'suspended'`, se muestra bloqueado con el aviso `"Suspendido por moderación"`.

#### Escritorio (>= 1024 px)

```text
+----------------------------------------------------------------------------------+
| Navbar estándar                                                                  |
+----------------------------------------------------------------------------------+
| < Volver al panel del organizador                                                |
| Crear evento (o Editar evento)                                                   |
+----------------------------------------------------------------------------------+
| (Si se abre un evento en estado suspended:)                                      |
| [! Suspendido por moderación] Este evento está suspendido y no puede editarse.   |
| [ Volver al panel del organizador ]                                              |
+----------------------------------------------------------------------------------+
| +------------------------------------------+  +--------------------------------+ |
| | DATOS PRINCIPALES                        |  | PORTADA DE GALERÍA             | |
| | Título del evento *                      |  | Vista previa (16:9):           | |
| | [ Taller de Diseño Web Accesible       ] |  | +----------------------------+ | |
| |                                          |  | |   [Imagen seleccionada o   | | |
| | Categoría *          Estado *            |  | |    default.jpg]            | | |
| | [ Educación      v]  [ Publicado     v]  |  | +----------------------------+ | |
| |                                          |  | Archivo: educacion-01.webp     | |
| | Descripción *                            |  | [ Usar imagen por defecto ]    | |
| | [ Descripción detallada del evento...  ] |  |                                | |
| |                                          |  | Elegir de la galería:          | |
| | Modalidad *                              |  | +------+ +------+ +------+     | |
| | (•) Presencial  ( ) Online  ( ) Híbrido  |  | |img 01| |img 02| |img 03|     | |
| |                                          |  | +------+ +------+ +------+     | |
| | (Presencial / Híbrido exigen:)           |  | +------+ +------+ +------+     | |
| | Ciudad *             Dirección *         |  | |img 04| |img 05| |img 06|     | |
| | [ Lima            ]  [ Jr. Unión 450   ] |  | +------+ +------+ +------+     | |
| | (Online / Híbrido exigen:)               |  | (Solo archivos locales de      | |
| | Enlace virtual * (http:// o https://)    |  |  events/; sin subida ni URL)   | |
| | [ https://meet.ejemplo.local/sala      ] |  |                                | |
| |                                          |  +--------------------------------+ |
| | Inicio *               Fin *             |                                     |
| | [ 2026-12-20 18:00 ]   [ 2026-12-20 20:00 ]                                    |
| |                                                                                |
| | Aforo máximo *         Precio (S/ PEN) *                                       |
| | [ 30               ]   [ 0.00          ] (0 = Gratis)                          |
| |                                                                                |
| | [ Cancelar ]                                           [ Guardar evento ]      |
| +--------------------------------------------------------------------------------+
```

#### Móvil (360 px)

```text
+-------------------------------+
| [Eventos]             [ ≡ ]   |
+-------------------------------+
| < Volver al panel             |
| Crear evento                  |
| (Si suspended: aviso bloqueado|
|  "Suspendido por moderación") |
| Título *                      |
| [                           ] |
| Categoría * / Estado *        |
| [ Educación v] [Publicado v]  |
| Descripción *                 |
| [                           ] |
| Modalidad *                   |
| (•)Presencial ()Online ()Híbr |
| Ciudad * / Dirección *        |
| [                           ] |
| Enlace virtual * (si aplica)  |
| [ https://...               ] |
| Inicio * / Fin *              |
| [ dd/mm/aaaa hh:mm          ] |
| [ dd/mm/aaaa hh:mm          ] |
| Aforo *         Precio (S/) * |
| [ 30 ]          [ 0.00 ]      |
| Portada (galería local):      |
| [ Vista previa 16:9         ] |
| [img01] [img02] [img03]       |
| [ Usar imagen por defecto ]   |
| [ Cancelar ] [Guardar evento] |
+-------------------------------+
```

---

### 5.9 Chat general y salas (`public/chat.php`) — V2

#### Escritorio (>= 1024 px)

```text
+----------------------------------------------------------------------------------+
| Chat y salas de conversación                                                     |
+----------------------------------+-----------------------------------------------+
| SALAS                            | # Sala privada: Equipo Demo        [Código/Info]|
| [+ Crear sala] [Unirse c/código] | Estado: En vivo (act. cada 3.5 s) [SUPUESTO]  |
| -------------------------------- | --------------------------------------------- |
| GENERAL                          |            [ Cargar mensajes anteriores ]     |
| • # Chat general                 |                                               |
|                                  | [LR] Luis Rojas · 19:41                       |
| SALAS PÚBLICAS                   | +-----------------------------------+         |
| • # Tech Lima (Unido)            | | ¿A qué hora empieza el registro?  |         |
| • # Conciertos Verano  [Unirme]  | +-----------------------------------+         |
|                                  |                                               |
| MIS SALAS PRIVADAS               |                                    Tú · 19:42 |
| > # Equipo Demo  (Dueño)         |          +----------------------------------+ |
|                                  |          | A las 19:30 abrimos puertas.     | |
| -------------------------------- |          +----------------------------------+ |
| GESTIÓN DE SALA PRIVADA (Dueño)  |                                               |
| Código: [ PRV-7X9K2M ] [Regen.]  | --------------------------------------------- |
| Miembros (3):                    | [ Escribe un mensaje (máx. 500 caract.)...  ] |
| • Ana Quispe (Dueño)             | 468/500 restantes                 [ Enviar ]  |
| • Luis Rojas         [Expulsar]  |                                               |
+----------------------------------+-----------------------------------------------+
```

#### Sub-wireframe: Modales Crear Sala y Unirse por Código (V2)

```text
+--------------------------------------+   +--------------------------------------+
| Crear nueva sala                 [X] |   | Unirse a sala privada            [X] |
+--------------------------------------+   +--------------------------------------+
| Nombre de la sala *                  |   | Ingresa el código de invitación *    |
| [                                  ] |   | [ PRV-XXXXXX                       ] |
| Descripción (opcional)               |   |                                      |
| [                                  ] |   | (Si el código no es válido o no      |
| Tipo de sala *                       |   |  existe: "Código de invitación       |
| (•) Pública (visible en directorio)  |   |  inválido o expirado.")              |
| ( ) Privada (solo con código)        |   |                                      |
| [ Cancelar ]         [ Crear sala ]  |   | [ Cancelar ]          [ Unirse ]     |
+--------------------------------------+   +--------------------------------------+
```

#### Móvil (360 px)

```text
+-------------------------------+
| [< Salas] # Equipo Demo [Info]|
| En vivo · cada 3.5 s [SUPUESTO|
|-------------------------------|
| [ Cargar anteriores ]         |
| [LR] Luis · 19:41             |
| +---------------------+       |
| | ¿A qué hora abre?   |       |
| +---------------------+       |
|                    Tú · 19:42 |
|       +---------------------+ |
|       | A las 19:30.        | |
|       +---------------------+ |
|-------------------------------|
| [ Escribe un mensaje... ] [>] |
+-------------------------------+
(En vista "< Salas" muestra la lista vertical de General, Públicas, Privadas y botones Crear / Unirse por código)
```

---

### 5.10 Descripción breve de vistas V3 (Opcional, por prioridad)

1. **Panel de administración (`public/admin.php`, prioridad #1):** Encabezado con 4 tarjetas de resumen global (usuarios activos/suspendidos, eventos por estado, inscripciones totales, ingresos simulados acumulados) y 3 pestañas de tabla filtrable: **Eventos** (suspender/reactivar registrando motivo; al reactivar vuelve a `published`), **Usuarios** (suspender/reactivar cuentas bloqueando autossuspensión) y **Reseñas** (alternar `visible` / `hidden`).
2. **Exportación CSV (`public/organizer-dashboard.php`, prioridad #2):** Botón secundario `Exportar asistentes (CSV)` en la barra de herramientas de la pestaña *Asistentes*.
3. **Notificaciones *in-app* (desplegable en navbar común, prioridad #3):** Icono de campana con contador de no leídas en la barra superior (`header.php` / `layout.js`), sin página propia. Al abrirse despliega un popover con las últimas notificaciones, marcado individual y botón `Marcar todas como leídas`:

```text
                             [ 🔔 2 ]  [AVATAR v]
                             +----------------------------------+
                             | Notificaciones  [Marcar leídas]  |
                             +----------------------------------+
                             | • [●] Inscripción confirmada     |
                             |   Taller PHP 8 · hace 5 min      |
                             +----------------------------------+
                             | • [●] Nuevo asistente            |
                             |   Ana Quispe en Concierto · 1 h  |
                             +----------------------------------+
                             |   Evento actualizado             |
                             |   Foro Emprendimiento · ayer     |
                             +----------------------------------+
```
*(Si no existen notificaciones muestra: `"No tienes notificaciones pendientes."`)*

4. **Vista de calendario (`public/calendar.php`, prioridad #4):** Grilla mensual (y conmutador semanal) con navegación mes anterior/siguiente y chips clicables de eventos publicados que enlazan a `event.php`.
5. **Vista de mapa (`public/map.php`, prioridad #5):** Lienzo de mapa Leaflet alojado localmente en `public/assets/vendor/leaflet/` (sin CDN) con tiles OpenStreetMap, filtros rápidos de categoría/modalidad (`Presencial`/`Híbrido`) y popup con tarjeta resumen hacia `event.php`. **Fallback sin internet:** si los tiles no cargan o no hay conexión, muestra aviso claro y presenta la **lista de eventos** georreferenciados con enlace a `event.php`.
6. **Sala automática por evento (`RF-33`):** Enlace directo `Ir a la sala del evento` visible en `event.php` cuando el evento publicado tiene una sala vinculada en `chat_rooms.event_id`.

---

## 6. Datos por pantalla, acciones y estados

> **Regla estricta de alcance:** Esta sección describe únicamente tablas y columnas de `database/schema.sql`, acciones de interfaz y estados visuales. No define rutas ni contratos de API.

### 6.1 Inicio y Catálogo (`public/index.php`)

- **Datos mostrados (`schema.sql`):**
  - Filtros: `categories.id`, `categories.name`, `categories.slug`, `categories.is_active`.
  - Tarjetas: `events.id`, `events.title`, `events.cover_image`, `events.modality`, `events.city`, `events.location_address`, `events.start_datetime`, `events.end_datetime`, `events.price`, `events.currency`, `events.capacity`, `events.status`, `categories.name`, conteo calculado de `registrations` (`status IN ('confirmed', 'checked_in')`), y estado en `favorites` (`user_id`, `event_id`) si hay sesión.
  - Vigencia por defecto: solo muestra eventos con `events.status = 'published'`, `users.status = 'active'` y `events.end_datetime >= NOW()`; el control opcional `"Incluir pasados"` (desactivado por defecto) omite el filtro de `end_datetime`.
- **Acciones del usuario:** Buscar por texto (`events.title`, `events.description`, `events.city` y `events.location_address`), combinar filtros (categoría, fechas `start_datetime`/`end_datetime`, gratuito/pago, `modality`, `"Incluir pasados"`), ordenar, paginar, abrir detalle y marcar/quitar favorito.
- **Estados:**
  - *Carga:* Esqueleto de 6 tarjetas grises con animación sutil y botones de paginación deshabilitados.
  - *Vacío:* Ilustración/icono SVG de calendario vacío, texto `"No encontramos eventos vigentes con esos filtros. Puedes activar «Incluir pasados» o limpiar los filtros."` (o `"No encontramos eventos que coincidan con tu búsqueda."` si `"Incluir pasados"` ya está activo) y botón `Limpiar filtros`.
  - *Error:* Banner de error con mensaje `"No pudimos cargar el catálogo de eventos. Intenta nuevamente."` y botón `Reintentar`.

### 6.2 Detalle del evento (`public/event.php`)

- **Datos mostrados (`schema.sql`):**
  - Evento: `events.title`, `events.description`, `events.modality`, `events.location_address`, `events.city`, `events.online_url` (visible **únicamente** si el usuario autenticado es `events.organizer_id` o tiene `registrations.status IN ('confirmed', 'checked_in')`), `events.start_datetime`, `events.end_datetime`, `events.capacity`, `events.price`, `events.currency`, `events.cover_image`, `events.status`, `events.cancellation_reason`, `events.moderation_reason` (visible para dueño o administrador si `status = 'suspended'`).
  - Relacionados: `categories.name`, `users.full_name` (organizador), conteo de `registrations.status IN ('confirmed', 'checked_in')`, `favorites` del usuario actual.
  - V2 Reseñas: `reviews.rating`, `reviews.comment`, `reviews.created_at`, `reviews.updated_at`, `reviews.status` (`visible` en V3), `users.full_name`, `users.avatar`.
- **Acciones del usuario:** Inscribirse (gratuito o abriendo modal de pago simulado), cancelar propia inscripción si aún no inicia, agregar/quitar favorito, copiar `online_url` si está desbloqueado, publicar/editar/eliminar propia reseña (V2 si cumple `RN-04`), o ir a editar/administrar evento si es dueño y no está `suspended`.
- **Estados:**
  - *Carga:* Esqueleto de banner 16:9, bloque de título y tarjeta lateral de compra.
  - *Enlace virtual bloqueado (`online` / `hybrid`):* Si el usuario es visitante o no posee `registrations.status IN ('confirmed', 'checked_in')` (ni es el dueño), no se entrega ni muestra `events.online_url`; en su lugar se renderiza el bloque con candado y el texto exacto `"Inscríbete para ver el enlace"`.
  - *Evento suspendido visto por su dueño (`events.status = 'suspended'`):* Muestra insignia `Suspendido`, banner `"Suspendido por moderación"` (con `events.moderation_reason` si existe) y oculta o deshabilita el acceso a edición.
  - *Vacío (en reseñas V2):* `"Aún no hay reseñas para este evento. Sé el primero en opinar cuando finalice."`
  - *Error:* Pantalla centrada para evento inexistente o no visible (`draft`/`suspended` ajeno): `"Este evento no está disponible o no existe."` + botón `Volver al catálogo`; en modal de pago rechazado: `"El pago simulado fue rechazado. No se realizó ningún cobro ni se reservó cupo."` con opción de reintentar.

### 6.3 Login y Registro (`public/login.php`, `public/register.php`)

- **Datos mostrados/capturados (`schema.sql`):**
  - Login: `users.email`, entrada de contraseña comparada con `users.password_hash`, verificación de `users.status`.
  - Registro: `users.full_name`, `users.email`, contraseña para `users.password_hash`.
- **Acciones del usuario:** Enviar formulario, alternar visibilidad de contraseña, navegar entre login y registro.
- **Estados:**
  - *Carga:* Botón principal deshabilitado con etiqueta `"Ingresando..."` o `"Creando cuenta..."`.
  - *Vacío:* No aplica (formularios estáticos iniciales).
  - *Error:* Alerta inline superior (`"Correo o contraseña incorrectos."`, `"Tu cuenta ha sido suspendida."`, `"Este correo ya está registrado."`) y mensajes debajo de cada campo inválido.

### 6.4 Mi perfil (`public/profile.php`)

- **Datos mostrados/editados (`schema.sql`):**
  - `users.full_name`, `users.email` (solo lectura `[SUPUESTO]`), `users.bio`, `users.phone`, `users.avatar`, `users.created_at`, y actualización de `users.password_hash` validando contraseña actual.
- **Acciones del usuario:** Editar nombre/teléfono/biografía, elegir avatar de galería o volver a iniciales por defecto, actualizar contraseña.
- **Estados:**
  - *Carga:* Esqueleto del bloque de perfil y cuadrícula de avatares.
  - *Vacío (sin avatares en carpeta):* `"No hay avatares preestablecidos disponibles. Se usarán tus iniciales."`
  - *Error:* Validación inline (`"La contraseña actual no es correcta."`, `"La imagen seleccionada no es válida."`) o banner superior con botón `Reintentar`.

### 6.5 Mis inscripciones (`public/my-registrations.php`)

- **Datos mostrados (`schema.sql`):**
  - `registrations.id`, `registrations.status`, `registrations.amount_paid`, `registrations.qr_token` (V2), `registrations.checked_in_at` (V2), `registrations.registered_at`, `registrations.cancelled_at`.
  - `events.id`, `events.title`, `events.cover_image`, `events.modality`, `events.city`, `events.location_address`, `events.online_url` (visible cuando `registrations.status IN ('confirmed', 'checked_in')`), `events.start_datetime`, `events.end_datetime`, `events.status`.
  - `payments.status`, `payments.simulated_method`, `payments.reference_code`, `payments.paid_at`, `payments.refunded_at`, `payments.refund_reason`.
- **Acciones del usuario:** Cambiar de pestaña (`Próximas`, `Pasadas`, `Canceladas`), abrir modal de comprobante y código QR (V2), imprimir/descargar vista de entrada (V2), cancelar inscripción antes de `events.start_datetime`.
- **Estados:**
  - *Carga:* 3 tarjetas esqueleto horizontales.
  - *Vacío (por pestaña):* `"Aún no tienes inscripciones en esta sección."` + botón `Explorar eventos`.
  - *Error:* `"No pudimos cargar tus inscripciones."` + `Reintentar`.

### 6.6 Mis favoritos (`public/my-favorites.php`)

- **Datos mostrados (`schema.sql`):**
  - `favorites.created_at` y datos de tarjeta de `events` (`id`, `title`, `cover_image`, `modality`, `city`, `start_datetime`, `price`, `capacity`, `status`) + `categories.name` + cupos calculados desde `registrations`.
- **Acciones del usuario:** Quitar de favoritos (actualiza lista al instante), abrir detalle del evento.
- **Estados:**
  - *Carga:* Grilla de 3 tarjetas esqueleto.
  - *Vacío:* `"Todavía no has guardado eventos en favoritos."` + botón `Descubrir eventos`.
  - *Error:* `"Ocurrió un problema al cargar tus favoritos."` + `Reintentar`.

### 6.7 Panel del organizador (`public/organizer-dashboard.php`)

- **Datos mostrados (`schema.sql`):**
  - Pestaña *Mis eventos*: `events.id`, `events.title`, `events.modality`, `events.city`, `events.start_datetime`, `events.end_datetime`, `events.capacity`, `events.price`, `events.currency`, `events.status`, `events.cancellation_reason`, `events.moderation_reason` (V3 si `status = 'suspended'`), `categories.name` y conteo de `registrations` (`status IN ('confirmed', 'checked_in')`).
  - Pestaña *Asistentes*: `registrations.id`, `registrations.status`, `registrations.amount_paid`, `registrations.registered_at`, `registrations.checked_in_at` (V2), `users.full_name`, `users.email`, `payments.status`, `payments.reference_code`.
  - Pestaña *Ingresos*: agregaciones sobre `payments.amount` y `payments.status` (`completed`, `refunded`) por evento y totales del organizador.
  - Pestaña *Reseñas* (V2): `reviews.rating`, `reviews.comment`, `reviews.created_at`, `reviews.status` (solo `visible` o indicador si aplica), `users.full_name`, `events.title`.
  - Pestaña *Validador QR* (V2): `registrations.qr_token`, `registrations.status`, `registrations.checked_in_at`, `users.full_name`, `events.id`.
- **Acciones del usuario:** Cambiar entre las 5 pestañas (`Mis eventos`, `Asistentes`, `Ingresos`, `Reseñas`, `Validador QR`), ir a `public/event-form.php` para crear o editar evento (botón `Editar` deshabilitado cuando `events.status = 'suspended'`, mostrando aviso `"Suspendido por moderación"`), eliminar evento (solo si `0` inscritos) o cancelar evento (si `>= 1` inscrito, con motivo opcional), revisar tabla paginada de asistentes, validar QR por cámara o código manual (V2) y exportar CSV (V3).
- **Estados:**
  - *Carga:* Esqueleto en tarjetas de resumen, listado de eventos y filas de tabla.
  - *Vacío:* Por pestaña: `"Todavía no has creado ningún evento."` + botón `Crear mi primer evento`; `"Aún no hay personas inscritas en este evento."`; `"No hay movimientos de pagos simulados todavía."`; `"Este evento aún no tiene reseñas."`
  - *Error:* Alerta de fallo de carga con `Reintentar`; bloqueo al intentar editar evento `suspended` (`"Suspendido por moderación"`); errores en validador QR (`"Entrada no válida o perteneciente a otro evento."` / `"Esta entrada ya fue validada el 12/12/2026 a las 20:04."`).

### 6.8 Crear / Editar evento (`public/event-form.php`)

- **Datos mostrados/capturados (`schema.sql`):**
  - `events.id`, `events.organizer_id`, `events.category_id`, `events.title`, `events.description`, `events.modality`, `events.location_address`, `events.city`, `events.latitude`, `events.longitude` (V3), `events.online_url`, `events.start_datetime`, `events.end_datetime`, `events.capacity`, `events.price`, `events.currency`, `events.cover_image`, `events.status`, `events.moderation_reason` (V3).
  - Relacionados: `categories.id`, `categories.name`, `categories.is_active`; conteo activo de `registrations` (`status IN ('confirmed', 'checked_in')`) al editar para validar `capacity`.
- **Acciones del usuario:** Crear evento nuevo, editar evento propio (`status <> 'suspended'`), alternar `modality` (mostrando/exigiendo `city` + `location_address` en `in_person`, `online_url` en `online`, o los tres en `hybrid`), seleccionar portada de la galería `public/assets/img/events/` o usar `default.jpg`, elegir `status` (`draft` o `published`), guardar o cancelar volviendo a `public/organizer-dashboard.php`.
- **Estados:**
  - *Carga:* Esqueleto de formulario y grilla de miniaturas de galería (al editar, mientras carga la ficha del evento).
  - *Vacío (sin imágenes adicionales en galería):* `"No hay imágenes adicionales en la galería; se usará la imagen por defecto."`
  - *Error / Bloqueo:* Validaciones inline por campo (`location_address`, `city`, `online_url` iniciando con `http://` o `https://`, `end_datetime > start_datetime`, `capacity` menor a inscritos confirmados, imagen inválida de galería), evento inexistente o ajeno (`403`/`404`) y **evento suspendido (`events.status = 'suspended'`)**: reemplaza o bloquea el formulario mostrando alerta `"Suspendido por moderación"` (`events.moderation_reason` si existe) y botón `Volver al panel del organizador`.

### 6.9 Chat general y salas (`public/chat.php`)

- **Datos mostrados (`schema.sql`):**
  - Salas: `chat_rooms.id`, `chat_rooms.name`, `chat_rooms.description`, `chat_rooms.room_type` (`general`, `public`, `private`), `chat_rooms.created_by`, `chat_rooms.invite_code` (solo mostrado al creador de sala privada), `chat_rooms.is_active`.
  - Miembros: `chat_room_members.room_id`, `chat_room_members.user_id`, `chat_room_members.role`, `users.full_name`.
  - Mensajes: `chat_messages.id`, `chat_messages.room_id`, `chat_messages.user_id`, `chat_messages.message`, `chat_messages.created_at`, `users.full_name`, `users.avatar`.
- **Acciones del usuario:** Seleccionar chat general o sala pública, crear sala pública o privada, unirse a sala privada mediante `invite_code`, enviar mensaje (máx. 500 caracteres), cargar historial anterior, regenerar `invite_code` o expulsar miembros si es dueño de sala privada.
- **Estados:**
  - *Carga:* Esqueleto de 5 burbujas en hilo y estado `"Conectando a la sala..."`.
  - *Vacío (sala sin mensajes):* `"Aún no hay mensajes en esta sala. ¡Inicia la conversación!"`
  - *Error:* `"No se pudo enviar el mensaje. Verifica tu conexión local."`, `"Código de invitación inválido."` o banner de polling pausado cuando la pestaña pierde el foco.

### 6.10 Resumen de datos y estados para V3 (Opcional)

- **Administración (`public/admin.php`):** Lee métricas y modera `events.status` (`suspended`/`published`, `moderation_reason`, `moderated_by`, `moderated_at`), `users.status` (`suspended`/`active`, `suspension_reason`, `suspended_at`) y `reviews.status` (`visible`/`hidden`, `moderated_by`, `moderated_at`). Estados vacío/error equivalentes a tablas de gestión.
- **Calendario y Mapa (`public/calendar.php`, `public/map.php`):** Leen `events` (`id`, `title`, `modality`, `city`, `location_address`, `latitude`, `longitude`, `start_datetime`, `end_datetime`, `status = 'published'`) con `users.status = 'active'`. Estado vacío si un mes o área no tiene eventos. En `public/map.php`, ante falta de conexión para cargar tiles OSM de Leaflet, pasa automáticamente al fallback mostrando la **lista de eventos** con aviso informativo.
- **Notificaciones en desplegable del navbar:** Leen `notifications` (`id`, `type`, `title`, `body`, `reference_type`, `reference_id`, `is_read`, `created_at`). Estado vacío: `"No tienes notificaciones pendientes."`

---

## 7. Componentes reutilizables

1. **Botones:**
   - Variantes: `.btn--primary` (fondo `#4338CA`, texto blanco), `.btn--secondary` (borde `--color-border-strong`, fondo blanco), `.btn--accent` (fondo `#C2410C`, texto blanco), `.btn--ghost` (transparente para acciones de barra), `.btn--danger` (fondo `#B91C1C`, texto blanco), `.btn--success` (fondo `#15803D`, texto blanco, usado en confirmación QR).
   - Tamaños: `.btn--sm` (36 px alto en tablas/filtros), estándar (44 px alto para cumplir objetivo táctil), `.btn--block` (100 % en móvil/modales).
   - Estados: `:hover`, `:focus-visible` con `--focus-ring`, `[disabled]` con opacidad `0.55` y `.is-loading` con texto progresivo (`Guardando...`).

2. **Tarjeta de evento:**
   - Anatomía vertical: cabecera 16:9 (`events.cover_image` o `default.jpg`, con `object-fit: cover`), botón flotante de favorito en esquina superior derecha (`44×44 px` área táctil), fila de 2 insignias (Categoría + Modalidad, más `Finalizado` si el usuario activó `"Incluir pasados"` y `end_datetime < ahora`), título en máximo 2 líneas (`line-clamp`), fecha/hora (`America/Lima`), ciudad/modalidad y pie dividido (precio en `S/` o `Gratis` + cupos restantes o `Agotado`).
   - Toda la tarjeta enlaza al detalle por el título/imagen manteniendo el botón de favorito independiente (nunca botones anidados dentro de un `<a>`).

3. **Insignias de estado (badges) y bloque de enlace bloqueado:**

| Contexto | Valor técnico | Etiqueta visible (ES) | Estilo visual |
|---|---|---|---|
| Evento (`events.status`) | `draft` | `Borrador` | Fondo `--color-bg-subtle`, texto `--color-neutral-text` |
| Evento | `published` | `Publicado` | Fondo `--color-success-soft`, texto `--color-success-text` |
| Evento | `cancelled` | `Cancelado` | Fondo `--color-danger-soft`, texto `--color-danger` |
| Evento (V3) | `suspended` | `Suspendido` *(dueño ve además aviso `"Suspendido por moderación"`)* | Fondo `--color-warning-soft`, texto `--color-warning-text` + icono advertencia |
| Evento pasado (con `"Incluir pasados"`) | `end_datetime < NOW()` | `Finalizado` | Fondo `--color-bg-subtle`, texto `--color-neutral-text` |
| Modalidad (`events.modality`) | `in_person` | `Presencial` | Fondo `--color-bg-subtle`, texto `--color-neutral-text` |
| Modalidad | `online` | `Online` | Fondo `--color-info-soft`, texto `--color-info-text` |
| Modalidad | `hybrid` | `Híbrido` | Fondo `--color-hybrid-soft`, texto `--color-hybrid-text` |
| Inscripción (`registrations.status`) | `confirmed` | `Confirmada` | Fondo `--color-success-soft`, texto `--color-success-text` |
| Inscripción (V2) | `checked_in` | `Asistencia validada` | Fondo `--color-success-soft`, texto `--color-success-text` + icono check |
| Inscripción | `cancelled_by_user` | `Cancelada por ti` | Fondo `--color-bg-subtle`, texto `--color-neutral-text` |
| Inscripción | `cancelled_by_organizer` | `Cancelada por organizador` | Fondo `--color-danger-soft`, texto `--color-danger` |
| Pago simulado (`payments.status`) | `completed` | `Pago simulado completado` | Fondo `--color-success-soft`, texto `--color-success-text` |
| Pago simulado | `failed` | `Pago simulado rechazado` | Fondo `--color-danger-soft`, texto `--color-danger` |
| Pago simulado | `refunded` | `Reembolsado (100 %)` | Fondo `--color-info-soft`, texto `--color-info-text` |
| Cupos | `0` disponibles | `Agotado` | Fondo `--color-danger-soft`, texto `--color-danger` |
| Cupos `[SUPUESTO]` | `1` a `5` disponibles | `Últimos cupos` | Fondo `--color-accent-soft`, texto `--color-accent` |
| Reseña V3 (`reviews.status`) | `visible` / `hidden` | `Visible` / `Oculta` | Éxito / Neutro |
| Usuario V3 (`users.status`) | `active` / `suspended` | `Activo` / `Suspendido` | Éxito / Peligro |

   - **Bloque de enlace virtual (`online_url`):** En eventos `online` e `hybrid`, cuando el usuario tiene `registrations.status IN ('confirmed', 'checked_in')` o es el dueño, muestra la URL con enlace y botón `Copiar enlace`. Cuando está bloqueado (visitante o usuario sin inscripción activa), muestra un contenedor en `--color-bg-subtle` con borde `--color-border`, icono candado SVG y el texto `"Inscríbete para ver el enlace"`.

4. **Formularios y validación:**
   - Grupos verticales con separación `--space-4`; cada campo incluye `<label>` visible arriba (nunca solo placeholder), asterisco `*` en obligatorios con leyenda superior, control con altura mínima `44 px` y borde `--color-border-strong`, texto de ayuda opcional y contenedor inferior para error vinculado con `aria-describedby`.
   - En error: borde `--color-danger`, `aria-invalid="true"` e icono/texto de error explícito debajo del campo.

5. **Modal:**
   - Contenedor centrado con `--color-overlay`, ancho máximo `520 px` (`720 px` en vista ampliada), cabecera fija con título `H2/H3` y botón cerrar (`X`), cuerpo con scroll interno si excede `80vh`, pie con acción secundaria a la izquierda y principal a la derecha.
   - Comportamiento: captura `Escape`, atrapa foco (`Tab` cíclico dentro del modal) y devuelve el foco al botón que lo abrió al cerrarse.

6. **Toasts:**
   - Contenedor fijo en esquina superior derecha (escritorio) o parte superior centrada (móvil), `role="status"` / `aria-live="polite"`.
   - Máximo 3 toasts simultáneos, autocierre a los `4.5 s` `[SUPUESTO]` (pausable o cerrable manualmente con `X`), variantes éxito, info, advertencia y error.

7. **Selector de galería de imágenes:**
   - **Para portadas (`events.cover_image`):** Vista previa `16:9` arriba + botón `Usar imagen por defecto` + grilla responsiva (`3` columnas en móvil, `4`–`5` en escritorio) de miniaturas provenientes de `public/assets/img/events/`. Cada miniatura es un botón tipo radio/selección con borde grueso `--color-primary` y check en esquina cuando está activa. No existe campo `<input type="file">` ni campo de URL externa.
   - **Para avatares (`users.avatar`):** Opción predeterminada `Usar iniciales` + grilla circular (`48×48 px`) con las imágenes de `public/assets/img/avatars/`.

8. **Estrellas de calificación (V2):**
   - **Modo lectura:** 5 iconos SVG de estrella (`16×16 px`) en `--color-star-active` / `--color-star-empty` + promedio numérico (`4.7`) + conteo (`(18)`), con `aria-label="Calificación promedio: 4.7 de 5 estrellas"`.
   - **Modo interactivo:** Grupo de 5 botones/radios (`1` a `5` estrellas) de tamaño `36×36 px` con etiqueta accesible (`"1 estrella"`, ..., `"5 estrellas"`), soporte de teclado con flechas y hover progresivo.

9. **Burbujas de chat (V2):**
   - **Mensajes de terceros:** Alineados a la izquierda, avatar circular pequeño (`32×32 px`), nombre en negrita arriba, burbuja con fondo `--color-bg-subtle`, texto `--color-text-primary` y hora a la derecha.
   - **Mensajes propios:** Alineados a la derecha, fondo `--color-primary-soft` con borde sutil o `--color-primary` con texto blanco `[SUPUESTO]` (se recomienda `--color-primary-soft` con texto `--color-text-primary` y etiqueta `"Tú"` para mantener descanso visual en conversaciones largas).

10. **Tabla de asistentes:**
    - Escritorio: tabla semántica (`<thead>`, `<th scope="col">`) con columnas `Asistente`, `Correo`, `Fecha de inscripción`, `Estado`, `Pago simulado` y `Asistencia QR (V2)`. Filas con altura cómoda (`48 px`) y estado hover sutil.
    - Móvil (`< 768 px`): cada fila `<tr>` se apila como tarjeta compacta mostrando etiqueta-valor (`data-label` o estructura flexible) para evitar scroll horizontal forzado.

11. **Paginación:**
    - Botón `Anterior`, números de página con ventana acotada (máximo 5 botones visibles + elipsis si hay muchas páginas `[SUPUESTO]`), indicador `aria-current="page"` en la página activa y botón `Siguiente`. En móvil muestra `Anterior` · `Página X de Y` · `Siguiente`.

12. **Navbar:**
    - Barra fija superior (`64 px`) con marca a la izquierda, enlaces centrales según estado de sesión y versión, y controles de usuario a la derecha.
    - **Visitante:** `Explorar` (+ `Calendario`, `Mapa` en V3) · `Iniciar sesión`, `Crear cuenta`.
    - **Autenticado:** `Explorar` · `Mis inscripciones` · `Favoritos` · `Mis eventos` · `Chat` (V2) · (+ `Calendario`, `Mapa` en V3) · icono campana con contador de no leídas (desplegable de notificaciones *in-app* en V3, sin página propia) · menú de usuario con avatar e ítem `Mi perfil`, `Panel Admin` (solo si `role = 'admin'` en V3) y `Cerrar sesión`.
    - **Móvil:** Marca + campana de notificaciones (V3) + botón hamburguesa `≡` que abre un panel vertical colapsable con todos los enlaces en tamaño táctil `>= 44 px`.

13. **Footer:**
    - Fondo `--color-bg-dark`, texto `--color-text-footer`, distribuido en 2 bloques: resumen de la plataforma y aviso permanente `"Plataforma de demostración local — Todos los pagos son 100 % simulados en S/ (PEN)."`

---

## 8. Flujos clave paso a paso

### 8.1 Registro a evento gratuito

1. El usuario abre `public/event.php` desde el catálogo (`public/index.php`) y verifica título, fecha, modalidad y cupos disponibles (`> 0`).
2. **Si es visitante:** Al pulsar `Inscribirme`, el sistema muestra un modal o redirige a `public/login.php?next=event.php?id=...`; tras iniciar sesión regresa al evento.
3. **Validaciones previas visibles:** Si es el organizador dueño del evento, el botón `Inscribirme` no se muestra (en su lugar ve `Administrar evento` y nota informativa). Si el evento ya inició, está cancelado o tiene `0` cupos, el botón aparece deshabilitado con la etiqueta correspondiente (`Inscripciones cerradas`, `Evento cancelado` o `Agotado`).
4. **Confirmación:** Al pulsar `Inscribirme gratis`, el botón entra en estado de carga (`Procesando...`) y envía la solicitud con token CSRF válido.
5. **Respuesta exitosa:** La interfaz cambia el botón a insignia `Confirmada`, actualiza el contador de cupos restantes (`cupos - 1`), reemplaza el bloque `"Inscríbete para ver el enlace"` por el campo visible `online_url` (permanece visible en estados `confirmed` y `checked_in`) si el evento es `online` o `hybrid`, y muestra un toast: `"¡Inscripción confirmada! Ya puedes verla en Mis inscripciones."`
6. **Caso de error / concurrencia:** Si otro usuario tomó el último cupo simultáneamente o ya estaba inscrito, se muestra alerta clara (`"Lo sentimos, los cupos acaban de agotarse."` o `"Ya tienes una inscripción activa en este evento."`) y se refresca la disponibilidad en pantalla.

### 8.2 Registro a evento de pago simulado (incluido fallo de pago)

1. En `public/event.php`, para un evento con `price > 0`, el usuario autenticado pulsa `Inscribirme (S/ 45.00)`.
2. Se abre el **Modal de pago simulado** con banner destacado en `--color-accent-soft`: `"Pago simulado de demostración — No ingreses tarjetas ni cuentas reales."`
3. El usuario revisa resumen del evento, cantidad (`1 cupo`), monto total (`S/ 45.00`), selecciona un método ficticio (`Tarjeta simulada`, `Billetera simulada` o `Transferencia simulada`) y elige el resultado de prueba (`Simular pago exitoso` por defecto, o `Simular pago rechazado`).
4. Pulsa `Confirmar pago simulado` (botón deshabilitado durante la petición para evitar doble envío).
5. **Rama A — Pago simulado exitoso:**
   - El servidor registra la inscripción `confirmed` (bloqueando fila del evento), crea el pago `completed` con el monto congelado y genera `reference_code` (y `qr_token` en V2).
   - El modal muestra vista de éxito con código `SIM-...`, resumen y botón `Ir a Mis inscripciones`. Al cerrarse, el detalle ya muestra `Confirmada` y desbloquea `online_url` (cambiando de `"Inscríbete para ver el enlace"` al enlace real en eventos `online`/`hybrid`, visible también en `checked_in`).
6. **Rama B — Pago simulado rechazado (fallo):**
   - El servidor no crea inscripción ni consume cupo del evento (hace rollback y registra intento `failed` para trazabilidad).
   - El modal permanece abierto mostrando alerta en rojo (`--color-danger-soft`): `"El pago simulado fue rechazado. No se reservó ningún cupo ni se realizó cobro. Puedes cambiar el resultado e intentar nuevamente."`
   - El botón `Reintentar pago simulado` queda habilitado de inmediato.

### 8.3 Crear / Editar evento con imagen de galería

1. El usuario autenticado ingresa a `public/organizer-dashboard.php`, pulsa `+ Crear nuevo evento` y navega a **`public/event-form.php`**.
2. Completa los campos obligatorios: título, categoría, estado inicial (`Borrador` o `Publicado`), descripción, fecha/hora de inicio y fin (`fin > inicio`), aforo (`>= 1`) y precio en `S/` (`>= 0.00`).
3. Selecciona la modalidad (`Presencial`, `Online` o `Híbrido`), activando las validaciones obligatorias correspondientes:
   - `Presencial`: exige `city` y `location_address`; oculta `online_url`.
   - `Online`: oculta `location_address` y `city` (opcionales/no requeridos) y exige `online_url` iniciando con `http://` o `https://`.
   - `Híbrido`: exige los tres campos (`city`, `location_address` y `online_url` iniciando con `http://` o `https://`).
4. En el **Selector de galería de imágenes**, visualiza las miniaturas preexistentes de `public/assets/img/events/`:
   - Si elige una miniatura (ej. `tecnologia-01.webp`), la vista previa `16:9` se actualiza y muestra el nombre del archivo elegido.
   - Si pulsa `Usar imagen por defecto` o no selecciona ninguna, se muestra `default.jpg` en la vista previa y no se envía nombre de portada personalizada.
5. Pulsa `Guardar evento`. El servidor valida los campos y confirma que el nombre de archivo exista dentro de `public/assets/img/events/` (sin rutas ni subida de archivos).
6. Al guardarse, muestra toast `"Evento creado correctamente."` y redirige a **`public/organizer-dashboard.php`** (pestaña `Mis eventos`), donde el nuevo evento aparece con su insignia `Borrador` o `Publicado`.
7. **Nota sobre edición (`public/event-form.php?id=...`):** Carga los datos actuales del evento propio; si el evento fue suspendido por moderación (`status = 'suspended'`), la edición está bloqueada y muestra el aviso `"Suspendido por moderación"` sin permitir guardar cambios.

### 8.4 Cancelar inscripción con reembolso simulado

1. El usuario entra a `public/my-registrations.php`, pestaña `Próximas`.
2. En la tarjeta del evento deseado (con `now < start_datetime`), pulsa `Cancelar inscripción`.
3. Se abre un **Modal de confirmación**:
   - Si el evento era gratuito: `"¿Seguro que deseas cancelar tu inscripción a «[Título]»? Se liberará tu cupo."`
   - Si era de pago simulado: `"¿Seguro que deseas cancelar tu inscripción a «[Título]»? Se liberará tu cupo y se registrará un reembolso simulado del 100 % (S/ 45.00)."` (En V2 añade: `"Tu código QR quedará invalidado."`).
4. El usuario pulsa `Sí, cancelar inscripción`.
5. Al completarse, la inscripción desaparece de `Próximas`, pasa a la pestaña `Canceladas` con insignias `Cancelada por ti` y `Reembolsado (100 %)` (si aplicaba), el cupo disponible del evento aumenta en `1` y aparece un toast confirmando la cancelación y el reembolso simulado.
6. Si el evento ya había iniciado mientras la página estaba abierta, el servidor rechaza la cancelación y la UI muestra: `"No es posible cancelar una inscripción después del inicio del evento."`

### 8.5 Unirse a sala privada por código (V2)

1. El usuario autenticado abre `public/chat.php` (el directorio lateral muestra `# Chat general`, `Salas públicas` y `Mis salas privadas`, sin listar salas privadas ajenas).
2. Pulsa el botón `Unirse con código`.
3. Se abre un modal solicitando el código de invitación (ej. `PRV-7X9K2M`), limpiando espacios en los extremos al enviar.
4. **Rama A — Código válido:**
   - El servidor registra la membresía en `chat_room_members` y devuelve los datos básicos de la sala.
   - El modal se cierra, la sala aparece bajo `Mis salas privadas`, queda seleccionada automáticamente, se cargan los últimos mensajes y comienza el *short polling* por `since_id`.
   - Toast: `"Te uniste a la sala privada."`
5. **Rama B — Código inválido o inexistente:**
   - El servidor responde error genérico sin revelar si la sala existe o su nombre.
   - El modal muestra mensaje inline en rojo: `"Código de invitación inválido o sala no disponible."`, permitiendo corregir el código sin recargar la página.

---

## 9. Texto de la interfaz en español (Microcopy, formatos y estados)

### 9.1 Etiquetas de botones y acciones

| Acción | Etiqueta en UI |
|---|---|
| Enviar login / registro | `Iniciar sesión` / `Crear cuenta` |
| Cerrar sesión | `Cerrar sesión` |
| Buscar / limpiar filtros | `Buscar` / `Limpiar filtros` |
| Filtro de eventos pasados en catálogo | `Incluir pasados` *(desactivado por defecto)* |
| Enlace virtual visible | `Copiar enlace` |
| Inscribirse (gratis / pago) | `Inscribirme gratis` / `Inscribirme (S/ XX.XX)` |
| Pago simulado | `Confirmar pago simulado` / `Reintentar pago simulado` |
| Favoritos | `Guardar en favoritos` / `Quitar de favoritos` |
| Cancelar propia inscripción | `Cancelar inscripción` |
| Crear / editar / guardar evento | `Crear nuevo evento` / `Editar evento` / `Guardar evento` |
| Eliminar evento (0 inscritos) | `Eliminar evento` |
| Cancelar evento (>= 1 inscrito) | `Cancelar evento` |
| Ver entrada QR (V2) | `Ver entrada y QR` |
| Validar QR (V2) | `Validar entrada` / `Activar cámara` |
| Reseñas (V2) | `Publicar reseña` / `Actualizar reseña` / `Eliminar reseña` |
| Chat (V2) | `Enviar` / `Crear sala` / `Unirse con código` / `Cargar anteriores` |
| Moderación / CSV / Notificaciones (V3) | `Suspender` / `Reactivar` / `Ocultar` / `Mostrar` / `Exportar asistentes (CSV)` / `Marcar todas como leídas` |

### 9.2 Modalidades y estados en español

- **Modalidades (`events.modality`):**
  - `in_person` → `Presencial`
  - `online` → `Online`
  - `hybrid` → `Híbrido`
- **Métodos de pago simulado (`payments.simulated_method`):**
  - `simulated_card` → `Tarjeta simulada`
  - `simulated_wallet` → `Billetera simulada`
  - `simulated_transfer` → `Transferencia simulada`
- **Estados:** Mapeados exactamente según la tabla de Insignias de estado de la Sección 7.3.

### 9.3 Mensajes estándar de error, confirmación y validación

- **Validación de formulario y controles de catálogo:**
  - Placeholder de búsqueda: `"Buscar por título, descripción, ciudad o dirección..."`
  - Enlace virtual bloqueado (`online` / `hybrid`): `"Inscríbete para ver el enlace"`
  - Catálogo vacío con filtro de pasados inactivo: `"No encontramos eventos vigentes con esos filtros. Puedes activar «Incluir pasados» o limpiar los filtros."`
  - `"Este campo es obligatorio."`
  - `"Ingresa un correo electrónico válido."`
  - `"La contraseña debe tener al menos 8 caracteres."` `[SUPUESTO]`
  - `"Las contraseñas no coinciden."`
  - `"La fecha de fin debe ser posterior a la fecha de inicio."`
  - `"El aforo debe ser al menos 1 y no menor a los inscritos confirmados."`
  - `"El enlace virtual debe ser una URL válida (http:// o https://)."`
  - `"El mensaje no puede superar los 500 caracteres."` `[SUPUESTO]`
- **Errores de negocio / servidor y fallbacks:**
  - `"Correo o contraseña incorrectos."`
  - `"Tu sesión expiró. Por favor, inicia sesión nuevamente."`
  - `"No tienes permisos para realizar esta acción."`
  - `"No quedan cupos disponibles para este evento."`
  - `"Ya tienes una inscripción activa en este evento."`
  - `"No puedes inscribirte ni calificar tu propio evento."` `[SUPUESTO]`
  - `"El pago simulado fue rechazado. No se realizó ningún cobro."`
  - `"No puedes eliminar un evento que ya tiene inscritos; puedes cancelarlo."`
  - `"Suspendido por moderación"` / `"Este evento está suspendido por moderación y no puede editarse mientras permanezca en ese estado."` (V3)
  - `"Tu cuenta se encuentra suspendida. Contacta al administrador."` (V3)
  - `"No hay conexión para cargar el mapa. Mostrando los eventos en formato de lista."` (V3, fallback de `map.php`)

### 9.4 Formato de moneda `S/` (`PEN`) y fechas (`America/Lima`)

- **Moneda (`S/` PEN):**
  - Si `price === 0`: mostrar **`Gratis`** en tarjetas, detalle y botón de inscripción; en tablas contables/ingresos mostrar **`S/ 0.00`**.
  - Si `price > 0`: prefijo `S/` + un espacio + dos decimales con punto decimal y separador de miles coma `[SUPUESTO]`: `S/ 45.00`, `S/ 1,250.50`.
- **Fechas y horas (zona `America/Lima`, `-05:00`):** `[SUPUESTO]`
  - Tarjetas de catálogo y listados compactos: `20 dic 2026 · 20:00` (formato 24 h, mes abreviado en español en minúsculas).
  - Detalle del evento: `Dom 20 dic 2026, 20:00 – 23:00` (si mismo día) o `20 dic 2026, 20:00 al 21 dic 2026, 02:00` (si cruza de día).
  - Tablas administrativas e inscripciones: `20/12/2026 20:00`.
  - Burbujas de chat: `19:42` (hoy) o `11 dic · 19:42` (días anteriores).

---

## 10. Responsive y accesibilidad

### 10.1 Adaptación responsive (*mobile-first*)

- **360 px (móvil mínimo):**
  - Diseño de 1 columna (`padding` lateral `16 px`), cero desbordamiento horizontal (`overflow-x` controlado en contenedores de tabla si aplicara, aunque las tablas de asistentes se convierten en tarjetas apiladas).
  - Filtros de catálogo colapsados detrás de un botón `Filtros` con contador de filtros activos.
  - En `event.php`, el bloque de precio e `Inscribirme` se fija en una barra inferior accesible al pulgar (`min-height: 64 px`).
  - En `chat.php`, se alterna entre la vista de lista de salas y la conversación activa mediante botón `< Salas`.
  - En `organizer-dashboard.php`, las 5 pestañas usan barra desplazable horizontal con foco visible.
- **768 px (tablet):**
  - Catálogo y favoritos pasan a **2 columnas**.
  - Perfil (`profile.php`) y crear/editar evento (`event-form.php`) muestran campos relacionados en parejas (`grid` de 2 columnas).
  - Tablas de asistentes y administración recuperan formato tabular estándar.
- **1024 px – 1280 px (escritorio):**
  - Catálogo a **3 columnas** (y opcionalmente 4 columnas a `>= 1280 px` `[SUPUESTO]` o máximo 3 para tarjetas más holgadas con título largo).
  - `event.php` en proporción **2:1** (`8/12` contenido + `4/12` tarjeta lateral *sticky*).
  - `event-form.php` en 2 columnas (`7/12` formulario + `5/12` vista previa y selector de galería).
  - `organizer-dashboard.php` (pestañas integradas) y `chat.php` (lista de salas + hilo) en ancho completo estructurado.

### 10.2 Accesibilidad (WCAG 2.1 AA práctica)

- **Navegación por teclado:**
  - Enlace oculto al principio del `<body>`: `Saltar al contenido principal`, visible al recibir foco.
  - Orden de tabulación lógico siguiendo el flujo visual.
  - `Escape` cierra modales, dropdown de usuario, menú móvil y popover de notificaciones (V3), restaurando el foco al disparador.
  - En pestañas (`Mis inscripciones`, `Panel organizador`, `Admin`) y en selector de estrellas V2: soporte de flechas izquierda/derecha (`role="tablist"` / `role="radiogroup"`).
- **Foco visible:** Todos los elementos interactivos conservan un contorno visible claro (`outline: 2px solid var(--color-primary); outline-offset: 2px;` o `--focus-ring` vía `:focus-visible`). Nunca usar `outline: none` sin reemplazo.
- **Semántica y lectores de pantalla:**
  - Landmarks HTML5 únicos por página: `<header>`, `<nav>`, `<main id="main-content">`, `<footer>`.
  - Un único `<h1>` por página con jerarquía secuencial (`h1` → `h2` → `h3`).
  - Formularios con `<label for="...">`, grupos de radio en `<fieldset>` + `<legend>`, errores vinculados mediante `aria-describedby` y mensajes dinámicos en regiones `aria-live="polite"`.
  - No comunicar información únicamente con color: toda insignia, alerta o campo inválido combina **color + texto + icono/forma**.
- **Movimiento reducido:** Respetar `@media (prefers-reduced-motion: reduce)` desactivando transiciones/animaciones no esenciales. La regla global de `main.css` cubre también las animaciones de la capa de pulido visual (§3.7); ninguna información depende de una animación para entenderse.

---

## 11. Organización de CSS propuesta

Coherente con `docs/02-arquitectura.md` (`public/assets/css/`), sin frameworks y sin estilos en línea:

| Archivo en `public/assets/css/` | Responsabilidad |
|---|---|
| `variables.css` | Definición única de tokens `:root` (colores, tipografía, espaciados, radios, sombras, z-index, transiciones). Archivo congelado en Fase 0. |
| `main.css` | Reset ligero, tipografía base, enlace de salto accesible, contenedor `.container`, sistema `.grid` / `.stack`, `.navbar`, `.footer`, encabezados de página y utilidades mínimas de visibilidad (`.sr-only`, `.is-hidden`). |
| `components.css` | Estilos modulares separados por comentarios de bloque para que ambos desarrolladores trabajen sin conflictos: botones, formularios, badges, tarjetas de evento, paginación, modales, toasts, galería de imágenes, tabla responsiva, panel organizador, estrellas/reseñas (V2), chat (V2) y vistas V3 (`admin`, `calendar`, `map`). |

> `[SUPUESTO]` Si `components.css` creciera demasiado en V2/V3, podría separarse una cuarta hoja opcional `pages.css` para estilos exclusivos de `chat.php`, `organizer-dashboard.php` y `event-form.php`, manteniendo por defecto los 3 archivos exactos de `docs/02-arquitectura.md`.

**Capa de pulido visual (v1.2).** En lugar de una única `pages.css`, el pulido visual (§1.1, §3.7) se separó en una hoja por página para que cada integrante trabaje su vista sin conflictos. Estas hojas **solo sobrescriben apariencia** (colores, sombras, radios, animaciones); la estructura y los estilos base siguen en `main.css` y `components.css`, y no dependen de cambios en el JS.

| Archivo en `public/assets/css/` | Se carga en | Contenido |
|---|---|---|
| `layout.css` | Todas las páginas (desde `src/partials/header.php`, después de `components.css`) | Navbar, menú de usuario, menú móvil y footer |
| `theme.css` | Todas las páginas (después de `layout.css`) | Tokens del tema oscuro, tokens `-strong` y botón Claro/Oscuro (§3.8). Va acompañado de `assets/js/theme.js`, cargado en el `<head>` sin `defer` |
| `catalog.css` | `index.php` | Banner con buscador, filtros y tarjetas del catálogo |
| `event-detail.css` | `event.php` | Detalle, tarjeta de acción, reseñas y modal de pago |
| `auth.css` | `login.php`, `register.php` | Panel decorativo lateral y formulario |
| `my-registrations.css` | `my-registrations.php` | Pestañas y tarjetas tipo entrada (ticket) |
| `my-favorites.css` | `my-favorites.php` | Banner rosa y tarjetas de favoritos |
| `profile.css` | `profile.php` | Tarjetas de perfil, galería de avatares y contraseña |
| `organizer-dashboard.css` | `organizer-dashboard.php`, `admin.php` | KPIs, pestañas, listas, tablas, reseñas y validador QR (clases `org-*`) |
| `admin.css` | `admin.php` (después de `organizer-dashboard.css`) | Banner admin, filtros, celdas y paginación |
| `event-form.css` | `event-form.php` | Formulario, modalidad en píldoras y galería de portadas |
| `chat.css` | `chat.php` | Salas, burbujas, compositor y modales del chat |

Carga por página: antes de incluir `src/partials/header.php`, cada vista declara `$pageStyles = ['archivo.css'];` (igual que `$pageScripts` para el JS). El header añade un `<link>` por archivo tras las 3 hojas base (`variables.css`, `main.css`, `components.css`), `layout.css` y `theme.css`.

### Convención de nombres CSS

- **Metodología:** BEM simplificado en inglés (`.block`, `.block__element`, `.block--modifier`) acorde a `AGENTS.md`.
  - Ejemplos: `.event-card`, `.event-card__media`, `.event-card__badge`, `.event-card--compact`, `.btn--primary`, `.badge--published`, `.chat-bubble--own`.
- **Clases de estado:** Prefijo `.is-` (`.is-active`, `.is-loading`, `.is-invalid`, `.is-open`, `.is-hidden`).
- **Reglas de mantenimiento:**
  - Prohibido estilizar por `#id` (los `id` se reservan para `<label for>` y hooks de JS). Si un elemento con `id` necesita un estilo propio, se le añade una clase BEM junto al `id` (p. ej. `id="chat-send-btn" class="btn btn--primary chat-composer__send"`).
  - Prohibido `style="..."` en HTML o `element.style.color = ...` en JS (salvo posicionamiento calculado por librerías de mapa V3 si aplica).

---

## 12. Lista de imágenes necesarias para la galería

Todas las imágenes deben almacenarse localmente en el repositorio, optimizadas para carga rápida en XAMPP, con peso estrictamente **menor a 300 KB** por archivo y sin texto incrustado en la imagen.

### 12.1 Portadas de eventos (`public/assets/img/events/`)

Alineado con `docs/02-arquitectura.md` (§4.1–4.2 y §12.1) y `RF-06` (`[SUPUESTO]` de 8 categorías predefinidas):

- **Formato y proporción:** `16:9` (resolución recomendada `960×540 px` o `1200×675 px` `[SUPUESTO]`), formato `.webp` o `.jpg` (dentro de la lista blanca `['jpg', 'png', 'webp']`).
- **Peso máximo:** `< 300 KB` por archivo (objetivo recomendado: `80–180 KB` en `.webp`).
- **Cantidad total:** `24` portadas seleccionables (`3` por cada una de las `8` categorías) + `1` imagen por defecto.

| Categoría (`categories.slug`) | Cantidad | Nombres de archivo exactos | Tema visual sugerido |
|---|---|---|---|
| `tecnologia` | 3 | `tecnologia-01.webp`, `tecnologia-02.webp`, `tecnologia-03.webp` | Conferencia tech, código en laptop, taller colaborativo |
| `musica` | 3 | `musica-01.webp`, `musica-02.webp`, `musica-03.webp` | Concierto en vivo, set acústico, festival nocturno |
| `deportes` | 3 | `deportes-01.webp`, `deportes-02.webp`, `deportes-03.webp` | Carrera urbana, cancha deportiva, yoga/entrenamiento |
| `educacion` | 3 | `educacion-01.webp`, `educacion-02.webp`, `educacion-03.webp` | Aula/charla académica, biblioteca/estudio, workshop |
| `arte-y-cultura` | 3 | `arte-y-cultura-01.webp`, `arte-y-cultura-02.webp`, `arte-y-cultura-03.webp` | Galería de arte, teatro/escenario, taller artesanal |
| `gastronomia` | 3 | `gastronomia-01.webp`, `gastronomia-02.webp`, `gastronomia-03.webp` | Degustación culinaria, cocina en vivo, café/feria |
| `negocios` | 3 | `negocios-01.webp`, `negocios-02.webp`, `negocios-03.webp` | Networking, mesa de trabajo, auditorio empresarial |
| `otros` | 3 | `otros-01.webp`, `otros-02.webp`, `otros-03.webp` | Reunión comunitaria, feria al aire libre, voluntariado |
| **Por defecto (no seleccionable en galería)** | **1** | **`default.jpg`** | Fondo abstracto/geométrico neutro de la plataforma (usado cuando `events.cover_image IS NULL`) |

> **Nota de nomenclatura:** Si los archivos se guardan en `.jpg` en lugar de `.webp`, mantener exactamente el patrón `<categoria>-01.jpg` ... `<categoria>-03.jpg`. `default.jpg` debe coincidir exactamente con el nombre esperado por `docs/02-arquitectura.md` (§4.1–4.2) para excluirse del listado de selección.

### 12.2 Avatares opcionales (`public/assets/img/avatars/`)

- **Avatar por defecto:** Cuando `users.avatar IS NULL`, la interfaz dibuja un círculo con las iniciales de `users.full_name` (hasta 2 iniciales) y color derivado estable; no requiere archivo de imagen.
- **Galería opcional:** `6` a `8` ilustraciones cuadradas (`1:1`, `256×256 px`, `< 60 KB` `[SUPUESTO]`):
  - `avatar-01.webp` a `avatar-08.webp` (o `.png` / `.jpg`, dentro de la lista blanca `['jpg', 'png', 'webp']`).

---

## 13. Conflictos resueltos, vacíos abiertos y supuestos consolidados

Tras la actualización a `docs/01-requisitos.md` (v1.3) y `docs/02-arquitectura.md` (v1.3), **todos los conflictos de diseño previos (puntos 1 al 8 de v1.0, además de notificaciones V3) quedaron resueltos**:

- **Resueltos en v1.3 / esta actualización (ya no son conflictos abiertos):**
  - Nombre unificado del entregable como `docs/03-diseno.md`.
  - Librerías locales permitidas únicamente en `public/assets/vendor/` (sin CDN; V1 sin terceros; QR en V2; Leaflet en V3 con fallback a lista de eventos).
  - Reglas firmes de evento suspendido (`RF-27`, `RN-08`): oculto en catálogo, conserva inscripciones/pagos sin reembolso automático, insignia `Suspendido` + aviso `"Suspendido por moderación"`, no editable por su dueño y reactivable a `published`.
  - Visibilidad de `online_url` para `registrations.status IN ('confirmed', 'checked_in')` y dueño; estado bloqueado `"Inscríbete para ver el enlace"`.
  - Catálogo vigente por defecto (`end_datetime >= NOW()`) con filtro opcional `"Incluir pasados"`, y búsqueda de texto sobre `title`, `description`, `city` y `location_address`.
  - Obligatoriedad condicional por `modality` (`in_person`, `online`, `hybrid`) validada en PHP (`src/helpers/validator.php`), sin `CHECK` SQL.
  - Pestaña dedicada de *Reseñas* en `public/organizer-dashboard.php` (`RF-19`, `api/organizer/reviews.php`), junto con *Mis eventos*, *Asistentes*, *Ingresos* y *Validador QR*, y formulario separado en `public/event-form.php`.
  - Notificaciones V3 (`RF-31`) como desplegable del navbar, sin página propia.

### 13.1 Vacíos / pendientes aún abiertos

1. **Activos y datos base aún pendientes de crear en el repositorio:**
   - Las `8` categorías de ejemplo son `[SUPUESTO]` hasta crear `database/seed.sql`, y las carpetas físicas `public/assets/img/events/` y `public/assets/img/avatars/` aún no existen en el proyecto.
2. **Registro concreto de librerías en `public/assets/vendor/` (`docs/02-arquitectura.md` §2.1):**
   - Falta elegir e incorporar los archivos locales exactos (nombre, versión y licencia) de la librería QR para V2 y de Leaflet para V3 dentro de `public/assets/vendor/`.

> **Nota de sincronización:** `docs/02-arquitectura.md` (§13) menciona un desfase de la versión v1.0 de este archivo; queda subsanado con esta v1.1 (no se modifica `02-arquitectura.md` por alcance de tarea).

---

### 13.2 Consolidado de `[SUPUESTO]` activos en este documento

- Paginación de `12` tarjetas por página en catálogo (y opción visual de 4 columnas en `>= 1280 px`).
- Mínimo de `8` caracteres en contraseñas; correo no editable en perfil en V1.
- Uso exclusivo de fuentes del sistema operativo (sin `.woff2` empaquetadas).
- Umbral de insignia `"Últimos cupos"` cuando queden entre `1` y `5` cupos disponibles.
- Autocierre de toasts en `4.5 s` y máximo `5` botones numéricos visibles en paginación.
- Formato de moneda `S/ 1,250.50` (coma para miles, punto para decimales) y formato de hora `24 h`.
- Posible archivo opcional `pages.css` en V2/V3 si `components.css` creciera en exceso.
- Lista de `8` categorías (`3` imágenes por categoría = `24` archivos) en proporción `16:9` (`960×540` o `1200×675`) y `6–8` avatares (`256×256`, `< 60 KB`).
- Intervalo de *short polling* de `3.5 s` en chat, límite de `500` caracteres, mensajes propios con fondo `--color-primary-soft` y exclusión de `default.jpg` del selector de galería.
- Redirección automática desde `login.php`/`register.php` si el usuario ya tiene sesión iniciada.
- Nombres propuestos de subcarpetas locales para V2 (`public/assets/vendor/qrcode/` y `public/assets/vendor/qr-scanner/`).

---

### 13.3 Registro de cambios

- **Versión 1.1 (2026-12-12):** Sincronización con `docs/01-requisitos.md` (v1.3) y `docs/02-arquitectura.md` (v1.3): separación de `public/event-form.php` (wireframes, datos y flujos); 5 pestañas en `public/organizer-dashboard.php`; filtro `"Incluir pasados"` y búsqueda por `location_address` en catálogo; estado bloqueado `"Inscríbete para ver el enlace"` y visibilidad para `confirmed`/`checked_in`; insignia y bloqueo `"Suspendido por moderación"`; política de librerías locales en `public/assets/vendor/` con fallback a lista en mapa; wireframe del desplegable de notificaciones V3 en navbar; y cierre de los conflictos 1–8.
