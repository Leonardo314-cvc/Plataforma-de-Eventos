/**
 * Client-side controller for public/admin.php (Slice V3-D1 — V3).
 * Manages global KPI summary cards, accessible tablist (Eventos, Usuarios, Reseñas),
 * filters, paginated responsive tables, and moderation confirmation modal.
 * Security: uses textContent exclusively for all dynamic/user content (zero innerHTML).
 */
(function (window, document) {
  'use strict';

  var appEl = document.getElementById('admin-app');
  if (!appEl || !window.AppAPI) {
    return;
  }

  var currentAdminId = Number(appEl.getAttribute('data-current-admin-id') || 0);

  var state = {
    activeTab: 'events',
    events: { q: '', status: 'all', categoryId: '', page: 1, perPage: 20, loaded: false },
    users: { q: '', role: 'all', status: 'all', page: 1, perPage: 20, loaded: false },
    reviews: { q: '', status: 'all', page: 1, perPage: 20, loaded: false },
    modal: {
      entity: null, // 'event' | 'user' | 'review'
      id: null,
      action: null, // 'suspend' | 'reactivate' | 'visible' | 'hidden'
      requireReason: false,
      submitting: false,
    },
  };

  function showToast(msg, type) {
    if (window.AppUI && typeof window.AppUI.showToast === 'function') {
      window.AppUI.showToast(msg, type || 'info');
    }
  }

  function formatPen(decimalStr) {
    var num = parseFloat(String(decimalStr || '0'));
    if (isNaN(num)) {
      num = 0;
    }
    var parts = num.toFixed(2).split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return 'S/ ' + parts.join('.');
  }

  function formatDateTime(sqlDatetime) {
    if (typeof sqlDatetime !== 'string') {
      return '—';
    }
    var m = sqlDatetime.trim().match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
    if (!m) {
      return sqlDatetime;
    }
    return m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5];
  }

  function createBadge(text, cls) {
    var span = document.createElement('span');
    span.className = 'badge ' + cls;
    span.textContent = text;
    return span;
  }

  function getEventBadge(status) {
    switch (status) {
      case 'published':
        return { text: 'Publicado', cls: 'badge--success' };
      case 'draft':
        return { text: 'Borrador', cls: 'badge--neutral' };
      case 'cancelled':
        return { text: 'Cancelado', cls: 'badge--danger' };
      case 'suspended':
        return { text: 'Suspendido', cls: 'badge--warning' };
      default:
        return { text: String(status || ''), cls: 'badge--neutral' };
    }
  }

  function renderPagination(navEl, pagination, onPageChange) {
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
        onPageChange(current - 1);
      }
    });
    navEl.appendChild(prevBtn);

    var statusSpan = document.createElement('span');
    statusSpan.className = 'pagination__status';
    statusSpan.textContent = 'Página ' + current + ' de ' + totalPages;
    navEl.appendChild(statusSpan);

    var nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'pagination__btn';
    nextBtn.textContent = 'Siguiente';
    nextBtn.disabled = !pagination.has_next;
    nextBtn.addEventListener('click', function () {
      if (current < totalPages) {
        onPageChange(current + 1);
      }
    });
    navEl.appendChild(nextBtn);
  }

  /* ------------------------------------------------------------------------
     Summary KPIs & Categories
     ------------------------------------------------------------------------ */
  async function loadSummary() {
    var errBox = document.getElementById('admin-summary-error');
    errBox.classList.add('is-hidden');

    try {
      var data = await window.AppAPI.get('api/admin/summary.php');
      var u = data.users || {};
      var ev = data.events || {};
      var r = data.registrations || {};
      var rev = data.revenue || {};

      document.getElementById('admin-kpi-users').textContent = String(u.total || 0);
      document.getElementById('admin-kpi-users-sub').textContent =
        'Activos: ' + (u.active || 0) + ' · Suspendidos: ' + (u.suspended || 0);

      document.getElementById('admin-kpi-events').textContent = String(ev.total || 0);
      document.getElementById('admin-kpi-events-sub').textContent =
        'Pub.: ' +
        (ev.published || 0) +
        ' · Borr.: ' +
        (ev.draft || 0) +
        ' · Canc.: ' +
        (ev.cancelled || 0) +
        ' · Susp.: ' +
        (ev.suspended || 0);

      document.getElementById('admin-kpi-regs').textContent = String(r.total || 0);
      document.getElementById('admin-kpi-regs-sub').textContent =
        'Conf.: ' +
        (r.confirmed || 0) +
        ' · Check-in: ' +
        (r.checked_in || 0) +
        ' · Canc.: ' +
        (r.cancelled || 0);

      document.getElementById('admin-kpi-net').textContent = formatPen(rev.net_revenue);
      document.getElementById('admin-kpi-rev-sub').textContent =
        'Bruto: ' + formatPen(rev.gross_revenue) + ' · Reemb.: ' + formatPen(rev.refunded_amount);
    } catch (err) {
      document.getElementById('admin-summary-error-msg').textContent =
        (err && err.message) || 'No pudimos cargar el resumen global.';
      errBox.classList.remove('is-hidden');
    }
  }

  async function loadCategories() {
    var select = document.getElementById('admin-events-category');
    if (!select) {
      return;
    }
    try {
      var data = await window.AppAPI.get('api/categories/list.php');
      var items = Array.isArray(data.items) ? data.items : Array.isArray(data) ? data : [];
      items.forEach(function (cat) {
        var opt = document.createElement('option');
        opt.value = String(cat.id);
        opt.textContent = cat.name;
        select.appendChild(opt);
      });
    } catch (_err) {
      // Non-blocking: category filter stays on "Todas"
    }
  }

  /* ------------------------------------------------------------------------
     TAB 1: EVENTS
     ------------------------------------------------------------------------ */
  async function loadEvents() {
    var skeleton = document.getElementById('admin-events-skeleton');
    var errorBox = document.getElementById('admin-events-error');
    var emptyBox = document.getElementById('admin-events-empty');
    var tableWrap = document.getElementById('admin-events-table-wrap');
    var tbody = document.getElementById('admin-events-tbody');
    var pagEl = document.getElementById('admin-events-pagination');

    skeleton.classList.remove('is-hidden');
    errorBox.classList.add('is-hidden');
    emptyBox.classList.add('is-hidden');
    tableWrap.classList.add('is-hidden');
    pagEl.classList.add('is-hidden');

    var params = {
      status: state.events.status,
      page: state.events.page,
      per_page: state.events.perPage,
    };
    if (state.events.q) {
      params.q = state.events.q;
    }
    if (state.events.categoryId) {
      params.category_id = state.events.categoryId;
    }

    try {
      var data = await window.AppAPI.get('api/admin/events.php', params);
      state.events.loaded = true;
      skeleton.classList.add('is-hidden');

      var items = Array.isArray(data.items) ? data.items : [];
      if (items.length === 0) {
        emptyBox.classList.remove('is-hidden');
        return;
      }

      tbody.textContent = '';
      items.forEach(function (ev) {
        var tr = document.createElement('tr');

        // Event column
        var tdTitle = document.createElement('td');
        tdTitle.setAttribute('data-label', 'Evento');
        var titleStrong = document.createElement('strong');
        titleStrong.className = 'admin-cell__primary';
        titleStrong.textContent = ev.title;
        var catSmall = document.createElement('span');
        catSmall.className = 'admin-cell__sub';
        catSmall.textContent = '#' + ev.id + ' · ' + ev.category_name;
        tdTitle.appendChild(titleStrong);
        tdTitle.appendChild(catSmall);
        tr.appendChild(tdTitle);

        // Organizer column
        var tdOrg = document.createElement('td');
        tdOrg.setAttribute('data-label', 'Organizador');
        var orgName = document.createElement('span');
        orgName.className = 'admin-cell__primary';
        orgName.textContent = ev.organizer ? ev.organizer.full_name : '—';
        var orgEmail = document.createElement('span');
        orgEmail.className = 'admin-cell__sub';
        orgEmail.textContent = ev.organizer ? ev.organizer.email : '';
        tdOrg.appendChild(orgName);
        tdOrg.appendChild(orgEmail);
        tr.appendChild(tdOrg);

        // Date / capacity
        var tdMeta = document.createElement('td');
        tdMeta.setAttribute('data-label', 'Fecha / Cupos');
        var dateSpan = document.createElement('span');
        dateSpan.className = 'admin-cell__primary';
        dateSpan.textContent = formatDateTime(ev.start_datetime);
        var capSpan = document.createElement('span');
        capSpan.className = 'admin-cell__sub';
        capSpan.textContent = 'Inscritos: ' + ev.registered_count + ' / ' + ev.capacity;
        tdMeta.appendChild(dateSpan);
        tdMeta.appendChild(capSpan);
        tr.appendChild(tdMeta);

        // Status
        var tdStatus = document.createElement('td');
        tdStatus.setAttribute('data-label', 'Estado');
        var badgeInfo = getEventBadge(ev.status);
        tdStatus.appendChild(createBadge(badgeInfo.text, badgeInfo.cls));
        if (ev.moderation_reason) {
          var reasonP = document.createElement('p');
          reasonP.className = 'admin-cell__reason';
          reasonP.textContent = ev.moderation_reason;
          tdStatus.appendChild(reasonP);
        }
        tr.appendChild(tdStatus);

        // Actions
        var tdActions = document.createElement('td');
        tdActions.setAttribute('data-label', 'Acciones');
        var actWrap = document.createElement('div');
        actWrap.className = 'admin-actions';

        if (ev.status === 'published' || ev.status === 'draft') {
          var suspBtn = document.createElement('button');
          suspBtn.type = 'button';
          suspBtn.className = 'btn btn--danger btn--sm';
          suspBtn.textContent = 'Suspender';
          suspBtn.addEventListener('click', function () {
            openModerationModal(
              {
                entity: 'event',
                id: ev.id,
                action: 'suspend',
                requireReason: true,
                title: 'Suspender evento',
                message:
                  '¿Deseas suspender «' +
                  ev.title +
                  '»? Desaparecerá del catálogo público; se conservarán inscripciones y pagos sin reembolso automático.',
                confirmLabel: 'Suspender evento',
                confirmClass: 'btn btn--danger',
              },
              suspBtn
            );
          });
          actWrap.appendChild(suspBtn);
        } else if (ev.status === 'suspended') {
          var reactBtn = document.createElement('button');
          reactBtn.type = 'button';
          reactBtn.className = 'btn btn--primary btn--sm';
          reactBtn.textContent = 'Reactivar';
          reactBtn.addEventListener('click', function () {
            openModerationModal(
              {
                entity: 'event',
                id: ev.id,
                action: 'reactivate',
                requireReason: false,
                title: 'Reactivar evento',
                message:
                  '¿Deseas reactivar «' +
                  ev.title +
                  '»? Volverá a estado Publicado y se limpiará el motivo de moderación.',
                confirmLabel: 'Reactivar evento',
                confirmClass: 'btn btn--primary',
              },
              reactBtn
            );
          });
          actWrap.appendChild(reactBtn);
        } else {
          var noneSpan = document.createElement('span');
          noneSpan.className = 'admin-cell__sub';
          noneSpan.textContent = 'Sin acciones';
          actWrap.appendChild(noneSpan);
        }

        tdActions.appendChild(actWrap);
        tr.appendChild(tdActions);
        tbody.appendChild(tr);
      });

      tableWrap.classList.remove('is-hidden');
      renderPagination(pagEl, data.pagination, function (nextPage) {
        state.events.page = nextPage;
        loadEvents();
      });
    } catch (err) {
      skeleton.classList.add('is-hidden');
      document.getElementById('admin-events-error-msg').textContent =
        (err && err.message) || 'No pudimos cargar los eventos.';
      errorBox.classList.remove('is-hidden');
    }
  }

  /* ------------------------------------------------------------------------
     TAB 2: USERS
     ------------------------------------------------------------------------ */
  async function loadUsers() {
    var skeleton = document.getElementById('admin-users-skeleton');
    var errorBox = document.getElementById('admin-users-error');
    var emptyBox = document.getElementById('admin-users-empty');
    var tableWrap = document.getElementById('admin-users-table-wrap');
    var tbody = document.getElementById('admin-users-tbody');
    var pagEl = document.getElementById('admin-users-pagination');

    skeleton.classList.remove('is-hidden');
    errorBox.classList.add('is-hidden');
    emptyBox.classList.add('is-hidden');
    tableWrap.classList.add('is-hidden');
    pagEl.classList.add('is-hidden');

    var params = {
      role: state.users.role,
      status: state.users.status,
      page: state.users.page,
      per_page: state.users.perPage,
    };
    if (state.users.q) {
      params.q = state.users.q;
    }

    try {
      var data = await window.AppAPI.get('api/admin/users.php', params);
      state.users.loaded = true;
      skeleton.classList.add('is-hidden');

      var items = Array.isArray(data.items) ? data.items : [];
      if (items.length === 0) {
        emptyBox.classList.remove('is-hidden');
        return;
      }

      tbody.textContent = '';
      items.forEach(function (u) {
        var tr = document.createElement('tr');

        var tdUser = document.createElement('td');
        tdUser.setAttribute('data-label', 'Usuario');
        var nameEl = document.createElement('strong');
        nameEl.className = 'admin-cell__primary';
        nameEl.textContent = u.full_name;
        var emailEl = document.createElement('span');
        emailEl.className = 'admin-cell__sub';
        emailEl.textContent = u.email;
        tdUser.appendChild(nameEl);
        tdUser.appendChild(emailEl);
        tr.appendChild(tdUser);

        var tdRole = document.createElement('td');
        tdRole.setAttribute('data-label', 'Rol');
        tdRole.appendChild(
          createBadge(
            u.role === 'admin' ? 'Admin' : 'Usuario',
            u.role === 'admin' ? 'badge--info' : 'badge--neutral'
          )
        );
        tr.appendChild(tdRole);

        var tdAct = document.createElement('td');
        tdAct.setAttribute('data-label', 'Actividad');
        var actText = document.createElement('span');
        actText.className = 'admin-cell__sub';
        actText.textContent =
          'Eventos: ' + u.events_count + ' · Inscripciones: ' + u.registrations_count;
        tdAct.appendChild(actText);
        tr.appendChild(tdAct);

        var tdStatus = document.createElement('td');
        tdStatus.setAttribute('data-label', 'Estado');
        tdStatus.appendChild(
          createBadge(
            u.status === 'suspended' ? 'Suspendido' : 'Activo',
            u.status === 'suspended' ? 'badge--warning' : 'badge--success'
          )
        );
        if (u.suspension_reason) {
          var reasonP = document.createElement('p');
          reasonP.className = 'admin-cell__reason';
          reasonP.textContent = u.suspension_reason;
          tdStatus.appendChild(reasonP);
        }
        tr.appendChild(tdStatus);

        var tdActions = document.createElement('td');
        tdActions.setAttribute('data-label', 'Acciones');
        var actWrap = document.createElement('div');
        actWrap.className = 'admin-actions';

        if (Number(u.id) === currentAdminId) {
          var selfNote = document.createElement('span');
          selfNote.className = 'admin-cell__sub';
          selfNote.textContent = 'Tu cuenta';
          actWrap.appendChild(selfNote);
        } else if (u.status === 'active') {
          var suspBtn = document.createElement('button');
          suspBtn.type = 'button';
          suspBtn.className = 'btn btn--danger btn--sm';
          suspBtn.textContent = 'Suspender';
          suspBtn.addEventListener('click', function () {
            openModerationModal(
              {
                entity: 'user',
                id: u.id,
                action: 'suspend',
                requireReason: true,
                title: 'Suspender usuario',
                message:
                  '¿Deseas suspender la cuenta de ' +
                  u.full_name +
                  '? No podrá iniciar sesión y sus eventos dejarán de mostrarse en el catálogo.',
                confirmLabel: 'Suspender cuenta',
                confirmClass: 'btn btn--danger',
              },
              suspBtn
            );
          });
          actWrap.appendChild(suspBtn);
        } else {
          var reactBtn = document.createElement('button');
          reactBtn.type = 'button';
          reactBtn.className = 'btn btn--primary btn--sm';
          reactBtn.textContent = 'Reactivar';
          reactBtn.addEventListener('click', function () {
            openModerationModal(
              {
                entity: 'user',
                id: u.id,
                action: 'reactivate',
                requireReason: false,
                title: 'Reactivar usuario',
                message: '¿Deseas reactivar la cuenta de ' + u.full_name + '?',
                confirmLabel: 'Reactivar cuenta',
                confirmClass: 'btn btn--primary',
              },
              reactBtn
            );
          });
          actWrap.appendChild(reactBtn);
        }

        tdActions.appendChild(actWrap);
        tr.appendChild(tdActions);
        tbody.appendChild(tr);
      });

      tableWrap.classList.remove('is-hidden');
      renderPagination(pagEl, data.pagination, function (nextPage) {
        state.users.page = nextPage;
        loadUsers();
      });
    } catch (err) {
      skeleton.classList.add('is-hidden');
      document.getElementById('admin-users-error-msg').textContent =
        (err && err.message) || 'No pudimos cargar los usuarios.';
      errorBox.classList.remove('is-hidden');
    }
  }

  /* ------------------------------------------------------------------------
     TAB 3: REVIEWS
     ------------------------------------------------------------------------ */
  async function loadReviews() {
    var skeleton = document.getElementById('admin-reviews-skeleton');
    var errorBox = document.getElementById('admin-reviews-error');
    var emptyBox = document.getElementById('admin-reviews-empty');
    var tableWrap = document.getElementById('admin-reviews-table-wrap');
    var tbody = document.getElementById('admin-reviews-tbody');
    var pagEl = document.getElementById('admin-reviews-pagination');

    skeleton.classList.remove('is-hidden');
    errorBox.classList.add('is-hidden');
    emptyBox.classList.add('is-hidden');
    tableWrap.classList.add('is-hidden');
    pagEl.classList.add('is-hidden');

    var params = {
      status: state.reviews.status,
      page: state.reviews.page,
      per_page: state.reviews.perPage,
    };
    if (state.reviews.q) {
      params.q = state.reviews.q;
    }

    try {
      var data = await window.AppAPI.get('api/admin/reviews.php', params);
      state.reviews.loaded = true;
      skeleton.classList.add('is-hidden');

      var items = Array.isArray(data.items) ? data.items : [];
      if (items.length === 0) {
        emptyBox.classList.remove('is-hidden');
        return;
      }

      tbody.textContent = '';
      items.forEach(function (rev) {
        var tr = document.createElement('tr');

        var tdMeta = document.createElement('td');
        tdMeta.setAttribute('data-label', 'Evento y autor');
        var evStrong = document.createElement('strong');
        evStrong.className = 'admin-cell__primary';
        evStrong.textContent = rev.event_title;
        var authorSpan = document.createElement('span');
        authorSpan.className = 'admin-cell__sub';
        authorSpan.textContent =
          (rev.user ? rev.user.full_name : '—') + ' · ' + formatDateTime(rev.created_at);
        tdMeta.appendChild(evStrong);
        tdMeta.appendChild(authorSpan);
        tr.appendChild(tdMeta);

        var tdRating = document.createElement('td');
        tdRating.setAttribute('data-label', 'Calificación');
        var ratingSpan = document.createElement('span');
        ratingSpan.className = 'text-mono';
        ratingSpan.textContent = String(rev.rating) + ' / 5';
        tdRating.appendChild(ratingSpan);
        tr.appendChild(tdRating);

        var tdComment = document.createElement('td');
        tdComment.setAttribute('data-label', 'Comentario');
        var commentP = document.createElement('p');
        commentP.className = 'admin-cell__comment';
        commentP.textContent = rev.comment || '(Sin comentario)';
        tdComment.appendChild(commentP);
        tr.appendChild(tdComment);

        var tdStatus = document.createElement('td');
        tdStatus.setAttribute('data-label', 'Estado');
        tdStatus.appendChild(
          createBadge(
            rev.status === 'hidden' ? 'Oculta' : 'Visible',
            rev.status === 'hidden' ? 'badge--warning' : 'badge--success'
          )
        );
        tr.appendChild(tdStatus);

        var tdActions = document.createElement('td');
        tdActions.setAttribute('data-label', 'Acciones');
        var actWrap = document.createElement('div');
        actWrap.className = 'admin-actions';

        var nextStatus = rev.status === 'visible' ? 'hidden' : 'visible';
        var toggleBtn = document.createElement('button');
        toggleBtn.type = 'button';
        toggleBtn.className =
          nextStatus === 'hidden' ? 'btn btn--danger btn--sm' : 'btn btn--primary btn--sm';
        toggleBtn.textContent = nextStatus === 'hidden' ? 'Ocultar' : 'Mostrar';
        toggleBtn.addEventListener('click', function () {
          openModerationModal(
            {
              entity: 'review',
              id: rev.id,
              action: nextStatus,
              requireReason: false,
              title: nextStatus === 'hidden' ? 'Ocultar reseña' : 'Mostrar reseña',
              message:
                nextStatus === 'hidden'
                  ? '¿Deseas ocultar esta reseña? Dejará de mostrarse en público y no contará en el promedio.'
                  : '¿Deseas restaurar esta reseña como visible?',
              confirmLabel: nextStatus === 'hidden' ? 'Ocultar reseña' : 'Mostrar reseña',
              confirmClass: nextStatus === 'hidden' ? 'btn btn--danger' : 'btn btn--primary',
            },
            toggleBtn
          );
        });
        actWrap.appendChild(toggleBtn);
        tdActions.appendChild(actWrap);
        tr.appendChild(tdActions);

        tbody.appendChild(tr);
      });

      tableWrap.classList.remove('is-hidden');
      renderPagination(pagEl, data.pagination, function (nextPage) {
        state.reviews.page = nextPage;
        loadReviews();
      });
    } catch (err) {
      skeleton.classList.add('is-hidden');
      document.getElementById('admin-reviews-error-msg').textContent =
        (err && err.message) || 'No pudimos cargar las reseñas.';
      errorBox.classList.remove('is-hidden');
    }
  }

  /* ------------------------------------------------------------------------
     Moderation Modal
     ------------------------------------------------------------------------ */
  function openModerationModal(config, triggerEl) {
    var modalEl = document.getElementById('admin-action-modal');
    var titleEl = document.getElementById('admin-modal-title');
    var msgEl = document.getElementById('admin-modal-message');
    var alertEl = document.getElementById('admin-modal-alert');
    var reasonGroup = document.getElementById('admin-modal-reason-group');
    var reasonInput = document.getElementById('admin-modal-reason');
    var reasonCounter = document.getElementById('admin-modal-reason-counter');
    var confirmBtn = document.getElementById('admin-modal-confirm');

    state.modal = {
      entity: config.entity,
      id: config.id,
      action: config.action,
      requireReason: Boolean(config.requireReason),
      submitting: false,
    };

    titleEl.textContent = config.title;
    msgEl.textContent = config.message;
    alertEl.textContent = '';
    alertEl.classList.add('is-hidden');
    reasonInput.value = '';
    reasonCounter.textContent = '0 / 255 caracteres';
    reasonGroup.classList.toggle('is-hidden', !config.requireReason);

    confirmBtn.className = config.confirmClass;
    confirmBtn.textContent = config.confirmLabel;
    confirmBtn.disabled = false;

    if (window.AppUI && typeof window.AppUI.openModal === 'function') {
      window.AppUI.openModal(modalEl, triggerEl);
    }
  }

  function initModal() {
    var form = document.getElementById('admin-modal-form');
    var modalEl = document.getElementById('admin-action-modal');
    var alertEl = document.getElementById('admin-modal-alert');
    var reasonInput = document.getElementById('admin-modal-reason');
    var reasonCounter = document.getElementById('admin-modal-reason-counter');
    var confirmBtn = document.getElementById('admin-modal-confirm');

    if (reasonInput && reasonCounter) {
      reasonInput.addEventListener('input', function () {
        reasonCounter.textContent = reasonInput.value.length + ' / 255 caracteres';
      });
    }

    if (!form) {
      return;
    }

    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (state.modal.submitting) {
        return;
      }

      alertEl.textContent = '';
      alertEl.classList.add('is-hidden');

      var reason = reasonInput ? reasonInput.value.trim() : '';
      if (state.modal.requireReason && (reason.length < 5 || reason.length > 255)) {
        alertEl.textContent = 'El motivo debe tener entre 5 y 255 caracteres.';
        alertEl.classList.remove('is-hidden');
        return;
      }

      state.modal.submitting = true;
      confirmBtn.disabled = true;

      try {
        var data = null;
        if (state.modal.entity === 'event') {
          data = await window.AppAPI.post('api/admin/events.php', {
            event_id: state.modal.id,
            action: state.modal.action,
            reason: state.modal.requireReason ? reason : null,
          });
        } else if (state.modal.entity === 'user') {
          data = await window.AppAPI.post('api/admin/users.php', {
            user_id: state.modal.id,
            action: state.modal.action,
            reason: state.modal.requireReason ? reason : null,
          });
        } else if (state.modal.entity === 'review') {
          data = await window.AppAPI.post('api/admin/reviews.php', {
            review_id: state.modal.id,
            status: state.modal.action,
          });
        }

        if (window.AppUI && typeof window.AppUI.closeModal === 'function') {
          window.AppUI.closeModal(modalEl);
        }
        showToast((data && data.message) || 'Acción realizada correctamente.', 'success');

        loadSummary();
        if (state.modal.entity === 'event') {
          loadEvents();
        } else if (state.modal.entity === 'user') {
          loadUsers();
          state.events.loaded = false;
        } else if (state.modal.entity === 'review') {
          loadReviews();
        }
      } catch (err) {
        alertEl.textContent = (err && err.message) || 'No se pudo completar la acción.';
        alertEl.classList.remove('is-hidden');
      } finally {
        state.modal.submitting = false;
        confirmBtn.disabled = false;
      }
    });
  }

  /* ------------------------------------------------------------------------
     Accessible Tablist & Filter Wiring
     ------------------------------------------------------------------------ */
  function activateTab(tabKey, moveFocus) {
    var tablist = document.getElementById('admin-tablist');
    var tabs = Array.prototype.slice.call(tablist.querySelectorAll('[role="tab"]'));
    var panels = Array.prototype.slice.call(document.querySelectorAll('[data-tab-panel]'));

    state.activeTab = tabKey;

    tabs.forEach(function (tab) {
      var selected = tab.getAttribute('data-tab') === tabKey;
      tab.setAttribute('aria-selected', selected ? 'true' : 'false');
      tab.setAttribute('tabindex', selected ? '0' : '-1');
      tab.classList.toggle('is-active', selected);
      if (selected && moveFocus) {
        tab.focus();
      }
    });

    panels.forEach(function (panel) {
      panel.classList.toggle('is-hidden', panel.getAttribute('data-tab-panel') !== tabKey);
    });

    if (tabKey === 'events' && !state.events.loaded) {
      loadEvents();
    } else if (tabKey === 'users' && !state.users.loaded) {
      loadUsers();
    } else if (tabKey === 'reviews' && !state.reviews.loaded) {
      loadReviews();
    }
  }

  function initTabs() {
    var tablist = document.getElementById('admin-tablist');
    var tabs = Array.prototype.slice.call(tablist.querySelectorAll('[role="tab"]'));

    tabs.forEach(function (tab, index) {
      tab.addEventListener('click', function () {
        activateTab(tab.getAttribute('data-tab'), false);
      });
      tab.addEventListener('keydown', function (event) {
        var nextIndex = null;
        if (event.key === 'ArrowRight') {
          nextIndex = (index + 1) % tabs.length;
        } else if (event.key === 'ArrowLeft') {
          nextIndex = (index - 1 + tabs.length) % tabs.length;
        } else if (event.key === 'Home') {
          nextIndex = 0;
        } else if (event.key === 'End') {
          nextIndex = tabs.length - 1;
        }
        if (nextIndex !== null) {
          event.preventDefault();
          activateTab(tabs[nextIndex].getAttribute('data-tab'), true);
        }
      });
    });
  }

  function initFilters() {
    document.getElementById('admin-summary-retry').addEventListener('click', loadSummary);

    // Events filters
    var evForm = document.getElementById('admin-events-filters');
    evForm.addEventListener('submit', function (e) {
      e.preventDefault();
      state.events.q = document.getElementById('admin-events-q').value.trim();
      state.events.status = document.getElementById('admin-events-status').value || 'all';
      state.events.categoryId = document.getElementById('admin-events-category').value || '';
      state.events.page = 1;
      loadEvents();
    });
    document.getElementById('admin-events-clear').addEventListener('click', function () {
      document.getElementById('admin-events-q').value = '';
      document.getElementById('admin-events-status').value = 'all';
      document.getElementById('admin-events-category').value = '';
      state.events.q = '';
      state.events.status = 'all';
      state.events.categoryId = '';
      state.events.page = 1;
      loadEvents();
    });
    document.getElementById('admin-events-retry').addEventListener('click', loadEvents);

    // Users filters
    var usForm = document.getElementById('admin-users-filters');
    usForm.addEventListener('submit', function (e) {
      e.preventDefault();
      state.users.q = document.getElementById('admin-users-q').value.trim();
      state.users.role = document.getElementById('admin-users-role').value || 'all';
      state.users.status = document.getElementById('admin-users-status').value || 'all';
      state.users.page = 1;
      loadUsers();
    });
    document.getElementById('admin-users-clear').addEventListener('click', function () {
      document.getElementById('admin-users-q').value = '';
      document.getElementById('admin-users-role').value = 'all';
      document.getElementById('admin-users-status').value = 'all';
      state.users.q = '';
      state.users.role = 'all';
      state.users.status = 'all';
      state.users.page = 1;
      loadUsers();
    });
    document.getElementById('admin-users-retry').addEventListener('click', loadUsers);

    // Reviews filters
    var revForm = document.getElementById('admin-reviews-filters');
    revForm.addEventListener('submit', function (e) {
      e.preventDefault();
      state.reviews.q = document.getElementById('admin-reviews-q').value.trim();
      state.reviews.status = document.getElementById('admin-reviews-status').value || 'all';
      state.reviews.page = 1;
      loadReviews();
    });
    document.getElementById('admin-reviews-clear').addEventListener('click', function () {
      document.getElementById('admin-reviews-q').value = '';
      document.getElementById('admin-reviews-status').value = 'all';
      state.reviews.q = '';
      state.reviews.status = 'all';
      state.reviews.page = 1;
      loadReviews();
    });
    document.getElementById('admin-reviews-retry').addEventListener('click', loadReviews);
  }

  document.addEventListener('DOMContentLoaded', function () {
    initTabs();
    initFilters();
    initModal();
    loadSummary();
    loadCategories();
    loadEvents();
  });
})(window, document);
