/**
 * Catalog page controller for public/index.php (Slice A1).
 * Source of truth: docs/03-diseno.md §5.1, §6.1 & docs/04-api.md §2.3, §2.4
 */
(function (window, document) {
  'use strict';

  var DEFAULT_STATE = {
    q: '',
    category_id: '',
    modality: '',
    price_type: 'all',
    date_from: '',
    date_to: '',
    include_past: false,
    sort: 'soonest',
    page: 1,
  };

  var state = Object.assign({}, DEFAULT_STATE);
  var activeController = null;
  var isAuthenticated = false;

  function readStateFromUrl() {
    var params = new URLSearchParams(window.location.search);
    var parsedPage = parseInt(params.get('page') || '1', 10);

    return {
      q: (params.get('q') || '').trim(),
      category_id: (params.get('category_id') || '').trim(),
      modality: (params.get('modality') || '').trim(),
      price_type: params.get('price_type') || 'all',
      date_from: (params.get('date_from') || '').trim(),
      date_to: (params.get('date_to') || '').trim(),
      include_past: params.get('include_past') === '1' || params.get('include_past') === 'true',
      sort: params.get('sort') || 'soonest',
      page: !isNaN(parsedPage) && parsedPage >= 1 ? parsedPage : 1,
    };
  }

  function syncUrlWithState(pushHistory) {
    var params = new URLSearchParams();
    if (state.q) {
      params.set('q', state.q);
    }
    if (state.category_id) {
      params.set('category_id', state.category_id);
    }
    if (state.modality) {
      params.set('modality', state.modality);
    }
    if (state.price_type && state.price_type !== 'all') {
      params.set('price_type', state.price_type);
    }
    if (state.date_from) {
      params.set('date_from', state.date_from);
    }
    if (state.date_to) {
      params.set('date_to', state.date_to);
    }
    if (state.include_past) {
      params.set('include_past', '1');
    }
    if (state.sort && state.sort !== 'soonest') {
      params.set('sort', state.sort);
    }
    if (state.page > 1) {
      params.set('page', String(state.page));
    }

    var qs = params.toString();
    var newUrl = window.location.pathname + (qs ? '?' + qs : '');
    if (pushHistory) {
      window.history.pushState(null, '', newUrl);
    } else {
      window.history.replaceState(null, '', newUrl);
    }
  }

  function syncControlsFromState() {
    document.getElementById('filter-q').value = state.q;
    document.getElementById('filter-category').value = state.category_id;
    document.getElementById('filter-modality').value = state.modality;
    document.getElementById('filter-price').value = state.price_type;
    document.getElementById('filter-date-from').value = state.date_from;
    document.getElementById('filter-date-to').value = state.date_to;
    document.getElementById('filter-sort').value = state.sort;
    document.getElementById('filter-include-past').checked = state.include_past;
    updateMobileFilterLabel();
  }

  function countActiveFilters() {
    var count = 0;
    if (state.category_id) count += 1;
    if (state.modality) count += 1;
    if (state.price_type && state.price_type !== 'all') count += 1;
    if (state.date_from) count += 1;
    if (state.date_to) count += 1;
    if (state.include_past) count += 1;
    if (state.sort && state.sort !== 'soonest') count += 1;
    return count;
  }

  function updateMobileFilterLabel() {
    var labelEl = document.getElementById('filters-toggle-label');
    if (!labelEl) {
      return;
    }
    var activeCount = countActiveFilters();
    labelEl.textContent =
      activeCount > 0 ? 'Filtros (' + activeCount + (activeCount === 1 ? ' activo)' : ' activos)') : 'Filtros';
  }

  function renderSkeletons(count) {
    var grid = document.getElementById('catalog-grid');
    grid.textContent = '';

    for (var i = 0; i < count; i += 1) {
      var card = document.createElement('div');
      card.className = 'event-card-skeleton';
      card.setAttribute('aria-hidden', 'true');

      var media = document.createElement('div');
      media.className = 'event-card-skeleton__media';
      card.appendChild(media);

      var body = document.createElement('div');
      body.className = 'event-card-skeleton__body';

      var line1 = document.createElement('div');
      line1.className = 'event-card-skeleton__line event-card-skeleton__line--short';
      var line2 = document.createElement('div');
      line2.className = 'event-card-skeleton__line event-card-skeleton__line--title';
      var line3 = document.createElement('div');
      line3.className = 'event-card-skeleton__line';
      var line4 = document.createElement('div');
      line4.className = 'event-card-skeleton__line event-card-skeleton__line--short';

      body.appendChild(line1);
      body.appendChild(line2);
      body.appendChild(line3);
      body.appendChild(line4);
      card.appendChild(body);

      grid.appendChild(card);
    }
  }

  function buildPageNumbers(currentPage, totalPages) {
    if (totalPages <= 5) {
      var all = [];
      for (var i = 1; i <= totalPages; i += 1) {
        all.push(i);
      }
      return all;
    }

    var start = Math.max(1, currentPage - 2);
    var end = Math.min(totalPages, start + 4);
    if (end - start < 4) {
      start = Math.max(1, end - 4);
    }

    var pages = [];
    if (start > 1) {
      pages.push(1);
      if (start > 2) {
        pages.push('...');
      }
    }
    for (var p = start; p <= end; p += 1) {
      pages.push(p);
    }
    if (end < totalPages) {
      if (end < totalPages - 1) {
        pages.push('...');
      }
      pages.push(totalPages);
    }
    return pages;
  }

  function renderPagination(pagination) {
    var nav = document.getElementById('catalog-pagination');
    nav.textContent = '';

    if (!pagination || pagination.total_pages <= 1) {
      nav.classList.add('is-hidden');
      return;
    }

    nav.classList.remove('is-hidden');

    var prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.className = 'pagination__btn';
    prevBtn.textContent = 'Anterior';
    prevBtn.disabled = !pagination.has_prev;
    prevBtn.addEventListener('click', function () {
      if (pagination.has_prev) {
        goToPage(pagination.page - 1);
      }
    });
    nav.appendChild(prevBtn);

    var pageTokens = buildPageNumbers(pagination.page, pagination.total_pages);
    pageTokens.forEach(function (token) {
      if (token === '...') {
        var ellipsis = document.createElement('span');
        ellipsis.className = 'pagination__ellipsis';
        ellipsis.textContent = '…';
        ellipsis.setAttribute('aria-hidden', 'true');
        nav.appendChild(ellipsis);
        return;
      }

      var pageBtn = document.createElement('button');
      pageBtn.type = 'button';
      pageBtn.className = 'pagination__btn pagination__btn--number';
      pageBtn.textContent = String(token);
      if (token === pagination.page) {
        pageBtn.classList.add('is-active');
        pageBtn.setAttribute('aria-current', 'page');
      } else {
        pageBtn.addEventListener('click', function () {
          goToPage(token);
        });
      }
      nav.appendChild(pageBtn);
    });

    var mobileStatus = document.createElement('span');
    mobileStatus.className = 'pagination__status';
    mobileStatus.textContent = 'Página ' + pagination.page + ' de ' + pagination.total_pages;
    nav.appendChild(mobileStatus);

    var nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'pagination__btn';
    nextBtn.textContent = 'Siguiente';
    nextBtn.disabled = !pagination.has_next;
    nextBtn.addEventListener('click', function () {
      if (pagination.has_next) {
        goToPage(pagination.page + 1);
      }
    });
    nav.appendChild(nextBtn);
  }

  function goToPage(pageNumber) {
    state.page = pageNumber;
    syncUrlWithState(true);
    loadEvents();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function handleFavoriteToggle(eventItem, buttonEl, setFavoriteState) {
    if (!isAuthenticated) {
      var loginUrl = window.AppAPI.getPublicBaseUrl() + '/login.php?next=index.php';
      window.location.assign(loginUrl);
      return;
    }

    buttonEl.disabled = true;
    try {
      var data = await window.AppAPI.post(
        'api/favorites/toggle.php',
        { event_id: eventItem.id },
        { redirectOn401: false }
      );
      setFavoriteState(Boolean(data && data.is_favorite));
      if (window.AppUI && typeof window.AppUI.showToast === 'function') {
        window.AppUI.showToast(
          (data && data.message) || 'Favoritos actualizados.',
          'success'
        );
      }
    } catch (err) {
      if (err && err.status === 401 && err.code === 'UNAUTHENTICATED') {
        window.location.assign(window.AppAPI.getPublicBaseUrl() + '/login.php?next=index.php');
        return;
      }
      if (window.AppUI && typeof window.AppUI.showToast === 'function') {
        var msg =
          err && err.status === 404
            ? 'La función de favoritos aún no está disponible.'
            : (err && err.message) || 'No se pudo actualizar favoritos.';
        window.AppUI.showToast(msg, 'danger');
      }
    } finally {
      buttonEl.disabled = false;
    }
  }

  function updateSummaryText(pagination, itemCount) {
    var summaryEl = document.getElementById('catalog-summary');
    var suffix = state.include_past ? 'eventos' : 'eventos vigentes';

    if (!pagination || pagination.total === 0 || itemCount === 0) {
      summaryEl.textContent = '0 ' + suffix;
      return;
    }

    var from = (pagination.page - 1) * pagination.per_page + 1;
    var to = from + itemCount - 1;
    summaryEl.textContent = 'Mostrando ' + from + '–' + to + ' de ' + pagination.total + ' ' + suffix;
  }

  async function loadEvents() {
    if (activeController) {
      activeController.abort();
    }
    activeController = typeof window.AbortController === 'function' ? new window.AbortController() : null;

    var grid = document.getElementById('catalog-grid');
    var emptyEl = document.getElementById('catalog-empty');
    var errorEl = document.getElementById('catalog-error');
    var paginationEl = document.getElementById('catalog-pagination');
    var summaryEl = document.getElementById('catalog-summary');

    errorEl.classList.add('is-hidden');
    emptyEl.classList.add('is-hidden');
    grid.classList.remove('is-hidden');
    summaryEl.textContent = 'Cargando eventos...';

    // Disable pagination buttons during loading
    Array.prototype.forEach.call(paginationEl.querySelectorAll('button'), function (btn) {
      btn.disabled = true;
    });

    renderSkeletons(6);

    var params = {
      q: state.q,
      category_id: state.category_id,
      modality: state.modality,
      price_type: state.price_type,
      date_from: state.date_from,
      date_to: state.date_to,
      include_past: state.include_past ? '1' : '0',
      sort: state.sort,
      page: state.page,
    };

    try {
      var data = await window.AppAPI.get('api/events/list.php', params, {
        signal: activeController ? activeController.signal : undefined,
        redirectOn401: false,
      });

      var items = data && Array.isArray(data.items) ? data.items : [];
      var pagination = data ? data.pagination : null;

      grid.textContent = '';
      updateSummaryText(pagination, items.length);

      if (items.length === 0) {
        grid.classList.add('is-hidden');
        paginationEl.classList.add('is-hidden');
        var emptyMsgEl = document.getElementById('catalog-empty-message');
        emptyMsgEl.textContent = state.include_past
          ? 'No encontramos eventos que coincidan con tu búsqueda.'
          : 'No encontramos eventos vigentes con esos filtros. Puedes activar «Incluir pasados» o limpiar los filtros.';
        emptyEl.classList.remove('is-hidden');
        return;
      }

      var fragment = document.createDocumentFragment();
      items.forEach(function (item) {
        var card = window.renderEventCard(item, {
          showFavoriteButton: true,
          onFavoriteToggle: handleFavoriteToggle,
        });
        fragment.appendChild(card);
      });

      grid.appendChild(fragment);
      renderPagination(pagination);
    } catch (err) {
      if (err && err.name === 'AbortError') {
        return;
      }
      grid.textContent = '';
      grid.classList.add('is-hidden');
      paginationEl.classList.add('is-hidden');
      summaryEl.textContent = 'No se pudo cargar el catálogo.';

      var errorMsgEl = document.getElementById('catalog-error-message');
      errorMsgEl.textContent =
        err && err.code === 'VALIDATION_ERROR' && err.details && err.details.date_to
          ? err.details.date_to
          : 'No pudimos cargar el catálogo de eventos. Intenta nuevamente.';
      errorEl.classList.remove('is-hidden');
    }
  }

  async function loadCategories() {
    var select = document.getElementById('filter-category');
    try {
      var data = await window.AppAPI.get('api/categories/list.php', null, {
        redirectOn401: false,
      });
      var categories = data && Array.isArray(data.categories) ? data.categories : [];

      categories.forEach(function (cat) {
        var option = document.createElement('option');
        option.value = String(cat.id);
        option.textContent = String(cat.name);
        select.appendChild(option);
      });

      if (state.category_id) {
        select.value = state.category_id;
      }
    } catch (err) {
      // Categories failure should not block catalog rendering
    }
  }

  function applyFilterChange() {
    state.q = (document.getElementById('filter-q').value || '').trim();
    state.category_id = document.getElementById('filter-category').value || '';
    state.modality = document.getElementById('filter-modality').value || '';
    state.price_type = document.getElementById('filter-price').value || 'all';
    state.date_from = document.getElementById('filter-date-from').value || '';
    state.date_to = document.getElementById('filter-date-to').value || '';
    state.sort = document.getElementById('filter-sort').value || 'soonest';
    state.include_past = Boolean(document.getElementById('filter-include-past').checked);
    state.page = 1;

    updateMobileFilterLabel();
    syncUrlWithState(false);
    loadEvents();
  }

  function clearAllFilters() {
    state = Object.assign({}, DEFAULT_STATE);
    syncControlsFromState();
    syncUrlWithState(false);
    loadEvents();
  }

  function initCatalog() {
    var mainEl = document.getElementById('main-content');
    isAuthenticated = Boolean(mainEl && mainEl.getAttribute('data-authenticated') === '1');

    state = readStateFromUrl();
    syncControlsFromState();

    // Mobile collapsible filters panel
    var toggleBtn = document.getElementById('btn-toggle-filters');
    var filtersPanel = document.getElementById('catalog-filters-panel');
    if (toggleBtn && filtersPanel) {
      toggleBtn.addEventListener('click', function () {
        var willOpen = !filtersPanel.classList.contains('is-open');
        filtersPanel.classList.toggle('is-open', willOpen);
        toggleBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      });
    }

    // Search form submit
    var searchForm = document.getElementById('catalog-search-form');
    if (searchForm) {
      searchForm.addEventListener('submit', function (event) {
        event.preventDefault();
        applyFilterChange();
      });
    }

    // Filter controls change
    [
      'filter-category',
      'filter-modality',
      'filter-price',
      'filter-date-from',
      'filter-date-to',
      'filter-sort',
      'filter-include-past',
    ].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) {
        el.addEventListener('change', applyFilterChange);
      }
    });

    // Clear & Retry buttons
    var clearBtn = document.getElementById('btn-clear-filters');
    if (clearBtn) {
      clearBtn.addEventListener('click', clearAllFilters);
    }

    var emptyClearBtn = document.getElementById('btn-empty-clear');
    if (emptyClearBtn) {
      emptyClearBtn.addEventListener('click', clearAllFilters);
    }

    var retryBtn = document.getElementById('btn-retry-catalog');
    if (retryBtn) {
      retryBtn.addEventListener('click', loadEvents);
    }

    window.addEventListener('popstate', function () {
      state = readStateFromUrl();
      syncControlsFromState();
      loadEvents();
    });

    loadCategories().then(function () {
      loadEvents();
    });
  }

  document.addEventListener('DOMContentLoaded', initCatalog);
})(window, document);
