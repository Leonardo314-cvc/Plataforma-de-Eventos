<?php
declare(strict_types=1);

/**
 * Private Organizer Dashboard page (Slice A4 — V1).
 * Tabs: "Mis eventos", "Asistentes", "Ingresos" (structured for V2 "Reseñas" & "Validador QR").
 * Source of truth: docs/03-diseno.md §5.7, §6.7 & docs/04-api.md §2.7.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$currentUser = require_page_auth();

$pageTitle = 'Panel del organizador';
$activeNav = 'organizer';
$pageScripts = ['organizer-dashboard.js'];
$pageStyles = ['organizer-dashboard.css'];

require ROOT_PATH . '/src/partials/header.php';
?>
    <main id="main-content" class="main-content">
        <div class="container">
            <section class="org-header">
                <div class="org-header__text">
                    <h1 class="page-header__title">Panel del organizador</h1>
                    <p class="page-header__subtitle">
                        Administra tus eventos propios, revisa asistentes y consulta tus ingresos simulados en S/ (PEN).
                    </p>
                </div>
                <div class="org-header__actions">
                    <a class="btn btn--primary" href="<?= e(public_url('event-form.php')) ?>">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        <span>Crear nuevo evento</span>
                    </a>
                </div>
            </section>

            <!-- Accessible tablist (V1 tabs; extensible in V2 for "Reseñas" and "Validador QR") -->
            <div class="org-tabs" role="tablist" aria-label="Secciones del panel del organizador" id="org-tablist">
                <button
                    type="button"
                    role="tab"
                    id="tab-events"
                    class="org-tabs__tab is-active"
                    aria-selected="true"
                    aria-controls="panel-events"
                    tabindex="0"
                    data-tab="events"
                >Mis eventos</button>
                <button
                    type="button"
                    role="tab"
                    id="tab-attendees"
                    class="org-tabs__tab"
                    aria-selected="false"
                    aria-controls="panel-attendees"
                    tabindex="-1"
                    data-tab="attendees"
                >Asistentes</button>
                <button
                    type="button"
                    role="tab"
                    id="tab-revenue"
                    class="org-tabs__tab"
                    aria-selected="false"
                    aria-controls="panel-revenue"
                    tabindex="-1"
                    data-tab="revenue"
                >Ingresos</button>
                <button
                    type="button"
                    role="tab"
                    id="tab-reviews"
                    class="org-tabs__tab"
                    aria-selected="false"
                    aria-controls="panel-reviews"
                    tabindex="-1"
                    data-tab="reviews"
                >Reseñas</button>
                <button
                    type="button"
                    role="tab"
                    id="tab-qr"
                    class="org-tabs__tab"
                    aria-selected="false"
                    aria-controls="panel-qr"
                    tabindex="-1"
                    data-tab="qr"
                >Validador QR</button>
            </div>

            <!-- ============================================================
                 TAB 1: MIS EVENTOS
                 ============================================================ -->
            <section
                id="panel-events"
                class="org-panel"
                role="tabpanel"
                aria-labelledby="tab-events"
                tabindex="0"
                data-tab-panel="events"
            >
                <!-- Summary KPI cards -->
                <div class="org-kpi-grid" id="org-kpi-grid" aria-label="Resumen general del organizador">
                    <article class="org-kpi-card">
                        <p class="org-kpi-card__label">Eventos creados</p>
                        <p class="org-kpi-card__value text-mono" id="kpi-total-events">—</p>
                        <p class="org-kpi-card__sub" id="kpi-active-attendees">Inscritos activos: —</p>
                    </article>
                    <article class="org-kpi-card">
                        <p class="org-kpi-card__label">Cobros pagados</p>
                        <p class="org-kpi-card__value text-mono" id="kpi-gross-revenue">—</p>
                        <p class="org-kpi-card__sub">Pagos simulados (PEN)</p>
                    </article>
                    <article class="org-kpi-card">
                        <p class="org-kpi-card__label">Reembolsos simulados</p>
                        <p class="org-kpi-card__value text-mono" id="kpi-refunded-amount">—</p>
                        <p class="org-kpi-card__sub">Devoluciones 100 %</p>
                    </article>
                    <article class="org-kpi-card org-kpi-card--highlight">
                        <p class="org-kpi-card__label">Ingreso neto</p>
                        <p class="org-kpi-card__value text-mono" id="kpi-net-revenue">—</p>
                        <p class="org-kpi-card__sub">Cobros &minus; reembolsos</p>
                    </article>
                </div>

                <!-- Events toolbar -->
                <div class="org-toolbar">
                    <div class="org-toolbar__group">
                        <label class="form-label" for="org-events-status-filter">Filtrar por estado</label>
                        <select id="org-events-status-filter" class="form-control org-toolbar__select">
                            <option value="all">Todos los estados</option>
                            <option value="published">Publicado</option>
                            <option value="draft">Borrador</option>
                            <option value="cancelled">Cancelado</option>
                            <option value="suspended">Suspendido</option>
                        </select>
                    </div>
                    <p class="org-toolbar__summary" id="org-events-summary" aria-live="polite"></p>
                </div>

                <!-- Events loading skeleton -->
                <div id="org-events-skeleton" class="org-skeleton-list" aria-hidden="true">
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--md"></div>
                        <div class="org-skeleton__line org-skeleton__line--sm"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--md"></div>
                        <div class="org-skeleton__line org-skeleton__line--sm"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--md"></div>
                        <div class="org-skeleton__line org-skeleton__line--sm"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                </div>

                <!-- Events error state -->
                <div id="org-events-error" class="org-state is-hidden" role="alert">
                    <div class="alert alert--danger org-state__box">
                        <p id="org-events-error-msg">No pudimos cargar tus eventos. Intenta nuevamente.</p>
                        <button type="button" class="btn btn--secondary btn--sm" id="org-events-retry">Reintentar</button>
                    </div>
                </div>

                <!-- Events empty state -->
                <div id="org-events-empty" class="org-empty is-hidden">
                    <p class="org-empty__message" id="org-events-empty-msg">Todavía no has creado ningún evento.</p>
                    <a
                        id="org-events-empty-cta"
                        class="btn btn--primary"
                        href="<?= e(public_url('event-form.php')) ?>"
                    >Crear mi primer evento</a>
                    <button
                        type="button"
                        id="org-events-empty-reset"
                        class="btn btn--secondary is-hidden"
                    >Ver todos los estados</button>
                </div>

                <!-- Events list -->
                <div id="org-events-list" class="org-events-list is-hidden"></div>

                <!-- Events pagination -->
                <nav
                    id="org-events-pagination"
                    class="pagination is-hidden"
                    aria-label="Paginación de mis eventos"
                ></nav>
            </section>

            <!-- ============================================================
                 TAB 2: ASISTENTES
                 ============================================================ -->
            <section
                id="panel-attendees"
                class="org-panel is-hidden"
                role="tabpanel"
                aria-labelledby="tab-attendees"
                tabindex="0"
                data-tab-panel="attendees"
            >
                <form id="org-attendees-filters" class="org-filters-card" novalidate>
                    <div class="org-filters-grid">
                        <div class="form-group">
                            <label class="form-label" for="org-attendees-event">Evento</label>
                            <select id="org-attendees-event" class="form-control" name="event_id">
                                <option value="">Selecciona un evento</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="org-attendees-status">Estado de inscripción</label>
                            <select id="org-attendees-status" class="form-control" name="status">
                                <option value="all">Todos los estados</option>
                                <option value="confirmed">Confirmada</option>
                                <option value="checked_in">Asistencia validada</option>
                                <option value="cancelled_by_user">Cancelada por el usuario</option>
                                <option value="cancelled_by_organizer">Cancelada por organizador</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="org-attendees-search">Buscar asistente</label>
                            <div class="org-search-inline">
                                <input
                                    type="search"
                                    id="org-attendees-search"
                                    name="q"
                                    class="form-control"
                                    maxlength="120"
                                    placeholder="Nombre o correo electrónico..."
                                >
                                <button type="submit" class="btn btn--primary btn--sm">Buscar</button>
                                <button type="button" id="org-attendees-clear" class="btn btn--secondary btn--sm">Limpiar</button>
                            </div>
                        </div>
                    </div>
                </form>

                <!-- Occupancy bar -->
                <div id="org-occupancy-card" class="org-occupancy is-hidden" aria-live="polite">
                    <div class="org-occupancy__header">
                        <p class="org-occupancy__title" id="org-occupancy-title"></p>
                        <p class="org-occupancy__stats text-mono" id="org-occupancy-stats"></p>
                    </div>
                    <progress
                        id="org-occupancy-progress"
                        class="org-occupancy__bar"
                        max="100"
                        value="0"
                        aria-label="Porcentaje de ocupación del evento"
                    ></progress>
                </div>

                <!-- Attendees loading skeleton -->
                <div id="org-attendees-skeleton" class="org-skeleton-list is-hidden" aria-hidden="true">
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--md"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--md"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                </div>

                <!-- Attendees error state -->
                <div id="org-attendees-error" class="org-state is-hidden" role="alert">
                    <div class="alert alert--danger org-state__box">
                        <p id="org-attendees-error-msg">No pudimos cargar la lista de asistentes.</p>
                        <button type="button" class="btn btn--secondary btn--sm" id="org-attendees-retry">Reintentar</button>
                    </div>
                </div>

                <!-- Attendees empty state -->
                <div id="org-attendees-empty" class="org-empty is-hidden">
                    <p class="org-empty__message" id="org-attendees-empty-msg">
                        Aún no hay personas inscritas en este evento.
                    </p>
                </div>

                <!-- Attendees responsive table (desktop table / stacked cards on < 768px) -->
                <div id="org-attendees-table-wrap" class="org-table-card is-hidden">
                    <table class="org-table">
                        <thead>
                            <tr>
                                <th scope="col">Asistente</th>
                                <th scope="col">Correo</th>
                                <th scope="col">Fecha de inscripción</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Pago simulado</th>
                            </tr>
                        </thead>
                        <tbody id="org-attendees-tbody"></tbody>
                    </table>
                </div>

                <!-- Attendees pagination -->
                <nav
                    id="org-attendees-pagination"
                    class="pagination is-hidden"
                    aria-label="Paginación de asistentes"
                ></nav>
            </section>

            <!-- ============================================================
                 TAB 3: INGRESOS
                 ============================================================ -->
            <section
                id="panel-revenue"
                class="org-panel is-hidden"
                role="tabpanel"
                aria-labelledby="tab-revenue"
                tabindex="0"
                data-tab-panel="revenue"
            >
                <div class="org-toolbar">
                    <div class="org-toolbar__group">
                        <label class="form-label" for="org-revenue-event">Evento</label>
                        <select id="org-revenue-event" class="form-control org-toolbar__select">
                            <option value="">Todos mis eventos</option>
                        </select>
                    </div>
                    <p class="org-toolbar__summary">
                        Montos 100 % simulados en S/ (PEN). Los pagos rechazados no se contabilizan.
                    </p>
                </div>

                <!-- Revenue loading skeleton -->
                <div id="org-revenue-skeleton" class="org-skeleton-list is-hidden" aria-hidden="true">
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--md"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--md"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                </div>

                <!-- Revenue error state -->
                <div id="org-revenue-error" class="org-state is-hidden" role="alert">
                    <div class="alert alert--danger org-state__box">
                        <p id="org-revenue-error-msg">No pudimos cargar el resumen de ingresos simulados.</p>
                        <button type="button" class="btn btn--secondary btn--sm" id="org-revenue-retry">Reintentar</button>
                    </div>
                </div>

                <!-- Revenue empty state -->
                <div id="org-revenue-empty" class="org-empty is-hidden">
                    <p class="org-empty__message" id="org-revenue-empty-msg">
                        No hay movimientos de pagos simulados todavía.
                    </p>
                </div>

                <!-- Revenue table with TOTAL footer -->
                <div id="org-revenue-table-wrap" class="org-table-card is-hidden">
                    <table class="org-table">
                        <thead>
                            <tr>
                                <th scope="col">Evento</th>
                                <th scope="col" class="org-table__num">Confirmados</th>
                                <th scope="col" class="org-table__num">Cobros pagados</th>
                                <th scope="col" class="org-table__num">Reembolsos simulados</th>
                                <th scope="col" class="org-table__num">Ingreso neto</th>
                            </tr>
                        </thead>
                        <tbody id="org-revenue-tbody"></tbody>
                        <tfoot id="org-revenue-tfoot"></tfoot>
                    </table>
                </div>
            </section>

            <!-- ============================================================
                 TAB 4: RESEÑAS (V2-C1)
                 ============================================================ -->
            <section
                id="panel-reviews"
                class="org-panel org-panel--reviews is-hidden"
                role="tabpanel"
                aria-labelledby="tab-reviews"
                tabindex="0"
                data-tab-panel="reviews"
            >
                <div class="org-toolbar">
                    <div class="org-toolbar__group">
                        <label class="form-label" for="org-reviews-event">Evento</label>
                        <select id="org-reviews-event" class="form-control org-toolbar__select">
                            <option value="">Todos mis eventos</option>
                        </select>
                    </div>
                    <div class="reviews-summary" id="org-reviews-summary" aria-live="polite">
                        <span class="star-rating" id="org-reviews-summary-stars" aria-hidden="true"></span>
                        <span class="reviews-summary__text" id="org-reviews-summary-text">Sin reseñas aún</span>
                    </div>
                </div>

                <!-- Reviews loading skeleton -->
                <div id="org-reviews-skeleton" class="org-skeleton-list is-hidden" aria-hidden="true">
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--sm"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--sm"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                </div>

                <!-- Reviews error state -->
                <div id="org-reviews-error" class="org-state is-hidden" role="alert">
                    <div class="alert alert--danger org-state__box">
                        <p id="org-reviews-error-msg">No pudimos cargar las reseñas de tus eventos.</p>
                        <button type="button" class="btn btn--secondary btn--sm" id="org-reviews-retry">Reintentar</button>
                    </div>
                </div>

                <!-- Reviews empty state -->
                <div id="org-reviews-empty" class="org-empty is-hidden">
                    <p class="org-empty__message" id="org-reviews-empty-msg">
                        Este evento aún no tiene reseñas.
                    </p>
                </div>

                <!-- Reviews list -->
                <div id="org-reviews-list" class="reviews-list is-hidden"></div>

                <!-- Reviews pagination -->
                <nav
                    id="org-reviews-pagination"
                    class="pagination is-hidden"
                    aria-label="Paginación de reseñas recibidas"
                ></nav>
            </section>

            <!-- ============================================================
                 TAB 5: VALIDADOR QR (V2-C3)
                 ============================================================ -->
            <section
                id="panel-qr"
                class="org-panel is-hidden"
                role="tabpanel"
                aria-labelledby="tab-qr"
                tabindex="0"
                data-tab-panel="qr"
            >
                <!-- Empty state when organizer has no published events -->
                <div id="org-qr-empty" class="org-empty is-hidden">
                    <p class="org-empty__message">
                        No tienes eventos publicados disponibles para validar entradas.
                    </p>
                </div>

                <!-- Validator workspace -->
                <div id="org-qr-workspace" class="qr-validator is-hidden">
                    <div class="qr-validator__card">
                        <h2 class="qr-validator__title">Validar entrada de asistente</h2>
                        <p class="qr-validator__subtitle">
                            Selecciona tu evento publicado e ingresa el código de respaldo del asistente para registrar su check-in.
                        </p>

                        <form id="org-qr-form" class="qr-validator__form" novalidate>
                            <div class="form-group">
                                <label class="form-label" for="org-qr-event">Evento publicado *</label>
                                <select id="org-qr-event" class="form-control" required></select>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="org-qr-token-input">Código de entrada (QR / respaldo) *</label>
                                <div class="qr-validator__input-row">
                                    <input
                                        type="text"
                                        id="org-qr-token-input"
                                        name="qr_token"
                                        class="form-control qr-validator__input text-mono"
                                        maxlength="64"
                                        autocomplete="off"
                                        spellcheck="false"
                                        placeholder="Ej. QRT-E02U02M1N2P3Q4R5"
                                        required
                                    >
                                    <button type="submit" id="org-qr-submit" class="btn btn--primary">
                                        Validar entrada
                                    </button>
                                </div>
                            </div>
                        </form>

                        <!-- Result feedback box -->
                        <div
                            id="org-qr-result"
                            class="qr-validator__result is-hidden"
                            role="status"
                            aria-live="polite"
                        >
                            <p class="qr-validator__result-title" id="org-qr-result-title"></p>
                            <p class="qr-validator__result-detail is-hidden" id="org-qr-result-detail"></p>
                        </div>
                    </div>

                    <!-- Optional native BarcodeDetector camera scanner (hidden if unsupported) -->
                    <div id="org-qr-camera-section" class="qr-validator__camera is-hidden">
                        <div class="qr-validator__camera-header">
                            <div>
                                <h3 class="qr-validator__camera-title">Escáner con cámara (opcional)</h3>
                                <p class="qr-validator__camera-help">
                                    Apunta la cámara al código QR de la entrada del asistente.
                                </p>
                            </div>
                            <div class="qr-validator__camera-actions">
                                <button type="button" id="org-qr-camera-start" class="btn btn--secondary btn--sm">
                                    Activar cámara
                                </button>
                                <button type="button" id="org-qr-camera-stop" class="btn btn--ghost btn--sm is-hidden">
                                    Detener
                                </button>
                            </div>
                        </div>
                        <div id="org-qr-camera-preview" class="qr-validator__video-wrap is-hidden">
                            <video id="org-qr-video" class="qr-validator__video" playsinline muted></video>
                        </div>
                        <p id="org-qr-camera-status" class="qr-validator__camera-status is-hidden" role="status"></p>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <!-- Accessible Confirmation Modal (Delete / Cancel Event) -->
    <div
        id="org-action-modal"
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="org-modal-title"
        aria-hidden="true"
    >
        <div class="modal__backdrop"></div>
        <div class="modal__dialog">
            <div class="modal__header">
                <h2 class="modal__title" id="org-modal-title">Confirmar acción</h2>
                <button type="button" class="modal__close" aria-label="Cerrar ventana">&times;</button>
            </div>
            <form id="org-modal-form" novalidate>
                <div class="modal__body">
                    <p id="org-modal-message" class="org-modal__message"></p>
                    <div id="org-modal-alert" class="alert alert--danger is-hidden" role="alert"></div>

                    <div id="org-modal-reason-group" class="form-group is-hidden">
                        <label class="form-label" for="org-modal-reason">
                            Motivo de cancelación (opcional)
                        </label>
                        <textarea
                            id="org-modal-reason"
                            name="cancellation_reason"
                            class="form-control"
                            rows="3"
                            maxlength="255"
                            placeholder="Ej. Cambio de disponibilidad del local principal."
                            aria-describedby="org-modal-reason-counter"
                        ></textarea>
                        <p id="org-modal-reason-counter" class="form-help">0 / 255 caracteres</p>
                    </div>
                </div>
                <div class="modal__footer">
                    <button type="button" class="btn btn--secondary" data-modal-close>Volver</button>
                    <button type="submit" id="org-modal-confirm" class="btn btn--danger">Confirmar</button>
                </div>
            </form>
        </div>
    </div>
<?php
require ROOT_PATH . '/src/partials/footer.php';
