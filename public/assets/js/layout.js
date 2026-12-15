/**
 * Global layout interactions: mobile menu, user dropdown, Escape handling, toasts, and modals.
 * Source of truth: docs/03-diseno.md §7.5, §7.6, §7.12, §10.2
 *
 * Exposes window.AppUI = { showToast, openModal, closeModal }.
 */
(function (window, document) {
  'use strict';

  var MAX_TOASTS = 3;
  var DEFAULT_TOAST_DURATION = 4500;
  var activeModalTrigger = null;

  /* ------------------------------------------------------------------------
     Toast Notifications
     ------------------------------------------------------------------------ */
  function showToast(message, type, duration) {
    var container = document.getElementById('toast-container');
    if (!container) {
      return;
    }

    var variant = ['info', 'success', 'warning', 'danger'].indexOf(type) !== -1 ? type : 'info';
    var timeoutMs = typeof duration === 'number' && duration > 0 ? duration : DEFAULT_TOAST_DURATION;

    while (container.children.length >= MAX_TOASTS) {
      container.removeChild(container.firstElementChild);
    }

    var toast = document.createElement('div');
    toast.className = 'toast toast--' + variant;

    var textEl = document.createElement('p');
    textEl.className = 'toast__message';
    textEl.textContent = String(message || '');

    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'toast__close';
    closeBtn.setAttribute('aria-label', 'Cerrar notificación');
    closeBtn.textContent = '×';

    var timerId = null;

    function dismiss() {
      if (timerId !== null) {
        window.clearTimeout(timerId);
        timerId = null;
      }
      if (toast.parentNode === container) {
        container.removeChild(toast);
      }
    }

    closeBtn.addEventListener('click', dismiss);

    toast.appendChild(textEl);
    toast.appendChild(closeBtn);
    container.appendChild(toast);

    timerId = window.setTimeout(dismiss, timeoutMs);
  }

  /* ------------------------------------------------------------------------
     Accessible Modal Helpers (Focus Trap + Escape + Focus Restore)
     ------------------------------------------------------------------------ */
  function getFocusableElements(container) {
    return Array.prototype.slice.call(
      container.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
      )
    );
  }

  function openModal(modalEl, triggerEl) {
    if (!modalEl) {
      return;
    }

    activeModalTrigger = triggerEl || document.activeElement;
    modalEl.classList.add('is-open');
    modalEl.setAttribute('aria-hidden', 'false');

    var focusables = getFocusableElements(modalEl);
    if (focusables.length > 0) {
      focusables[0].focus();
    }
  }

  function closeModal(modalEl) {
    if (!modalEl || !modalEl.classList.contains('is-open')) {
      return;
    }

    modalEl.classList.remove('is-open');
    modalEl.setAttribute('aria-hidden', 'true');

    if (activeModalTrigger && typeof activeModalTrigger.focus === 'function') {
      activeModalTrigger.focus();
    }
    activeModalTrigger = null;
  }

  /* ------------------------------------------------------------------------
     Navbar Mobile Menu, User Dropdown & Logout
     ------------------------------------------------------------------------ */
  function initLayout() {
    var navToggle = document.getElementById('navbar-toggle');
    var navMenu = document.getElementById('navbar-menu');
    var userMenu = document.getElementById('user-menu');
    var userMenuToggle = document.getElementById('user-menu-toggle');
    var logoutBtn = document.getElementById('btn-logout');

    function closeMobileMenu(restoreFocus) {
      if (!navMenu || !navToggle || !navMenu.classList.contains('is-open')) {
        return;
      }
      navMenu.classList.remove('is-open');
      navToggle.setAttribute('aria-expanded', 'false');
      if (restoreFocus) {
        navToggle.focus();
      }
    }

    function closeUserMenu(restoreFocus) {
      if (!userMenu || !userMenuToggle || !userMenu.classList.contains('is-open')) {
        return;
      }
      userMenu.classList.remove('is-open');
      userMenuToggle.setAttribute('aria-expanded', 'false');
      if (restoreFocus) {
        userMenuToggle.focus();
      }
    }

    if (navToggle && navMenu) {
      navToggle.addEventListener('click', function () {
        var willOpen = !navMenu.classList.contains('is-open');
        navMenu.classList.toggle('is-open', willOpen);
        navToggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      });
    }

    if (userMenu && userMenuToggle) {
      userMenuToggle.addEventListener('click', function (event) {
        event.stopPropagation();
        var willOpen = !userMenu.classList.contains('is-open');
        userMenu.classList.toggle('is-open', willOpen);
        userMenuToggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      });
    }

    // Close menus when clicking outside
    document.addEventListener('click', function (event) {
      var target = event.target;

      if (userMenu && userMenu.classList.contains('is-open') && !userMenu.contains(target)) {
        closeUserMenu(false);
      }

      if (
        navMenu &&
        navToggle &&
        navMenu.classList.contains('is-open') &&
        !navMenu.contains(target) &&
        !navToggle.contains(target)
      ) {
        closeMobileMenu(false);
      }

      // Close modal when clicking backdrop or .modal__close button
      if (target && target.classList && target.classList.contains('modal__backdrop')) {
        closeModal(target.closest('.modal'));
      } else if (target && typeof target.closest === 'function') {
        var closeTrigger = target.closest('.modal__close, [data-modal-close]');
        if (closeTrigger) {
          closeModal(closeTrigger.closest('.modal'));
        }
      }
    });

    // Global Escape handler & modal Tab focus trap
    document.addEventListener('keydown', function (event) {
      var openModalEl = document.querySelector('.modal.is-open');

      if (event.key === 'Escape') {
        if (openModalEl) {
          closeModal(openModalEl);
          return;
        }
        if (userMenu && userMenu.classList.contains('is-open')) {
          closeUserMenu(true);
          return;
        }
        if (navMenu && navMenu.classList.contains('is-open')) {
          closeMobileMenu(true);
        }
        return;
      }

      if (event.key === 'Tab' && openModalEl) {
        var focusables = getFocusableElements(openModalEl);
        if (focusables.length === 0) {
          return;
        }
        var first = focusables[0];
        var last = focusables[focusables.length - 1];

        if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      }
    });

    // Logout action (POST /api/auth/logout.php with automatic CSRF header)
    if (logoutBtn && window.AppAPI) {
      logoutBtn.addEventListener('click', async function () {
        logoutBtn.disabled = true;
        try {
          await window.AppAPI.post('api/auth/logout.php', {}, { redirectOn401: false });
          var homeUrl = window.AppAPI.getPublicBaseUrl() + '/index.php';
          window.location.assign(homeUrl);
        } catch (err) {
          logoutBtn.disabled = false;
          showToast(
            err && err.message ? err.message : 'No se pudo cerrar la sesión. Intenta nuevamente.',
            'danger'
          );
        }
      });
    }
  }

  document.addEventListener('DOMContentLoaded', initLayout);

  window.AppUI = {
    showToast: showToast,
    openModal: openModal,
    closeModal: closeModal,
  };
})(window, document);
