<?php
declare(strict_types=1);

/**
 * Private My Favorites page (Slice B2 — V1).
 * Reuses window.renderEventCard from public/assets/js/event-card.js.
 * Source of truth: docs/03-diseno.md §5.6, §6.6 & docs/04-api.md §2.6.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$currentUser = require_page_auth();

$pageTitle = 'Mis favoritos';
$activeNav = 'favorites';
$pageScripts = ['event-card.js', 'my-favorites.js'];
$pageStyles = ['my-favorites.css'];

require ROOT_PATH . '/src/partials/header.php';
?>
    <main id="main-content" class="main-content">
        <div class="container">
            <section class="page-header">
                <h1 class="page-header__title">
                    Mis eventos favoritos <span id="fav-total-count" class="fav-header-count"></span>
                </h1>
                <p class="page-header__subtitle">
                    Guarda eventos de tu interés para revisarlos e inscribirte cuando quieras.
                </p>
            </section>

            <!-- Loading skeletons -->
            <div id="fav-skeleton" class="grid grid--3 fav-skeleton" aria-hidden="true">
                <div class="event-card-skeleton">
                    <div class="event-card-skeleton__media"></div>
                    <div class="event-card-skeleton__body">
                        <div class="event-card-skeleton__line event-card-skeleton__line--short"></div>
                        <div class="event-card-skeleton__line event-card-skeleton__line--title"></div>
                        <div class="event-card-skeleton__line"></div>
                    </div>
                </div>
                <div class="event-card-skeleton">
                    <div class="event-card-skeleton__media"></div>
                    <div class="event-card-skeleton__body">
                        <div class="event-card-skeleton__line event-card-skeleton__line--short"></div>
                        <div class="event-card-skeleton__line event-card-skeleton__line--title"></div>
                        <div class="event-card-skeleton__line"></div>
                    </div>
                </div>
                <div class="event-card-skeleton">
                    <div class="event-card-skeleton__media"></div>
                    <div class="event-card-skeleton__body">
                        <div class="event-card-skeleton__line event-card-skeleton__line--short"></div>
                        <div class="event-card-skeleton__line event-card-skeleton__line--title"></div>
                        <div class="event-card-skeleton__line"></div>
                    </div>
                </div>
            </div>

            <!-- Error state -->
            <div id="fav-error" class="org-state is-hidden" role="alert">
                <div class="alert alert--danger org-state__box">
                    <p id="fav-error-msg">Ocurrió un problema al cargar tus favoritos.</p>
                    <button type="button" id="fav-retry" class="btn btn--secondary btn--sm">Reintentar</button>
                </div>
            </div>

            <!-- Empty state -->
            <div id="fav-empty" class="org-empty fav-empty is-hidden">
                <p class="org-empty__message">Todavía no has guardado eventos en favoritos.</p>
                <a class="btn btn--primary" href="<?= e(public_url('index.php')) ?>">Descubrir eventos</a>
            </div>

            <!-- Favorites grid -->
            <div id="fav-grid" class="grid grid--3 fav-grid is-hidden" aria-live="polite"></div>

            <!-- Pagination -->
            <nav
                id="fav-pagination"
                class="pagination is-hidden"
                aria-label="Paginación de mis favoritos"
            ></nav>
        </div>
    </main>
<?php
require ROOT_PATH . '/src/partials/footer.php';
