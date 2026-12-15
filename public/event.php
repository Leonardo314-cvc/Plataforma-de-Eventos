<?php
declare(strict_types=1);

/**
 * Public Event Detail page with simulated payment checkout modal (Slice B2 — V1).
 * Visibility of draft/suspended events and online_url is enforced server-side by api/events/show.php.
 * Source of truth: docs/03-diseno.md §5.2, §6.2, §7, §8.1–8.2 & docs/04-api.md §2.4–2.6.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$rawId = isset($_GET['id']) && is_string($_GET['id']) ? trim($_GET['id']) : '';

$pageTitle = 'Detalle del evento';
$activeNav = 'explore';
$pageScripts = ['event.js'];
$pageStyles = ['event-detail.css'];

require ROOT_PATH . '/src/partials/header.php';
?>
    <main
        id="main-content"
        class="main-content event-detail-page"
        data-event-id="<?= e($rawId) ?>"
        data-authenticated="<?= $isAuthenticated ? '1' : '0' ?>"
        data-user-role="<?= e($navUserRole) ?>"
    >
        <div class="container">
            <div class="event-detail-back">
                <a class="event-detail-back__link" href="<?= e(public_url('index.php')) ?>">
                    &larr; Volver al catálogo
                </a>
            </div>

            <!-- Loading skeleton -->
            <div id="event-detail-skeleton" class="event-detail-layout" aria-hidden="true">
                <div class="event-detail-card event-detail-card--skeleton">
                    <div class="event-detail-skeleton__media"></div>
                    <div class="event-detail-skeleton__line event-detail-skeleton__line--sm"></div>
                    <div class="event-detail-skeleton__line event-detail-skeleton__line--title"></div>
                    <div class="event-detail-skeleton__line"></div>
                    <div class="event-detail-skeleton__line event-detail-skeleton__line--lg"></div>
                </div>
                <div class="event-detail-card event-detail-card--skeleton">
                    <div class="event-detail-skeleton__line event-detail-skeleton__line--sm"></div>
                    <div class="event-detail-skeleton__line event-detail-skeleton__line--md"></div>
                    <div class="event-detail-skeleton__line"></div>
                </div>
            </div>

            <!-- Error / Not Found state -->
            <section id="event-detail-error" class="event-detail-state is-hidden" role="alert">
                <div class="event-detail-empty">
                    <h1 class="event-detail-empty__title" id="event-detail-error-title">Evento no disponible</h1>
                    <p class="event-detail-empty__message" id="event-detail-error-msg">
                        Este evento no está disponible o no existe.
                    </p>
                    <div class="event-detail-empty__actions">
                        <a class="btn btn--primary" href="<?= e(public_url('index.php')) ?>">Volver al catálogo</a>
                        <button type="button" id="event-detail-retry" class="btn btn--secondary is-hidden">Reintentar</button>
                    </div>
                </div>
            </section>

            <!-- Main Event Content (2-column desktop, 1-column mobile) -->
            <div id="event-detail-content" class="event-detail-layout event-detail-layout--content is-hidden">
                <article class="event-detail-main">
                    <!-- Moderation / Cancellation contextual alerts -->
                    <div id="event-suspended-banner" class="alert alert--warning event-detail-banner is-hidden" role="alert">
                        <p class="event-detail-banner__title">Suspendido por moderación</p>
                        <p id="event-suspended-msg">
                            Este evento está suspendido por moderación y no puede editarse mientras permanezca en ese estado.
                        </p>
                        <p id="event-suspended-reason" class="is-hidden"></p>
                    </div>

                    <div id="event-cancelled-banner" class="alert alert--danger event-detail-banner is-hidden" role="alert">
                        <p class="event-detail-banner__title">Evento cancelado</p>
                        <p id="event-cancelled-reason">Este evento fue cancelado por su organizador.</p>
                    </div>

                    <!-- Cover image 16:9 -->
                    <div class="event-detail-media">
                        <img
                            id="event-cover-img"
                            class="event-detail-media__img"
                            src="<?= e(asset_url('img/events/default.jpg')) ?>"
                            alt="Portada del evento"
                        >
                    </div>

                    <!-- Header info -->
                    <div class="event-detail-card">
                        <div class="event-detail-badges" id="event-badges"></div>
                        <h1 class="event-detail-title" id="event-title"></h1>
                        <p class="event-detail-organizer" id="event-organizer"></p>

                        <!-- Metadata block -->
                        <dl class="event-detail-meta">
                            <div class="event-detail-meta__row">
                                <dt class="event-detail-meta__term">Inicio</dt>
                                <dd class="event-detail-meta__desc text-mono" id="event-start"></dd>
                            </div>
                            <div class="event-detail-meta__row">
                                <dt class="event-detail-meta__term">Fin</dt>
                                <dd class="event-detail-meta__desc text-mono" id="event-end"></dd>
                            </div>
                            <div class="event-detail-meta__row is-hidden" id="event-location-row">
                                <dt class="event-detail-meta__term">Ubicación</dt>
                                <dd class="event-detail-meta__desc" id="event-location"></dd>
                            </div>
                            <div class="event-detail-meta__row">
                                <dt class="event-detail-meta__term">Aforo y cupos</dt>
                                <dd class="event-detail-meta__desc text-mono" id="event-capacity-info"></dd>
                            </div>
                        </dl>

                        <!-- Online URL block (only for online/hybrid) -->
                        <div id="event-online-section" class="online-link-section is-hidden">
                            <h2 class="event-detail-section-title">Enlace de acceso virtual</h2>

                            <!-- Unlocked state (confirmed / checked_in attendee, owner, or admin) -->
                            <div id="event-online-unlocked" class="online-link-box online-link-box--unlocked is-hidden">
                                <div class="online-link-box__content">
                                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                        <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path>
                                        <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path>
                                    </svg>
                                    <a
                                        id="event-online-link"
                                        class="online-link-box__url"
                                        href="#"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    ></a>
                                </div>
                                <button type="button" id="btn-copy-online-url" class="btn btn--secondary btn--sm">
                                    Copiar enlace
                                </button>
                            </div>

                            <!-- Locked state (visitor or user without active registration) -->
                            <div id="event-online-locked" class="online-link-box online-link-box--locked is-hidden">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                    <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                                </svg>
                                <span class="online-link-box__locked-text">Inscríbete para ver el enlace</span>
                            </div>
                        </div>

                        <!-- Description -->
                        <div class="event-detail-description-block">
                            <h2 class="event-detail-section-title">Descripción</h2>
                            <p class="event-detail-description" id="event-description"></p>
                        </div>
                    </div>

                    <!-- Reviews & Ratings Section (Slice V2-C1) -->
                    <section
                        id="event-reviews-section"
                        class="event-detail-card reviews-section"
                        aria-labelledby="reviews-heading"
                    >
                        <div class="reviews-header">
                            <h2 class="event-detail-section-title" id="reviews-heading">Calificaciones y comentarios</h2>
                            <div class="reviews-summary" id="reviews-summary" aria-live="polite">
                                <span class="star-rating" id="reviews-summary-stars" aria-hidden="true"></span>
                                <span class="reviews-summary__text" id="reviews-summary-text">Sin calificaciones aún</span>
                            </div>
                        </div>

                        <!-- Review Form (visible ONLY when viewer_context.can_review === true) -->
                        <form id="review-form" class="review-form is-hidden" novalidate>
                            <h3 class="review-form__title" id="review-form-title">Califica este evento</h3>
                            <div id="review-form-alert" class="alert alert--danger is-hidden" role="alert" aria-live="polite"></div>

                            <div class="form-group">
                                <span class="form-label" id="review-rating-legend">
                                    Tu calificación<span class="form-label__required" aria-hidden="true">*</span>
                                </span>
                                <div class="star-input-row">
                                    <div
                                        id="review-star-group"
                                        class="star-input"
                                        role="radiogroup"
                                        aria-labelledby="review-rating-legend"
                                    ></div>
                                    <span id="review-rating-label" class="star-input__label">Selecciona de 1 a 5 estrellas</span>
                                </div>
                                <p id="review-rating-error" class="form-error is-hidden"></p>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="review-comment">
                                    Comentario (opcional, máx. 1000 caracteres)
                                </label>
                                <textarea
                                    id="review-comment"
                                    name="comment"
                                    class="form-control"
                                    rows="4"
                                    maxlength="1000"
                                    placeholder="Comparte tu experiencia con otros asistentes..."
                                    aria-describedby="review-comment-counter review-comment-error"
                                ></textarea>
                                <p id="review-comment-counter" class="form-help">0 / 1000 caracteres</p>
                                <p id="review-comment-error" class="form-error is-hidden"></p>
                            </div>

                            <div class="review-form__actions">
                                <button type="submit" id="review-submit-btn" class="btn btn--primary btn--sm">
                                    Publicar reseña
                                </button>
                                <button type="button" id="review-delete-btn" class="btn btn--danger btn--sm is-hidden">
                                    Eliminar reseña
                                </button>
                            </div>
                        </form>

                        <!-- Reviews loading skeleton -->
                        <div id="reviews-skeleton" class="org-skeleton-list is-hidden" aria-hidden="true">
                            <div class="org-skeleton-card">
                                <div class="org-skeleton__line org-skeleton__line--sm"></div>
                                <div class="org-skeleton__line"></div>
                            </div>
                        </div>

                        <!-- Reviews error state -->
                        <div id="reviews-error" class="org-state is-hidden" role="alert">
                            <div class="alert alert--danger org-state__box">
                                <p id="reviews-error-msg">No pudimos cargar las reseñas de este evento.</p>
                                <button type="button" id="reviews-retry" class="btn btn--secondary btn--sm">Reintentar</button>
                            </div>
                        </div>

                        <!-- Reviews empty state -->
                        <div id="reviews-empty" class="reviews-empty is-hidden">
                            <p class="reviews-empty__message">
                                Aún no hay reseñas para este evento. Sé el primero en opinar cuando finalice.
                            </p>
                        </div>

                        <!-- Reviews list -->
                        <div id="reviews-list" class="reviews-list is-hidden"></div>

                        <!-- Reviews pagination -->
                        <nav
                            id="reviews-pagination"
                            class="pagination is-hidden"
                            aria-label="Paginación de reseñas"
                        ></nav>
                    </section>
                </article>

                <!-- Sticky Action Sidebar (desktop) -->
                <aside class="event-detail-sidebar" aria-label="Acciones del evento">
                    <div class="event-action-card">
                        <div class="event-action-card__top">
                            <div>
                                <p class="event-action-card__price" id="action-price"></p>
                                <p class="event-action-card__spots" id="action-spots"></p>
                            </div>
                            <button
                                type="button"
                                id="btn-favorite-desktop"
                                class="event-action-card__fav"
                                aria-pressed="false"
                                aria-label="Guardar en favoritos"
                            >
                                <svg id="fav-icon-desktop" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                                </svg>
                            </button>
                        </div>

                        <div id="event-action-alert" class="alert alert--danger is-hidden" role="alert" aria-live="polite"></div>

                        <div id="event-action-controls" class="event-action-card__controls"></div>
                    </div>
                </aside>
            </div>
        </div>

        <!-- Mobile Sticky Bottom Bar (< 1024px) -->
        <div id="event-mobile-bar" class="event-mobile-bar is-hidden" aria-label="Barra rápida de inscripción">
            <div class="event-mobile-bar__info">
                <p class="event-mobile-bar__price" id="mobile-action-price"></p>
                <p class="event-mobile-bar__spots" id="mobile-action-spots"></p>
            </div>
            <div class="event-mobile-bar__actions">
                <div id="mobile-action-primary"></div>
                <button
                    type="button"
                    id="btn-favorite-mobile"
                    class="event-action-card__fav"
                    aria-pressed="false"
                    aria-label="Guardar en favoritos"
                >
                    <svg id="fav-icon-mobile" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>
                    </svg>
                </button>
            </div>
        </div>
    </main>

    <!-- Simulated Payment Modal (V1) -->
    <div
        id="payment-modal"
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="payment-modal-title"
        aria-hidden="true"
    >
        <div class="modal__backdrop"></div>
        <div class="modal__dialog">
            <div class="modal__header">
                <h2 class="modal__title" id="payment-modal-title">Confirmar inscripción (Pago simulado)</h2>
                <button type="button" class="modal__close" aria-label="Cerrar ventana">&times;</button>
            </div>
            <form id="payment-modal-form" novalidate>
                <div class="modal__body">
                    <div class="alert alert--accent payment-demo-notice">
                        <p class="payment-demo-notice__title">Pago simulado de demostración</p>
                        <p>No ingreses datos reales de tarjetas ni cuentas bancarias. Esta operación es 100 % ficticia.</p>
                    </div>

                    <div id="payment-modal-alert" class="alert alert--danger is-hidden" role="alert" aria-live="polite"></div>

                    <dl class="payment-summary">
                        <div class="payment-summary__row">
                            <dt>Evento</dt>
                            <dd id="pay-summary-title"></dd>
                        </div>
                        <div class="payment-summary__row">
                            <dt>Fecha</dt>
                            <dd id="pay-summary-date" class="text-mono"></dd>
                        </div>
                        <div class="payment-summary__row">
                            <dt>Cupos</dt>
                            <dd>1 cupo por usuario</dd>
                        </div>
                        <div class="payment-summary__row payment-summary__row--total">
                            <dt>Total a pagar</dt>
                            <dd id="pay-summary-amount" class="text-mono"></dd>
                        </div>
                    </dl>

                    <fieldset class="payment-fieldset">
                        <legend class="form-label">Método ficticio de pago</legend>
                        <label class="form-check" for="pay-method-card">
                            <input type="radio" id="pay-method-card" name="simulated_method" value="simulated_card" class="form-check__input" checked>
                            <span>Tarjeta simulada</span>
                        </label>
                        <label class="form-check" for="pay-method-wallet">
                            <input type="radio" id="pay-method-wallet" name="simulated_method" value="simulated_wallet" class="form-check__input">
                            <span>Billetera simulada</span>
                        </label>
                        <label class="form-check" for="pay-method-transfer">
                            <input type="radio" id="pay-method-transfer" name="simulated_method" value="simulated_transfer" class="form-check__input">
                            <span>Transferencia simulada</span>
                        </label>
                    </fieldset>

                    <fieldset class="payment-fieldset">
                        <legend class="form-label">Resultado a simular (modo demo)</legend>
                        <label class="form-check" for="pay-result-success">
                            <input type="radio" id="pay-result-success" name="simulated_result" value="success" class="form-check__input" checked>
                            <span>Simular pago exitoso</span>
                        </label>
                        <label class="form-check" for="pay-result-failure">
                            <input type="radio" id="pay-result-failure" name="simulated_result" value="failure" class="form-check__input">
                            <span>Simular pago rechazado (probar error)</span>
                        </label>
                    </fieldset>
                </div>
                <div class="modal__footer">
                    <button type="button" class="btn btn--secondary" data-modal-close>Cancelar</button>
                    <button type="submit" id="payment-submit-btn" class="btn btn--primary">
                        Confirmar pago simulado
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Cancel Own Registration Confirmation Modal -->
    <div
        id="cancel-reg-modal"
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cancel-reg-modal-title"
        aria-hidden="true"
    >
        <div class="modal__backdrop"></div>
        <div class="modal__dialog">
            <div class="modal__header">
                <h2 class="modal__title" id="cancel-reg-modal-title">Cancelar inscripción</h2>
                <button type="button" class="modal__close" aria-label="Cerrar ventana">&times;</button>
            </div>
            <div class="modal__body">
                <p id="cancel-reg-modal-msg" class="org-modal__message"></p>
                <div id="cancel-reg-modal-alert" class="alert alert--danger is-hidden" role="alert"></div>
            </div>
            <div class="modal__footer">
                <button type="button" class="btn btn--secondary" data-modal-close>Volver</button>
                <button type="button" id="cancel-reg-confirm-btn" class="btn btn--danger">
                    Sí, cancelar inscripción
                </button>
            </div>
        </div>
    </div>
    <!-- Delete Own Review Confirmation Modal (Slice V2-C1) -->
    <div
        id="delete-review-modal"
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="delete-review-modal-title"
        aria-hidden="true"
    >
        <div class="modal__backdrop"></div>
        <div class="modal__dialog">
            <div class="modal__header">
                <h2 class="modal__title" id="delete-review-modal-title">Eliminar reseña</h2>
                <button type="button" class="modal__close" aria-label="Cerrar ventana">&times;</button>
            </div>
            <div class="modal__body">
                <p class="org-modal__message">
                    ¿Seguro que deseas eliminar tu calificación y comentario de este evento?
                </p>
                <div id="delete-review-modal-alert" class="alert alert--danger is-hidden" role="alert"></div>
            </div>
            <div class="modal__footer">
                <button type="button" class="btn btn--secondary" data-modal-close>Volver</button>
                <button type="button" id="delete-review-confirm-btn" class="btn btn--danger">
                    Sí, eliminar reseña
                </button>
            </div>
        </div>
    </div>
<?php
require ROOT_PATH . '/src/partials/footer.php';
