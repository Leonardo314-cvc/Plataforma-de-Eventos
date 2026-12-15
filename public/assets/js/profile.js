/**
 * Client-side controller for public/profile.php (Slice A2).
 * Source of truth: docs/03-diseno.md §5.4, §6.4 & docs/04-api.md §2.2
 */
(function (window, document) {
  'use strict';

  var MONTHS_ES = [
    'ene', 'feb', 'mar', 'abr', 'may', 'jun',
    'jul', 'ago', 'sep', 'oct', 'nov', 'dic',
  ];

  var profileState = {
    fullName: '',
    selectedAvatar: null,
    avatarChanged: false,
    galleryItems: [],
  };

  function getUtf8ByteLength(str) {
    if (typeof window.TextEncoder === 'function') {
      return new window.TextEncoder().encode(str).length;
    }
    return unescape(encodeURIComponent(str)).length;
  }

  function computeInitials(fullName) {
    var trimmed = String(fullName || '').trim();
    if (!trimmed) {
      return 'U';
    }
    var parts = trimmed.split(/\s+/);
    if (parts.length === 1) {
      return parts[0].substring(0, 2).toUpperCase();
    }
    return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
  }

  function formatMemberSince(datetimeStr) {
    if (typeof datetimeStr !== 'string') {
      return '';
    }
    var match = datetimeStr.match(/^(\d{4})-(\d{2})-/);
    if (!match) {
      return '';
    }
    var monthIdx = parseInt(match[2], 10) - 1;
    var monthLabel = MONTHS_ES[monthIdx] || match[2];
    return 'Miembro desde ' + monthLabel + ' ' + match[1];
  }

  function resolvePublicAsset(relativePath) {
    var base = window.AppAPI ? window.AppAPI.getPublicBaseUrl() : '/public';
    var clean = String(relativePath || '').replace(/^\/+/, '');
    return (base ? base + '/' : '/') + clean;
  }

  function setAlert(elementId, message, variant) {
    var el = document.getElementById(elementId);
    if (!el) {
      return;
    }
    el.classList.remove('alert--danger', 'alert--success', 'is-hidden');
    if (!message) {
      el.textContent = '';
      el.classList.add('is-hidden');
      return;
    }
    el.classList.add(variant === 'success' ? 'alert--success' : 'alert--danger');
    el.textContent = message;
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

  function setButtonLoading(buttonEl, isLoading, loadingText, defaultText) {
    if (!buttonEl) {
      return;
    }
    buttonEl.disabled = isLoading;
    buttonEl.classList.toggle('is-loading', isLoading);
    buttonEl.textContent = isLoading ? loadingText : defaultText;
  }

  function renderAvatarPreview(avatarFilename, fullName) {
    var previewEl = document.getElementById('profile-avatar-preview');
    if (!previewEl) {
      return;
    }

    previewEl.textContent = '';
    if (!avatarFilename) {
      previewEl.textContent = computeInitials(fullName);
      return;
    }

    var img = document.createElement('img');
    img.className = 'profile-summary__avatar-img';
    img.src = resolvePublicAsset('assets/img/avatars/' + avatarFilename);
    img.alt = 'Avatar de ' + (fullName || 'usuario');
    img.addEventListener('error', function () {
      previewEl.textContent = computeInitials(fullName);
    });
    previewEl.appendChild(img);
  }

  function updateNavbarUserDisplay(fullName) {
    var navNameEl = document.querySelector('.user-menu__name');
    if (navNameEl) {
      navNameEl.textContent = fullName;
    }
    var navAvatarEl = document.querySelector('.user-menu__avatar');
    if (navAvatarEl) {
      navAvatarEl.textContent = computeInitials(fullName);
    }
  }

  function syncAvatarSelectionUI() {
    var initialsRadio = document.getElementById('avatar-use-initials');
    var buttons = document.querySelectorAll('.avatar-gallery__option');
    var matchedInGallery = false;

    Array.prototype.forEach.call(buttons, function (btn) {
      var filename = btn.getAttribute('data-avatar-filename');
      var isSelected = profileState.selectedAvatar !== null && filename === profileState.selectedAvatar;
      if (isSelected) {
        matchedInGallery = true;
      }
      btn.classList.toggle('is-active', isSelected);
      btn.setAttribute('aria-checked', isSelected ? 'true' : 'false');
    });

    if (initialsRadio) {
      initialsRadio.checked = !matchedInGallery;
    }

    renderAvatarPreview(profileState.selectedAvatar, profileState.fullName);
  }

  function renderAvatarGallery(items) {
    var grid = document.getElementById('avatar-gallery-grid');
    var emptyMsg = document.getElementById('avatar-gallery-empty');
    grid.textContent = '';

    profileState.galleryItems = Array.isArray(items) ? items : [];

    if (profileState.galleryItems.length === 0) {
      emptyMsg.classList.remove('is-hidden');
      grid.classList.add('is-hidden');
      syncAvatarSelectionUI();
      return;
    }

    emptyMsg.classList.add('is-hidden');
    grid.classList.remove('is-hidden');

    profileState.galleryItems.forEach(function (item, idx) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'avatar-gallery__option';
      btn.setAttribute('role', 'radio');
      btn.setAttribute('aria-checked', 'false');
      btn.setAttribute('aria-label', 'Elegir avatar ' + (idx + 1));
      btn.setAttribute('data-avatar-filename', item.filename);

      var img = document.createElement('img');
      img.className = 'avatar-gallery__img';
      img.src = resolvePublicAsset(item.url);
      img.alt = 'Avatar ' + (idx + 1);
      img.loading = 'lazy';
      btn.appendChild(img);

      btn.addEventListener('click', function () {
        profileState.selectedAvatar = item.filename;
        profileState.avatarChanged = true;
        setFieldError('profile-avatar', '');
        syncAvatarSelectionUI();
      });

      grid.appendChild(btn);
    });

    syncAvatarSelectionUI();
  }

  async function loadProfileData() {
    var skeleton = document.getElementById('profile-skeleton');
    var content = document.getElementById('profile-content');
    var loadError = document.getElementById('profile-load-error');

    loadError.classList.add('is-hidden');
    content.classList.add('is-hidden');
    skeleton.classList.remove('is-hidden');

    try {
      var results = await Promise.all([
        window.AppAPI.get('api/profile/show.php'),
        window.AppAPI.get('api/events/gallery.php', { type: 'avatars' }).catch(function () {
          return { items: [] };
        }),
      ]);

      var profileData = results[0] && results[0].profile ? results[0].profile : null;
      var galleryData = results[1] && Array.isArray(results[1].items) ? results[1].items : [];

      if (!profileData) {
        throw new Error('No se encontraron los datos del perfil.');
      }

      profileState.fullName = profileData.full_name || '';
      profileState.selectedAvatar = profileData.avatar || null;
      profileState.avatarChanged = false;

      document.getElementById('profile-summary-name').textContent = profileState.fullName;
      document.getElementById('profile-summary-email').textContent = profileData.email || '';
      document.getElementById('profile-summary-since').textContent = formatMemberSince(profileData.created_at);

      document.getElementById('profile-full-name').value = profileState.fullName;
      document.getElementById('profile-email-readonly').value = profileData.email || '';
      document.getElementById('profile-phone').value = profileData.phone || '';
      document.getElementById('profile-bio').value = profileData.bio || '';

      renderAvatarGallery(galleryData);

      skeleton.classList.add('is-hidden');
      content.classList.remove('is-hidden');
    } catch (err) {
      skeleton.classList.add('is-hidden');
      document.getElementById('profile-load-error-message').textContent =
        err && err.message ? err.message : 'No pudimos cargar tu perfil. Intenta nuevamente.';
      loadError.classList.remove('is-hidden');
    }
  }

  function initPasswordToggles() {
    var toggles = document.querySelectorAll('[data-toggle-password]');
    Array.prototype.forEach.call(toggles, function (btn) {
      btn.addEventListener('click', function () {
        var targetId = btn.getAttribute('data-toggle-password');
        var input = targetId ? document.getElementById(targetId) : null;
        if (!input) {
          return;
        }
        var willShow = input.type === 'password';
        input.type = willShow ? 'text' : 'password';
        btn.setAttribute('aria-pressed', willShow ? 'true' : 'false');
        btn.textContent = willShow ? 'Ocultar' : 'Ver';
      });
    });
  }

  function initProfileForm() {
    var form = document.getElementById('profile-form');
    var submitBtn = document.getElementById('profile-submit');
    var initialsRadio = document.getElementById('avatar-use-initials');

    if (initialsRadio) {
      initialsRadio.addEventListener('change', function () {
        if (initialsRadio.checked) {
          profileState.selectedAvatar = null;
          profileState.avatarChanged = true;
          setFieldError('profile-avatar', '');
          syncAvatarSelectionUI();
        }
      });
    }

    var fieldMap = {
      full_name: 'profile-full-name',
      phone: 'profile-phone',
      bio: 'profile-bio',
      avatar: 'profile-avatar',
    };

    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      setAlert('profile-form-alert', '', 'danger');
      ['profile-full-name', 'profile-phone', 'profile-bio', 'profile-avatar'].forEach(function (id) {
        setFieldError(id, '');
      });

      var fullName = (document.getElementById('profile-full-name').value || '').trim();
      var phone = (document.getElementById('profile-phone').value || '').trim();
      var bio = (document.getElementById('profile-bio').value || '').trim();
      var hasError = false;

      if (!fullName) {
        setFieldError('profile-full-name', 'Este campo es obligatorio.');
        hasError = true;
      } else if (fullName.length < 2) {
        setFieldError('profile-full-name', 'Debe tener al menos 2 caracteres.');
        hasError = true;
      }

      if (phone && !/^[0-9+\-\s()]+$/.test(phone)) {
        setFieldError(
          'profile-phone',
          'El teléfono solo puede contener números, espacios y los símbolos + - ( ).'
        );
        hasError = true;
      }

      if (bio.length > 500) {
        setFieldError('profile-bio', 'No puede superar los 500 caracteres.');
        hasError = true;
      }

      if (hasError) {
        return;
      }

      var payload = {
        full_name: fullName,
        phone: phone || null,
        bio: bio || null,
      };

      // Include avatar when the user changed it or when the selected file exists in the gallery
      var existsInGallery = profileState.galleryItems.some(function (it) {
        return it.filename === profileState.selectedAvatar;
      });
      if (profileState.avatarChanged || profileState.selectedAvatar === null || existsInGallery) {
        payload.avatar = profileState.selectedAvatar;
      }

      setButtonLoading(submitBtn, true, 'Guardando...', 'Guardar cambios');

      try {
        var data = await window.AppAPI.post('api/profile/update.php', payload);
        var updated = data && data.profile ? data.profile : null;

        if (updated) {
          profileState.fullName = updated.full_name || fullName;
          profileState.selectedAvatar = updated.avatar || null;
          profileState.avatarChanged = false;
          document.getElementById('profile-summary-name').textContent = profileState.fullName;
          syncAvatarSelectionUI();
          updateNavbarUserDisplay(profileState.fullName);
        }

        if (window.AppUI && typeof window.AppUI.showToast === 'function') {
          window.AppUI.showToast(
            (data && data.message) || 'Perfil actualizado correctamente.',
            'success'
          );
        }
      } catch (err) {
        if (err && err.code === 'INVALID_GALLERY_IMAGE') {
          setFieldError('profile-avatar', err.message || 'La imagen seleccionada no es válida.');
        } else if (err && err.details && typeof err.details === 'object') {
          Object.keys(err.details).forEach(function (key) {
            if (fieldMap[key]) {
              setFieldError(fieldMap[key], err.details[key]);
            }
          });
        }
        setAlert(
          'profile-form-alert',
          err && err.message ? err.message : 'No se pudieron guardar los cambios.',
          'danger'
        );
      } finally {
        setButtonLoading(submitBtn, false, 'Guardando...', 'Guardar cambios');
      }
    });
  }

  function initPasswordForm() {
    var form = document.getElementById('password-form');
    var submitBtn = document.getElementById('password-submit');
    var fieldMap = {
      current_password: 'current-password',
      new_password: 'new-password',
      new_password_confirmation: 'new-password-confirmation',
    };

    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      setAlert('password-form-alert', '', 'danger');
      ['current-password', 'new-password', 'new-password-confirmation'].forEach(function (id) {
        setFieldError(id, '');
      });

      var currentPassword = document.getElementById('current-password').value || '';
      var newPassword = document.getElementById('new-password').value || '';
      var confirmation = document.getElementById('new-password-confirmation').value || '';
      var hasError = false;

      if (!currentPassword) {
        setFieldError('current-password', 'Este campo es obligatorio.');
        hasError = true;
      } else if (getUtf8ByteLength(currentPassword) > 72) {
        setFieldError('current-password', 'La contraseña actual no puede superar los 72 bytes.');
        hasError = true;
      }

      if (!newPassword) {
        setFieldError('new-password', 'Este campo es obligatorio.');
        hasError = true;
      } else if (newPassword.length < 8) {
        setFieldError('new-password', 'La contraseña debe tener al menos 8 caracteres.');
        hasError = true;
      } else if (getUtf8ByteLength(newPassword) > 72) {
        setFieldError('new-password', 'La contraseña no puede superar los 72 bytes.');
        hasError = true;
      } else if (currentPassword && newPassword === currentPassword) {
        setFieldError('new-password', 'La nueva contraseña debe ser distinta de la contraseña actual.');
        hasError = true;
      }

      if (!confirmation) {
        setFieldError('new-password-confirmation', 'Este campo es obligatorio.');
        hasError = true;
      } else if (newPassword && confirmation !== newPassword) {
        setFieldError('new-password-confirmation', 'Las contraseñas no coinciden.');
        hasError = true;
      }

      if (hasError) {
        return;
      }

      setButtonLoading(submitBtn, true, 'Actualizando...', 'Actualizar contraseña');

      try {
        var data = await window.AppAPI.post('api/profile/password.php', {
          current_password: currentPassword,
          new_password: newPassword,
          new_password_confirmation: confirmation,
        });

        form.reset();
        if (window.AppUI && typeof window.AppUI.showToast === 'function') {
          window.AppUI.showToast(
            (data && data.message) || 'Contraseña actualizada correctamente.',
            'success'
          );
        }
      } catch (err) {
        if (err && err.code === 'INVALID_CURRENT_PASSWORD') {
          setFieldError('current-password', err.message || 'La contraseña actual no es correcta.');
        } else if (err && err.details && typeof err.details === 'object') {
          Object.keys(err.details).forEach(function (key) {
            if (fieldMap[key]) {
              setFieldError(fieldMap[key], err.details[key]);
            }
          });
        }
        setAlert(
          'password-form-alert',
          err && err.message ? err.message : 'No se pudo actualizar la contraseña.',
          'danger'
        );
      } finally {
        setButtonLoading(submitBtn, false, 'Actualizando...', 'Actualizar contraseña');
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initPasswordToggles();
    initProfileForm();
    initPasswordForm();

    var retryBtn = document.getElementById('btn-retry-profile');
    if (retryBtn) {
      retryBtn.addEventListener('click', loadProfileData);
    }

    loadProfileData();
  });
})(window, document);
