/**
 * Centralized fetch wrapper for the Events Platform JSON API.
 * Source of truth: docs/02-arquitectura.md §1.2, §3.2 & docs/04-api.md §1.1–1.5
 *
 * Exposes window.AppAPI and window.apiRequest.
 * Zero external libraries, zero localStorage/sessionStorage for CSRF tokens.
 */
(function (window, document) {
  'use strict';

  function readMetaContent(name, fallback) {
    var el = document.querySelector('meta[name="' + name + '"]');
    if (!el) {
      return fallback;
    }
    var value = el.getAttribute('content');
    return value !== null ? value.trim() : fallback;
  }

  var appBase = readMetaContent('app-base', readMetaContent('api-base', ''));
  var publicBase = readMetaContent('public-base', appBase ? appBase + '/public' : '/public');
  var csrfToken = readMetaContent('csrf-token', '');

  /**
   * Normalized API error thrown whenever success !== true or a network failure occurs.
   */
  function ApiError(message, code, status, details) {
    this.name = 'ApiError';
    this.message = message || 'Ocurrió un error inesperado.';
    this.code = code || 'INTERNAL_ERROR';
    this.status = typeof status === 'number' ? status : 0;
    this.details = details || null;
  }
  ApiError.prototype = Object.create(Error.prototype);
  ApiError.prototype.constructor = ApiError;

  function getBaseUrl() {
    return appBase;
  }

  function getPublicBaseUrl() {
    return publicBase;
  }

  function getCsrfToken() {
    return csrfToken;
  }

  function setCsrfToken(newToken) {
    if (typeof newToken === 'string' && newToken.length > 0) {
      csrfToken = newToken;
      var meta = document.querySelector('meta[name="csrf-token"]');
      if (meta) {
        meta.setAttribute('content', newToken);
      }
    }
  }

  /**
   * Resolve an API or app relative path against <meta name="app-base">.
   */
  function buildUrl(endpoint, params) {
    var url;
    if (/^https?:\/\//i.test(endpoint)) {
      url = endpoint;
    } else if (endpoint.charAt(0) === '/') {
      url = appBase + endpoint;
    } else {
      url = appBase + '/' + endpoint;
    }

    if (params && typeof params === 'object') {
      var search = new URLSearchParams();
      Object.keys(params).forEach(function (key) {
        var val = params[key];
        if (val !== undefined && val !== null && val !== '') {
          search.append(key, String(val));
        }
      });
      var qs = search.toString();
      if (qs) {
        url += (url.indexOf('?') === -1 ? '?' : '&') + qs;
      }
    }

    return url;
  }

  /**
   * Redirect to public/login.php?next=<current_page> on 401 UNAUTHENTICATED.
   */
  function redirectToLogin() {
    var pathname = window.location.pathname || '';
    var currentFile = pathname.substring(pathname.lastIndexOf('/') + 1) || 'index.php';
    if (currentFile === 'login.php') {
      return;
    }

    var nextTarget = currentFile + (window.location.search || '');
    var loginPath = (publicBase ? publicBase : '') + '/login.php?next=' + encodeURIComponent(nextTarget);
    window.location.assign(loginPath);
  }

  /**
   * Escape HTML special characters for safe interpolation when textContent cannot be used.
   */
  function escapeHtml(value) {
    if (value === null || value === undefined) {
      return '';
    }
    return String(value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  /**
   * Execute a JSON API request and return payload.data or throw ApiError.
   *
   * @param {string} endpoint Relative path such as 'api/events/gallery.php'
   * @param {object} [options]
   * @param {string} [options.method='GET']
   * @param {object} [options.params] Query string parameters
   * @param {object|string} [options.body] JSON body for POST requests
   * @param {AbortSignal} [options.signal] Optional AbortController signal
   * @param {boolean} [options.redirectOn401=true] Redirect to login.php on 401 UNAUTHENTICATED
   */
  async function request(endpoint, options) {
    var opts = options || {};
    var method = (opts.method || 'GET').toUpperCase();
    var redirectOn401 = opts.redirectOn401 !== false;
    var url = buildUrl(endpoint, opts.params);

    var headers = {
      Accept: 'application/json',
    };

    var fetchOptions = {
      method: method,
      credentials: 'same-origin',
      headers: headers,
    };

    if (opts.signal) {
      fetchOptions.signal = opts.signal;
    }

    if (method === 'POST') {
      headers['Content-Type'] = 'application/json; charset=utf-8';
      if (csrfToken) {
        headers['X-CSRF-Token'] = csrfToken;
      }
      if (opts.body !== undefined) {
        fetchOptions.body = typeof opts.body === 'string' ? opts.body : JSON.stringify(opts.body);
      } else {
        fetchOptions.body = '{}';
      }
    }

    var response;
    try {
      response = await window.fetch(url, fetchOptions);
    } catch (networkErr) {
      if (networkErr && networkErr.name === 'AbortError') {
        throw networkErr;
      }
      throw new ApiError(
        'No se pudo conectar con el servidor local. Verifica tu conexión.',
        'NETWORK_ERROR',
        0,
        null
      );
    }

    var payload = null;
    try {
      payload = await response.json();
    } catch (parseErr) {
      throw new ApiError(
        'La respuesta del servidor no tiene un formato JSON válido.',
        'INVALID_RESPONSE',
        response.status,
        null
      );
    }

    if (!response.ok || !payload || payload.success !== true) {
      var errObj = payload && payload.error ? payload.error : {};
      var code = errObj.code || 'INTERNAL_ERROR';
      var message = errObj.message || 'Ocurrió un error al procesar tu solicitud.';
      var details = errObj.details || null;

      if (response.status === 401 && code === 'UNAUTHENTICATED' && redirectOn401) {
        redirectToLogin();
      }

      throw new ApiError(message, code, response.status, details);
    }

    // Keep in-memory CSRF token in sync if an auth endpoint returns a fresh one
    if (payload.data && typeof payload.data.csrf_token === 'string') {
      setCsrfToken(payload.data.csrf_token);
    }

    return payload.data;
  }

  function get(endpoint, params, options) {
    var opts = Object.assign({}, options || {}, { method: 'GET', params: params });
    return request(endpoint, opts);
  }

  function post(endpoint, body, options) {
    var opts = Object.assign({}, options || {}, { method: 'POST', body: body });
    return request(endpoint, opts);
  }

  window.AppAPI = {
    request: request,
    get: get,
    post: post,
    getBaseUrl: getBaseUrl,
    getPublicBaseUrl: getPublicBaseUrl,
    buildUrl: buildUrl,
    getCsrfToken: getCsrfToken,
    setCsrfToken: setCsrfToken,
    escapeHtml: escapeHtml,
    ApiError: ApiError,
  };

  window.apiRequest = request;
})(window, document);
