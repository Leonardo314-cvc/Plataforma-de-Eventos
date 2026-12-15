<?php
declare(strict_types=1);

/**
 * Private My Registrations page (Slice B2 — V1, without V2 QR).
 * Source of truth: docs/03-diseno.md §5.5, §6.5 & docs/04-api.md §2.5.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$currentUser = require_page_auth();

$pageTitle = 'Mis inscripciones';
$activeNav = 'registrations';
$pageScripts = ['my-registrations.js'];
$pageStyles = ['my-registrations.css'];

require ROOT_PATH . '/src/partials/header.php';
?>
    <main id="main-content" class="main-content">
        <div class="container">
            <section class="page-header">
                <h1 class="page-header__title">Mis inscripciones</h1>
                <p class="page-header__subtitle">
                    Consulta tus eventos próximos, historial pasado, cancelaciones y comprobantes de pago simulado.
                </p>
            </section>

            <!-- Accessible tablist with live counts -->
            <div class="org-tabs" role="tablist" aria-label="Clasificación de mis inscripciones" id="reg-tablist">
                <button
                    type="button"
                    role="tab"
                    id="reg-tab-upcoming"
                    class="org-tabs__tab is-active"
                    aria-selected="true"
                    aria-controls="reg-panel"
                    tabindex="0"
                    data-tab="upcoming"
                >Próximas <span id="reg-count-upcoming" class="reg-tab-count">(0)</span></button>
                <button
                    type="button"
                    role="tab"
                    id="reg-tab-past"
                    class="org-tabs__tab"
                    aria-selected="false"
                    aria-controls="reg-panel"
                    tabindex="-1"
                    data-tab="past"
                >Pasadas <span id="reg-count-past" class="reg-tab-count">(0)</span></button>
                <button
                    type="button"
                    role="tab"
                    id="reg-tab-cancelled"
                    class="org-tabs__tab"
                    aria-selected="false"
                    aria-controls="reg-panel"
                    tabindex="-1"
                    data-tab="cancelled"
                >Canceladas <span id="reg-count-cancelled" class="reg-tab-count">(0)</span></button>
            </div>

            <section
                id="reg-panel"
                class="reg-panel"
                role="tabpanel"
                aria-labelledby="reg-tab-upcoming"
                tabindex="0"
                data-user-name="<?= e($currentUser['full_name']) ?>"
            >
                <!-- Loading skeletons -->
                <div id="reg-skeleton" class="org-skeleton-list" aria-hidden="true">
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

                <!-- Error state -->
                <div id="reg-error" class="org-state is-hidden" role="alert">
                    <div class="alert alert--danger org-state__box">
                        <p id="reg-error-msg">No pudimos cargar tus inscripciones.</p>
                        <button type="button" id="reg-retry" class="btn btn--secondary btn--sm">Reintentar</button>
                    </div>
                </div>

                <!-- Empty state -->
                <div id="reg-empty" class="org-empty is-hidden">
                    <p class="org-empty__message" id="reg-empty-msg">
                        Aún no tienes inscripciones en esta sección.
                    </p>
                    <a class="btn btn--primary" href="<?= e(public_url('index.php')) ?>">Explorar eventos</a>
                </div>

                <!-- Registrations cards list -->
                <div id="reg-list" class="reg-list is-hidden"></div>

                <!-- Pagination -->
                <nav
                    id="reg-pagination"
                    class="pagination is-hidden"
                    aria-label="Paginación de mis inscripciones"
                ></nav>
            </section>
        </div>
    </main>

    <!-- Cancel Registration Confirmation Modal -->
    <div
        id="myreg-cancel-modal"
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="myreg-cancel-title"
        aria-hidden="true"
    >
        <div class="modal__backdrop"></div>
        <div class="modal__dialog">
            <div class="modal__header">
                <h2 class="modal__title" id="myreg-cancel-title">Cancelar inscripción</h2>
                <button type="button" class="modal__close" aria-label="Cerrar ventana">&times;</button>
            </div>
            <div class="modal__body">
                <p id="myreg-cancel-msg" class="org-modal__message"></p>
                <div id="myreg-cancel-alert" class="alert alert--danger is-hidden" role="alert"></div>
            </div>
            <div class="modal__footer">
                <button type="button" class="btn btn--secondary" data-modal-close>Volver</button>
                <button type="button" id="myreg-cancel-confirm" class="btn btn--danger">
                    Sí, cancelar inscripción
                </button>
            </div>
        </div>
    </div>

    <!-- Simulated Receipt Modal (uses only data already returned by api/registrations/my.php) -->
    <div
        id="myreg-receipt-modal"
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="myreg-receipt-title"
        aria-hidden="true"
    >
        <div class="modal__backdrop"></div>
        <div class="modal__dialog">
            <div class="modal__header">
                <h2 class="modal__title" id="myreg-receipt-title">Comprobante de inscripción</h2>
                <button type="button" class="modal__close" aria-label="Cerrar ventana">&times;</button>
            </div>
            <div class="modal__body">
                <div class="alert alert--accent payment-demo-notice">
                    <p>Comprobante de demostración — Pago 100 % simulado en S/ (PEN).</p>
                </div>
                <dl class="payment-summary" id="myreg-receipt-details"></dl>
            </div>
            <div class="modal__footer">
                <button type="button" class="btn btn--primary" data-modal-close>Cerrar</button>
            </div>
        </div>
    </div>

    <!-- Digital Ticket & QR Modal (Slice V2-C3 — V2) -->
    <div
        id="myreg-qr-modal"
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="myreg-qr-title"
        aria-hidden="true"
    >
        <div class="modal__backdrop"></div>
        <div class="modal__dialog modal__dialog--qr">
            <div class="modal__header">
                <h2 class="modal__title" id="myreg-qr-title">Tu entrada digital</h2>
                <button type="button" class="modal__close" aria-label="Cerrar ventana">&times;</button>
            </div>
            <div class="modal__body">
                <div class="qr-ticket__header">
                    <h3 class="qr-ticket__event" id="myreg-qr-event-title"></h3>
                    <p class="qr-ticket__meta" id="myreg-qr-event-date"></p>
                    <p class="qr-ticket__attendee">
                        Asistente: <strong id="myreg-qr-attendee-name"></strong>
                    </p>
                    <div class="qr-ticket__status-wrap" id="myreg-qr-status-wrap"></div>
                </div>

                <div class="qr-ticket__canvas-wrap is-hidden" id="myreg-qr-canvas-wrap">
                    <canvas
                        id="myreg-qr-canvas"
                        class="qr-ticket__canvas"
                        width="220"
                        height="220"
                        aria-label="Código QR de entrada"
                    ></canvas>
                </div>

                <div class="qr-ticket__backup">
                    <span class="qr-ticket__backup-label">Código de respaldo</span>
                    <div class="qr-ticket__backup-row">
                        <code class="qr-ticket__code text-mono" id="myreg-qr-code-text"></code>
                        <button type="button" id="myreg-qr-copy-btn" class="btn btn--secondary btn--sm">
                            Copiar
                        </button>
                    </div>
                </div>

                <div class="qr-ticket__receipt">
                    <h4 class="qr-ticket__receipt-title">Comprobante de inscripción</h4>
                    <dl class="payment-summary" id="myreg-qr-receipt-details"></dl>
                </div>
            </div>
            <div class="modal__footer">
                <button type="button" class="btn btn--primary" data-modal-close>Cerrar</button>
            </div>
        </div>
    </div>

    <script src="<?= e(asset_url('vendor/qrcode/qrcode.js')) ?>" defer></script>
<?php
require ROOT_PATH . '/src/partials/footer.php';
