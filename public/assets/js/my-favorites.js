/**
 * Client-side controller for public/my-favorites.php (Slice B2 — V1).
 * Reuses window.renderEventCard from event-card.js without modifying it,
 * appending an explicit "Quitar de favoritos" button that removes the card immediately.
 *
 * Security: all dynamic values rendered strictly with textContent.
 * Source of truth: docs/03-diseno.md §5.6, §6.6 & docs/04-api.md §2.6.
 */
(function (window, document) {
  'use strict';

  var state = {
    page: 1,
    perPage: 12,
    total: 0,
    removingIds: {},
  };

  function updateTotalHeader(total) {
    state.total = Math.max(0, total);
    var countEl = document.getElementById('fav-total-count');
    if (countEl) {
      countEl.textContent = '(' + String(state.total) + ')';
    }
  }

  function renderPagination(pagination) {
    var navEl = document.getElementById('fav-pagination');
    navEl.textContent = '';

    if (!pagination || pagination.total_pages <= 1) {
      navEl.classList.add('is-hidden');
      return;
    }

    navEl.classList.remove('is-hidden');
    var current = pagination.page;
    var totalPages = pagination.total_pages;

    var prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.className = 'pagination__btn';
    prevBtn.textContent = 'Anterior';
    prevBtn.disabled = !pagination.has_prev;
    prevBtn.addEventListener('click', function () {
      if (current > 1) {
        state.page = current - 1;
        loadFavorites();
      }
    });
    navEl.appendChild(prevBtn);

    var statusSpan = document.createElement('span');
    statusSpan.className = 'pagination__status';
    statusSpan.textContent = 'Página ' + current + ' de ' + totalPages;
    navEl.appendChild(statusSpan);

    var start = Math.max(1, current - 2);
    var end = Math.min(totalPages, start + 4);
    if (end - start < 4) {
      start = Math.max(1, end - 4);
    }

    for (var p = start; p <= end; p++) {
      (function (pageNum) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'pagination__btn pagination__btn--number' + (pageNum === current ? ' is-active' : '');
        btn.textContent = String(pageNum);
        if (pageNum === current) {
          btn.setAttribute('aria-current', 'page');
        }
        btn.addEventListener('click', function () {
          if (pageNum !== current) {
            state.page = pageNum;
            loadFavorites();
          }
        });
        navEl.appendChild(btn);
      })(p);
    }

    var nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'pagination__btn';
    nextBtn.textContent = 'Siguiente';
    nextBtn.disabled = !pagination.has_next;
    nextBtn.addEventListener('click', function () {
      if (current < totalPages) {
        state.page = current + 1;
        loadFavorites();
      }
    });
    navEl.appendChild(nextBtn);
  }

  async function removeFavorite(eventItem, cardEl, triggerButtons) {
    var eventId = eventItem.id;
    if (state.removingIds[eventId]) {
      return;
    }

    state.removingIds[eventId] = true;
    triggerButtons.forEach(function (btn) {
      if (btn) {
        btn.disabled = true;
      }
    });

    try {
      var data = await window.AppAPI.post('api/favorites/toggle.php', {
        event_id: eventId,
      });

      if (cardEl && cardEl.parentNode) {
        cardEl.parentNode.removeChild(cardEl);
      }

      updateTotalHeader(state.total - 1);

      if (window.AppUI && typeof window.AppUI.showToast === 'function') {
        window.AppUI.showToast(
          (data && data.message) || 'Evento quitado de favoritos.',
          'info'
        );
      }

      var gridEl = document.getElementById('fav-grid');
      if (gridEl && gridEl.children.length === 0) {
        if (state.total > 0) {
          state.page = Math.max(1, state.page - 1);
          await loadFavorites();
        } else {
          gridEl.classList.add('is-hidden');
          document.getElementById('fav-pagination').classList.add('is-hidden');
          document.getElementById('fav-empty').classList.remove('is-hidden');
        }
      }
    } catch (err) {
      triggerButtons.forEach(function (btn) {
        if (btn) {
          btn.disabled = false;
        }
      });
      if (window.AppUI && typeof window.AppUI.showToast === 'function') {
        window.AppUI.showToast(
          err && err.message ? err.message : 'No se pudo quitar el evento de favoritos.',
          'danger'
        );
      }
    } finally {
      delete state.removingIds[eventId];
    }
  }

  function buildFavoriteCard(item) {
    // Normalize favorite flag for shared renderEventCard without modifying event-card.js
    var normalized = Object.assign({}, item, { is_favorite: true });
    var removeBtn = null;
    var cardEl = null;

    cardEl = window.renderEventCard(normalized, {
      showFavoriteButton: true,
      onFavoriteToggle: function (ev, heartBtn) {
        removeFavorite(ev, cardEl, [heartBtn, removeBtn]);
      },
    });

    var heartBtn = cardEl.querySelector('.event-card__favorite');
    var bodyEl = cardEl.querySelector('.event-card__body');

    var actionWrap = document.createElement('div');
    actionWrap.className = 'favorite-card__actions';

    removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'btn btn--secondary btn--sm btn--block';
    removeBtn.textContent = 'Quitar de favoritos';
    removeBtn.addEventListener('click', function () {
      removeFavorite(normalized, cardEl, [heartBtn, removeBtn]);
    });

    actionWrap.appendChild(removeBtn);
    if (bodyEl) {
      bodyEl.appendChild(actionWrap);
    } else {
      cardEl.appendChild(actionWrap);
    }

    return cardEl;
  }

  async function loadFavorites() {
    var skeleton = document.getElementById('fav-skeleton');
    var errorBox = document.getElementById('fav-error');
    var emptyBox = document.getElementById('fav-empty');
    var gridEl = document.getElementById('fav-grid');
    var paginationEl = document.getElementById('fav-pagination');

    skeleton.classList.remove('is-hidden');
    errorBox.classList.add('is-hidden');
    emptyBox.classList.add('is-hidden');
    gridEl.classList.add('is-hidden');
    paginationEl.classList.add('is-hidden');

    try {
      var data = await window.AppAPI.get('api/favorites/list.php', {
        page: state.page,
        per_page: state.perPage,
      });

      skeleton.classList.add('is-hidden');
      var items = Array.isArray(data.items) ? data.items : [];
      var total = data.pagination && typeof data.pagination.total === 'number'
        ? data.pagination.total
        : items.length;
      updateTotalHeader(total);

      if (items.length === 0) {
        emptyBox.classList.remove('is-hidden');
        return;
      }

      gridEl.textContent = '';
      items.forEach(function (item) {
        gridEl.appendChild(buildFavoriteCard(item));
      });
      gridEl.classList.remove('is-hidden');
      renderPagination(data.pagination);
    } catch (err) {
      skeleton.classList.add('is-hidden');
      document.getElementById('fav-error-msg').textContent =
        err && err.message ? err.message : 'Ocurrió un problema al cargar tus favoritos.';
      errorBox.classList.remove('is-hidden');
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    var retryBtn = document.getElementById('fav-retry');
    if (retryBtn) {
      retryBtn.addEventListener('click', loadFavorites);
    }
    loadFavorites();
  });
})(window, document);
