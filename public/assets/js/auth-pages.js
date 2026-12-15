/**
 * Client-side controller for public/login.php and public/register.php (Phase 0b).
 * Uses window.AppAPI (automatic X-CSRF-Token + same-origin credentials).
 */
(function (window, document) {
  'use strict';

  function getUtf8ByteLength(str) {
    if (typeof window.TextEncoder === 'function') {
      return new window.TextEncoder().encode(str).length;
    }
    return unescape(encodeURIComponent(str)).length;
  }

  function isSafeRelativeRedirect(url) {
    if (typeof url !== 'string') {
      return false;
    }
    var trimmed = url.trim();
    if (!trimmed) {
      return false;
    }
    if (
      trimmed.indexOf('\\') !== -1 ||
      trimmed.indexOf('//') !== -1 ||
      trimmed.indexOf('..') !== -1 ||
      /[\x00-\x1F\x7F]/.test(trimmed)
    ) {
      return false;
    }
    var pathPart = trimmed.split(/[?#]/)[0];
    if (pathPart.indexOf(':') !== -1) {
      return false;
    }
    return true;
  }

  function setAlert(message, variant) {
    var alertEl = document.getElementById('auth-alert');
    if (!alertEl) {
      return;
    }

    alertEl.classList.remove('alert--danger', 'alert--success', 'alert--info', 'alert--warning', 'is-hidden');
    if (!message) {
      alertEl.textContent = '';
      alertEl.classList.add('is-hidden');
      return;
    }

    var cls = variant === 'success' ? 'alert--success' : 'alert--danger';
    alertEl.classList.add(cls);
    alertEl.textContent = message;
  }

  function setFieldError(inputId, message) {
    var inputEl = document.getElementById(inputId);
    var errorEl = document.getElementById(inputId + '-error');
    if (!inputEl || !errorEl) {
      return;
    }

    if (message) {
      inputEl.classList.add('is-invalid');
      inputEl.setAttribute('aria-invalid', 'true');
      errorEl.textContent = message;
      errorEl.classList.remove('is-hidden');
    } else {
      inputEl.classList.remove('is-invalid');
      inputEl.removeAttribute('aria-invalid');
      errorEl.textContent = '';
      errorEl.classList.add('is-hidden');
    }
  }

  function clearFieldErrors(inputIds) {
    inputIds.forEach(function (id) {
      setFieldError(id, '');
    });
  }

  function setButtonLoading(buttonEl, isLoading, loadingLabel, defaultLabel) {
    if (!buttonEl) {
      return;
    }
    buttonEl.disabled = isLoading;
    buttonEl.classList.toggle('is-loading', isLoading);
    buttonEl.textContent = isLoading ? loadingLabel : defaultLabel;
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

  function initLoginForm() {
    var form = document.getElementById('login-form');
    if (!form) {
      return;
    }

    var params = new URLSearchParams(window.location.search);
    if (params.get('registered') === '1') {
      setAlert('Cuenta creada correctamente. Ya puedes iniciar sesión.', 'success');
    }

    var submitBtn = document.getElementById('login-submit');
    var fieldMap = {
      email: 'login-email',
      password: 'login-password',
    };
    var fieldIds = ['login-email', 'login-password'];

    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      setAlert('', 'danger');
      clearFieldErrors(fieldIds);

      var email = (document.getElementById('login-email').value || '').trim();
      var password = document.getElementById('login-password').value || '';
      var hasError = false;

      if (!email) {
        setFieldError('login-email', 'Este campo es obligatorio.');
        hasError = true;
      } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        setFieldError('login-email', 'Ingresa un correo electrónico válido.');
        hasError = true;
      }

      if (!password) {
        setFieldError('login-password', 'Este campo es obligatorio.');
        hasError = true;
      } else if (getUtf8ByteLength(password) > 72) {
        setFieldError('login-password', 'La contraseña no puede superar los 72 bytes.');
        hasError = true;
      }

      if (hasError) {
        return;
      }

      setButtonLoading(submitBtn, true, 'Ingresando...', 'Iniciar sesión');

      try {
        await window.AppAPI.post(
          'api/auth/login.php',
          { email: email, password: password },
          { redirectOn401: false }
        );

        var targetUrl = form.getAttribute('data-redirect-url') || '';
        var fallbackUrl = window.AppAPI.getPublicBaseUrl() + '/index.php';
        window.location.assign(isSafeRelativeRedirect(targetUrl) ? targetUrl : fallbackUrl);
      } catch (err) {
        setButtonLoading(submitBtn, false, 'Ingresando...', 'Iniciar sesión');

        if (err && err.details && typeof err.details === 'object') {
          Object.keys(err.details).forEach(function (key) {
            if (fieldMap[key]) {
              setFieldError(fieldMap[key], err.details[key]);
            }
          });
        }

        setAlert(
          err && err.message ? err.message : 'No se pudo iniciar sesión. Intenta nuevamente.',
          'danger'
        );
      }
    });
  }

  function initRegisterForm() {
    var form = document.getElementById('register-form');
    if (!form) {
      return;
    }

    var submitBtn = document.getElementById('register-submit');
    var fieldMap = {
      full_name: 'register-full-name',
      email: 'register-email',
      password: 'register-password',
      password_confirmation: 'register-password-confirmation',
    };
    var fieldIds = [
      'register-full-name',
      'register-email',
      'register-password',
      'register-password-confirmation',
    ];

    form.addEventListener('submit', async function (event) {
      event.preventDefault();
      setAlert('', 'danger');
      clearFieldErrors(fieldIds);

      var fullName = (document.getElementById('register-full-name').value || '').trim();
      var email = (document.getElementById('register-email').value || '').trim();
      var password = document.getElementById('register-password').value || '';
      var passwordConfirmation = document.getElementById('register-password-confirmation').value || '';
      var hasError = false;

      if (!fullName) {
        setFieldError('register-full-name', 'Este campo es obligatorio.');
        hasError = true;
      } else if (fullName.length < 2) {
        setFieldError('register-full-name', 'Debe tener al menos 2 caracteres.');
        hasError = true;
      }

      if (!email) {
        setFieldError('register-email', 'Este campo es obligatorio.');
        hasError = true;
      } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        setFieldError('register-email', 'Ingresa un correo electrónico válido.');
        hasError = true;
      }

      if (!password) {
        setFieldError('register-password', 'Este campo es obligatorio.');
        hasError = true;
      } else if (password.length < 8) {
        setFieldError('register-password', 'La contraseña debe tener al menos 8 caracteres.');
        hasError = true;
      } else if (getUtf8ByteLength(password) > 72) {
        setFieldError('register-password', 'La contraseña no puede superar los 72 bytes.');
        hasError = true;
      }

      if (!passwordConfirmation) {
        setFieldError('register-password-confirmation', 'Este campo es obligatorio.');
        hasError = true;
      } else if (password && passwordConfirmation !== password) {
        setFieldError('register-password-confirmation', 'Las contraseñas no coinciden.');
        hasError = true;
      }

      if (hasError) {
        return;
      }

      setButtonLoading(submitBtn, true, 'Creando cuenta...', 'Crear cuenta');

      try {
        var data = await window.AppAPI.post(
          'api/auth/register.php',
          {
            full_name: fullName,
            email: email,
            password: password,
            password_confirmation: passwordConfirmation,
          },
          { redirectOn401: false }
        );

        var successMsg =
          data && data.message
            ? data.message
            : 'Cuenta creada correctamente. Ya puedes iniciar sesión.';
        if (window.AppUI && typeof window.AppUI.showToast === 'function') {
          window.AppUI.showToast(successMsg, 'success');
        }

        var loginUrl = form.getAttribute('data-login-url') || window.AppAPI.getPublicBaseUrl() + '/login.php';
        window.location.assign(loginUrl + '?registered=1');
      } catch (err) {
        setButtonLoading(submitBtn, false, 'Creando cuenta...', 'Crear cuenta');

        if (err && err.details && typeof err.details === 'object') {
          Object.keys(err.details).forEach(function (key) {
            if (fieldMap[key]) {
              setFieldError(fieldMap[key], err.details[key]);
            }
          });
        }

        setAlert(
          err && err.message ? err.message : 'No se pudo crear la cuenta. Intenta nuevamente.',
          'danger'
        );
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initPasswordToggles();
    initLoginForm();
    initRegisterForm();
  });
})(window, document);
