/**
 * Client-side controller for public/event.php (Slice B2 — V1, reviews V2).
 * V1: event detail rendering, locked/unlocked online_url, free registration,
 *     simulated payment checkout modal (success & 402 failure retry), cancel registration,
 *     and favorite toggle.
 * V2: reviews section — average rating summary, paginated review list, star-rating form
 *     to create/edit the user's own review (api/reviews/upsert.php) and delete confirmation
 *     modal (api/reviews/delete.php).
 *
 * Security: all dynamic values rendered strictly with textContent.
 * Source of truth: docs/03-diseno.md §5.2, §6.2, §7, §8.1–8.2 & docs/04-api.md §2.4–2.6, §2.8.
 */
(function (window, document) {
  'use strict';

  var MONTHS_ES = [
    'ene', 'feb', 'mar', 'abr', 'may', 'jun',
    'jul', 'ago', 'sep', 'oct', 'nov', 'dic',
  ];

  var state = {
    eventId: null,
    isAuthenticated: false,
    userRole: 'user',
    event: null,
    viewer: null,
    submittingFree: false,
    submittingPayment: false,
    submittingCancel: false,
    togglingFavorite: false,
    reviews: {
      page: 1,
      perPage: 10,
      selectedRating: 0,
      myReview: null,
      submitting: false,
      deleting: false,
    },
  };

  /* ------------------------------------------------------------------------
     Formatting & URL Helpers
     ------------------------------------------------------------------------ */
  function resolvePublicAsset(relativePath) {
    var base = window.AppAPI ? window.AppAPI.getPublicBaseUrl() : '/public';
    var clean = String(relativePath || '').replace(/^\/+/, '');
    return (base ? base + '/' : '/') + clean;
  }

  function buildLoginRedirectUrl() {
    var nextTarget = 'event.php?id=' + String(state.eventId || '');
    return resolvePublicAsset('login.php?next=' + encodeURIComponent(nextTarget));
  }

  /**
   * Format 'YYYY-MM-DD HH:MM:SS' as '20 dic 2026, 20:00'.
   */
  function formatDetailDate(sqlDatetime) {
    if (typeof sqlDatetime !== 'string') {
      return '—';
    }
    var match = sqlDatetime.trim().match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
    if (!match) {
      return sqlDatetime;
    }
    var day = parseInt(match[3], 10);
    var monthIdx = parseInt(match[2], 10) - 1;
    var monthName = MONTHS_ES[monthIdx] || match[2];
    return day + ' ' + monthName + ' ' + match[1] + ', ' + match[4] + ':' + match[5];
  }

  /**
   * Format PEN price as 'Gratis' or 'S/ 45.00' / 'S/ 1,250.50'.
   */
  function formatPrice(priceStr) {
    var num = parseFloat(String(priceStr || '0'));
    if (isNaN(num) || num <= 0) {
      return 'Gratis';
    }
    var fixed = num.toFixed(2);
    var parts = fixed.split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return 'S/ ' + parts.join('.');
  }

  function isPaidAmount(priceStr) {
    var num = parseFloat(String(priceStr || '0'));
    return !isNaN(num) && num > 0;
  }

  function isSafeHttpUrl(url) {
    return typeof url === 'string' && /^https?:\/\/\S+$/i.test(url.trim());
  }

  function createBadge(text, modifierClass) {
    var span = document.createElement('span');
    span.className = 'badge ' + modifierClass;
    span.textContent = text;
    return span;
  }

  function getModalityBadge(modality) {
    if (modality === 'online') {
      return { text: 'Online', cls: 'badge--info' };
    }
    if (modality === 'hybrid') {
      return { text: 'Híbrido', cls: 'badge--hybrid' };
    }
    return { text: 'Presencial', cls: 'badge--neutral' };
  }

  function getStatusBadge(status) {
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

  function copyTextToClipboard(text) {
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      try {
        var textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.setAttribute('readonly', '');
        textarea.className = 'sr-only';
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
        resolve();
      } catch (err) {
        reject(err);
      }
    });
  }

  /* ------------------------------------------------------------------------
     State Display Helpers
     ------------------------------------------------------------------------ */
  function setActionAlert(message) {
    var el = document.getElementById('event-action-alert');
    if (!el) {
      return;
    }
    if (!message) {
      el.textContent = '';
      el.classList.add('is-hidden');
      return;
    }
    el.textContent = message;
    el.classList.remove('is-hidden');
  }

  function showErrorPage(title, message, allowRetry) {
    document.getElementById('event-detail-skeleton').classList.add('is-hidden');
    document.getElementById('event-detail-content').classList.add('is-hidden');
    document.getElementById('event-mobile-bar').classList.add('is-hidden');

    document.getElementById('event-detail-error-title').textContent = title;
    document.getElementById('event-detail-error-msg').textContent = message;

    var retryBtn = document.getElementById('event-detail-retry');
    retryBtn.classList.toggle('is-hidden', !allowRetry);

    document.getElementById('event-detail-error').classList.remove('is-hidden');
  }

  function updateFavoriteVisuals(isFavorite) {
    var favPairs = [
      { btn: document.getElementById('btn-favorite-desktop'), icon: document.getElementById('fav-icon-desktop') },
      { btn: document.getElementById('btn-favorite-mobile'), icon: document.getElementById('fav-icon-mobile') },
    ];

    favPairs.forEach(function (pair) {
      if (!pair.btn || !pair.icon) {
        return;
      }
      pair.btn.classList.toggle('is-active', isFavorite);
      pair.btn.setAttribute('aria-pressed', isFavorite ? 'true' : 'false');
      pair.btn.setAttribute('aria-label', isFavorite ? 'Quitar de favoritos' : 'Guardar en favoritos');
      pair.icon.setAttribute('fill', isFavorite ? 'currentColor' : 'none');
    });
  }

  /* ------------------------------------------------------------------------
     Render Event Detail & Action Controls
     ------------------------------------------------------------------------ */
  function renderOnlineUrlBlock(ev) {
    var section = document.getElementById('event-online-section');
    var unlockedBox = document.getElementById('event-online-unlocked');
    var lockedBox = document.getElementById('event-online-locked');
    var linkEl = document.getElementById('event-online-link');

    var isOnlineOrHybrid = ev.modality === 'online' || ev.modality === 'hybrid';
    if (!isOnlineOrHybrid) {
      section.classList.add('is-hidden');
      return;
    }

    section.classList.remove('is-hidden');

    if (ev.online_url_locked) {
      unlockedBox.classList.add('is-hidden');
      lockedBox.classList.remove('is-hidden');
    } else if (ev.online_url && isSafeHttpUrl(ev.online_url)) {
      lockedBox.classList.add('is-hidden');
      linkEl.href = ev.online_url;
      linkEl.textContent = ev.online_url;
      unlockedBox.classList.remove('is-hidden');
    } else {
      unlockedBox.classList.add('is-hidden');
      lockedBox.classList.remove('is-hidden');
    }
  }

  function buildPrimaryActionElements(isMobile) {
    var ev = state.event;
    var viewer = state.viewer || {};
    var myReg = viewer.my_registration || null;
    var hasActiveReg = myReg && (myReg.status === 'confirmed' || myReg.status === 'checked_in');
    var frag = document.createDocumentFragment();
    var btnSizeClass = isMobile ? ' btn--sm' : ' btn--block';

    // 1. Owner view: no register button; Edit + Dashboard
    if (viewer.is_owner) {
      if (!isMobile) {
        var ownerNote = document.createElement('p');
        ownerNote.className = 'event-action-card__note';
        ownerNote.textContent = 'Eres el organizador de este evento.';
        frag.appendChild(ownerNote);
      }

      if (viewer.can_edit) {
        var editLink = document.createElement('a');
        editLink.className = 'btn btn--primary' + btnSizeClass;
        editLink.href = resolvePublicAsset('event-form.php?id=' + encodeURIComponent(String(ev.id)));
        editLink.textContent = 'Editar evento';
        frag.appendChild(editLink);
      } else {
        var editDisabled = document.createElement('button');
        editDisabled.type = 'button';
        editDisabled.className = 'btn btn--secondary' + btnSizeClass;
        editDisabled.disabled = true;
        editDisabled.textContent = 'Editar evento';
        frag.appendChild(editDisabled);
      }

      if (!isMobile) {
        var manageLink = document.createElement('a');
        manageLink.className = 'btn btn--secondary btn--block';
        manageLink.href = resolvePublicAsset('organizer-dashboard.php');
        manageLink.textContent = 'Administrar';
        frag.appendChild(manageLink);
      }
      return frag;
    }

    // 2. Active registration (confirmed or checked_in)
    if (hasActiveReg) {
      var statusBadge = createBadge(
        myReg.status === 'checked_in' ? 'Asistencia validada' : 'Estás inscrito',
        'badge--success'
      );
      frag.appendChild(statusBadge);

      if (!isMobile) {
        var myRegsLink = document.createElement('a');
        myRegsLink.className = 'btn btn--secondary btn--block';
        myRegsLink.href = resolvePublicAsset('my-registrations.php');
        myRegsLink.textContent = 'Ver mis inscripciones';
        frag.appendChild(myRegsLink);

        if (myReg.status === 'confirmed' && !ev.is_past && ev.status === 'published') {
          var cancelBtn = document.createElement('button');
          cancelBtn.type = 'button';
          cancelBtn.className = 'btn btn--danger btn--block';
          cancelBtn.textContent = 'Cancelar inscripción';
          cancelBtn.addEventListener('click', function () {
            openCancelRegModal(cancelBtn);
          });
          frag.appendChild(cancelBtn);
        }
      }
      return frag;
    }

    // 3. Non-registrable event states (cancelled, suspended, draft, sold out, started)
    if (ev.status === 'cancelled') {
      var cancelledBtn = document.createElement('button');
      cancelledBtn.type = 'button';
      cancelledBtn.className = 'btn btn--secondary' + btnSizeClass;
      cancelledBtn.disabled = true;
      cancelledBtn.textContent = 'Evento cancelado';
      frag.appendChild(cancelledBtn);
      return frag;
    }

    if (ev.status === 'suspended') {
      var suspendedBtn = document.createElement('button');
      suspendedBtn.type = 'button';
      suspendedBtn.className = 'btn btn--secondary' + btnSizeClass;
      suspendedBtn.disabled = true;
      suspendedBtn.textContent = 'Evento suspendido';
      frag.appendChild(suspendedBtn);
      return frag;
    }

    if (ev.status === 'draft') {
      var draftBtn = document.createElement('button');
      draftBtn.type = 'button';
      draftBtn.className = 'btn btn--secondary' + btnSizeClass;
      draftBtn.disabled = true;
      draftBtn.textContent = 'Evento en borrador';
      frag.appendChild(draftBtn);
      return frag;
    }

    if (ev.available_spots <= 0) {
      var fullBtn = document.createElement('button');
      fullBtn.type = 'button';
      fullBtn.className = 'btn btn--secondary' + btnSizeClass;
      fullBtn.disabled = true;
      fullBtn.textContent = 'Agotado';
      frag.appendChild(fullBtn);
      return frag;
    }

    if (!viewer.can_register) {
      var closedBtn = document.createElement('button');
      closedBtn.type = 'button';
      closedBtn.className = 'btn btn--secondary' + btnSizeClass;
      closedBtn.disabled = true;
      closedBtn.textContent = 'Inscripciones cerradas';
      frag.appendChild(closedBtn);
      return frag;
    }

    // 4. Visitor -> redirect to login.php?next=event.php?id=N
    if (!state.isAuthenticated) {
      var loginLink = document.createElement('a');
      loginLink.className = 'btn btn--primary' + btnSizeClass;
      loginLink.href = buildLoginRedirectUrl();
      loginLink.textContent = 'Inscribirme';
      frag.appendChild(loginLink);
      return frag;
    }

    // 5. Authenticated free event
    if (!isPaidAmount(ev.price)) {
      var freeBtn = document.createElement('button');
      freeBtn.type = 'button';
      freeBtn.className = 'btn btn--primary' + btnSizeClass;
      freeBtn.disabled = state.submittingFree;
      freeBtn.classList.toggle('is-loading', state.submittingFree);
      freeBtn.textContent = state.submittingFree ? 'Procesando...' : 'Inscribirme gratis';
      freeBtn.addEventListener('click', handleFreeRegistration);
      frag.appendChild(freeBtn);
      return frag;
    }

    // 6. Authenticated paid event -> simulated payment modal
    var paidBtn = document.createElement('button');
    paidBtn.type = 'button';
    paidBtn.className = 'btn btn--primary' + btnSizeClass;
    paidBtn.textContent = 'Inscribirme (' + formatPrice(ev.price) + ')';
    paidBtn.addEventListener('click', function () {
      openPaymentModal(paidBtn);
    });
    frag.appendChild(paidBtn);
    return frag;
  }

  function renderActionPanels() {
    var ev = state.event;
    var formattedPrice = formatPrice(ev.price);
    var spotsText;

    if (ev.available_spots <= 0) {
      spotsText = 'Agotado (0 de ' + ev.capacity + ' cupos)';
    } else if (ev.available_spots <= 5) {
      spotsText = 'Últimos cupos: ' + ev.available_spots + ' de ' + ev.capacity;
    } else {
      spotsText = ev.available_spots + ' cupos disponibles de ' + ev.capacity;
    }

    document.getElementById('action-price').textContent = formattedPrice;
    document.getElementById('action-spots').textContent = spotsText;
    document.getElementById('mobile-action-price').textContent = formattedPrice;
    document.getElementById('mobile-action-spots').textContent =
      ev.available_spots <= 0 ? 'Agotado' : ev.available_spots + ' cupos';

    var desktopControls = document.getElementById('event-action-controls');
    desktopControls.textContent = '';
    desktopControls.appendChild(buildPrimaryActionElements(false));

    var mobilePrimary = document.getElementById('mobile-action-primary');
    mobilePrimary.textContent = '';
    mobilePrimary.appendChild(buildPrimaryActionElements(true));

    updateFavoriteVisuals(Boolean(state.viewer && state.viewer.is_favorite));
  }

  function renderEventDetail() {
    var ev = state.event;
    var viewer = state.viewer || {};
    var defaultCoverUrl = resolvePublicAsset('assets/img/events/default.jpg');

    document.title = ev.title + ' — Plataforma de Eventos';

    // Cover image with fallback
    var coverImg = document.getElementById('event-cover-img');
    coverImg.dataset.fallbackApplied = '0';
    coverImg.src = ev.cover_url ? resolvePublicAsset(ev.cover_url) : defaultCoverUrl;
    coverImg.alt = ev.title;

    // Moderation / Cancelled banners
    var suspendedBanner = document.getElementById('event-suspended-banner');
    var suspendedReason = document.getElementById('event-suspended-reason');
    if (ev.status === 'suspended' && (viewer.is_owner || state.userRole === 'admin')) {
      if (ev.moderation_reason) {
        suspendedReason.textContent = 'Motivo: ' + ev.moderation_reason;
        suspendedReason.classList.remove('is-hidden');
      } else {
        suspendedReason.textContent = '';
        suspendedReason.classList.add('is-hidden');
      }
      suspendedBanner.classList.remove('is-hidden');
    } else {
      suspendedBanner.classList.add('is-hidden');
    }

    var cancelledBanner = document.getElementById('event-cancelled-banner');
    if (ev.status === 'cancelled') {
      document.getElementById('event-cancelled-reason').textContent = ev.cancellation_reason
        ? 'Motivo: ' + ev.cancellation_reason
        : 'Este evento fue cancelado por su organizador.';
      cancelledBanner.classList.remove('is-hidden');
    } else {
      cancelledBanner.classList.add('is-hidden');
    }

    // Badges
    var badgesEl = document.getElementById('event-badges');
    badgesEl.textContent = '';
    if (ev.category && ev.category.name) {
      badgesEl.appendChild(createBadge(ev.category.name, 'badge--primary'));
    }
    var modBadge = getModalityBadge(ev.modality);
    badgesEl.appendChild(createBadge(modBadge.text, modBadge.cls));
    var stBadge = getStatusBadge(ev.status);
    badgesEl.appendChild(createBadge(stBadge.text, stBadge.cls));
    if (ev.is_past) {
      badgesEl.appendChild(createBadge('Finalizado', 'badge--neutral'));
    }

    // Core text
    document.getElementById('event-title').textContent = ev.title;
    document.getElementById('event-organizer').textContent =
      'Organizado por: ' + (ev.organizer && ev.organizer.full_name ? ev.organizer.full_name : 'Organizador');
    document.getElementById('event-start').textContent = formatDetailDate(ev.start_datetime);
    document.getElementById('event-end').textContent = formatDetailDate(ev.end_datetime);
    document.getElementById('event-capacity-info').textContent =
      ev.available_spots + ' disponibles de ' + ev.capacity + ' (' + ev.registered_count + ' inscritos)';
    document.getElementById('event-description').textContent = ev.description || '';

    // Physical location
    var locRow = document.getElementById('event-location-row');
    if (ev.modality === 'in_person' || ev.modality === 'hybrid') {
      var locParts = [];
      if (ev.location_address) {
        locParts.push(ev.location_address);
      }
      if (ev.city) {
        locParts.push(ev.city);
      }
      document.getElementById('event-location').textContent = locParts.join(', ') || 'Por confirmar';
      locRow.classList.remove('is-hidden');
    } else {
      locRow.classList.add('is-hidden');
    }

    renderOnlineUrlBlock(ev);
    renderActionPanels();

    document.getElementById('event-detail-skeleton').classList.add('is-hidden');
    document.getElementById('event-detail-error').classList.add('is-hidden');
    document.getElementById('event-detail-content').classList.remove('is-hidden');
    document.getElementById('event-mobile-bar').classList.remove('is-hidden');
  }

  /* ------------------------------------------------------------------------
     API Calls: Load Event, Register (Free & Simulated Paid), Cancel, Favorite
     ------------------------------------------------------------------------ */
  async function loadEvent(silentRefresh) {
    if (!silentRefresh) {
      document.getElementById('event-detail-skeleton').classList.remove('is-hidden');
      document.getElementById('event-detail-content').classList.add('is-hidden');
      document.getElementById('event-detail-error').classList.add('is-hidden');
      document.getElementById('event-mobile-bar').classList.add('is-hidden');
    }

    try {
      var data = await window.AppAPI.get(
        'api/events/show.php',
        { id: state.eventId },
        { redirectOn401: false }
      );
      if (!data || !data.event) {
        showErrorPage('Evento no disponible', 'Este evento no está disponible o no existe.', false);
        return;
      }

      state.event = data.event;
      state.viewer = data.viewer_context || {};
      renderEventDetail();
      if (data.reviews_summary) {
        renderReviewsSummary(data.reviews_summary.average_rating, data.reviews_summary.total_reviews);
      }
      if (!silentRefresh) {
        loadReviews();
      }
    } catch (err) {
      if (err && (err.status === 404 || err.status === 422 || err.status === 403)) {
        showErrorPage('Evento no disponible', 'Este evento no está disponible o no existe.', false);
      } else if (!silentRefresh) {
        showErrorPage(
          'No pudimos cargar el evento',
          err && err.message ? err.message : 'Ocurrió un error al consultar el evento. Intenta nuevamente.',
          true
        );
      }
    }
  }

  function applyRegistrationSuccess(data) {
    var reg = data && data.registration ? data.registration : null;
    if (reg) {
      state.viewer.my_registration = {
        id: reg.id,
        status: reg.status || 'confirmed',
        amount_paid: reg.amount_paid || state.event.price,
        registered_at: reg.registered_at || null,
        checked_in_at: null,
        cancelled_at: null,
      };
      state.viewer.can_register = false;

      if (typeof data.available_spots === 'number') {
        state.event.available_spots = data.available_spots;
        state.event.registered_count = Math.max(0, state.event.capacity - data.available_spots);
      } else if (state.event.available_spots > 0) {
        state.event.available_spots -= 1;
        state.event.registered_count += 1;
      }

      if (reg.online_url && (state.event.modality === 'online' || state.event.modality === 'hybrid')) {
        state.event.online_url = reg.online_url;
        state.event.online_url_locked = false;
      }
    }

    setActionAlert('');
    renderEventDetail();
  }

  async function handleFreeRegistration() {
    if (state.submittingFree || !state.event) {
      return;
    }
    state.submittingFree = true;
    setActionAlert('');
    renderActionPanels();

    try {
      var data = await window.AppAPI.post('api/registrations/create.php', {
        event_id: state.event.id,
      });

      state.submittingFree = false;
      applyRegistrationSuccess(data);

      if (window.AppUI && typeof window.AppUI.showToast === 'function') {
        window.AppUI.showToast(
          (data && data.message) || '¡Inscripción confirmada! Ya puedes verla en Mis inscripciones.',
          'success'
        );
      }
    } catch (err) {
      state.submittingFree = false;
      setActionAlert(err && err.message ? err.message : 'No se pudo completar tu inscripción.');
      renderActionPanels();

      // Refresh live availability after 409 capacity/registration conflict
      if (err && err.status === 409) {
        loadEvent(true);
      }
    }
  }

  function openPaymentModal(triggerEl) {
    var modalEl = document.getElementById('payment-modal');
    var alertEl = document.getElementById('payment-modal-alert');
    var submitBtn = document.getElementById('payment-submit-btn');

    document.getElementById('pay-summary-title').textContent = state.event.title;
    document.getElementById('pay-summary-date').textContent = formatDetailDate(state.event.start_datetime);
    document.getElementById('pay-summary-amount').textContent = formatPrice(state.event.price) + ' (PEN)';

    alertEl.textContent = '';
    alertEl.classList.add('is-hidden');
    submitBtn.disabled = false;
    submitBtn.classList.remove('is-loading');
    submitBtn.textContent = 'Confirmar pago simulado';

    var defaultMethod = document.getElementById('pay-method-card');
    var defaultResult = document.getElementById('pay-result-success');
    if (defaultMethod) {
      defaultMethod.checked = true;
    }
    if (defaultResult) {
      defaultResult.checked = true;
    }

    if (window.AppUI && typeof window.AppUI.openModal === 'function') {
      window.AppUI.openModal(modalEl, triggerEl);
    }
  }

  function initPaymentModalHandlers() {
    var form = document.getElementById('payment-modal-form');
    var modalEl = document.getElementById('payment-modal');
    var alertEl = document.getElementById('payment-modal-alert');
    var submitBtn = document.getElementById('payment-submit-btn');

    if (!form) {
      return;
    }

    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      if (state.submittingPayment || !state.event) {
        return;
      }

      var methodRadio = form.querySelector('input[name="simulated_method"]:checked');
      var resultRadio = form.querySelector('input[name="simulated_result"]:checked');
      var simulatedMethod = methodRadio ? methodRadio.value : 'simulated_card';
      var simulatedResult = resultRadio ? resultRadio.value : 'success';

      alertEl.textContent = '';
      alertEl.classList.add('is-hidden');
      state.submittingPayment = true;
      submitBtn.disabled = true;
      submitBtn.classList.add('is-loading');
      submitBtn.textContent = 'Procesando...';

      try {
        var data = await window.AppAPI.post('api/registrations/create.php', {
          event_id: state.event.id,
          simulated_method: simulatedMethod,
          simulated_result: simulatedResult,
        });

        state.submittingPayment = false;
        submitBtn.disabled = false;
        submitBtn.classList.remove('is-loading');

        if (window.AppUI && typeof window.AppUI.closeModal === 'function') {
          window.AppUI.closeModal(modalEl);
        }

        applyRegistrationSuccess(data);

        var refCode = data && data.payment && data.payment.reference_code ? data.payment.reference_code : '';
        var toastMsg = refCode
          ? 'Inscripción confirmada. Comprobante simulado: ' + refCode
          : (data && data.message) || 'Inscripción confirmada correctamente.';

        if (window.AppUI && typeof window.AppUI.showToast === 'function') {
          window.AppUI.showToast(toastMsg, 'success');
        }
      } catch (err) {
        state.submittingPayment = false;
        submitBtn.disabled = false;
        submitBtn.classList.remove('is-loading');

        if (err && (err.status === 402 || err.code === 'SIMULATED_PAYMENT_FAILED')) {
          alertEl.textContent =
            err.message ||
            'El pago simulado fue rechazado. No se reservó ningún cupo ni se realizó cobro. Puedes cambiar el resultado e intentar nuevamente.';
          alertEl.classList.remove('is-hidden');
          submitBtn.textContent = 'Reintentar pago simulado';
          return;
        }

        alertEl.textContent = err && err.message ? err.message : 'No se pudo procesar el pago simulado.';
        alertEl.classList.remove('is-hidden');
        submitBtn.textContent = 'Confirmar pago simulado';

        if (err && err.status === 409) {
          loadEvent(true);
        }
      }
    });
  }

  function openCancelRegModal(triggerEl) {
    var modalEl = document.getElementById('cancel-reg-modal');
    var msgEl = document.getElementById('cancel-reg-modal-msg');
    var alertEl = document.getElementById('cancel-reg-modal-alert');
    var confirmBtn = document.getElementById('cancel-reg-confirm-btn');
    var myReg = state.viewer && state.viewer.my_registration ? state.viewer.my_registration : null;

    if (!myReg) {
      return;
    }

    alertEl.textContent = '';
    alertEl.classList.add('is-hidden');
    confirmBtn.disabled = false;
    confirmBtn.classList.remove('is-loading');
    confirmBtn.textContent = 'Sí, cancelar inscripción';

    if (isPaidAmount(myReg.amount_paid)) {
      msgEl.textContent =
        '¿Seguro que deseas cancelar tu inscripción a «' +
        state.event.title +
        '»? Se liberará tu cupo y se registrará un reembolso simulado del 100 % (' +
        formatPrice(myReg.amount_paid) +
        ').';
    } else {
      msgEl.textContent =
        '¿Seguro que deseas cancelar tu inscripción a «' +
        state.event.title +
        '»? Se liberará tu cupo de inmediato.';
    }

    if (window.AppUI && typeof window.AppUI.openModal === 'function') {
      window.AppUI.openModal(modalEl, triggerEl);
    }
  }

  function initCancelRegModalHandlers() {
    var confirmBtn = document.getElementById('cancel-reg-confirm-btn');
    var modalEl = document.getElementById('cancel-reg-modal');
    var alertEl = document.getElementById('cancel-reg-modal-alert');

    if (!confirmBtn) {
      return;
    }

    confirmBtn.addEventListener('click', async function () {
      var myReg = state.viewer && state.viewer.my_registration ? state.viewer.my_registration : null;
      if (state.submittingCancel || !myReg) {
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
          registration_id: myReg.id,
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

        await loadEvent(true);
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

  async function handleFavoriteToggle() {
    if (!state.event || state.togglingFavorite) {
      return;
    }

    if (!state.isAuthenticated) {
      window.location.assign(buildLoginRedirectUrl());
      return;
    }

    state.togglingFavorite = true;
    try {
      var data = await window.AppAPI.post('api/favorites/toggle.php', {
        event_id: state.event.id,
      });
      state.viewer.is_favorite = Boolean(data && data.is_favorite);
      updateFavoriteVisuals(state.viewer.is_favorite);

      if (window.AppUI && typeof window.AppUI.showToast === 'function') {
        window.AppUI.showToast(
          (data && data.message) ||
            (state.viewer.is_favorite ? 'Evento guardado en favoritos.' : 'Evento quitado de favoritos.'),
          'info'
        );
      }
    } catch (err) {
      if (window.AppUI && typeof window.AppUI.showToast === 'function') {
        window.AppUI.showToast(
          err && err.message ? err.message : 'No se pudo actualizar favoritos.',
          'danger'
        );
      }
    } finally {
      state.togglingFavorite = false;
    }
  }

  /* ------------------------------------------------------------------------
     Init
     ------------------------------------------------------------------------ */
  function initEventPage() {
    var mainEl = document.getElementById('main-content');
    var rawId = mainEl ? (mainEl.getAttribute('data-event-id') || '').trim() : '';
    state.isAuthenticated = mainEl && mainEl.getAttribute('data-authenticated') === '1';
    state.userRole = mainEl ? mainEl.getAttribute('data-user-role') || 'user' : 'user';

    if (!/^\d+$/.test(rawId) || parseInt(rawId, 10) < 1) {
      showErrorPage('Evento no disponible', 'Este evento no está disponible o no existe.', false);
      return;
    }
    state.eventId = parseInt(rawId, 10);

    var coverImg = document.getElementById('event-cover-img');
    if (coverImg) {
      coverImg.addEventListener('error', function () {
        if (coverImg.dataset.fallbackApplied === '1') {
          return;
        }
        coverImg.dataset.fallbackApplied = '1';
        coverImg.src = resolvePublicAsset('assets/img/events/default.jpg');
      });
    }

    var retryBtn = document.getElementById('event-detail-retry');
    if (retryBtn) {
      retryBtn.addEventListener('click', function () {
        loadEvent(false);
      });
    }

    var copyBtn = document.getElementById('btn-copy-online-url');
    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        if (!state.event || !state.event.online_url) {
          return;
        }
        copyTextToClipboard(state.event.online_url)
          .then(function () {
            if (window.AppUI && typeof window.AppUI.showToast === 'function') {
              window.AppUI.showToast('Enlace copiado al portapapeles.', 'success');
            }
          })
          .catch(function () {
            if (window.AppUI && typeof window.AppUI.showToast === 'function') {
              window.AppUI.showToast('No se pudo copiar el enlace automáticamente.', 'warning');
            }
          });
      });
    }

    var favDesktop = document.getElementById('btn-favorite-desktop');
    var favMobile = document.getElementById('btn-favorite-mobile');
    if (favDesktop) {
      favDesktop.addEventListener('click', handleFavoriteToggle);
    }
    if (favMobile) {
      favMobile.addEventListener('click', handleFavoriteToggle);
    }

    initPaymentModalHandlers();
    initCancelRegModalHandlers();
    initReviewHandlers();
    loadEvent(false);
  }

  /* ------------------------------------------------------------------------
     Reviews & Ratings (Slice V2-C1)
     ------------------------------------------------------------------------ */
  function createStarSvg(isFilled, size) {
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

  function renderReadonlyStars(containerEl, ratingValue, size) {
    if (!containerEl) {
      return;
    }
    containerEl.textContent = '';
    var rounded = ratingValue !== null && ratingValue !== undefined ? Math.round(Number(ratingValue)) : 0;
    for (var i = 1; i <= 5; i += 1) {
      containerEl.appendChild(createStarSvg(i <= rounded, size || 16));
    }
  }

  function renderReviewsSummary(avgRating, totalReviews) {
    var starsEl = document.getElementById('reviews-summary-stars');
    var textEl = document.getElementById('reviews-summary-text');
    var summaryEl = document.getElementById('reviews-summary');

    var total = typeof totalReviews === 'number' ? totalReviews : 0;
    if (total === 0 || avgRating === null || avgRating === undefined) {
      renderReadonlyStars(starsEl, 0, 18);
      textEl.textContent = 'Sin calificaciones aún';
      if (summaryEl) {
        summaryEl.setAttribute('aria-label', 'Sin calificaciones aún');
      }
      return;
    }

    var formattedAvg = Number(avgRating).toFixed(1);
    renderReadonlyStars(starsEl, avgRating, 18);
    textEl.textContent =
      formattedAvg + ' de 5 · Basado en ' + total + (total === 1 ? ' reseña' : ' reseñas');
    if (summaryEl) {
      summaryEl.setAttribute(
        'aria-label',
        'Calificación promedio: ' + formattedAvg + ' de 5 estrellas en ' + total + (total === 1 ? ' reseña' : ' reseñas')
      );
    }
  }

  function getUserInitials(name) {
    var parts = String(name || 'U').trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) {
      return 'U';
    }
    if (parts.length === 1) {
      return parts[0].slice(0, 2).toUpperCase();
    }
    return (parts[0][0] + parts[1][0]).toUpperCase();
  }

  function updateStarInputVisuals(ratingValue, previewValue) {
    var group = document.getElementById('review-star-group');
    var labelEl = document.getElementById('review-rating-label');
    if (!group) {
      return;
    }

    var displayRating = previewValue || ratingValue || 0;
    var buttons = Array.prototype.slice.call(group.querySelectorAll('[role="radio"]'));
    buttons.forEach(function (btn, idx) {
      var val = idx + 1;
      var isSelected = val === ratingValue;
      btn.setAttribute('aria-checked', isSelected ? 'true' : 'false');
      btn.setAttribute('tabindex', isSelected || (ratingValue === 0 && val === 1) ? '0' : '-1');
      btn.textContent = '';
      btn.appendChild(createStarSvg(val <= displayRating, 24));
    });

    if (labelEl) {
      if (ratingValue > 0) {
        labelEl.textContent = ratingValue + (ratingValue === 1 ? ' estrella' : ' estrellas');
      } else {
        labelEl.textContent = 'Selecciona de 1 a 5 estrellas';
      }
    }
  }

  function syncReviewFormState() {
    var form = document.getElementById('review-form');
    if (!form) {
      return;
    }

    var canReview = Boolean(state.viewer && state.viewer.can_review);
    if (!canReview) {
      form.classList.add('is-hidden');
      return;
    }

    form.classList.remove('is-hidden');
    var myRev = state.reviews.myReview;
    var titleEl = document.getElementById('review-form-title');
    var submitBtn = document.getElementById('review-submit-btn');
    var deleteBtn = document.getElementById('review-delete-btn');
    var commentEl = document.getElementById('review-comment');
    var counterEl = document.getElementById('review-comment-counter');

    if (myRev) {
      state.reviews.selectedRating = myRev.rating;
      commentEl.value = myRev.comment || '';
      titleEl.textContent = 'Tu reseña';
      submitBtn.textContent = 'Actualizar reseña';
      deleteBtn.classList.remove('is-hidden');
    } else {
      state.reviews.selectedRating = 0;
      commentEl.value = '';
      titleEl.textContent = 'Califica este evento';
      submitBtn.textContent = 'Publicar reseña';
      deleteBtn.classList.add('is-hidden');
    }

    counterEl.textContent = String(commentEl.value.length) + ' / 1000 caracteres';
    updateStarInputVisuals(state.reviews.selectedRating, 0);
  }

  function buildReviewCard(item) {
    var article = document.createElement('article');
    article.className = 'review-card';

    var header = document.createElement('div');
    header.className = 'review-card__header';

    var authorWrap = document.createElement('div');
    authorWrap.className = 'review-card__author';

    var avatarEl = document.createElement('span');
    avatarEl.className = 'review-card__avatar';
    avatarEl.setAttribute('aria-hidden', 'true');
    avatarEl.textContent = getUserInitials(item.user && item.user.full_name ? item.user.full_name : 'U');
    authorWrap.appendChild(avatarEl);

    var metaWrap = document.createElement('div');
    metaWrap.className = 'review-card__meta';

    var nameRow = document.createElement('div');
    nameRow.className = 'review-card__name-row';
    var nameEl = document.createElement('p');
    nameEl.className = 'review-card__name';
    nameEl.textContent = item.user && item.user.full_name ? item.user.full_name : 'Asistente';
    nameRow.appendChild(nameEl);

    if (item.is_mine) {
      nameRow.appendChild(createBadge('Tu reseña', 'badge--primary'));
    }
    metaWrap.appendChild(nameRow);

    var dateEl = document.createElement('p');
    dateEl.className = 'review-card__date text-mono';
    dateEl.textContent = formatDetailDate(item.created_at);
    metaWrap.appendChild(dateEl);

    authorWrap.appendChild(metaWrap);
    header.appendChild(authorWrap);

    var starsWrap = document.createElement('div');
    starsWrap.className = 'star-rating';
    starsWrap.setAttribute('aria-label', item.rating + (item.rating === 1 ? ' estrella de 5' : ' estrellas de 5'));
    renderReadonlyStars(starsWrap, item.rating, 16);
    header.appendChild(starsWrap);

    article.appendChild(header);

    var bodyEl = document.createElement('p');
    bodyEl.className = item.comment ? 'review-card__comment' : 'review-card__comment review-card__comment--empty';
    bodyEl.textContent = item.comment || 'Calificación sin comentario.';
    article.appendChild(bodyEl);

    if (item.is_mine) {
      var actionsRow = document.createElement('div');
      actionsRow.className = 'review-card__actions';

      var editBtn = document.createElement('button');
      editBtn.type = 'button';
      editBtn.className = 'btn btn--ghost btn--sm';
      editBtn.textContent = 'Editar';
      editBtn.addEventListener('click', function () {
        var formEl = document.getElementById('review-form');
        if (formEl) {
          formEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
          var firstStar = formEl.querySelector('[role="radio"]');
          if (firstStar) {
            firstStar.focus();
          }
        }
      });
      actionsRow.appendChild(editBtn);

      var delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'btn btn--danger btn--sm';
      delBtn.textContent = 'Eliminar';
      delBtn.addEventListener('click', function () {
        openDeleteReviewModal(delBtn);
      });
      actionsRow.appendChild(delBtn);

      article.appendChild(actionsRow);
    }

    return article;
  }

  function renderReviewsPagination(pagination) {
    var navEl = document.getElementById('reviews-pagination');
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
        state.reviews.page = current - 1;
        loadReviews();
      }
    });
    navEl.appendChild(prevBtn);

    var statusSpan = document.createElement('span');
    statusSpan.className = 'pagination__status';
    statusSpan.textContent = 'Página ' + current + ' de ' + totalPages;
    navEl.appendChild(statusSpan);

    for (var p = 1; p <= totalPages; p += 1) {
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
            state.reviews.page = pageNum;
            loadReviews();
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
        state.reviews.page = current + 1;
        loadReviews();
      }
    });
    navEl.appendChild(nextBtn);
  }

  async function loadReviews() {
    var skeleton = document.getElementById('reviews-skeleton');
    var errorBox = document.getElementById('reviews-error');
    var emptyBox = document.getElementById('reviews-empty');
    var listEl = document.getElementById('reviews-list');
    var paginationEl = document.getElementById('reviews-pagination');

    skeleton.classList.remove('is-hidden');
    errorBox.classList.add('is-hidden');
    emptyBox.classList.add('is-hidden');
    listEl.classList.add('is-hidden');
    paginationEl.classList.add('is-hidden');

    try {
      var data = await window.AppAPI.get(
        'api/reviews/list.php',
        {
          event_id: state.eventId,
          page: state.reviews.page,
          per_page: state.reviews.perPage,
        },
        { redirectOn401: false }
      );

      skeleton.classList.add('is-hidden');
      renderReviewsSummary(data.average_rating, data.total_reviews);

      state.reviews.myReview = data.my_review || null;
      syncReviewFormState();

      var items = Array.isArray(data.items) ? data.items : [];
      if (items.length === 0) {
        emptyBox.classList.remove('is-hidden');
        return;
      }

      listEl.textContent = '';
      items.forEach(function (item) {
        listEl.appendChild(buildReviewCard(item));
      });
      listEl.classList.remove('is-hidden');
      renderReviewsPagination(data.pagination);
    } catch (err) {
      skeleton.classList.add('is-hidden');
      document.getElementById('reviews-error-msg').textContent =
        err && err.message ? err.message : 'No pudimos cargar las reseñas de este evento.';
      errorBox.classList.remove('is-hidden');
    }
  }

  function openDeleteReviewModal(triggerEl) {
    var modalEl = document.getElementById('delete-review-modal');
    var alertEl = document.getElementById('delete-review-modal-alert');
    var confirmBtn = document.getElementById('delete-review-confirm-btn');

    if (!state.reviews.myReview) {
      return;
    }

    alertEl.textContent = '';
    alertEl.classList.add('is-hidden');
    confirmBtn.disabled = false;
    confirmBtn.classList.remove('is-loading');
    confirmBtn.textContent = 'Sí, eliminar reseña';

    if (window.AppUI && typeof window.AppUI.openModal === 'function') {
      window.AppUI.openModal(modalEl, triggerEl);
    }
  }

  function initReviewHandlers() {
    var starGroup = document.getElementById('review-star-group');
    var commentEl = document.getElementById('review-comment');
    var counterEl = document.getElementById('review-comment-counter');
    var form = document.getElementById('review-form');
    var deleteBtn = document.getElementById('review-delete-btn');
    var retryBtn = document.getElementById('reviews-retry');
    var confirmDeleteBtn = document.getElementById('delete-review-confirm-btn');

    if (starGroup) {
      starGroup.textContent = '';
      for (var s = 1; s <= 5; s += 1) {
        (function (starValue) {
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'star-input__btn';
          btn.setAttribute('role', 'radio');
          btn.setAttribute('aria-checked', 'false');
          btn.setAttribute('tabindex', starValue === 1 ? '0' : '-1');
          btn.setAttribute('aria-label', starValue + (starValue === 1 ? ' estrella' : ' estrellas'));
          btn.appendChild(createStarSvg(false, 24));

          btn.addEventListener('click', function () {
            state.reviews.selectedRating = starValue;
            document.getElementById('review-rating-error').classList.add('is-hidden');
            updateStarInputVisuals(state.reviews.selectedRating, 0);
          });

          btn.addEventListener('mouseenter', function () {
            updateStarInputVisuals(state.reviews.selectedRating, starValue);
          });

          btn.addEventListener('mouseleave', function () {
            updateStarInputVisuals(state.reviews.selectedRating, 0);
          });

          btn.addEventListener('keydown', function (event) {
            var nextVal = null;
            if (event.key === 'ArrowRight' || event.key === 'ArrowUp') {
              nextVal = starValue < 5 ? starValue + 1 : 5;
            } else if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') {
              nextVal = starValue > 1 ? starValue - 1 : 1;
            } else if (event.key === 'Home') {
              nextVal = 1;
            } else if (event.key === 'End') {
              nextVal = 5;
            }

            if (nextVal !== null) {
              event.preventDefault();
              state.reviews.selectedRating = nextVal;
              document.getElementById('review-rating-error').classList.add('is-hidden');
              updateStarInputVisuals(nextVal, 0);
              var radios = starGroup.querySelectorAll('[role="radio"]');
              if (radios[nextVal - 1]) {
                radios[nextVal - 1].focus();
              }
            }
          });

          starGroup.appendChild(btn);
        })(s);
      }
    }

    if (commentEl && counterEl) {
      commentEl.addEventListener('input', function () {
        counterEl.textContent = String(commentEl.value.length) + ' / 1000 caracteres';
      });
    }

    if (retryBtn) {
      retryBtn.addEventListener('click', loadReviews);
    }

    if (deleteBtn) {
      deleteBtn.addEventListener('click', function () {
        openDeleteReviewModal(deleteBtn);
      });
    }

    if (form) {
      form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (state.reviews.submitting) {
          return;
        }

        var alertEl = document.getElementById('review-form-alert');
        var ratingErr = document.getElementById('review-rating-error');
        var commentErr = document.getElementById('review-comment-error');
        var submitBtn = document.getElementById('review-submit-btn');

        alertEl.textContent = '';
        alertEl.classList.add('is-hidden');
        ratingErr.textContent = '';
        ratingErr.classList.add('is-hidden');
        commentErr.textContent = '';
        commentErr.classList.add('is-hidden');

        var rating = state.reviews.selectedRating;
        var comment = (commentEl.value || '').trim();

        if (!rating || rating < 1 || rating > 5) {
          ratingErr.textContent = 'Selecciona una calificación de 1 a 5 estrellas.';
          ratingErr.classList.remove('is-hidden');
          return;
        }

        if (comment.length > 1000) {
          commentErr.textContent = 'El comentario no puede superar los 1000 caracteres.';
          commentErr.classList.remove('is-hidden');
          return;
        }

        state.reviews.submitting = true;
        submitBtn.disabled = true;
        submitBtn.classList.add('is-loading');
        submitBtn.textContent = 'Guardando...';

        try {
          var data = await window.AppAPI.post('api/reviews/upsert.php', {
            event_id: state.eventId,
            rating: rating,
            comment: comment === '' ? null : comment,
          });

          if (window.AppUI && typeof window.AppUI.showToast === 'function') {
            window.AppUI.showToast(
              (data && data.message) || 'Reseña guardada correctamente.',
              'success'
            );
          }

          state.reviews.page = 1;
          await loadReviews();
        } catch (err) {
          if (err && err.details && err.details.rating) {
            ratingErr.textContent = err.details.rating;
            ratingErr.classList.remove('is-hidden');
          }
          if (err && err.details && err.details.comment) {
            commentErr.textContent = err.details.comment;
            commentErr.classList.remove('is-hidden');
          }
          alertEl.textContent = err && err.message ? err.message : 'No se pudo guardar tu reseña.';
          alertEl.classList.remove('is-hidden');
        } finally {
          state.reviews.submitting = false;
          submitBtn.disabled = false;
          submitBtn.classList.remove('is-loading');
          submitBtn.textContent = state.reviews.myReview ? 'Actualizar reseña' : 'Publicar reseña';
        }
      });
    }

    if (confirmDeleteBtn) {
      confirmDeleteBtn.addEventListener('click', async function () {
        if (state.reviews.deleting || !state.reviews.myReview) {
          return;
        }

        var modalEl = document.getElementById('delete-review-modal');
        var alertEl = document.getElementById('delete-review-modal-alert');

        alertEl.textContent = '';
        alertEl.classList.add('is-hidden');
        state.reviews.deleting = true;
        confirmDeleteBtn.disabled = true;
        confirmDeleteBtn.classList.add('is-loading');
        confirmDeleteBtn.textContent = 'Eliminando...';

        try {
          var data = await window.AppAPI.post('api/reviews/delete.php', {
            review_id: state.reviews.myReview.id,
          });

          if (window.AppUI && typeof window.AppUI.closeModal === 'function') {
            window.AppUI.closeModal(modalEl);
          }

          if (window.AppUI && typeof window.AppUI.showToast === 'function') {
            window.AppUI.showToast(
              (data && data.message) || 'Reseña eliminada correctamente.',
              'success'
            );
          }

          state.reviews.myReview = null;
          state.reviews.page = 1;
          await loadReviews();
        } catch (err) {
          alertEl.textContent = err && err.message ? err.message : 'No se pudo eliminar tu reseña.';
          alertEl.classList.remove('is-hidden');
        } finally {
          state.reviews.deleting = false;
          confirmDeleteBtn.disabled = false;
          confirmDeleteBtn.classList.remove('is-loading');
          confirmDeleteBtn.textContent = 'Sí, eliminar reseña';
        }
      });
    }
  }

  document.addEventListener('DOMContentLoaded', initEventPage);
})(window, document);
