/**
 * Client-side controller for public/my-registrations.php (Slice B2 — V1, QR ticket V2).
 * V1: tabs ("Próximas", "Pasadas", "Canceladas") with counts, accessible tablist
 *     keyboard navigation, cancellation modal with simulated refund notice, and receipt modal.
 * V2: "Ver entrada y QR" modal — draws the qr_token on a <canvas> with the local library
 *     public/assets/vendor/qrcode/qrcode.js (window.qrcode, loaded by my-registrations.php)
 *     and lets the user copy the backup code.
 *
 * Security: all dynamic values rendered strictly with textContent.
 * Source of truth: docs/03-diseno.md §5.5, §6.5 & docs/04-api.md §2.5.
 */
(function (window, document) {
  'use strict';

  var MONTHS_ES = [
    'ene', 'feb', 'mar', 'abr', 'may', 'jun',
    'jul', 'ago', 'sep', 'oct', 'nov', 'dic',
  ];

  var METHOD_LABELS = {
    simulated_card: 'Tarjeta simulada',
    simulated_wallet: 'Billetera simulada',
    simulated_transfer: 'Transferencia simulada',
  };

  var state = {
    activeTab: 'upcoming',
    page: 1,
    perPage: 20,
    pendingCancelItem: null,
    submittingCancel: false,
    activeQrToken: '',
  };

  function resolvePublicAsset(relativePath) {
    var base = window.AppAPI ? window.AppAPI.getPublicBaseUrl() : '/public';
    var clean = String(relativePath || '').replace(/^\/+/, '');
    return (base ? base + '/' : '/') + clean;
  }

  function formatDate(sqlDatetime) {
    if (typeof sqlDatetime !== 'string') {
      return '—';
    }
    var match = sqlDatetime.trim().match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
    if (!match) {
      return sqlDatetime;
    }
    var day = parseInt(match[3], 10);
    var monthIdx = parseInt(match[2], 10) - 1;
    return day + ' ' + (MONTHS_ES[monthIdx] || match[2]) + ' ' + match[1] + ', ' + match[4] + ':' + match[5];
  }

  function formatPrice(amountStr) {
    var num = parseFloat(String(amountStr || '0'));
    if (isNaN(num) || num <= 0) {
      return 'Gratis';
    }
    var fixed = num.toFixed(2);
    var parts = fixed.split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return 'S/ ' + parts.join('.');
  }

  function isPaidAmount(amountStr) {
    var num = parseFloat(String(amountStr || '0'));
    return !isNaN(num) && num > 0;
  }

  function isSafeHttpUrl(url) {
    return typeof url === 'string' && /^https?:\/\/\S+$/i.test(url.trim());
  }

  function createBadge(text, cls) {
    var span = document.createElement('span');
    span.className = 'badge ' + cls;
    span.textContent = text;
    return span;
  }

  function getRegStatusBadge(status) {
    switch (status) {
      case 'confirmed':
        return { text: 'Confirmada', cls: 'badge--success' };
      case 'checked_in':
        return { text: 'Asistencia validada', cls: 'badge--success' };
      case 'cancelled_by_user':
        return { text: 'Cancelada por ti', cls: 'badge--neutral' };
      case 'cancelled_by_organizer':
        return { text: 'Cancelada por organizador', cls: 'badge--danger' };
      default:
        return { text: String(status || ''), cls: 'badge--neutral' };
    }
  }

  function getPaymentBadge(payment, amountPaid) {
    if (!payment) {
      return isPaidAmount(amountPaid)
        ? { text: 'Sin comprobante', cls: 'badge--neutral' }
        : { text: 'Gratuito', cls: 'badge--neutral' };
    }
    switch (payment.status) {
      case 'completed':
        return { text: 'Pago simulado completado', cls: 'badge--success' };
      case 'refunded':
        return { text: 'Reembolsado (100 %)', cls: 'badge--info' };
      case 'failed':
        return { text: 'Pago simulado rechazado', cls: 'badge--danger' };
      default:
        return { text: String(payment.status || ''), cls: 'badge--neutral' };
    }
  }

  function getModalityLabel(modality) {
    if (modality === 'online') {
      return { text: 'Online', cls: 'badge--info' };
    }
    if (modality === 'hybrid') {
      return { text: 'Híbrido', cls: 'badge--hybrid' };
    }
    return { text: 'Presencial', cls: 'badge--neutral' };
  }

  function copyToClipboard(text) {
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      try {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.className = 'sr-only';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        resolve();
      } catch (e) {
        reject(e);
      }
    });
  }

  /* ------------------------------------------------------------------------
     Rendering
     ------------------------------------------------------------------------ */
  function updateCounts(counts) {
    if (!counts) {
      return;
    }
    document.getElementById('reg-count-upcoming').textContent = '(' + String(counts.upcoming || 0) + ')';
    document.getElementById('reg-count-past').textContent = '(' + String(counts.past || 0) + ')';
    document.getElementById('reg-count-cancelled').textContent = '(' + String(counts.cancelled || 0) + ')';
  }

  function renderPagination(pagination) {
    var navEl = document.getElementById('reg-pagination');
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
        loadRegistrations();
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
            loadRegistrations();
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
        loadRegistrations();
      }
    });
    navEl.appendChild(nextBtn);
  }

  function buildRegistrationCard(item) {
    var ev = item.event || {};
    var payment = item.payment || null;
    var defaultCoverUrl = resolvePublicAsset('assets/img/events/default.jpg');
    var eventUrl = resolvePublicAsset('event.php?id=' + encodeURIComponent(String(ev.id || '')));

    var card = document.createElement('article');
    card.className = 'reg-card';

    // Thumbnail
    var mediaWrap = document.createElement('a');
    mediaWrap.className = 'reg-card__media';
    mediaWrap.href = eventUrl;
    mediaWrap.setAttribute('tabindex', '-1');
    mediaWrap.setAttribute('aria-hidden', 'true');

    var img = document.createElement('img');
    img.className = 'reg-card__img';
    img.src = ev.cover_url ? resolvePublicAsset(ev.cover_url) : defaultCoverUrl;
    img.alt = ev.title || 'Portada del evento';
    img.loading = 'lazy';
    img.addEventListener('error', function () {
      if (img.dataset.fallbackApplied === '1') {
        return;
      }
      img.dataset.fallbackApplied = '1';
      img.src = defaultCoverUrl;
    });
    mediaWrap.appendChild(img);
    card.appendChild(mediaWrap);

    // Body
    var body = document.createElement('div');
    body.className = 'reg-card__body';

    var header = document.createElement('div');
    header.className = 'reg-card__header';

    var title = document.createElement('h2');
    title.className = 'reg-card__title';
    var titleLink = document.createElement('a');
    titleLink.href = eventUrl;
    titleLink.textContent = ev.title || 'Evento';
    title.appendChild(titleLink);
    header.appendChild(title);

    var badges = document.createElement('div');
    badges.className = 'reg-card__badges';
    var regSt = getRegStatusBadge(item.status);
    badges.appendChild(createBadge(regSt.text, regSt.cls));
    var paySt = getPaymentBadge(payment, item.amount_paid);
    badges.appendChild(createBadge(paySt.text, paySt.cls));
    var modSt = getModalityLabel(ev.modality);
    badges.appendChild(createBadge(modSt.text, modSt.cls));
    header.appendChild(badges);

    body.appendChild(header);

    // Meta line
    var meta = document.createElement('p');
    meta.className = 'reg-card__meta';
    var locText = ev.modality === 'online'
      ? 'Online'
      : ev.city
        ? ev.city
        : ev.location_address || 'Presencial';
    meta.textContent = formatDate(ev.start_datetime) + ' · ' + locText;
    body.appendChild(meta);

    // Payment & reference line
    var payMeta = document.createElement('p');
    payMeta.className = 'reg-card__payment text-mono';
    var payParts = ['Monto: ' + formatPrice(item.amount_paid)];
    if (payment && payment.reference_code) {
      payParts.push('Ref: ' + payment.reference_code);
    }
    if (payment && payment.simulated_method && METHOD_LABELS[payment.simulated_method]) {
      payParts.push(METHOD_LABELS[payment.simulated_method]);
    }
    payMeta.textContent = payParts.join(' · ');
    body.appendChild(payMeta);

    // Online URL block (only when API returns it for confirmed/checked_in)
    if (ev.online_url && isSafeHttpUrl(ev.online_url)) {
      var onlineBox = document.createElement('div');
      onlineBox.className = 'reg-card__online';

      var onlineLabel = document.createElement('span');
      onlineLabel.className = 'reg-card__online-label';
      onlineLabel.textContent = 'Enlace de acceso: ';
      onlineBox.appendChild(onlineLabel);

      var onlineAnchor = document.createElement('a');
      onlineAnchor.className = 'reg-card__online-url';
      onlineAnchor.href = ev.online_url;
      onlineAnchor.target = '_blank';
      onlineAnchor.rel = 'noopener noreferrer';
      onlineAnchor.textContent = ev.online_url;
      onlineBox.appendChild(onlineAnchor);

      var copyBtn = document.createElement('button');
      copyBtn.type = 'button';
      copyBtn.className = 'btn btn--ghost btn--sm';
      copyBtn.textContent = 'Copiar enlace';
      copyBtn.addEventListener('click', function () {
        copyToClipboard(ev.online_url).then(function () {
          if (window.AppUI && typeof window.AppUI.showToast === 'function') {
            window.AppUI.showToast('Enlace copiado al portapapeles.', 'success');
          }
        });
      });
      onlineBox.appendChild(copyBtn);

      body.appendChild(onlineBox);
    }

    // Actions row
    var actions = document.createElement('div');
    actions.className = 'reg-card__actions';

    var viewLink = document.createElement('a');
    viewLink.className = 'btn btn--secondary btn--sm';
    viewLink.href = eventUrl;
    viewLink.textContent = 'Ver evento';
    actions.appendChild(viewLink);

    var isActiveReg = item.status === 'confirmed' || item.status === 'checked_in';
    if (isActiveReg && item.qr_token) {
      var qrBtn = document.createElement('button');
      qrBtn.type = 'button';
      qrBtn.className = 'btn btn--primary btn--sm';
      qrBtn.textContent = 'Ver entrada y QR';
      qrBtn.addEventListener('click', function () {
        openQrTicketModal(item, qrBtn);
      });
      actions.appendChild(qrBtn);
    }

    if (payment) {
      var receiptBtn = document.createElement('button');
      receiptBtn.type = 'button';
      receiptBtn.className = 'btn btn--ghost btn--sm';
      receiptBtn.textContent = 'Ver comprobante';
      receiptBtn.addEventListener('click', function () {
        openReceiptModal(item, receiptBtn);
      });
      actions.appendChild(receiptBtn);
    }

    if (item.can_cancel === true) {
      var cancelBtn = document.createElement('button');
      cancelBtn.type = 'button';
      cancelBtn.className = 'btn btn--danger btn--sm';
      cancelBtn.textContent = 'Cancelar inscripción';
      cancelBtn.addEventListener('click', function () {
        openCancelModal(item, cancelBtn);
      });
      actions.appendChild(cancelBtn);
    }

    body.appendChild(actions);
    card.appendChild(body);
    return card;
  }

  /* ------------------------------------------------------------------------
     API Calls & Modals
     ------------------------------------------------------------------------ */
  async function loadRegistrations() {
    var skeleton = document.getElementById('reg-skeleton');
    var errorBox = document.getElementById('reg-error');
    var emptyBox = document.getElementById('reg-empty');
    var listEl = document.getElementById('reg-list');
    var paginationEl = document.getElementById('reg-pagination');

    skeleton.classList.remove('is-hidden');
    errorBox.classList.add('is-hidden');
    emptyBox.classList.add('is-hidden');
    listEl.classList.add('is-hidden');
    paginationEl.classList.add('is-hidden');

    try {
      var data = await window.AppAPI.get('api/registrations/my.php', {
        tab: state.activeTab,
        page: state.page,
        per_page: state.perPage,
      });

      skeleton.classList.add('is-hidden');
      updateCounts(data.counts);

      var items = Array.isArray(data.items) ? data.items : [];
      if (items.length === 0) {
        emptyBox.classList.remove('is-hidden');
        return;
      }

      listEl.textContent = '';
      items.forEach(function (item) {
        listEl.appendChild(buildRegistrationCard(item));
      });
      listEl.classList.remove('is-hidden');
      renderPagination(data.pagination);
    } catch (err) {
      skeleton.classList.add('is-hidden');
      document.getElementById('reg-error-msg').textContent =
        err && err.message ? err.message : 'No pudimos cargar tus inscripciones.';
      errorBox.classList.remove('is-hidden');
    }
  }

  function openReceiptModal(item, triggerEl) {
    var modalEl = document.getElementById('myreg-receipt-modal');
    var dl = document.getElementById('myreg-receipt-details');
    var ev = item.event || {};
    var payment = item.payment || {};

    dl.textContent = '';

    var rows = [
      ['Evento', ev.title || '—'],
      ['Fecha del evento', formatDate(ev.start_datetime)],
      ['Estado de inscripción', getRegStatusBadge(item.status).text],
      ['Estado de pago', getPaymentBadge(payment, item.amount_paid).text],
      ['Monto', formatPrice(item.amount_paid) + ' (PEN)'],
      ['Método ficticio', METHOD_LABELS[payment.simulated_method] || payment.simulated_method || '—'],
      ['Código de referencia', payment.reference_code || '—'],
      ['Fecha de pago', payment.paid_at ? formatDate(payment.paid_at) : '—'],
    ];

    if (payment.refunded_at) {
      rows.push(['Fecha de reembolso', formatDate(payment.refunded_at)]);
    }

    rows.forEach(function (pair) {
      var rowDiv = document.createElement('div');
      rowDiv.className = 'payment-summary__row';
      var dt = document.createElement('dt');
      dt.textContent = pair[0];
      var dd = document.createElement('dd');
      dd.textContent = pair[1];
      rowDiv.appendChild(dt);
      rowDiv.appendChild(dd);
      dl.appendChild(rowDiv);
    });

    if (window.AppUI && typeof window.AppUI.openModal === 'function') {
      window.AppUI.openModal(modalEl, triggerEl);
    }
  }

  function renderQrToCanvas(canvas, token) {
    if (!canvas || typeof window.qrcode !== 'function') {
      return false;
    }
    try {
      var qr = window.qrcode(0, 'M');
      qr.addData(String(token));
      qr.make();

      var moduleCount = qr.getModuleCount();
      var marginModules = 4;
      var totalModules = moduleCount + marginModules * 2;
      var cellSize = Math.max(4, Math.floor(220 / totalModules));
      var canvasSize = totalModules * cellSize;

      canvas.width = canvasSize;
      canvas.height = canvasSize;

      var ctx = canvas.getContext('2d');
      if (!ctx) {
        return false;
      }

      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, canvasSize, canvasSize);
      ctx.fillStyle = '#111827';

      for (var row = 0; row < moduleCount; row++) {
        for (var col = 0; col < moduleCount; col++) {
          if (qr.isDark(row, col)) {
            ctx.fillRect(
              (col + marginModules) * cellSize,
              (row + marginModules) * cellSize,
              cellSize,
              cellSize
            );
          }
        }
      }
      return true;
    } catch (_err) {
      return false;
    }
  }

  function openQrTicketModal(item, triggerEl) {
    var modalEl = document.getElementById('myreg-qr-modal');
    var panelEl = document.getElementById('reg-panel');
    var eventTitleEl = document.getElementById('myreg-qr-event-title');
    var eventDateEl = document.getElementById('myreg-qr-event-date');
    var attendeeEl = document.getElementById('myreg-qr-attendee-name');
    var statusWrap = document.getElementById('myreg-qr-status-wrap');
    var canvasWrap = document.getElementById('myreg-qr-canvas-wrap');
    var canvasEl = document.getElementById('myreg-qr-canvas');
    var codeEl = document.getElementById('myreg-qr-code-text');
    var receiptDl = document.getElementById('myreg-qr-receipt-details');

    if (!modalEl || !item || !item.qr_token) {
      return;
    }

    var ev = item.event || {};
    var payment = item.payment || null;
    var token = String(item.qr_token);
    state.activeQrToken = token;

    eventTitleEl.textContent = ev.title || 'Evento';
    eventDateEl.textContent = formatDate(ev.start_datetime);
    attendeeEl.textContent = (panelEl && panelEl.getAttribute('data-user-name')) || 'Asistente';

    statusWrap.textContent = '';
    var st = getRegStatusBadge(item.status);
    statusWrap.appendChild(createBadge(st.text, st.cls));
    if (item.status === 'checked_in' && item.checked_in_at) {
      var checkedNote = document.createElement('span');
      checkedNote.className = 'qr-ticket__checked-at';
      checkedNote.textContent = 'Validada el ' + formatDate(item.checked_in_at);
      statusWrap.appendChild(checkedNote);
    }

    codeEl.textContent = token;

    var drewQr = renderQrToCanvas(canvasEl, token);
    canvasWrap.classList.toggle('is-hidden', !drewQr);

    receiptDl.textContent = '';
    var rows = [
      ['Monto', formatPrice(item.amount_paid) + (isPaidAmount(item.amount_paid) ? ' (PEN)' : '')],
      ['Estado de pago', getPaymentBadge(payment, item.amount_paid).text],
    ];
    if (payment) {
      rows.push([
        'Método ficticio',
        METHOD_LABELS[payment.simulated_method] || payment.simulated_method || '—',
      ]);
      rows.push(['Referencia', payment.reference_code || '—']);
    }

    rows.forEach(function (pair) {
      var rowDiv = document.createElement('div');
      rowDiv.className = 'payment-summary__row';
      var dt = document.createElement('dt');
      dt.textContent = pair[0];
      var dd = document.createElement('dd');
      dd.textContent = pair[1];
      rowDiv.appendChild(dt);
      rowDiv.appendChild(dd);
      receiptDl.appendChild(rowDiv);
    });

    if (window.AppUI && typeof window.AppUI.openModal === 'function') {
      window.AppUI.openModal(modalEl, triggerEl);
    }
  }

  function initQrTicketHandlers() {
    var copyBtn = document.getElementById('myreg-qr-copy-btn');
    if (!copyBtn) {
      return;
    }
    copyBtn.addEventListener('click', function () {
      if (!state.activeQrToken) {
        return;
      }
      copyToClipboard(state.activeQrToken).then(function () {
        if (window.AppUI && typeof window.AppUI.showToast === 'function') {
          window.AppUI.showToast('Código de respaldo copiado al portapapeles.', 'success');
        }
      });
    });
  }

  function openCancelModal(item, triggerEl) {
    var modalEl = document.getElementById('myreg-cancel-modal');
    var msgEl = document.getElementById('myreg-cancel-msg');
    var alertEl = document.getElementById('myreg-cancel-alert');
    var confirmBtn = document.getElementById('myreg-cancel-confirm');
    var evTitle = item.event && item.event.title ? item.event.title : 'este evento';

    state.pendingCancelItem = item;
    state.submittingCancel = false;
    alertEl.textContent = '';
    alertEl.classList.add('is-hidden');
    confirmBtn.disabled = false;
    confirmBtn.classList.remove('is-loading');
    confirmBtn.textContent = 'Sí, cancelar inscripción';

    if (isPaidAmount(item.amount_paid)) {
      msgEl.textContent =
        '¿Seguro que deseas cancelar tu inscripción a «' +
        evTitle +
        '»? Se liberará tu cupo y se registrará un reembolso simulado del 100 % (' +
        formatPrice(item.amount_paid) +
        ').';
    } else {
      msgEl.textContent =
        '¿Seguro que deseas cancelar tu inscripción a «' +
        evTitle +
        '»? Se liberará tu cupo de inmediato.';
    }

    if (window.AppUI && typeof window.AppUI.openModal === 'function') {
      window.AppUI.openModal(modalEl, triggerEl);
    }
  }

  function initCancelHandler() {
    var confirmBtn = document.getElementById('myreg-cancel-confirm');
    var modalEl = document.getElementById('myreg-cancel-modal');
    var alertEl = document.getElementById('myreg-cancel-alert');

    if (!confirmBtn) {
      return;
    }

    confirmBtn.addEventListener('click', async function () {
      if (state.submittingCancel || !state.pendingCancelItem) {
        return;
      }

      alertEl.textContent = '';
      alertEl.classList.add('is-hidden');
      state.submittingCancel = true;
      confirmBtn.disabled = true;
      confirmBtn.classList.add('is-loading');
      confirmBtn.textContent = 'Cancelando...';

      try {
        var data = await window.AppAPI.post('api/registrations/cancel.php', {
          registration_id: state.pendingCancelItem.registration_id,
        });

        state.submittingCancel = false;
        confirmBtn.disabled = false;
        confirmBtn.classList.remove('is-loading');

        if (window.AppUI && typeof window.AppUI.closeModal === 'function') {
          window.AppUI.closeModal(modalEl);
        }

        if (window.AppUI && typeof window.AppUI.showToast === 'function') {
          window.AppUI.showToast(
            (data && data.message) || 'Inscripción cancelada correctamente.',
            'success'
          );
        }

        state.page = 1;
        await loadRegistrations();
      } catch (err) {
        state.submittingCancel = false;
        confirmBtn.disabled = false;
        confirmBtn.classList.remove('is-loading');
        confirmBtn.textContent = 'Sí, cancelar inscripción';
        alertEl.textContent = err && err.message ? err.message : 'No se pudo cancelar tu inscripción.';
        alertEl.classList.remove('is-hidden');
      }
    });
  }

  /* ------------------------------------------------------------------------
     Accessible Tablist Navigation
     ------------------------------------------------------------------------ */
  function activateTab(tabKey, moveFocus) {
    var tablist = document.getElementById('reg-tablist');
    var panel = document.getElementById('reg-panel');
    var tabs = Array.prototype.slice.call(tablist.querySelectorAll('[role="tab"]'));

    state.activeTab = tabKey;
    state.page = 1;

    tabs.forEach(function (tab) {
      var isSelected = tab.getAttribute('data-tab') === tabKey;
      tab.setAttribute('aria-selected', isSelected ? 'true' : 'false');
      tab.setAttribute('tabindex', isSelected ? '0' : '-1');
      tab.classList.toggle('is-active', isSelected);
      if (isSelected) {
        panel.setAttribute('aria-labelledby', tab.id);
        if (moveFocus) {
          tab.focus();
        }
      }
    });

    loadRegistrations();
  }

  function initTabs() {
    var tablist = document.getElementById('reg-tablist');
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

  document.addEventListener('DOMContentLoaded', function () {
    initTabs();
    initCancelHandler();
    initQrTicketHandlers();

    var retryBtn = document.getElementById('reg-retry');
    if (retryBtn) {
      retryBtn.addEventListener('click', loadRegistrations);
    }

    loadRegistrations();
  });
})(window, document);
