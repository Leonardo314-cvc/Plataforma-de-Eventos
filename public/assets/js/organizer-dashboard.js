/**
 * Client-side controller for public/organizer-dashboard.php (Slice A4 — V1).
 * Manages tabs ("Mis eventos", "Asistentes", "Ingresos"), accessible tablist keyboard navigation,
 * delete/cancel confirmation modal, occupancy bar, and simulated revenue table.
 * Structured with a tab registry so V2 tabs ("Reseñas", "Validador QR") can be added cleanly.
 *
 * Security: all dynamic values rendered strictly with textContent (zero unescaped innerHTML).
 * Source of truth: docs/03-diseno.md §5.7, §6.7 & docs/04-api.md §2.7.
 */
(function (window, document) {
  'use strict';

  var state = {
    activeTab: 'events',
    allOwnedEvents: [],
    eventsCatalogLoaded: false,
    events: {
      status: 'all',
      page: 1,
      perPage: 20,
    },
    attendees: {
      eventId: '',
      status: 'all',
      q: '',
      page: 1,
      perPage: 20,
      loaded: false,
    },
    revenue: {
      eventId: '',
      loaded: false,
    },
    reviews: {
      eventId: '',
      page: 1,
      perPage: 20,
      loaded: false,
    },
    qr: {
      eventId: '',
      submitting: false,
      cameraSupported: false,
      cameraChecked: false,
      stream: null,
      detector: null,
      scanRafId: null,
      lastScannedToken: '',
      lastScannedAt: 0,
    },
    modal: {
      action: null,
      eventId: null,
      eventTitle: '',
      submitting: false,
    },
  };

  /* ------------------------------------------------------------------------
     Formatting & Label Helpers
     ------------------------------------------------------------------------ */
  function resolvePublicPage(relativePath) {
    var base = window.AppAPI ? window.AppAPI.getPublicBaseUrl() : '/public';
    var clean = String(relativePath || '').replace(/^\/+/, '');
    return (base ? base + '/' : '/') + clean;
  }

  /**
   * Format an API decimal string (e.g. "1250.50") as "S/ 1,250.50".
   */
  function formatPen(decimalStr) {
    var raw = String(decimalStr === null || decimalStr === undefined ? '0.00' : decimalStr).trim();
    var num = parseFloat(raw);
    if (isNaN(num)) {
      num = 0;
    }
    var fixed = num.toFixed(2);
    var parts = fixed.split('.');
    var intPart = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return 'S/ ' + intPart + '.' + parts[1];
  }

  /**
   * Format 'YYYY-MM-DD HH:MM:SS' as 'DD/MM/YYYY HH:MM'.
   */
  function formatTableDateTime(sqlDatetime) {
    if (typeof sqlDatetime !== 'string') {
      return '—';
    }
    var match = sqlDatetime.trim().match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
    if (!match) {
      return sqlDatetime;
    }
    return match[3] + '/' + match[2] + '/' + match[1] + ' ' + match[4] + ':' + match[5];
  }

  function getEventStatusBadge(status) {
    switch (status) {
      case 'published':
        return { text: 'Publicado', cls: 'badge badge--success' };
      case 'draft':
        return { text: 'Borrador', cls: 'badge badge--neutral' };
      case 'cancelled':
        return { text: 'Cancelado', cls: 'badge badge--danger' };
      case 'suspended':
        return { text: 'Suspendido', cls: 'badge badge--warning' };
      default:
        return { text: String(status || 'Desconocido'), cls: 'badge badge--neutral' };
    }
  }

  function getModalityBadge(modality) {
    switch (modality) {
      case 'in_person':
        return { text: 'Presencial', cls: 'badge badge--neutral' };
      case 'online':
        return { text: 'Online', cls: 'badge badge--info' };
      case 'hybrid':
        return { text: 'Híbrido', cls: 'badge badge--hybrid' };
      default:
        return { text: String(modality || ''), cls: 'badge badge--neutral' };
    }
  }

  function getRegistrationStatusBadge(status) {
    switch (status) {
      case 'confirmed':
        return { text: 'Confirmada', cls: 'badge badge--success' };
      case 'checked_in':
        return { text: 'Asistencia validada', cls: 'badge badge--success' };
      case 'cancelled_by_user':
        return { text: 'Cancelada por usuario', cls: 'badge badge--neutral' };
      case 'cancelled_by_organizer':
        return { text: 'Cancelada por organizador', cls: 'badge badge--danger' };
      default:
        return { text: String(status || ''), cls: 'badge badge--neutral' };
    }
  }

  function getPaymentStatusBadge(paymentStatus, amountPaid) {
    if (!paymentStatus) {
      var amt = parseFloat(String(amountPaid || '0'));
      if (isNaN(amt) || amt === 0) {
        return { text: 'Gratuito', cls: 'badge badge--neutral' };
      }
      return { text: 'Sin registro', cls: 'badge badge--neutral' };
    }
    switch (paymentStatus) {
      case 'completed':
        return { text: 'Pago simulado completado', cls: 'badge badge--success' };
      case 'refunded':
        return { text: 'Reembolsado (100 %)', cls: 'badge badge--info' };
      case 'failed':
        return { text: 'Pago simulado rechazado', cls: 'badge badge--danger' };
      default:
        return { text: String(paymentStatus), cls: 'badge badge--neutral' };
    }
  }

  function createBadgeElement(info) {
    var span = document.createElement('span');
    span.className = info.cls;
    span.textContent = info.text;
    return span;
  }

  /* ------------------------------------------------------------------------
     Shared Pagination Renderer
     ------------------------------------------------------------------------ */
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
            onPageChange(pageNum);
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
        onPageChange(current + 1);
      }
    });
    navEl.appendChild(nextBtn);
  }

  /* ------------------------------------------------------------------------
     Populate Event Selectors (Attendees & Revenue Tabs)
     ------------------------------------------------------------------------ */
  function populateEventSelectors(eventsList) {
    var attendeesSelect = document.getElementById('org-attendees-event');
    var revenueSelect = document.getElementById('org-revenue-event');
    var reviewsSelect = document.getElementById('org-reviews-event');

    var prevAttendeesVal = state.attendees.eventId;
    var prevRevenueVal = state.revenue.eventId;
    var prevReviewsVal = state.reviews.eventId;

    if (attendeesSelect) {
      attendeesSelect.textContent = '';
      if (eventsList.length === 0) {
        var emptyOpt = document.createElement('option');
        emptyOpt.value = '';
        emptyOpt.textContent = 'No tienes eventos creados';
        attendeesSelect.appendChild(emptyOpt);
      } else {
        eventsList.forEach(function (ev) {
          var opt = document.createElement('option');
          opt.value = String(ev.id);
          opt.textContent = ev.title + ' (' + ev.registered_count + '/' + ev.capacity + ')';
          attendeesSelect.appendChild(opt);
        });
      }

      var hasPrevAttendee = eventsList.some(function (ev) {
        return String(ev.id) === String(prevAttendeesVal);
      });
      if (hasPrevAttendee) {
        attendeesSelect.value = String(prevAttendeesVal);
        state.attendees.eventId = String(prevAttendeesVal);
      } else if (eventsList.length > 0) {
        attendeesSelect.value = String(eventsList[0].id);
        state.attendees.eventId = String(eventsList[0].id);
      } else {
        attendeesSelect.value = '';
        state.attendees.eventId = '';
      }
    }

    if (revenueSelect) {
      revenueSelect.textContent = '';
      var allOpt = document.createElement('option');
      allOpt.value = '';
      allOpt.textContent = 'Todos mis eventos';
      revenueSelect.appendChild(allOpt);

      eventsList.forEach(function (ev) {
        var opt = document.createElement('option');
        opt.value = String(ev.id);
        opt.textContent = ev.title;
        revenueSelect.appendChild(opt);
      });

      var hasPrevRevenue = eventsList.some(function (ev) {
        return String(ev.id) === String(prevRevenueVal);
      });
      revenueSelect.value = hasPrevRevenue ? String(prevRevenueVal) : '';
      state.revenue.eventId = revenueSelect.value;
    }

    if (reviewsSelect) {
      reviewsSelect.textContent = '';
      var allRevOpt = document.createElement('option');
      allRevOpt.value = '';
      allRevOpt.textContent = 'Todos mis eventos';
      reviewsSelect.appendChild(allRevOpt);

      eventsList.forEach(function (ev) {
        var opt = document.createElement('option');
        opt.value = String(ev.id);
        opt.textContent = ev.title;
        reviewsSelect.appendChild(opt);
      });

      var hasPrevReviews = eventsList.some(function (ev) {
        return String(ev.id) === String(prevReviewsVal);
      });
      reviewsSelect.value = hasPrevReviews ? String(prevReviewsVal) : '';
      state.reviews.eventId = reviewsSelect.value;
    }

    populateQrEventSelector(eventsList);
  }

  function populateQrEventSelector(eventsList) {
    var qrSelect = document.getElementById('org-qr-event');
    var qrEmpty = document.getElementById('org-qr-empty');
    var qrWorkspace = document.getElementById('org-qr-workspace');

    if (!qrSelect || !qrEmpty || !qrWorkspace) {
      return;
    }

    var publishedEvents = (eventsList || []).filter(function (ev) {
      return ev.status === 'published';
    });

    var prevQrVal = state.qr.eventId;
    qrSelect.textContent = '';

    if (publishedEvents.length === 0) {
      state.qr.eventId = '';
      qrWorkspace.classList.add('is-hidden');
      qrEmpty.classList.remove('is-hidden');
      stopQrCamera();
      return;
    }

    qrEmpty.classList.add('is-hidden');
    qrWorkspace.classList.remove('is-hidden');

    publishedEvents.forEach(function (ev) {
      var opt = document.createElement('option');
      opt.value = String(ev.id);
      opt.textContent = ev.title + ' (' + ev.registered_count + '/' + ev.capacity + ')';
      qrSelect.appendChild(opt);
    });

    var hasPrevQr = publishedEvents.some(function (ev) {
      return String(ev.id) === String(prevQrVal);
    });
    if (hasPrevQr) {
      qrSelect.value = String(prevQrVal);
      state.qr.eventId = String(prevQrVal);
    } else {
      qrSelect.value = String(publishedEvents[0].id);
      state.qr.eventId = String(publishedEvents[0].id);
    }
  }

  /**
   * Ensure we have the full list of organizer events for the Attendees & Revenue dropdowns.
   */
  async function refreshOwnedEventsDirectory() {
    try {
      var data = await window.AppAPI.get('api/organizer/events.php', {
        status: 'all',
        page: 1,
        per_page: 50,
      });
      state.allOwnedEvents = data && Array.isArray(data.items) ? data.items : [];
      state.eventsCatalogLoaded = true;
      populateEventSelectors(state.allOwnedEvents);
    } catch (err) {
      // Handled by active tab loaders if needed
    }
  }

  /* ------------------------------------------------------------------------
     TAB 1: MIS EVENTOS
     ------------------------------------------------------------------------ */
  function renderSummaryKpis(summary) {
    var totalEvents = summary ? summary.total_events : 0;
    var activeAttendees = summary ? summary.active_attendees : 0;

    document.getElementById('kpi-total-events').textContent = String(totalEvents);
    document.getElementById('kpi-active-attendees').textContent =
      'Inscritos activos: ' + String(activeAttendees);
    document.getElementById('kpi-gross-revenue').textContent = formatPen(
      summary ? summary.gross_revenue : '0.00'
    );
    document.getElementById('kpi-refunded-amount').textContent = formatPen(
      summary ? summary.refunded_amount : '0.00'
    );
    document.getElementById('kpi-net-revenue').textContent = formatPen(
      summary ? summary.net_revenue : '0.00'
    );
  }

  function buildEventRowElement(item) {
    var card = document.createElement('article');
    card.className = 'org-event-item';

    var mainCol = document.createElement('div');
    mainCol.className = 'org-event-item__main';

    var headerRow = document.createElement('div');
    headerRow.className = 'org-event-item__header';

    var title = document.createElement('h2');
    title.className = 'org-event-item__title';
    title.textContent = item.title;
    headerRow.appendChild(title);

    var badgesWrap = document.createElement('div');
    badgesWrap.className = 'org-event-item__badges';
    badgesWrap.appendChild(createBadgeElement(getEventStatusBadge(item.status)));
    badgesWrap.appendChild(createBadgeElement(getModalityBadge(item.modality)));
    badgesWrap.appendChild(createBadgeElement({ text: item.category_name, cls: 'badge badge--primary' }));
    headerRow.appendChild(badgesWrap);

    mainCol.appendChild(headerRow);

    var metaRow = document.createElement('div');
    metaRow.className = 'org-event-item__meta';

    var dateMeta = document.createElement('span');
    dateMeta.textContent = 'Inicio: ' + formatTableDateTime(item.start_datetime);
    metaRow.appendChild(dateMeta);

    var spotsMeta = document.createElement('span');
    spotsMeta.className = 'text-mono';
    spotsMeta.textContent = 'Cupos: ' + item.registered_count + ' / ' + item.capacity;
    metaRow.appendChild(spotsMeta);

    var priceMeta = document.createElement('span');
    priceMeta.className = 'text-mono';
    var priceVal = parseFloat(String(item.price || '0'));
    priceMeta.textContent = !isNaN(priceVal) && priceVal === 0 ? 'Gratis' : 'Precio: ' + formatPen(item.price);
    metaRow.appendChild(priceMeta);

    var netMeta = document.createElement('span');
    netMeta.className = 'text-mono';
    netMeta.textContent = 'Ingreso neto: ' + formatPen(item.net_revenue);
    metaRow.appendChild(netMeta);

    mainCol.appendChild(metaRow);

    // Suspended by moderation banner (docs/03-diseno.md §5.7, §6.7)
    if (item.status === 'suspended') {
      var modNotice = document.createElement('div');
      modNotice.className = 'alert alert--warning org-event-item__notice';

      var modTitle = document.createElement('p');
      modTitle.className = 'org-event-item__notice-title';
      modTitle.textContent = 'Suspendido por moderación';
      modNotice.appendChild(modTitle);

      var modDetail = document.createElement('p');
      modDetail.textContent = item.moderation_reason
        ? 'Motivo: ' + item.moderation_reason + ' No editable mientras permanezca suspendido.'
        : 'Este evento está suspendido por moderación y no puede editarse mientras permanezca en ese estado.';
      modNotice.appendChild(modDetail);

      mainCol.appendChild(modNotice);
    }

    card.appendChild(mainCol);

    // Actions column
    var actionsCol = document.createElement('div');
    actionsCol.className = 'org-event-item__actions';

    var detailLink = document.createElement('a');
    detailLink.className = 'btn btn--ghost btn--sm';
    detailLink.href = resolvePublicPage('event.php?id=' + encodeURIComponent(String(item.id)));
    detailLink.textContent = 'Ver detalle';
    actionsCol.appendChild(detailLink);

    if (item.can_edit) {
      var editLink = document.createElement('a');
      editLink.className = 'btn btn--secondary btn--sm';
      editLink.href = resolvePublicPage('event-form.php?id=' + encodeURIComponent(String(item.id)));
      editLink.textContent = 'Editar';
      actionsCol.appendChild(editLink);
    } else {
      var editDisabledBtn = document.createElement('button');
      editDisabledBtn.type = 'button';
      editDisabledBtn.className = 'btn btn--secondary btn--sm';
      editDisabledBtn.disabled = true;
      editDisabledBtn.textContent = 'Editar';
      editDisabledBtn.setAttribute(
        'title',
        item.status === 'suspended'
          ? 'No editable mientras esté suspendido'
          : 'Un evento cancelado no admite edición'
      );
      actionsCol.appendChild(editDisabledBtn);
    }

    // Delete button ONLY when can_delete_physically === true and event is editable (not suspended/cancelled)
    if (item.can_delete_physically && item.status !== 'suspended' && item.status !== 'cancelled') {
      var deleteBtn = document.createElement('button');
      deleteBtn.type = 'button';
      deleteBtn.className = 'btn btn--danger btn--sm';
      deleteBtn.textContent = 'Eliminar evento';
      deleteBtn.addEventListener('click', function () {
        openActionModal('delete', item, deleteBtn);
      });
      actionsCol.appendChild(deleteBtn);
    }

    // Cancel button ONLY when event has registrations history > 0 and is not cancelled or suspended
    if (
      item.total_registrations_history > 0 &&
      item.status !== 'cancelled' &&
      item.status !== 'suspended'
    ) {
      var cancelBtn = document.createElement('button');
      cancelBtn.type = 'button';
      cancelBtn.className = 'btn btn--danger btn--sm';
      cancelBtn.textContent = 'Cancelar evento';
      cancelBtn.addEventListener('click', function () {
        openActionModal('cancel', item, cancelBtn);
      });
      actionsCol.appendChild(cancelBtn);
    }

    card.appendChild(actionsCol);
    return card;
  }

  async function loadMyEvents() {
    var skeleton = document.getElementById('org-events-skeleton');
    var errorBox = document.getElementById('org-events-error');
    var emptyBox = document.getElementById('org-events-empty');
    var listEl = document.getElementById('org-events-list');
    var paginationEl = document.getElementById('org-events-pagination');
    var summaryText = document.getElementById('org-events-summary');

    skeleton.classList.remove('is-hidden');
    errorBox.classList.add('is-hidden');
    emptyBox.classList.add('is-hidden');
    listEl.classList.add('is-hidden');
    paginationEl.classList.add('is-hidden');

    try {
      var data = await window.AppAPI.get('api/organizer/events.php', {
        status: state.events.status,
        page: state.events.page,
        per_page: state.events.perPage,
      });

      skeleton.classList.add('is-hidden');
      renderSummaryKpis(data.summary);

      // Update selectors directory when viewing unfiltered first page
      if (state.events.status === 'all' && state.events.page === 1) {
        state.allOwnedEvents = Array.isArray(data.items) ? data.items : [];
        state.eventsCatalogLoaded = true;
        populateEventSelectors(state.allOwnedEvents);
      }

      var items = Array.isArray(data.items) ? data.items : [];
      var pagination = data.pagination || { page: 1, total: items.length, total_pages: 1 };

      if (summaryText) {
        summaryText.textContent =
          pagination.total === 1 ? '1 evento encontrado' : pagination.total + ' eventos encontrados';
      }

      if (items.length === 0) {
        var emptyMsg = document.getElementById('org-events-empty-msg');
        var emptyCta = document.getElementById('org-events-empty-cta');
        var emptyReset = document.getElementById('org-events-empty-reset');

        if (state.events.status !== 'all') {
          emptyMsg.textContent = 'No tienes eventos en el estado seleccionado.';
          emptyCta.classList.add('is-hidden');
          emptyReset.classList.remove('is-hidden');
        } else {
          emptyMsg.textContent = 'Todavía no has creado ningún evento.';
          emptyCta.classList.remove('is-hidden');
          emptyReset.classList.add('is-hidden');
        }
        emptyBox.classList.remove('is-hidden');
        return;
      }

      listEl.textContent = '';
      items.forEach(function (item) {
        listEl.appendChild(buildEventRowElement(item));
      });
      listEl.classList.remove('is-hidden');

      renderPagination(paginationEl, pagination, function (nextPage) {
        state.events.page = nextPage;
        loadMyEvents();
      });
    } catch (err) {
      skeleton.classList.add('is-hidden');
      document.getElementById('org-events-error-msg').textContent =
        err && err.message ? err.message : 'No pudimos cargar tus eventos. Intenta nuevamente.';
      errorBox.classList.remove('is-hidden');
    }
  }

  /* ------------------------------------------------------------------------
     Delete / Cancel Confirmation Modal
     ------------------------------------------------------------------------ */
  function openActionModal(action, eventItem, triggerEl) {
    var modalEl = document.getElementById('org-action-modal');
    var titleEl = document.getElementById('org-modal-title');
    var msgEl = document.getElementById('org-modal-message');
    var alertEl = document.getElementById('org-modal-alert');
    var reasonGroup = document.getElementById('org-modal-reason-group');
    var reasonInput = document.getElementById('org-modal-reason');
    var counterEl = document.getElementById('org-modal-reason-counter');
    var confirmBtn = document.getElementById('org-modal-confirm');

    state.modal.action = action;
    state.modal.eventId = eventItem.id;
    state.modal.eventTitle = eventItem.title;
    state.modal.submitting = false;

    alertEl.textContent = '';
    alertEl.classList.add('is-hidden');
    reasonInput.value = '';
    counterEl.textContent = '0 / 255 caracteres';
    confirmBtn.disabled = false;
    confirmBtn.classList.remove('is-loading');

    if (action === 'delete') {
      titleEl.textContent = 'Eliminar evento';
      msgEl.textContent =
        '¿Seguro que deseas eliminar permanentemente «' +
        eventItem.title +
        '»? Esta acción no se puede deshacer.';
      reasonGroup.classList.add('is-hidden');
      confirmBtn.textContent = 'Sí, eliminar evento';
    } else {
      titleEl.textContent = 'Cancelar evento';
      msgEl.textContent =
        '¿Seguro que deseas cancelar «' +
        eventItem.title +
        '»? Todas las inscripciones activas se marcarán como canceladas por el organizador y los pagos simulados completados se reembolsarán al 100 %.';
      reasonGroup.classList.remove('is-hidden');
      confirmBtn.textContent = 'Sí, cancelar evento';
    }

    if (window.AppUI && typeof window.AppUI.openModal === 'function') {
      window.AppUI.openModal(modalEl, triggerEl);
    }
  }

  function initModalHandlers() {
    var form = document.getElementById('org-modal-form');
    var reasonInput = document.getElementById('org-modal-reason');
    var counterEl = document.getElementById('org-modal-reason-counter');
    var alertEl = document.getElementById('org-modal-alert');
    var confirmBtn = document.getElementById('org-modal-confirm');
    var modalEl = document.getElementById('org-action-modal');

    if (reasonInput && counterEl) {
      reasonInput.addEventListener('input', function () {
        counterEl.textContent = String(reasonInput.value.length) + ' / 255 caracteres';
      });
    }

    if (form) {
      form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (state.modal.submitting || !state.modal.eventId || !state.modal.action) {
          return;
        }

        alertEl.textContent = '';
        alertEl.classList.add('is-hidden');

        var payload = {
          event_id: state.modal.eventId,
          action: state.modal.action,
        };

        if (state.modal.action === 'cancel') {
          var reason = (reasonInput.value || '').trim();
          if (reason.length > 255) {
            alertEl.textContent = 'El motivo de cancelación no puede superar los 255 caracteres.';
            alertEl.classList.remove('is-hidden');
            return;
          }
          if (reason !== '') {
            payload.cancellation_reason = reason;
          }
        }

        state.modal.submitting = true;
        confirmBtn.disabled = true;
        confirmBtn.classList.add('is-loading');
        confirmBtn.textContent = state.modal.action === 'delete' ? 'Eliminando...' : 'Cancelando...';

        try {
          var data = await window.AppAPI.post('api/events/delete.php', payload);

          if (window.AppUI && typeof window.AppUI.closeModal === 'function') {
            window.AppUI.closeModal(modalEl);
          }

          var successMsg =
            (data && data.message) ||
            (state.modal.action === 'delete'
              ? 'Evento eliminado correctamente.'
              : 'Evento cancelado correctamente.');

          if (window.AppUI && typeof window.AppUI.showToast === 'function') {
            window.AppUI.showToast(successMsg, 'success');
          }

          // Mark secondary tabs stale and reload events list & directory
          state.attendees.loaded = false;
          state.revenue.loaded = false;
          state.reviews.loaded = false;
          await loadMyEvents();
          if (state.events.status !== 'all' || state.events.page !== 1) {
            await refreshOwnedEventsDirectory();
          }
        } catch (err) {
          alertEl.textContent =
            err && err.message ? err.message : 'No se pudo completar la operación. Intenta nuevamente.';
          alertEl.classList.remove('is-hidden');
        } finally {
          state.modal.submitting = false;
          confirmBtn.disabled = false;
          confirmBtn.classList.remove('is-loading');
          confirmBtn.textContent =
            state.modal.action === 'delete' ? 'Sí, eliminar evento' : 'Sí, cancelar evento';
        }
      });
    }
  }

  /* ------------------------------------------------------------------------
     TAB 2: ASISTENTES
     ------------------------------------------------------------------------ */
  function buildAttendeeRowElement(item) {
    var tr = document.createElement('tr');

    var tdName = document.createElement('td');
    tdName.setAttribute('data-label', 'Asistente');
    tdName.className = 'org-table__primary';
    tdName.textContent = item.full_name;
    tr.appendChild(tdName);

    var tdEmail = document.createElement('td');
    tdEmail.setAttribute('data-label', 'Correo');
    tdEmail.className = 'org-table__break';
    tdEmail.textContent = item.email;
    tr.appendChild(tdEmail);

    var tdDate = document.createElement('td');
    tdDate.setAttribute('data-label', 'Fecha de inscripción');
    tdDate.className = 'text-mono';
    tdDate.textContent = formatTableDateTime(item.registered_at);
    tr.appendChild(tdDate);

    var tdStatus = document.createElement('td');
    tdStatus.setAttribute('data-label', 'Estado');
    tdStatus.appendChild(createBadgeElement(getRegistrationStatusBadge(item.registration_status)));
    tr.appendChild(tdStatus);

    var tdPayment = document.createElement('td');
    tdPayment.setAttribute('data-label', 'Pago simulado');
    var payWrap = document.createElement('div');
    payWrap.className = 'org-table__payment';
    payWrap.appendChild(createBadgeElement(getPaymentStatusBadge(item.payment_status, item.amount_paid)));
    if (item.reference_code) {
      var refSpan = document.createElement('span');
      refSpan.className = 'org-table__ref text-mono';
      refSpan.textContent = item.reference_code;
      payWrap.appendChild(refSpan);
    }
    tdPayment.appendChild(payWrap);
    tr.appendChild(tdPayment);

    return tr;
  }

  async function loadAttendees() {
    var occupancyCard = document.getElementById('org-occupancy-card');
    var skeleton = document.getElementById('org-attendees-skeleton');
    var errorBox = document.getElementById('org-attendees-error');
    var emptyBox = document.getElementById('org-attendees-empty');
    var emptyMsg = document.getElementById('org-attendees-empty-msg');
    var tableWrap = document.getElementById('org-attendees-table-wrap');
    var tbody = document.getElementById('org-attendees-tbody');
    var paginationEl = document.getElementById('org-attendees-pagination');

    if (!state.eventsCatalogLoaded) {
      await refreshOwnedEventsDirectory();
    }

    errorBox.classList.add('is-hidden');
    emptyBox.classList.add('is-hidden');
    tableWrap.classList.add('is-hidden');
    paginationEl.classList.add('is-hidden');

    if (!state.attendees.eventId) {
      occupancyCard.classList.add('is-hidden');
      skeleton.classList.add('is-hidden');
      emptyMsg.textContent = 'Todavía no has creado ningún evento.';
      emptyBox.classList.remove('is-hidden');
      state.attendees.loaded = true;
      return;
    }

    skeleton.classList.remove('is-hidden');

    try {
      var params = {
        event_id: state.attendees.eventId,
        status: state.attendees.status,
        page: state.attendees.page,
        per_page: state.attendees.perPage,
      };
      if (state.attendees.q !== '') {
        params.q = state.attendees.q;
      }

      var data = await window.AppAPI.get('api/organizer/attendees.php', params);
      skeleton.classList.add('is-hidden');
      state.attendees.loaded = true;

      if (data.event) {
        var ev = data.event;
        var pct = typeof ev.occupancy_percent === 'number' ? ev.occupancy_percent : 0;
        document.getElementById('org-occupancy-title').textContent = 'Ocupación — ' + ev.title;
        document.getElementById('org-occupancy-stats').textContent =
          ev.confirmed_count + ' / ' + ev.capacity + ' (' + pct.toFixed(1).replace(/\.0$/, '') + ' %)';
        var progressEl = document.getElementById('org-occupancy-progress');
        progressEl.value = Math.min(100, Math.max(0, pct));
        occupancyCard.classList.remove('is-hidden');
      }

      var items = Array.isArray(data.items) ? data.items : [];
      if (items.length === 0) {
        var hasFilters = state.attendees.status !== 'all' || state.attendees.q !== '';
        emptyMsg.textContent = hasFilters
          ? 'No se encontraron asistentes que coincidan con estos filtros.'
          : 'Aún no hay personas inscritas en este evento.';
        emptyBox.classList.remove('is-hidden');
        return;
      }

      tbody.textContent = '';
      items.forEach(function (item) {
        tbody.appendChild(buildAttendeeRowElement(item));
      });
      tableWrap.classList.remove('is-hidden');

      renderPagination(paginationEl, data.pagination, function (nextPage) {
        state.attendees.page = nextPage;
        loadAttendees();
      });
    } catch (err) {
      skeleton.classList.add('is-hidden');
      document.getElementById('org-attendees-error-msg').textContent =
        err && err.message ? err.message : 'No pudimos cargar la lista de asistentes.';
      errorBox.classList.remove('is-hidden');
    }
  }

  /* ------------------------------------------------------------------------
     TAB 3: INGRESOS
     ------------------------------------------------------------------------ */
  async function loadRevenue() {
    var skeleton = document.getElementById('org-revenue-skeleton');
    var errorBox = document.getElementById('org-revenue-error');
    var emptyBox = document.getElementById('org-revenue-empty');
    var emptyMsg = document.getElementById('org-revenue-empty-msg');
    var tableWrap = document.getElementById('org-revenue-table-wrap');
    var tbody = document.getElementById('org-revenue-tbody');
    var tfoot = document.getElementById('org-revenue-tfoot');

    if (!state.eventsCatalogLoaded) {
      await refreshOwnedEventsDirectory();
    }

    errorBox.classList.add('is-hidden');
    emptyBox.classList.add('is-hidden');
    tableWrap.classList.add('is-hidden');
    skeleton.classList.remove('is-hidden');

    try {
      var params = {};
      if (state.revenue.eventId) {
        params.event_id = state.revenue.eventId;
      }

      var data = await window.AppAPI.get('api/organizer/revenue.php', params);
      skeleton.classList.add('is-hidden');
      state.revenue.loaded = true;

      var events = Array.isArray(data.events) ? data.events : [];
      var totals = data.totals || {
        confirmed_attendees: 0,
        gross_revenue: '0.00',
        refunded_amount: '0.00',
        net_revenue: '0.00',
      };

      if (events.length === 0) {
        emptyMsg.textContent = 'No hay movimientos de pagos simulados todavía.';
        emptyBox.classList.remove('is-hidden');
        return;
      }

      tbody.textContent = '';
      events.forEach(function (ev) {
        var tr = document.createElement('tr');

        var tdTitle = document.createElement('td');
        tdTitle.setAttribute('data-label', 'Evento');
        tdTitle.className = 'org-table__primary';
        tdTitle.textContent = ev.title;
        tr.appendChild(tdTitle);

        var tdConf = document.createElement('td');
        tdConf.setAttribute('data-label', 'Confirmados');
        tdConf.className = 'org-table__num text-mono';
        tdConf.textContent = String(ev.confirmed_attendees);
        tr.appendChild(tdConf);

        var tdGross = document.createElement('td');
        tdGross.setAttribute('data-label', 'Cobros pagados');
        tdGross.className = 'org-table__num text-mono';
        tdGross.textContent = formatPen(ev.gross_revenue);
        tr.appendChild(tdGross);

        var tdRefund = document.createElement('td');
        tdRefund.setAttribute('data-label', 'Reembolsos simulados');
        tdRefund.className = 'org-table__num text-mono';
        tdRefund.textContent = formatPen(ev.refunded_amount);
        tr.appendChild(tdRefund);

        var tdNet = document.createElement('td');
        tdNet.setAttribute('data-label', 'Ingreso neto');
        tdNet.className = 'org-table__num org-table__net text-mono';
        tdNet.textContent = formatPen(ev.net_revenue);
        tr.appendChild(tdNet);

        tbody.appendChild(tr);
      });

      // TOTAL footer row
      tfoot.textContent = '';
      var totalTr = document.createElement('tr');
      totalTr.className = 'org-table__total-row';

      var thTotal = document.createElement('th');
      thTotal.setAttribute('scope', 'row');
      thTotal.setAttribute('data-label', 'Resumen');
      thTotal.textContent = 'TOTAL';
      totalTr.appendChild(thTotal);

      var tdTotConf = document.createElement('td');
      tdTotConf.setAttribute('data-label', 'Confirmados');
      tdTotConf.className = 'org-table__num text-mono';
      tdTotConf.textContent = String(totals.confirmed_attendees);
      totalTr.appendChild(tdTotConf);

      var tdTotGross = document.createElement('td');
      tdTotGross.setAttribute('data-label', 'Cobros pagados');
      tdTotGross.className = 'org-table__num text-mono';
      tdTotGross.textContent = formatPen(totals.gross_revenue);
      totalTr.appendChild(tdTotGross);

      var tdTotRefund = document.createElement('td');
      tdTotRefund.setAttribute('data-label', 'Reembolsos simulados');
      tdTotRefund.className = 'org-table__num text-mono';
      tdTotRefund.textContent = formatPen(totals.refunded_amount);
      totalTr.appendChild(tdTotRefund);

      var tdTotNet = document.createElement('td');
      tdTotNet.setAttribute('data-label', 'Ingreso neto');
      tdTotNet.className = 'org-table__num org-table__net text-mono';
      tdTotNet.textContent = formatPen(totals.net_revenue);
      totalTr.appendChild(tdTotNet);

      tfoot.appendChild(totalTr);
      tableWrap.classList.remove('is-hidden');
    } catch (err) {
      skeleton.classList.add('is-hidden');
      document.getElementById('org-revenue-error-msg').textContent =
        err && err.message ? err.message : 'No pudimos cargar el resumen de ingresos simulados.';
      errorBox.classList.remove('is-hidden');
    }
  }

  /* ------------------------------------------------------------------------
     TAB 4: RESEÑAS (Slice V2-C1)
     ------------------------------------------------------------------------ */
  function createOrgStarSvg(isFilled, size) {
    var svgNS = 'http://www.w3.org/2000/svg';
    var px = String(size || 16);
    var svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('width', px);
    svg.setAttribute('height', px);
    svg.setAttribute('fill', isFilled ? 'currentColor' : 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    svg.classList.add('star-icon', isFilled ? 'star-icon--filled' : 'star-icon--empty');

    var poly = document.createElementNS(svgNS, 'polygon');
    poly.setAttribute(
      'points',
      '12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2'
    );
    svg.appendChild(poly);
    return svg;
  }

  function renderOrgStars(containerEl, ratingValue, size) {
    if (!containerEl) {
      return;
    }
    containerEl.textContent = '';
    var rounded = ratingValue !== null && ratingValue !== undefined ? Math.round(Number(ratingValue)) : 0;
    for (var i = 1; i <= 5; i += 1) {
      containerEl.appendChild(createOrgStarSvg(i <= rounded, size || 16));
    }
  }

  function buildOrgReviewCard(item) {
    var card = document.createElement('article');
    card.className = 'review-card';

    var header = document.createElement('div');
    header.className = 'review-card__header';

    var metaWrap = document.createElement('div');
    metaWrap.className = 'review-card__meta';

    var nameRow = document.createElement('div');
    nameRow.className = 'review-card__name-row';

    var authorEl = document.createElement('p');
    authorEl.className = 'review-card__name';
    authorEl.textContent = item.user && item.user.full_name ? item.user.full_name : 'Asistente';
    nameRow.appendChild(authorEl);

    if (item.event_title) {
      nameRow.appendChild(createBadgeElement({ text: item.event_title, cls: 'badge badge--primary' }));
    }
    metaWrap.appendChild(nameRow);

    var dateEl = document.createElement('p');
    dateEl.className = 'review-card__date text-mono';
    dateEl.textContent = formatTableDateTime(item.created_at);
    metaWrap.appendChild(dateEl);

    header.appendChild(metaWrap);

    var starsWrap = document.createElement('div');
    starsWrap.className = 'star-rating';
    starsWrap.setAttribute('aria-label', item.rating + (item.rating === 1 ? ' estrella de 5' : ' estrellas de 5'));
    renderOrgStars(starsWrap, item.rating, 16);
    header.appendChild(starsWrap);

    card.appendChild(header);

    var commentEl = document.createElement('p');
    commentEl.className = item.comment ? 'review-card__comment' : 'review-card__comment review-card__comment--empty';
    commentEl.textContent = item.comment || 'Calificación sin comentario.';
    card.appendChild(commentEl);

    return card;
  }

  async function loadOrganizerReviews() {
    var skeleton = document.getElementById('org-reviews-skeleton');
    var errorBox = document.getElementById('org-reviews-error');
    var emptyBox = document.getElementById('org-reviews-empty');
    var emptyMsg = document.getElementById('org-reviews-empty-msg');
    var listEl = document.getElementById('org-reviews-list');
    var paginationEl = document.getElementById('org-reviews-pagination');
    var summaryStars = document.getElementById('org-reviews-summary-stars');
    var summaryText = document.getElementById('org-reviews-summary-text');

    if (!state.eventsCatalogLoaded) {
      await refreshOwnedEventsDirectory();
    }

    errorBox.classList.add('is-hidden');
    emptyBox.classList.add('is-hidden');
    listEl.classList.add('is-hidden');
    paginationEl.classList.add('is-hidden');
    skeleton.classList.remove('is-hidden');

    try {
      var params = {
        page: state.reviews.page,
        per_page: state.reviews.perPage,
      };
      if (state.reviews.eventId) {
        params.event_id = state.reviews.eventId;
      }

      var data = await window.AppAPI.get('api/organizer/reviews.php', params);
      skeleton.classList.add('is-hidden');
      state.reviews.loaded = true;

      var summary = data.summary || { average_rating: null, total_reviews: 0 };
      if (summary.total_reviews > 0 && summary.average_rating !== null) {
        renderOrgStars(summaryStars, summary.average_rating, 18);
        summaryText.textContent =
          'Promedio: ' +
          Number(summary.average_rating).toFixed(1) +
          ' de 5 (' +
          summary.total_reviews +
          (summary.total_reviews === 1 ? ' reseña)' : ' reseñas)');
      } else {
        renderOrgStars(summaryStars, 0, 18);
        summaryText.textContent = 'Sin reseñas aún';
      }

      var items = Array.isArray(data.items) ? data.items : [];
      if (items.length === 0) {
        emptyMsg.textContent = state.reviews.eventId
          ? 'Este evento aún no tiene reseñas.'
          : 'Tus eventos aún no tienen reseñas.';
        emptyBox.classList.remove('is-hidden');
        return;
      }

      listEl.textContent = '';
      items.forEach(function (item) {
        listEl.appendChild(buildOrgReviewCard(item));
      });
      listEl.classList.remove('is-hidden');

      renderPagination(paginationEl, data.pagination, function (nextPage) {
        state.reviews.page = nextPage;
        loadOrganizerReviews();
      });
    } catch (err) {
      skeleton.classList.add('is-hidden');
      document.getElementById('org-reviews-error-msg').textContent =
        err && err.message ? err.message : 'No pudimos cargar las reseñas de tus eventos.';
      errorBox.classList.remove('is-hidden');
    }
  }

  /* ------------------------------------------------------------------------
     Accessible Tablist Controller (Extensible Registry for V2 Tabs)
     ------------------------------------------------------------------------ */
  var tabLoaders = {
    events: function () {
      loadMyEvents();
    },
    attendees: function () {
      if (!state.attendees.loaded) {
        loadAttendees();
      }
    },
    revenue: function () {
      if (!state.revenue.loaded) {
        loadRevenue();
      }
    },
    reviews: function () {
      if (!state.reviews.loaded) {
        loadOrganizerReviews();
      }
    },
    qr: function () {
      initQrTabView();
    },
  };

  /* ------------------------------------------------------------------------
     TAB 5: VALIDADOR QR (V2-C3)
     ------------------------------------------------------------------------ */
  async function initQrTabView() {
    if (!state.eventsCatalogLoaded) {
      await refreshOwnedEventsDirectory();
    } else {
      populateQrEventSelector(state.allOwnedEvents);
    }
    checkQrCameraSupport();
    var tokenInput = document.getElementById('org-qr-token-input');
    if (tokenInput && state.qr.eventId) {
      tokenInput.focus();
    }
  }

  function showQrResult(isSuccess, titleText, detailText) {
    var box = document.getElementById('org-qr-result');
    var titleEl = document.getElementById('org-qr-result-title');
    var detailEl = document.getElementById('org-qr-result-detail');

    if (!box || !titleEl || !detailEl) {
      return;
    }

    box.classList.remove('is-hidden', 'qr-validator__result--valid', 'qr-validator__result--invalid');
    box.classList.add(isSuccess ? 'qr-validator__result--valid' : 'qr-validator__result--invalid');
    titleEl.textContent = titleText;

    if (detailText) {
      detailEl.textContent = detailText;
      detailEl.classList.remove('is-hidden');
    } else {
      detailEl.textContent = '';
      detailEl.classList.add('is-hidden');
    }
  }

  async function submitQrValidation(rawToken) {
    var tokenInput = document.getElementById('org-qr-token-input');
    var submitBtn = document.getElementById('org-qr-submit');
    var eventId = Number(state.qr.eventId || 0);
    var token = String(rawToken || '').trim();

    if (state.qr.submitting) {
      return;
    }

    if (!eventId) {
      showQrResult(false, 'Selecciona un evento publicado antes de validar.', '');
      return;
    }

    if (token.length < 8 || token.length > 64) {
      showQrResult(false, 'Ingresa un código de entrada válido (entre 8 y 64 caracteres).', '');
      if (tokenInput) {
        tokenInput.focus();
      }
      return;
    }

    state.qr.submitting = true;
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = 'Validando...';
    }

    try {
      var data = await window.AppAPI.post('api/registrations/qr_validate.php', {
        event_id: eventId,
        qr_token: token,
      });

      var detailParts = [];
      if (data && data.attendee_name) {
        detailParts.push('Asistente: ' + data.attendee_name);
      }
      if (data && data.attendee_email) {
        detailParts.push(data.attendee_email);
      }
      if (data && data.checked_in_at) {
        detailParts.push('Hora: ' + formatTableDateTime(data.checked_in_at));
      }

      showQrResult(
        true,
        (data && data.message) || 'Entrada válida — Check-in registrado correctamente.',
        detailParts.join(' · ')
      );

      if (tokenInput) {
        tokenInput.value = '';
      }

      // Refresh attendees cache so switching back shows updated checked_in status
      state.attendees.loaded = false;
    } catch (err) {
      showQrResult(
        false,
        (err && err.message) || 'No se pudo validar la entrada.',
        ''
      );
      if (tokenInput) {
        tokenInput.select();
      }
    } finally {
      state.qr.submitting = false;
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Validar entrada';
      }
      if (tokenInput) {
        tokenInput.focus();
      }
    }
  }

  async function checkQrCameraSupport() {
    if (state.qr.cameraChecked) {
      return;
    }
    state.qr.cameraChecked = true;

    var cameraSection = document.getElementById('org-qr-camera-section');
    if (
      !cameraSection ||
      typeof window.BarcodeDetector !== 'function' ||
      !navigator.mediaDevices ||
      typeof navigator.mediaDevices.getUserMedia !== 'function'
    ) {
      return;
    }

    try {
      var formats =
        typeof window.BarcodeDetector.getSupportedFormats === 'function'
          ? await window.BarcodeDetector.getSupportedFormats()
          : [];
      if (Array.isArray(formats) && formats.indexOf('qr_code') !== -1) {
        state.qr.cameraSupported = true;
        state.qr.detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        cameraSection.classList.remove('is-hidden');
      }
    } catch (_err) {
      state.qr.cameraSupported = false;
    }
  }

  function stopQrCamera() {
    if (state.qr.scanRafId !== null) {
      window.cancelAnimationFrame(state.qr.scanRafId);
      state.qr.scanRafId = null;
    }

    if (state.qr.stream) {
      state.qr.stream.getTracks().forEach(function (track) {
        track.stop();
      });
      state.qr.stream = null;
    }

    var videoEl = document.getElementById('org-qr-video');
    var previewWrap = document.getElementById('org-qr-camera-preview');
    var startBtn = document.getElementById('org-qr-camera-start');
    var stopBtn = document.getElementById('org-qr-camera-stop');
    var statusEl = document.getElementById('org-qr-camera-status');

    if (videoEl) {
      videoEl.srcObject = null;
    }
    if (previewWrap) {
      previewWrap.classList.add('is-hidden');
    }
    if (startBtn) {
      startBtn.classList.remove('is-hidden');
      startBtn.disabled = false;
    }
    if (stopBtn) {
      stopBtn.classList.add('is-hidden');
    }
    if (statusEl) {
      statusEl.textContent = '';
      statusEl.classList.add('is-hidden');
    }
  }

  async function startQrCamera() {
    if (!state.qr.cameraSupported || !state.qr.detector || state.qr.stream) {
      return;
    }

    var videoEl = document.getElementById('org-qr-video');
    var previewWrap = document.getElementById('org-qr-camera-preview');
    var startBtn = document.getElementById('org-qr-camera-start');
    var stopBtn = document.getElementById('org-qr-camera-stop');
    var statusEl = document.getElementById('org-qr-camera-status');

    if (startBtn) {
      startBtn.disabled = true;
    }
    if (statusEl) {
      statusEl.textContent = 'Solicitando acceso a la cámara...';
      statusEl.classList.remove('is-hidden');
    }

    try {
      var stream = await navigator.mediaDevices.getUserMedia({
        video: { facingMode: { ideal: 'environment' } },
        audio: false,
      });

      if (state.activeTab !== 'qr') {
        stream.getTracks().forEach(function (track) {
          track.stop();
        });
        return;
      }

      state.qr.stream = stream;
      if (videoEl) {
        videoEl.srcObject = stream;
        await videoEl.play();
      }
      if (previewWrap) {
        previewWrap.classList.remove('is-hidden');
      }
      if (startBtn) {
        startBtn.classList.add('is-hidden');
      }
      if (stopBtn) {
        stopBtn.classList.remove('is-hidden');
      }
      if (statusEl) {
        statusEl.textContent = 'Cámara activa. Apunta al código QR.';
      }

      scanQrFrame();
    } catch (_err) {
      stopQrCamera();
      if (statusEl) {
        statusEl.textContent =
          'No se pudo acceder a la cámara. Puedes usar el ingreso manual del código.';
        statusEl.classList.remove('is-hidden');
      }
    }
  }

  function scanQrFrame() {
    if (!state.qr.stream || !state.qr.detector || state.activeTab !== 'qr') {
      return;
    }

    var videoEl = document.getElementById('org-qr-video');
    if (videoEl && videoEl.readyState >= 2 && !state.qr.submitting) {
      state.qr.detector
        .detect(videoEl)
        .then(function (codes) {
          if (codes && codes.length > 0 && codes[0].rawValue) {
            var detected = String(codes[0].rawValue).trim();
            var now = Date.now();
            if (
              detected &&
              (detected !== state.qr.lastScannedToken || now - state.qr.lastScannedAt > 3000)
            ) {
              state.qr.lastScannedToken = detected;
              state.qr.lastScannedAt = now;
              var tokenInput = document.getElementById('org-qr-token-input');
              if (tokenInput) {
                tokenInput.value = detected;
              }
              submitQrValidation(detected);
            }
          }
        })
        .catch(function () {
          // Ignore transient frame decode errors
        });
    }

    state.qr.scanRafId = window.requestAnimationFrame(scanQrFrame);
  }

  function activateTab(tabKey, moveFocus) {
    var tablist = document.getElementById('org-tablist');
    if (!tablist) {
      return;
    }

    var tabs = Array.prototype.slice.call(tablist.querySelectorAll('[role="tab"]'));
    var panels = Array.prototype.slice.call(document.querySelectorAll('[data-tab-panel]'));

    if (state.activeTab === 'qr' && tabKey !== 'qr') {
      stopQrCamera();
    }

    state.activeTab = tabKey;

    tabs.forEach(function (tab) {
      var isSelected = tab.getAttribute('data-tab') === tabKey;
      tab.setAttribute('aria-selected', isSelected ? 'true' : 'false');
      tab.setAttribute('tabindex', isSelected ? '0' : '-1');
      tab.classList.toggle('is-active', isSelected);
      if (isSelected && moveFocus) {
        tab.focus();
      }
    });

    panels.forEach(function (panel) {
      var isSelected = panel.getAttribute('data-tab-panel') === tabKey;
      panel.classList.toggle('is-hidden', !isSelected);
    });

    if (typeof tabLoaders[tabKey] === 'function') {
      tabLoaders[tabKey]();
    }
  }

  function initTabs() {
    var tablist = document.getElementById('org-tablist');
    if (!tablist) {
      return;
    }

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

  /* ------------------------------------------------------------------------
     Control Event Wiring
     ------------------------------------------------------------------------ */
  function initControls() {
    var eventsStatusSelect = document.getElementById('org-events-status-filter');
    if (eventsStatusSelect) {
      eventsStatusSelect.addEventListener('change', function () {
        state.events.status = eventsStatusSelect.value || 'all';
        state.events.page = 1;
        loadMyEvents();
      });
    }

    var eventsRetry = document.getElementById('org-events-retry');
    if (eventsRetry) {
      eventsRetry.addEventListener('click', loadMyEvents);
    }

    var eventsEmptyReset = document.getElementById('org-events-empty-reset');
    if (eventsEmptyReset) {
      eventsEmptyReset.addEventListener('click', function () {
        if (eventsStatusSelect) {
          eventsStatusSelect.value = 'all';
        }
        state.events.status = 'all';
        state.events.page = 1;
        loadMyEvents();
      });
    }

    // Attendees filters
    var attendeesForm = document.getElementById('org-attendees-filters');
    var attendeesEventSelect = document.getElementById('org-attendees-event');
    var attendeesStatusSelect = document.getElementById('org-attendees-status');
    var attendeesSearchInput = document.getElementById('org-attendees-search');
    var attendeesClearBtn = document.getElementById('org-attendees-clear');
    var attendeesRetryBtn = document.getElementById('org-attendees-retry');

    if (attendeesEventSelect) {
      attendeesEventSelect.addEventListener('change', function () {
        state.attendees.eventId = attendeesEventSelect.value;
        state.attendees.page = 1;
        loadAttendees();
      });
    }

    if (attendeesStatusSelect) {
      attendeesStatusSelect.addEventListener('change', function () {
        state.attendees.status = attendeesStatusSelect.value || 'all';
        state.attendees.page = 1;
        loadAttendees();
      });
    }

    if (attendeesForm) {
      attendeesForm.addEventListener('submit', function (event) {
        event.preventDefault();
        state.attendees.q = (attendeesSearchInput.value || '').trim();
        state.attendees.page = 1;
        loadAttendees();
      });
    }

    if (attendeesClearBtn) {
      attendeesClearBtn.addEventListener('click', function () {
        if (attendeesStatusSelect) {
          attendeesStatusSelect.value = 'all';
        }
        if (attendeesSearchInput) {
          attendeesSearchInput.value = '';
        }
        state.attendees.status = 'all';
        state.attendees.q = '';
        state.attendees.page = 1;
        loadAttendees();
      });
    }

    if (attendeesRetryBtn) {
      attendeesRetryBtn.addEventListener('click', loadAttendees);
    }

    // Revenue filters
    var revenueEventSelect = document.getElementById('org-revenue-event');
    var revenueRetryBtn = document.getElementById('org-revenue-retry');

    if (revenueEventSelect) {
      revenueEventSelect.addEventListener('change', function () {
        state.revenue.eventId = revenueEventSelect.value;
        loadRevenue();
      });
    }

    if (revenueRetryBtn) {
      revenueRetryBtn.addEventListener('click', loadRevenue);
    }

    // Reviews filters (V2-C1)
    var reviewsEventSelect = document.getElementById('org-reviews-event');
    var reviewsRetryBtn = document.getElementById('org-reviews-retry');

    if (reviewsEventSelect) {
      reviewsEventSelect.addEventListener('change', function () {
        state.reviews.eventId = reviewsEventSelect.value;
        state.reviews.page = 1;
        loadOrganizerReviews();
      });
    }

    if (reviewsRetryBtn) {
      reviewsRetryBtn.addEventListener('click', loadOrganizerReviews);
    }

    // QR Validator controls (V2-C3)
    var qrEventSelect = document.getElementById('org-qr-event');
    var qrForm = document.getElementById('org-qr-form');
    var qrTokenInput = document.getElementById('org-qr-token-input');
    var qrCameraStartBtn = document.getElementById('org-qr-camera-start');
    var qrCameraStopBtn = document.getElementById('org-qr-camera-stop');

    if (qrEventSelect) {
      qrEventSelect.addEventListener('change', function () {
        state.qr.eventId = qrEventSelect.value;
        var resultBox = document.getElementById('org-qr-result');
        if (resultBox) {
          resultBox.classList.add('is-hidden');
        }
        if (qrTokenInput) {
          qrTokenInput.focus();
        }
      });
    }

    if (qrForm) {
      qrForm.addEventListener('submit', function (event) {
        event.preventDefault();
        submitQrValidation(qrTokenInput ? qrTokenInput.value : '');
      });
    }

    if (qrCameraStartBtn) {
      qrCameraStartBtn.addEventListener('click', startQrCamera);
    }

    if (qrCameraStopBtn) {
      qrCameraStopBtn.addEventListener('click', stopQrCamera);
    }

    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'hidden') {
        stopQrCamera();
      }
    });

    window.addEventListener('beforeunload', stopQrCamera);
  }

  document.addEventListener('DOMContentLoaded', function () {
    initTabs();
    initControls();
    initModalHandlers();
    loadMyEvents();
  });
})(window, document);
