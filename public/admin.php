<?php
declare(strict_types=1);

/**
 * Administrator Moderation & Metrics Panel (Slice V3-D1 — V3).
 * Protected with require_page_role(null, 'admin').
 * Source of truth: docs/03-diseno.md §5.12 & docs/04-api.md §2.11.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$currentUser = require_page_role(null, 'admin');

$pageTitle = 'Panel de administración';
$activeNav = 'admin';
$pageScripts = ['admin.js'];
// Reutiliza los estilos del panel del organizador (mismas clases org-*) + los propios del admin
$pageStyles = ['organizer-dashboard.css', 'admin.css'];

require ROOT_PATH . '/src/partials/header.php';
?>
    <main id="main-content" class="main-content">
        <div
            class="container admin-app"
            id="admin-app"
            data-current-admin-id="<?= (int) $currentUser['id'] ?>"
        >
            <section class="page-header">
                <h1 class="page-header__title">Panel de administración</h1>
                <p class="page-header__subtitle">
                    Resumen global de la plataforma y moderación de eventos, usuarios y reseñas.
                </p>
            </section>

            <!-- Global Summary KPI Cards -->
            <section class="admin-summary" aria-label="Resumen global de la plataforma">
                <div id="admin-summary-error" class="alert alert--danger is-hidden" role="alert">
                    <span id="admin-summary-error-msg">No pudimos cargar el resumen global.</span>
                    <button type="button" id="admin-summary-retry" class="btn btn--secondary btn--sm">Reintentar</button>
                </div>

                <div class="org-kpi-grid admin-kpi-grid" id="admin-kpi-grid">
                    <article class="org-kpi-card">
                        <p class="org-kpi-card__label">Usuarios</p>
                        <p class="org-kpi-card__value text-mono" id="admin-kpi-users">—</p>
                        <p class="org-kpi-card__sub" id="admin-kpi-users-sub">Activos: — · Suspendidos: —</p>
                    </article>
                    <article class="org-kpi-card">
                        <p class="org-kpi-card__label">Eventos</p>
                        <p class="org-kpi-card__value text-mono" id="admin-kpi-events">—</p>
                        <p class="org-kpi-card__sub" id="admin-kpi-events-sub">Publicados: — · Borrador: — · Susp.: —</p>
                    </article>
                    <article class="org-kpi-card">
                        <p class="org-kpi-card__label">Inscripciones</p>
                        <p class="org-kpi-card__value text-mono" id="admin-kpi-regs">—</p>
                        <p class="org-kpi-card__sub" id="admin-kpi-regs-sub">Conf.: — · Check-in: — · Canc.: —</p>
                    </article>
                    <article class="org-kpi-card org-kpi-card--highlight">
                        <p class="org-kpi-card__label">Ingreso neto simulado</p>
                        <p class="org-kpi-card__value text-mono" id="admin-kpi-net">—</p>
                        <p class="org-kpi-card__sub" id="admin-kpi-rev-sub">Bruto: — · Reemb.: —</p>
                    </article>
                </div>
            </section>

            <!-- Accessible Tablist -->
            <div class="org-tabs" role="tablist" aria-label="Secciones de moderación" id="admin-tablist">
                <button
                    type="button"
                    role="tab"
                    id="tab-admin-events"
                    class="org-tabs__tab is-active"
                    aria-selected="true"
                    aria-controls="panel-admin-events"
                    tabindex="0"
                    data-tab="events"
                >Eventos</button>
                <button
                    type="button"
                    role="tab"
                    id="tab-admin-users"
                    class="org-tabs__tab"
                    aria-selected="false"
                    aria-controls="panel-admin-users"
                    tabindex="-1"
                    data-tab="users"
                >Usuarios</button>
                <button
                    type="button"
                    role="tab"
                    id="tab-admin-reviews"
                    class="org-tabs__tab"
                    aria-selected="false"
                    aria-controls="panel-admin-reviews"
                    tabindex="-1"
                    data-tab="reviews"
                >Reseñas</button>
            </div>

            <!-- ============================================================
                 TAB 1: EVENTOS
                 ============================================================ -->
            <section
                id="panel-admin-events"
                class="org-panel"
                role="tabpanel"
                aria-labelledby="tab-admin-events"
                tabindex="0"
                data-tab-panel="events"
            >
                <form id="admin-events-filters" class="admin-filters" novalidate>
                    <div class="admin-filters__field admin-filters__field--grow">
                        <label class="form-label" for="admin-events-q">Buscar</label>
                        <input
                            type="search"
                            id="admin-events-q"
                            class="form-control"
                            maxlength="120"
                            placeholder="Título del evento, organizador o correo..."
                        >
                    </div>
                    <div class="admin-filters__field">
                        <label class="form-label" for="admin-events-status">Estado</label>
                        <select id="admin-events-status" class="form-control">
                            <option value="all">Todos</option>
                            <option value="published">Publicado</option>
                            <option value="draft">Borrador</option>
                            <option value="suspended">Suspendido</option>
                            <option value="cancelled">Cancelado</option>
                        </select>
                    </div>
                    <div class="admin-filters__field">
                        <label class="form-label" for="admin-events-category">Categoría</label>
                        <select id="admin-events-category" class="form-control">
                            <option value="">Todas</option>
                        </select>
                    </div>
                    <div class="admin-filters__actions">
                        <button type="submit" class="btn btn--primary btn--sm">Filtrar</button>
                        <button type="button" id="admin-events-clear" class="btn btn--ghost btn--sm">Limpiar</button>
                    </div>
                </form>

                <div id="admin-events-skeleton" class="org-skeleton-list" aria-hidden="true">
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--md"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--md"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                </div>

                <div id="admin-events-error" class="org-state is-hidden" role="alert">
                    <div class="alert alert--danger org-state__box">
                        <p id="admin-events-error-msg">No pudimos cargar los eventos.</p>
                        <button type="button" id="admin-events-retry" class="btn btn--secondary btn--sm">Reintentar</button>
                    </div>
                </div>

                <div id="admin-events-empty" class="org-empty is-hidden">
                    <p class="org-empty__message">No se encontraron eventos con los filtros seleccionados.</p>
                </div>

                <div id="admin-events-table-wrap" class="org-table-card is-hidden">
                    <table class="org-table admin-table">
                        <thead>
                            <tr>
                                <th scope="col">Evento</th>
                                <th scope="col">Organizador</th>
                                <th scope="col">Fecha / Cupos</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="admin-events-tbody"></tbody>
                    </table>
                </div>

                <nav id="admin-events-pagination" class="pagination is-hidden" aria-label="Paginación de eventos"></nav>
            </section>

            <!-- ============================================================
                 TAB 2: USUARIOS
                 ============================================================ -->
            <section
                id="panel-admin-users"
                class="org-panel is-hidden"
                role="tabpanel"
                aria-labelledby="tab-admin-users"
                tabindex="0"
                data-tab-panel="users"
            >
                <form id="admin-users-filters" class="admin-filters" novalidate>
                    <div class="admin-filters__field admin-filters__field--grow">
                        <label class="form-label" for="admin-users-q">Buscar</label>
                        <input
                            type="search"
                            id="admin-users-q"
                            class="form-control"
                            maxlength="120"
                            placeholder="Nombre o correo del usuario..."
                        >
                    </div>
                    <div class="admin-filters__field">
                        <label class="form-label" for="admin-users-role">Rol</label>
                        <select id="admin-users-role" class="form-control">
                            <option value="all">Todos</option>
                            <option value="user">Usuario</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="admin-filters__field">
                        <label class="form-label" for="admin-users-status">Estado</label>
                        <select id="admin-users-status" class="form-control">
                            <option value="all">Todos</option>
                            <option value="active">Activo</option>
                            <option value="suspended">Suspendido</option>
                        </select>
                    </div>
                    <div class="admin-filters__actions">
                        <button type="submit" class="btn btn--primary btn--sm">Filtrar</button>
                        <button type="button" id="admin-users-clear" class="btn btn--ghost btn--sm">Limpiar</button>
                    </div>
                </form>

                <div id="admin-users-skeleton" class="org-skeleton-list is-hidden" aria-hidden="true">
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--md"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                </div>

                <div id="admin-users-error" class="org-state is-hidden" role="alert">
                    <div class="alert alert--danger org-state__box">
                        <p id="admin-users-error-msg">No pudimos cargar los usuarios.</p>
                        <button type="button" id="admin-users-retry" class="btn btn--secondary btn--sm">Reintentar</button>
                    </div>
                </div>

                <div id="admin-users-empty" class="org-empty is-hidden">
                    <p class="org-empty__message">No se encontraron usuarios con los filtros seleccionados.</p>
                </div>

                <div id="admin-users-table-wrap" class="org-table-card is-hidden">
                    <table class="org-table admin-table">
                        <thead>
                            <tr>
                                <th scope="col">Usuario</th>
                                <th scope="col">Rol</th>
                                <th scope="col">Actividad</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="admin-users-tbody"></tbody>
                    </table>
                </div>

                <nav id="admin-users-pagination" class="pagination is-hidden" aria-label="Paginación de usuarios"></nav>
            </section>

            <!-- ============================================================
                 TAB 3: RESEÑAS
                 ============================================================ -->
            <section
                id="panel-admin-reviews"
                class="org-panel is-hidden"
                role="tabpanel"
                aria-labelledby="tab-admin-reviews"
                tabindex="0"
                data-tab-panel="reviews"
            >
                <form id="admin-reviews-filters" class="admin-filters" novalidate>
                    <div class="admin-filters__field admin-filters__field--grow">
                        <label class="form-label" for="admin-reviews-q">Buscar</label>
                        <input
                            type="search"
                            id="admin-reviews-q"
                            class="form-control"
                            maxlength="120"
                            placeholder="Comentario, evento o autor..."
                        >
                    </div>
                    <div class="admin-filters__field">
                        <label class="form-label" for="admin-reviews-status">Estado</label>
                        <select id="admin-reviews-status" class="form-control">
                            <option value="all">Todas</option>
                            <option value="visible">Visible</option>
                            <option value="hidden">Oculta</option>
                        </select>
                    </div>
                    <div class="admin-filters__actions">
                        <button type="submit" class="btn btn--primary btn--sm">Filtrar</button>
                        <button type="button" id="admin-reviews-clear" class="btn btn--ghost btn--sm">Limpiar</button>
                    </div>
                </form>

                <div id="admin-reviews-skeleton" class="org-skeleton-list is-hidden" aria-hidden="true">
                    <div class="org-skeleton-card">
                        <div class="org-skeleton__line org-skeleton__line--md"></div>
                        <div class="org-skeleton__line"></div>
                    </div>
                </div>

                <div id="admin-reviews-error" class="org-state is-hidden" role="alert">
                    <div class="alert alert--danger org-state__box">
                        <p id="admin-reviews-error-msg">No pudimos cargar las reseñas.</p>
                        <button type="button" id="admin-reviews-retry" class="btn btn--secondary btn--sm">Reintentar</button>
                    </div>
                </div>

                <div id="admin-reviews-empty" class="org-empty is-hidden">
                    <p class="org-empty__message">No se encontraron reseñas con los filtros seleccionados.</p>
                </div>

                <div id="admin-reviews-table-wrap" class="org-table-card is-hidden">
                    <table class="org-table admin-table">
                        <thead>
                            <tr>
                                <th scope="col">Evento y autor</th>
                                <th scope="col">Calificación</th>
                                <th scope="col">Comentario</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="admin-reviews-tbody"></tbody>
                    </table>
                </div>

                <nav id="admin-reviews-pagination" class="pagination is-hidden" aria-label="Paginación de reseñas"></nav>
            </section>
        </div>
    </main>

    <!-- Moderation Confirmation Modal -->
    <div
        id="admin-action-modal"
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="admin-modal-title"
        aria-hidden="true"
    >
        <div class="modal__backdrop"></div>
        <div class="modal__dialog">
            <div class="modal__header">
                <h2 class="modal__title" id="admin-modal-title">Confirmar moderación</h2>
                <button type="button" class="modal__close" aria-label="Cerrar ventana">&times;</button>
            </div>
            <form id="admin-modal-form" novalidate>
                <div class="modal__body">
                    <p id="admin-modal-message" class="org-modal__message"></p>
                    <div id="admin-modal-alert" class="alert alert--danger is-hidden" role="alert"></div>

                    <div id="admin-modal-reason-group" class="form-group is-hidden">
                        <label class="form-label" for="admin-modal-reason">Motivo de suspensión *</label>
                        <textarea
                            id="admin-modal-reason"
                            name="reason"
                            class="form-control"
                            rows="3"
                            minlength="5"
                            maxlength="255"
                            placeholder="Describe el motivo de la moderación (mínimo 5 caracteres)..."
                            aria-describedby="admin-modal-reason-counter"
                        ></textarea>
                        <p id="admin-modal-reason-counter" class="form-help">0 / 255 caracteres</p>
                    </div>
                </div>
                <div class="modal__footer">
                    <button type="button" class="btn btn--secondary" data-modal-close>Cancelar</button>
                    <button type="submit" id="admin-modal-confirm" class="btn btn--danger">Confirmar</button>
                </div>
            </form>
        </div>
    </div>
<?php
require ROOT_PATH . '/src/partials/footer.php';
