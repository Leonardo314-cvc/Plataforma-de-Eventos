<?php
declare(strict_types=1);

/**
 * Public Home & Event Catalog page (Slice A1 — docs/03-diseno.md §5.1 & §6.1).
 * Dynamic data is loaded via fetch from /api/categories/list.php and /api/events/list.php.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';

$pageTitle = 'Explorar eventos';
$activeNav = 'explore';
$pageScripts = ['event-card.js', 'catalog.js', 'featured-carousel.js'];
$pageStyles = ['catalog.css'];
$isLoggedIn = !empty($_SESSION['user_id']);

require ROOT_PATH . '/src/partials/header.php';
?>
    <main
        id="main-content"
        class="main-content"
        data-authenticated="<?= $isLoggedIn ? '1' : '0' ?>"
    >
        <div class="container">
            <section class="catalog-hero" aria-labelledby="catalog-heading">
                <h1 class="catalog-hero__title" id="catalog-heading">
                    Descubre eventos cerca de ti o en línea
                </h1>
                <p class="catalog-hero__subtitle">
                    Publica tus propios eventos, inscríbete gratis o con pago simulado en S/
                </p>

                <form id="catalog-search-form" class="catalog-search" role="search">
                    <label class="sr-only" for="filter-q">Buscar eventos</label>
                    <input
                        type="search"
                        id="filter-q"
                        name="q"
                        class="form-control catalog-search__input"
                        maxlength="120"
                        placeholder="Buscar por título, descripción, ciudad o dirección..."
                    >
                    <button type="submit" class="btn btn--primary catalog-search__submit">
                        Buscar
                    </button>
                </form>
            </section>

            <!-- Carrusel de eventos destacados (lo llena assets/js/featured-carousel.js) -->
            <section
                id="featured-carousel"
                class="featured-carousel is-hidden"
                aria-roledescription="carrusel"
                aria-labelledby="featured-heading"
            >
                <div class="featured-carousel__header">
                    <h2 class="featured-carousel__heading" id="featured-heading">Próximos eventos destacados</h2>
                    <div class="featured-carousel__controls">
                        <button type="button" class="featured-carousel__btn" id="featured-pause" aria-label="Pausar carrusel" aria-pressed="false">
                            <svg class="featured-carousel__icon-pause" viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true" focusable="false">
                                <rect x="6" y="4" width="4" height="16" rx="1"></rect>
                                <rect x="14" y="4" width="4" height="16" rx="1"></rect>
                            </svg>
                            <svg class="featured-carousel__icon-play" viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true" focusable="false">
                                <polygon points="7 4 20 12 7 20 7 4"></polygon>
                            </svg>
                        </button>
                        <button type="button" class="featured-carousel__btn" id="featured-prev" aria-label="Evento anterior">
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                <polyline points="15 18 9 12 15 6"></polyline>
                            </svg>
                        </button>
                        <button type="button" class="featured-carousel__btn" id="featured-next" aria-label="Evento siguiente">
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                <polyline points="9 18 15 12 9 6"></polyline>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="featured-carousel__viewport" id="featured-viewport">
                    <ul class="featured-carousel__track" id="featured-track" aria-live="off"></ul>
                </div>

                <div class="featured-carousel__dots" id="featured-dots" role="group" aria-label="Elegir evento destacado"></div>
            </section>

            <section class="catalog-filters" aria-label="Filtros de eventos">
                <div class="catalog-filters__mobile-bar">
                    <button
                        type="button"
                        id="btn-toggle-filters"
                        class="btn btn--secondary btn--block catalog-filters__toggle"
                        aria-expanded="false"
                        aria-controls="catalog-filters-panel"
                    >
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
                        </svg>
                        <span id="filters-toggle-label">Filtros</span>
                    </button>
                </div>

                <div id="catalog-filters-panel" class="catalog-filters__panel">
                    <div class="catalog-filters__grid">
                        <div class="form-group">
                            <label class="form-label" for="filter-category">Categoría</label>
                            <select id="filter-category" name="category_id" class="form-control">
                                <option value="">Todas</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="filter-modality">Modalidad</label>
                            <select id="filter-modality" name="modality" class="form-control">
                                <option value="">Todas</option>
                                <option value="in_person">Presencial</option>
                                <option value="online">Online</option>
                                <option value="hybrid">Híbrido</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="filter-price">Precio</label>
                            <select id="filter-price" name="price_type" class="form-control">
                                <option value="all">Todos</option>
                                <option value="free">Gratis</option>
                                <option value="paid">De pago</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="filter-date-from">Desde</label>
                            <input type="date" id="filter-date-from" name="date_from" class="form-control">
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="filter-date-to">Hasta</label>
                            <input type="date" id="filter-date-to" name="date_to" class="form-control">
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="filter-sort">Ordenar por</label>
                            <select id="filter-sort" name="sort" class="form-control">
                                <option value="soonest">Próximos</option>
                                <option value="price_asc">Menor precio</option>
                                <option value="price_desc">Mayor precio</option>
                            </select>
                        </div>
                    </div>

                    <div class="catalog-filters__footer">
                        <label class="form-check" for="filter-include-past">
                            <input
                                type="checkbox"
                                id="filter-include-past"
                                name="include_past"
                                class="form-check__input"
                            >
                            <span>Incluir pasados</span>
                        </label>

                        <button type="button" id="btn-clear-filters" class="btn btn--ghost btn--sm">
                            Limpiar filtros
                        </button>
                    </div>
                </div>
            </section>

            <div class="catalog-toolbar">
                <p id="catalog-summary" class="catalog-toolbar__summary" aria-live="polite">
                    Cargando eventos...
                </p>
            </div>

            <div id="catalog-error" class="catalog-state is-hidden" role="alert">
                <div class="alert alert--danger catalog-state__alert">
                    <p id="catalog-error-message">
                        No pudimos cargar el catálogo de eventos. Intenta nuevamente.
                    </p>
                    <button type="button" id="btn-retry-catalog" class="btn btn--secondary btn--sm">
                        Reintentar
                    </button>
                </div>
            </div>

            <div id="catalog-empty" class="catalog-empty is-hidden" role="status">
                <svg class="catalog-empty__icon" viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                    <line x1="16" y1="2" x2="16" y2="6"></line>
                    <line x1="8" y1="2" x2="8" y2="6"></line>
                    <line x1="3" y1="10" x2="21" y2="10"></line>
                </svg>
                <p id="catalog-empty-message" class="catalog-empty__message"></p>
                <button type="button" id="btn-empty-clear" class="btn btn--primary btn--sm">
                    Limpiar filtros
                </button>
            </div>

            <section id="catalog-grid" class="grid grid--3 catalog-grid" aria-label="Listado de eventos"></section>

            <nav id="catalog-pagination" class="pagination is-hidden" aria-label="Paginación del catálogo"></nav>
        </div>
    </main>
<?php
require ROOT_PATH . '/src/partials/footer.php';
