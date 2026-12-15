<?php
declare(strict_types=1);

/**
 * Private Create / Edit Event page with preset cover gallery selector (Slice A3).
 * Source of truth: docs/03-diseno.md §5.8 & §6.8.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$currentUser = require_page_auth();

$rawId = isset($_GET['id']) && is_string($_GET['id']) ? trim($_GET['id']) : '';
$isEditMode = $rawId !== '';

$pageTitle = $isEditMode ? 'Editar evento' : 'Crear evento';
$activeNav = 'organizer';
$pageScripts = ['event-form.js'];
$pageStyles = ['event-form.css'];

require ROOT_PATH . '/src/partials/header.php';
?>
    <main
        id="main-content"
        class="main-content"
        data-event-id="<?= e($rawId) ?>"
    >
        <div class="container">
            <div class="event-form-back">
                <a class="event-form-back__link" href="<?= e(public_url('index.php')) ?>">
                    &larr; Volver al catálogo
                </a>
            </div>

            <section class="page-header">
                <h1 class="page-header__title" id="event-form-heading">
                    <?= $isEditMode ? 'Editar evento' : 'Crear evento' ?>
                </h1>
                <p class="page-header__subtitle" id="event-form-subtitle">
                    <?= $isEditMode
                        ? 'Actualiza los datos, modalidad, aforo o portada de tu evento.'
                        : 'Completa los datos para publicar tu evento o guardarlo como borrador.' ?>
                </p>
            </section>

            <!-- Loading skeleton -->
            <div id="event-form-skeleton" class="event-form-layout" aria-hidden="true">
                <div class="event-form-card event-form-card--skeleton">
                    <div class="event-form-skeleton__line event-form-skeleton__line--md"></div>
                    <div class="event-form-skeleton__line"></div>
                    <div class="event-form-skeleton__line"></div>
                    <div class="event-form-skeleton__line event-form-skeleton__line--lg"></div>
                    <div class="event-form-skeleton__line"></div>
                </div>
                <div class="event-form-card event-form-card--skeleton">
                    <div class="event-form-skeleton__media"></div>
                    <div class="event-form-skeleton__line event-form-skeleton__line--sm"></div>
                    <div class="event-form-skeleton__line"></div>
                </div>
            </div>

            <!-- Error state (not found, invalid id, or not owner) -->
            <div id="event-form-error-state" class="event-form-state is-hidden" role="alert">
                <div class="alert alert--danger event-form-state__box">
                    <p id="event-form-error-state-msg">
                        No pudimos cargar este evento o no tienes permisos para editarlo.
                    </p>
                    <a class="btn btn--secondary btn--sm" href="<?= e(public_url('index.php')) ?>">
                        Volver al catálogo
                    </a>
                </div>
            </div>

            <!-- Blocked state (suspended by moderation or cancelled) -->
            <div id="event-form-blocked-state" class="event-form-state is-hidden" role="alert">
                <div class="alert alert--warning event-form-state__box">
                    <div class="stack stack--sm">
                        <p class="event-form-state__title" id="event-form-blocked-title">
                            Suspendido por moderación
                        </p>
                        <p id="event-form-blocked-msg">
                            Este evento está suspendido por moderación y no puede editarse mientras permanezca en ese estado.
                        </p>
                        <p id="event-form-blocked-reason" class="is-hidden"></p>
                    </div>
                    <a class="btn btn--secondary btn--sm" href="<?= e(public_url('index.php')) ?>">
                        Volver al catálogo
                    </a>
                </div>
            </div>

            <!-- Main form + cover gallery selector -->
            <form id="event-form" class="event-form-layout event-form is-hidden" novalidate>
                <section class="event-form-card" aria-labelledby="event-main-data-heading">
                    <h2 class="event-form-card__title" id="event-main-data-heading">Datos principales</h2>
                    <p class="form-help">Los campos marcados con * son obligatorios.</p>

                    <div id="event-form-alert" class="alert alert--danger is-hidden" role="alert" aria-live="polite"></div>

                    <div class="form">
                        <div class="form-group">
                            <label class="form-label" for="event-title">
                                Título del evento<span class="form-label__required" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="text"
                                id="event-title"
                                name="title"
                                class="form-control"
                                minlength="3"
                                maxlength="160"
                                placeholder="Ej. Taller de Diseño Web Accesible"
                                required
                                aria-describedby="event-title-error"
                            >
                            <p id="event-title-error" class="form-error is-hidden"></p>
                        </div>

                        <div class="form-row form-row--2">
                            <div class="form-group">
                                <label class="form-label" for="event-category">
                                    Categoría<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <select
                                    id="event-category"
                                    name="category_id"
                                    class="form-control"
                                    required
                                    aria-describedby="event-category-error"
                                >
                                    <option value="">Selecciona una categoría</option>
                                </select>
                                <p id="event-category-error" class="form-error is-hidden"></p>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="event-status">
                                    Estado<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <select
                                    id="event-status"
                                    name="status"
                                    class="form-control"
                                    required
                                    aria-describedby="event-status-error"
                                >
                                    <option value="published">Publicado</option>
                                    <option value="draft">Borrador</option>
                                </select>
                                <p id="event-status-error" class="form-error is-hidden"></p>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="event-description">
                                Descripción<span class="form-label__required" aria-hidden="true">*</span>
                            </label>
                            <textarea
                                id="event-description"
                                name="description"
                                class="form-control"
                                rows="5"
                                minlength="10"
                                maxlength="10000"
                                placeholder="Describe de qué trata el evento, qué incluye y a quién está dirigido..."
                                required
                                aria-describedby="event-description-error"
                            ></textarea>
                            <p id="event-description-error" class="form-error is-hidden"></p>
                        </div>

                        <fieldset class="event-modality-fieldset">
                            <legend class="form-label">
                                Modalidad<span class="form-label__required" aria-hidden="true">*</span>
                            </legend>
                            <div class="event-modality-options">
                                <label class="form-check" for="modality-in-person">
                                    <input
                                        type="radio"
                                        id="modality-in-person"
                                        name="modality"
                                        value="in_person"
                                        class="form-check__input"
                                        checked
                                    >
                                    <span>Presencial</span>
                                </label>
                                <label class="form-check" for="modality-online">
                                    <input
                                        type="radio"
                                        id="modality-online"
                                        name="modality"
                                        value="online"
                                        class="form-check__input"
                                    >
                                    <span>Online</span>
                                </label>
                                <label class="form-check" for="modality-hybrid">
                                    <input
                                        type="radio"
                                        id="modality-hybrid"
                                        name="modality"
                                        value="hybrid"
                                        class="form-check__input"
                                    >
                                    <span>Híbrido</span>
                                </label>
                            </div>
                            <p id="event-modality-error" class="form-error is-hidden"></p>
                        </fieldset>

                        <div id="location-fields-group" class="form-row form-row--2 event-form__conditional">
                            <div class="form-group">
                                <label class="form-label" for="event-city">
                                    Ciudad<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="event-city"
                                    name="city"
                                    class="form-control"
                                    maxlength="100"
                                    placeholder="Ej. Lima"
                                    aria-describedby="event-city-error"
                                >
                                <p id="event-city-error" class="form-error is-hidden"></p>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="event-location-address">
                                    Dirección<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="event-location-address"
                                    name="location_address"
                                    class="form-control"
                                    maxlength="255"
                                    placeholder="Ej. Av. Arequipa 1250"
                                    aria-describedby="event-location-address-error"
                                >
                                <p id="event-location-address-error" class="form-error is-hidden"></p>
                            </div>
                        </div>

                        <div id="online-url-group" class="form-group event-form__conditional is-hidden">
                            <label class="form-label" for="event-online-url">
                                Enlace virtual (http:// o https://)<span class="form-label__required" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="url"
                                id="event-online-url"
                                name="online_url"
                                class="form-control"
                                maxlength="500"
                                placeholder="https://meet.ejemplo.local/sala"
                                aria-describedby="event-online-url-help event-online-url-error"
                            >
                            <p id="event-online-url-help" class="form-help">
                                Solo visible para inscritos confirmados y para ti como organizador.
                            </p>
                            <p id="event-online-url-error" class="form-error is-hidden"></p>
                        </div>

                        <div class="form-row form-row--2">
                            <div class="form-group">
                                <label class="form-label" for="event-start">
                                    Fecha y hora de inicio<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="datetime-local"
                                    id="event-start"
                                    name="start_datetime"
                                    class="form-control"
                                    required
                                    aria-describedby="event-start-error"
                                >
                                <p id="event-start-error" class="form-error is-hidden"></p>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="event-end">
                                    Fecha y hora de fin<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="datetime-local"
                                    id="event-end"
                                    name="end_datetime"
                                    class="form-control"
                                    required
                                    aria-describedby="event-end-error"
                                >
                                <p id="event-end-error" class="form-error is-hidden"></p>
                            </div>
                        </div>

                        <div class="form-row form-row--2">
                            <div class="form-group">
                                <label class="form-label" for="event-capacity">
                                    Aforo máximo<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="number"
                                    id="event-capacity"
                                    name="capacity"
                                    class="form-control"
                                    min="1"
                                    step="1"
                                    placeholder="30"
                                    required
                                    aria-describedby="event-capacity-help event-capacity-error"
                                >
                                <p id="event-capacity-help" class="form-help">
                                    Mínimo 1 cupo (no puede ser menor a los inscritos confirmados).
                                </p>
                                <p id="event-capacity-error" class="form-error is-hidden"></p>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="event-price">
                                    Precio en S/ (PEN)<span class="form-label__required" aria-hidden="true">*</span>
                                </label>
                                <input
                                    type="number"
                                    id="event-price"
                                    name="price"
                                    class="form-control"
                                    min="0"
                                    max="99999999.99"
                                    step="0.01"
                                    value="0.00"
                                    required
                                    aria-describedby="event-price-help event-price-error"
                                >
                                <p id="event-price-help" class="form-help">
                                    Usa 0.00 para eventos gratuitos. Pagos 100 % simulados en PEN.
                                </p>
                                <p id="event-price-error" class="form-error is-hidden"></p>
                            </div>
                        </div>

                        <div class="event-form-actions">
                            <a class="btn btn--secondary" href="<?= e(public_url('index.php')) ?>">
                                Cancelar
                            </a>
                            <button type="submit" id="event-form-submit" class="btn btn--primary event-form-actions__submit">
                                Guardar evento
                            </button>
                        </div>
                    </div>
                </section>

                <!-- Right column: Preset Cover Gallery Selector -->
                <aside class="event-form-card" aria-labelledby="event-cover-heading">
                    <h2 class="event-form-card__title" id="event-cover-heading">Portada de galería</h2>

                    <div class="cover-preview">
                        <div class="cover-preview__media">
                            <img
                                id="cover-preview-img"
                                class="cover-preview__img"
                                src="<?= e(asset_url('img/events/default.jpg')) ?>"
                                alt="Vista previa de la portada del evento"
                            >
                        </div>
                        <p class="cover-preview__filename">
                            Archivo: <span id="cover-filename-label" class="text-mono">default.jpg</span>
                        </p>
                        <button type="button" id="btn-cover-default" class="btn btn--secondary btn--sm btn--block cover-preview__default-btn">
                            Usar imagen por defecto
                        </button>
                    </div>

                    <div class="cover-gallery-section">
                        <p class="form-label">Elegir de la galería</p>
                        <p id="cover-gallery-empty" class="form-help is-hidden">
                            No hay imágenes adicionales en la galería; se usará la imagen por defecto.
                        </p>
                        <div
                            id="cover-gallery-grid"
                            class="cover-gallery-grid"
                            role="radiogroup"
                            aria-label="Imágenes de portada disponibles"
                        ></div>
                        <p id="event-cover-error" class="form-error is-hidden"></p>
                        <p class="form-help">
                            Solo archivos locales de la galería; sin subida de archivos ni URLs externas.
                        </p>
                    </div>
                </aside>
            </form>
        </div>
    </main>
<?php
require ROOT_PATH . '/src/partials/footer.php';
