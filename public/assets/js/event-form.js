/**
 * Client-side controller for public/event-form.php (Slice A3).
 * Source of truth: docs/03-diseno.md §5.8, §6.8 & docs/04-api.md §2.4
 */
(function (window, document) {
  'use strict';

  var AFTER_SAVE_REDIRECT_PAGE = 'organizer-dashboard.php';

  var formState = {
    isEditMode: false,
    eventId: null,
    selectedCover: null,
    coverChanged: false,
    galleryItems: [],
    defaultCoverUrl: 'assets/img/events/default.jpg',
  };

  function resolvePublicAsset(relativePath) {
    var base = window.AppAPI ? window.AppAPI.getPublicBaseUrl() : '/public';
    var clean = String(relativePath || '').replace(/^\/+/, '');
    return (base ? base + '/' : '/') + clean;
  }

  /**
   * Convert API 'YYYY-MM-DD HH:MM:SS' (or 'YYYY-MM-DD HH:MM') to 'YYYY-MM-DDTHH:MM' for datetime-local.
   */
  function toDatetimeLocalValue(apiDatetime) {
    if (typeof apiDatetime !== 'string') {
      return '';
    }
    var match = apiDatetime.trim().match(/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})/);
    if (!match) {
      return '';
    }
    return match[1] + 'T' + match[2];
  }

  /**
   * Convert datetime-local 'YYYY-MM-DDTHH:MM' to 'YYYY-MM-DD HH:MM' for API payload.
   */
  function fromDatetimeLocalValue(inputVal) {
    if (typeof inputVal !== 'string') {
      return '';
    }
    var trimmed = inputVal.trim();
    if (!trimmed) {
      return '';
    }
    var match = trimmed.match(/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})/);
    return match ? match[1] + ' ' + match[2] : trimmed;
  }

  function setAlert(message) {
    var el = document.getElementById('event-form-alert');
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

  function setFieldError(inputId, message) {
    var inputEl = document.getElementById(inputId);
    var errorEl = document.getElementById(inputId + '-error');
    if (!errorEl) {
      return;
    }

    if (message) {
      if (inputEl) {
        inputEl.classList.add('is-invalid');
        inputEl.setAttribute('aria-invalid', 'true');
      }
      errorEl.textContent = message;
      errorEl.classList.remove('is-hidden');
    } else {
      if (inputEl) {
        inputEl.classList.remove('is-invalid');
        inputEl.removeAttribute('aria-invalid');
      }
      errorEl.textContent = '';
      errorEl.classList.add('is-hidden');
    }
  }

  function clearAllFieldErrors() {
    [
      'event-title',
      'event-category',
      'event-status',
      'event-description',
      'event-modality',
      'event-city',
      'event-location-address',
      'event-online-url',
      'event-start',
      'event-end',
      'event-capacity',
      'event-price',
      'event-cover',
    ].forEach(function (id) {
      setFieldError(id, '');
    });
  }

  function setButtonLoading(btn, isLoading) {
    if (!btn) {
      return;
    }
    btn.disabled = isLoading;
    btn.classList.toggle('is-loading', isLoading);
    btn.textContent = isLoading ? 'Guardando...' : 'Guardar evento';
  }

  function getSelectedModality() {
    var checked = document.querySelector('input[name="modality"]:checked');
    return checked ? checked.value : 'in_person';
  }

  function updateModalityVisibility() {
    var modality = getSelectedModality();
    var locationGroup = document.getElementById('location-fields-group');
    var onlineGroup = document.getElementById('online-url-group');

    var showLocation = modality === 'in_person' || modality === 'hybrid';
    var showOnline = modality === 'online' || modality === 'hybrid';

    locationGroup.classList.toggle('is-hidden', !showLocation);
    onlineGroup.classList.toggle('is-hidden', !showOnline);

    if (!showLocation) {
      setFieldError('event-city', '');
      setFieldError('event-location-address', '');
    }
    if (!showOnline) {
      setFieldError('event-online-url', '');
    }
  }

  function updateCoverPreview() {
    var img = document.getElementById('cover-preview-img');
    var label = document.getElementById('cover-filename-label');
    var defaultUrl = resolvePublicAsset(formState.defaultCoverUrl);

    if (formState.selectedCover) {
      img.dataset.fallbackApplied = '0';
      img.src = resolvePublicAsset('assets/img/events/' + formState.selectedCover);
      label.textContent = formState.selectedCover;
    } else {
      img.dataset.fallbackApplied = '1';
      img.src = defaultUrl;
      label.textContent = 'default.jpg';
    }

    var buttons = document.querySelectorAll('.cover-gallery__option');
    Array.prototype.forEach.call(buttons, function (btn) {
      var filename = btn.getAttribute('data-cover-filename');
      var isSelected = formState.selectedCover !== null && filename === formState.selectedCover;
      btn.classList.toggle('is-active', isSelected);
      btn.setAttribute('aria-checked', isSelected ? 'true' : 'false');
    });
  }

  function renderCoverGallery(items) {
    var grid = document.getElementById('cover-gallery-grid');
    var emptyMsg = document.getElementById('cover-gallery-empty');
    grid.textContent = '';

    formState.galleryItems = Array.isArray(items) ? items : [];

    if (formState.galleryItems.length === 0) {
      emptyMsg.classList.remove('is-hidden');
      grid.classList.add('is-hidden');
      updateCoverPreview();
      return;
    }

    emptyMsg.classList.add('is-hidden');
    grid.classList.remove('is-hidden');

    formState.galleryItems.forEach(function (item) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'cover-gallery__option';
      btn.setAttribute('role', 'radio');
      btn.setAttribute('aria-checked', 'false');
      btn.setAttribute('aria-label', 'Elegir portada ' + item.filename);
      btn.setAttribute('data-cover-filename', item.filename);

      var img = document.createElement('img');
      img.className = 'cover-gallery__img';
      img.src = resolvePublicAsset(item.url);
      img.alt = item.filename;
      img.loading = 'lazy';
      btn.appendChild(img);

      btn.addEventListener('click', function () {
        formState.selectedCover = item.filename;
        formState.coverChanged = true;
        setFieldError('event-cover', '');
        updateCoverPreview();
      });

      grid.appendChild(btn);
    });

    updateCoverPreview();
  }

  function showErrorState(message) {
    document.getElementById('event-form-skeleton').classList.add('is-hidden');
    document.getElementById('event-form').classList.add('is-hidden');
    document.getElementById('event-form-blocked-state').classList.add('is-hidden');
    document.getElementById('event-form-error-state-msg').textContent = message;
    document.getElementById('event-form-error-state').classList.remove('is-hidden');
  }

  function showBlockedState(title, message, reason) {
    document.getElementById('event-form-skeleton').classList.add('is-hidden');
    document.getElementById('event-form').classList.add('is-hidden');
    document.getElementById('event-form-error-state').classList.add('is-hidden');

    document.getElementById('event-form-blocked-title').textContent = title;
    document.getElementById('event-form-blocked-msg').textContent = message;

    var reasonEl = document.getElementById('event-form-blocked-reason');
    if (reason) {
      reasonEl.textContent = 'Motivo: ' + reason;
      reasonEl.classList.remove('is-hidden');
    } else {
      reasonEl.textContent = '';
      reasonEl.classList.add('is-hidden');
    }

    document.getElementById('event-form-blocked-state').classList.remove('is-hidden');
  }

  function populateCategories(categories) {
    var select = document.getElementById('event-category');
    categories.forEach(function (cat) {
      var option = document.createElement('option');
      option.value = String(cat.id);
      option.textContent = String(cat.name);
      select.appendChild(option);
    });
  }

  function populateEventFields(eventData) {
    document.getElementById('event-title').value = eventData.title || '';
    document.getElementById('event-category').value =
      eventData.category && eventData.category.id ? String(eventData.category.id) : '';
    document.getElementById('event-status').value =
      eventData.status === 'draft' ? 'draft' : 'published';
    document.getElementById('event-description').value = eventData.description || '';

    var modality = eventData.modality || 'in_person';
    var modalityRadio = document.querySelector('input[name="modality"][value="' + modality + '"]');
    if (modalityRadio) {
      modalityRadio.checked = true;
    }
    updateModalityVisibility();

    document.getElementById('event-city').value = eventData.city || '';
    document.getElementById('event-location-address').value = eventData.location_address || '';
    document.getElementById('event-online-url').value = eventData.online_url || '';
    document.getElementById('event-start').value = toDatetimeLocalValue(eventData.start_datetime);
    document.getElementById('event-end').value = toDatetimeLocalValue(eventData.end_datetime);
    document.getElementById('event-capacity').value =
      typeof eventData.capacity === 'number' ? String(eventData.capacity) : '';
    document.getElementById('event-price').value = eventData.price !== undefined ? String(eventData.price) : '0.00';

    formState.selectedCover = eventData.cover_image || null;
    formState.coverChanged = false;
    updateCoverPreview();
  }

  async function initPageData() {
    var mainEl = document.getElementById('main-content');
    var rawId = mainEl ? (mainEl.getAttribute('data-event-id') || '').trim() : '';

    if (rawId !== '') {
      if (!/^\d+$/.test(rawId) || parseInt(rawId, 10) < 1) {
        showErrorState('El identificador del evento no es válido.');
        return;
      }
      formState.isEditMode = true;
      formState.eventId = parseInt(rawId, 10);
    }

    try {
      var requests = [
        window.AppAPI.get('api/categories/list.php', null, { redirectOn401: false }),
        window.AppAPI.get('api/events/gallery.php', { type: 'events' }).catch(function () {
          return { default_url: 'assets/img/events/default.jpg', items: [] };
        }),
      ];

      if (formState.isEditMode) {
        requests.push(
          window.AppAPI.get('api/events/show.php', { id: formState.eventId }, { redirectOn401: false })
        );
      }

      var results = await Promise.all(requests);
      var categoriesData = results[0] && Array.isArray(results[0].categories) ? results[0].categories : [];
      var galleryData = results[1] || { items: [] };

      if (galleryData.default_url) {
        formState.defaultCoverUrl = galleryData.default_url;
      }

      populateCategories(categoriesData);
      renderCoverGallery(galleryData.items || []);

      if (formState.isEditMode) {
        var showData = results[2];
        var eventData = showData && showData.event ? showData.event : null;
        var viewerCtx = showData && showData.viewer_context ? showData.viewer_context : null;

        if (!eventData || !viewerCtx || !viewerCtx.is_owner) {
          showErrorState('No tienes permisos para editar este evento o no existe.');
          return;
        }

        if (eventData.status === 'suspended') {
          showBlockedState(
            'Suspendido por moderación',
            'Este evento está suspendido por moderación y no puede editarse mientras permanezca en ese estado.',
            eventData.moderation_reason || ''
          );
          return;
        }

        if (eventData.status === 'cancelled') {
          showBlockedState(
            'Evento cancelado',
            'Este evento fue cancelado y no admite modificaciones.',
            eventData.cancellation_reason || ''
          );
          return;
        }

        populateEventFields(eventData);
      } else {
        updateModalityVisibility();
        updateCoverPreview();
      }

      document.getElementById('event-form-skeleton').classList.add('is-hidden');
      document.getElementById('event-form').classList.remove('is-hidden');
    } catch (err) {
      if (err && err.status === 404) {
        showErrorState('Este evento no está disponible o no existe.');
      } else {
        showErrorState(
          err && err.message ? err.message : 'No pudimos cargar el formulario del evento.'
        );
      }
    }
  }

  function initFormHandlers() {
    var form = document.getElementById('event-form');
    var submitBtn = document.getElementById('event-form-submit');
    var defaultCoverBtn = document.getElementById('btn-cover-default');
    var previewImg = document.getElementById('cover-preview-img');

    if (previewImg) {
      previewImg.addEventListener('error', function () {
        if (previewImg.dataset.fallbackApplied === '1') {
          return;
        }
        previewImg.dataset.fallbackApplied = '1';
        previewImg.src = resolvePublicAsset(formState.defaultCoverUrl);
      });
    }

    var modalityRadios = document.querySelectorAll('input[name="modality"]');
    Array.prototype.forEach.call(modalityRadios, function (radio) {
      radio.addEventListener('change', updateModalityVisibility);
    });

    if (defaultCoverBtn) {
      defaultCoverBtn.addEventListener('click', function () {
        formState.selectedCover = null;
        formState.coverChanged = true;
        setFieldError('event-cover', '');
        updateCoverPreview();
      });
    }

    var fieldMap = {
      title: 'event-title',
      category_id: 'event-category',
      status: 'event-status',
      description: 'event-description',
      modality: 'event-modality',
      city: 'event-city',
      location_address: 'event-location-address',
      online_url: 'event-online-url',
      start_datetime: 'event-start',
      end_datetime: 'event-end',
      capacity: 'event-capacity',
      price: 'event-price',
      cover_image: 'event-cover',
    };

    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      setAlert('');
      clearAllFieldErrors();

      var title = (document.getElementById('event-title').value || '').trim();
      var categoryId = document.getElementById('event-category').value || '';
      var status = document.getElementById('event-status').value || 'published';
      var description = (document.getElementById('event-description').value || '').trim();
      var modality = getSelectedModality();
      var city = (document.getElementById('event-city').value || '').trim();
      var locationAddress = (document.getElementById('event-location-address').value || '').trim();
      var onlineUrl = (document.getElementById('event-online-url').value || '').trim();
      var startRaw = document.getElementById('event-start').value || '';
      var endRaw = document.getElementById('event-end').value || '';
      var capacityRaw = (document.getElementById('event-capacity').value || '').trim();
      var priceRaw = (document.getElementById('event-price').value || '').trim();

      var hasError = false;

      if (!title || title.length < 3) {
        setFieldError('event-title', title ? 'Debe tener al menos 3 caracteres.' : 'Este campo es obligatorio.');
        hasError = true;
      }

      if (!categoryId) {
        setFieldError('event-category', 'Este campo es obligatorio.');
        hasError = true;
      }

      if (!description || description.length < 10) {
        setFieldError('event-description', description ? 'Debe tener al menos 10 caracteres.' : 'Este campo es obligatorio.');
        hasError = true;
      }

      if (modality === 'in_person' || modality === 'hybrid') {
        if (!city) {
          setFieldError('event-city', 'Este campo es obligatorio.');
          hasError = true;
        }
        if (!locationAddress) {
          setFieldError('event-location-address', 'Este campo es obligatorio.');
          hasError = true;
        }
      }

      if (modality === 'online' || modality === 'hybrid') {
        if (!onlineUrl) {
          setFieldError('event-online-url', 'Este campo es obligatorio.');
          hasError = true;
        } else if (!/^https?:\/\/\S+$/i.test(onlineUrl)) {
          setFieldError('event-online-url', 'El enlace virtual debe ser una URL válida (http:// o https://).');
          hasError = true;
        }
      }

      if (!startRaw) {
        setFieldError('event-start', 'Este campo es obligatorio.');
        hasError = true;
      }

      if (!endRaw) {
        setFieldError('event-end', 'Este campo es obligatorio.');
        hasError = true;
      }

      if (startRaw && endRaw && endRaw <= startRaw) {
        setFieldError('event-end', 'La fecha de fin debe ser posterior a la fecha de inicio.');
        hasError = true;
      }

      var capacityNum = parseInt(capacityRaw, 10);
      if (!capacityRaw || isNaN(capacityNum) || capacityNum < 1 || String(capacityNum) !== capacityRaw) {
        setFieldError('event-capacity', 'El aforo debe ser al menos 1 y no menor a los inscritos confirmados.');
        hasError = true;
      }

      if (!priceRaw || !/^\d{1,8}(\.\d{1,2})?$/.test(priceRaw)) {
        setFieldError('event-price', 'Ingresa un monto válido con hasta 2 decimales (ej. 0.00 o 45.00).');
        hasError = true;
      }

      if (hasError) {
        return;
      }

      var payload = {
        title: title,
        category_id: parseInt(categoryId, 10),
        status: status,
        description: description,
        modality: modality,
        city: modality === 'online' ? null : city,
        location_address: modality === 'online' ? null : locationAddress,
        online_url: modality === 'in_person' ? null : onlineUrl,
        start_datetime: fromDatetimeLocalValue(startRaw),
        end_datetime: fromDatetimeLocalValue(endRaw),
        capacity: capacityNum,
        price: priceRaw,
      };

      var coverExistsInGallery = formState.galleryItems.some(function (it) {
        return it.filename === formState.selectedCover;
      });
      if (!formState.isEditMode) {
        payload.cover_image = coverExistsInGallery ? formState.selectedCover : null;
      } else if (formState.coverChanged || formState.selectedCover === null || coverExistsInGallery) {
        payload.cover_image = formState.selectedCover;
      }

      var endpoint = formState.isEditMode ? 'api/events/update.php' : 'api/events/create.php';
      if (formState.isEditMode) {
        payload.event_id = formState.eventId;
      }

      setButtonLoading(submitBtn, true);

      try {
        var data = await window.AppAPI.post(endpoint, payload);
        var msg =
          (data && data.message) ||
          (formState.isEditMode ? 'Evento actualizado correctamente.' : 'Evento creado correctamente.');

        if (window.AppUI && typeof window.AppUI.showToast === 'function') {
          window.AppUI.showToast(msg, 'success');
        }

        var redirectUrl = resolvePublicAsset(AFTER_SAVE_REDIRECT_PAGE);
        window.setTimeout(function () {
          window.location.assign(redirectUrl);
        }, 700);
      } catch (err) {
        setButtonLoading(submitBtn, false);

        if (err && err.code === 'EVENT_SUSPENDED') {
          showBlockedState(
            'Suspendido por moderación',
            err.message || 'Este evento está suspendido por moderación y no puede editarse.',
            ''
          );
          return;
        }

        if (err && err.code === 'CAPACITY_BELOW_REGISTERED') {
          setFieldError('event-capacity', err.message || 'El aforo no puede ser menor a los inscritos confirmados.');
        } else if (err && err.code === 'INVALID_GALLERY_IMAGE') {
          setFieldError('event-cover', err.message || 'La imagen seleccionada no es válida.');
        } else if (err && err.details && typeof err.details === 'object') {
          Object.keys(err.details).forEach(function (key) {
            if (fieldMap[key]) {
              setFieldError(fieldMap[key], err.details[key]);
            }
          });
        }

        setAlert(
          err && err.message ? err.message : 'No se pudo guardar el evento. Revisa los datos e intenta nuevamente.'
        );
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initFormHandlers();
    initPageData();
  });
})(window, document);
