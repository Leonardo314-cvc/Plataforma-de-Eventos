/**
 * Carrusel de eventos destacados en public/index.php.
 *
 * - Carga los próximos eventos publicados desde api/events/list.php.
 * - Avanza solo cada AUTOPLAY_MS; se pausa al pasar el mouse, al enfocar con
 *   teclado, cuando la pestaña no está visible o con el botón de pausa.
 * - Botones anterior/siguiente, puntos de navegación, flechas del teclado y
 *   deslizamiento táctil.
 * - Si el usuario prefiere menos movimiento (prefers-reduced-motion) empieza en pausa.
 * - Todo el contenido dinámico se escribe con textContent (sin innerHTML).
 */
(function (window, document) {
  'use strict';

  var AUTOPLAY_MS = 4500;
  var MAX_EVENTS = 8;
  var SWIPE_THRESHOLD_PX = 50;

  var MODALITY_LABELS = {
    in_person: 'Presencial',
    online: 'Online',
    hybrid: 'Híbrido',
  };

  var els = {};
  var slides = [];
  var dots = [];
  var index = 0;
  var maxIndex = 0;
  var timerId = null;
  var userPaused = false;
  var hoverPaused = false;
  var resizeTimerId = null;

  function publicUrl(path) {
    var base = window.AppAPI && typeof window.AppAPI.getPublicBaseUrl === 'function'
      ? window.AppAPI.getPublicBaseUrl()
      : '/public';
    return (base ? base + '/' : '/') + String(path || '').replace(/^\/+/, '');
  }

  function formatDate(value) {
    if (window.EventCard && typeof window.EventCard.formatEventDate === 'function') {
      return window.EventCard.formatEventDate(value);
    }
    return String(value || '');
  }

  function formatPrice(value) {
    if (window.EventCard && typeof window.EventCard.formatEventPrice === 'function') {
      return window.EventCard.formatEventPrice(value);
    }
    var num = parseFloat(value);
    return isNaN(num) || num <= 0 ? 'Gratis' : 'S/ ' + num.toFixed(2);
  }

  function formatPlace(event) {
    if (event.modality === 'online') {
      return 'Online';
    }
    var city = event.city ? String(event.city).trim() : '';
    if (event.modality === 'hybrid') {
      return city ? city + ' + Online' : 'Híbrido';
    }
    return city || 'Presencial';
  }

  function createEl(tag, className, text) {
    var el = document.createElement(tag);
    if (className) {
      el.className = className;
    }
    if (text !== undefined && text !== null) {
      el.textContent = String(text);
    }
    return el;
  }

  function buildSlide(event, position, total) {
    var li = createEl('li', 'featured-slide');
    li.setAttribute('role', 'group');
    li.setAttribute('aria-roledescription', 'diapositiva');
    li.setAttribute('aria-label', (position + 1) + ' de ' + total);

    var link = createEl('a', 'featured-slide__link');
    link.href = publicUrl('event.php?id=' + encodeURIComponent(String(event.id)));
    link.draggable = false;

    var defaultCover = publicUrl('assets/img/events/default.jpg');
    var img = createEl('img', 'featured-slide__img');
    img.src = event.cover_url ? publicUrl(event.cover_url) : defaultCover;
    img.alt = '';
    img.loading = position < 3 ? 'eager' : 'lazy';
    img.draggable = false;
    img.addEventListener('error', function () {
      if (img.dataset.fallbackApplied !== '1') {
        img.dataset.fallbackApplied = '1';
        img.src = defaultCover;
      }
    });
    link.appendChild(img);

    var overlay = createEl('div', 'featured-slide__overlay');

    var badges = createEl('div', 'featured-slide__badges');
    if (event.category && event.category.name) {
      badges.appendChild(createEl('span', 'featured-slide__badge', event.category.name));
    }
    badges.appendChild(
      createEl('span', 'featured-slide__badge featured-slide__badge--soft', MODALITY_LABELS[event.modality] || 'Presencial')
    );
    overlay.appendChild(badges);

    overlay.appendChild(createEl('h3', 'featured-slide__title', event.title || 'Evento sin título'));

    var meta = createEl('p', 'featured-slide__meta');
    meta.appendChild(createEl('span', null, formatDate(event.start_datetime)));
    meta.appendChild(createEl('span', 'featured-slide__dot-sep', '•'));
    meta.appendChild(createEl('span', null, formatPlace(event)));
    overlay.appendChild(meta);

    var footer = createEl('div', 'featured-slide__footer');
    var price = formatPrice(event.price);
    footer.appendChild(
      createEl('span', 'featured-slide__price' + (price === 'Gratis' ? ' featured-slide__price--free' : ''), price)
    );
    footer.appendChild(createEl('span', 'featured-slide__cta', 'Ver evento →'));
    overlay.appendChild(footer);

    link.appendChild(overlay);
    li.appendChild(link);
    return li;
  }

  /* ---------------- Posición y navegación ---------------- */

  function slidesPerView() {
    if (!slides.length) {
      return 1;
    }
    var viewportWidth = els.viewport.clientWidth;
    var slideWidth = slides[0].getBoundingClientRect().width;
    if (!slideWidth) {
      return 1;
    }
    return Math.max(1, Math.round(viewportWidth / slideWidth));
  }

  function buildDots() {
    els.dots.textContent = '';
    dots = [];
    for (var i = 0; i <= maxIndex; i += 1) {
      var dot = createEl('button', 'featured-carousel__dot');
      dot.type = 'button';
      dot.setAttribute('aria-label', 'Ir al evento ' + (i + 1));
      dot.addEventListener('click', goTo.bind(null, i, true));
      els.dots.appendChild(dot);
      dots.push(dot);
    }
    els.dots.classList.toggle('is-hidden', dots.length <= 1);
  }

  function render() {
    var target = slides[index];
    var offset = target ? target.offsetLeft : 0;
    els.track.style.transform = 'translate3d(' + -offset + 'px, 0, 0)';

    var perView = slidesPerView();
    slides.forEach(function (slide, i) {
      var visible = i >= index && i < index + perView;
      // Los eventos fuera de la vista no reciben foco ni se leen por lector de pantalla
      slide.inert = !visible;
      slide.setAttribute('aria-hidden', visible ? 'false' : 'true');
    });

    dots.forEach(function (dot, i) {
      var active = i === index;
      dot.classList.toggle('is-active', active);
      if (active) {
        dot.setAttribute('aria-current', 'true');
      } else {
        dot.removeAttribute('aria-current');
      }
    });
  }

  function recalc() {
    var perView = slidesPerView();
    var previousMax = maxIndex;
    maxIndex = Math.max(0, slides.length - perView);
    if (index > maxIndex) {
      index = maxIndex;
    }
    if (previousMax !== maxIndex || dots.length === 0) {
      buildDots();
    }
    var canMove = maxIndex > 0;
    els.prev.disabled = !canMove;
    els.next.disabled = !canMove;
    els.pause.disabled = !canMove;
    render();
  }

  function goTo(newIndex, fromUser) {
    if (maxIndex <= 0) {
      return;
    }
    if (newIndex > maxIndex) {
      newIndex = 0;
    } else if (newIndex < 0) {
      newIndex = maxIndex;
    }
    index = newIndex;
    render();
    if (fromUser) {
      restartAutoplay();
    }
  }

  function next(fromUser) {
    goTo(index + 1, fromUser);
  }

  function prev(fromUser) {
    goTo(index - 1, fromUser);
  }

  /* ---------------- Reproducción automática ---------------- */

  function stopAutoplay() {
    if (timerId !== null) {
      window.clearTimeout(timerId);
      timerId = null;
    }
  }

  function scheduleNext() {
    stopAutoplay();
    if (userPaused || hoverPaused || document.hidden || maxIndex <= 0) {
      return;
    }
    timerId = window.setTimeout(function () {
      next(false);
      scheduleNext();
    }, AUTOPLAY_MS);
  }

  function restartAutoplay() {
    scheduleNext();
  }

  function setUserPaused(paused) {
    userPaused = paused;
    els.root.classList.toggle('is-paused', paused);
    els.pause.setAttribute('aria-pressed', paused ? 'true' : 'false');
    els.pause.setAttribute('aria-label', paused ? 'Reanudar carrusel' : 'Pausar carrusel');
    scheduleNext();
  }

  /* ---------------- Eventos de usuario ---------------- */

  function bindInteractions() {
    els.prev.addEventListener('click', function () {
      prev(true);
    });
    els.next.addEventListener('click', function () {
      next(true);
    });
    els.pause.addEventListener('click', function () {
      setUserPaused(!userPaused);
    });

    els.root.addEventListener('mouseenter', function () {
      hoverPaused = true;
      stopAutoplay();
    });
    els.root.addEventListener('mouseleave', function () {
      hoverPaused = false;
      scheduleNext();
    });
    els.root.addEventListener('focusin', function () {
      hoverPaused = true;
      stopAutoplay();
    });
    els.root.addEventListener('focusout', function (evt) {
      if (!els.root.contains(evt.relatedTarget)) {
        hoverPaused = false;
        scheduleNext();
      }
    });

    els.viewport.addEventListener('keydown', function (evt) {
      if (evt.key === 'ArrowRight') {
        evt.preventDefault();
        next(true);
      } else if (evt.key === 'ArrowLeft') {
        evt.preventDefault();
        prev(true);
      }
    });

    // Deslizamiento táctil / con mouse
    var startX = null;
    var swiped = false;
    els.viewport.addEventListener('pointerdown', function (evt) {
      startX = evt.clientX;
      swiped = false;
    });
    els.viewport.addEventListener('pointerup', function (evt) {
      if (startX === null) {
        return;
      }
      var delta = evt.clientX - startX;
      startX = null;
      if (Math.abs(delta) >= SWIPE_THRESHOLD_PX) {
        swiped = true;
        if (delta < 0) {
          next(true);
        } else {
          prev(true);
        }
      }
    });
    els.viewport.addEventListener('pointercancel', function () {
      startX = null;
    });
    // Evita abrir el evento cuando el gesto fue un deslizamiento
    els.viewport.addEventListener(
      'click',
      function (evt) {
        if (swiped) {
          evt.preventDefault();
          swiped = false;
        }
      },
      true
    );

    window.addEventListener('resize', function () {
      window.clearTimeout(resizeTimerId);
      resizeTimerId = window.setTimeout(recalc, 150);
    });

    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        stopAutoplay();
      } else {
        scheduleNext();
      }
    });

    window.addEventListener('pagehide', stopAutoplay);
  }

  /* ---------------- Carga de datos ---------------- */

  async function loadFeatured() {
    if (!window.AppAPI || typeof window.AppAPI.get !== 'function') {
      return;
    }

    var data;
    try {
      data = await window.AppAPI.get(
        'api/events/list.php',
        { sort: 'soonest', include_past: '0', page: 1, per_page: MAX_EVENTS },
        { redirectOn401: false }
      );
    } catch (err) {
      // Si falla, el carrusel simplemente no se muestra; el catálogo sigue funcionando.
      return;
    }

    var items = data && Array.isArray(data.items) ? data.items : [];
    if (items.length === 0) {
      return;
    }

    var fragment = document.createDocumentFragment();
    items.forEach(function (item, i) {
      fragment.appendChild(buildSlide(item, i, items.length));
    });
    els.track.appendChild(fragment);
    slides = Array.prototype.slice.call(els.track.children);

    els.root.classList.remove('is-hidden');
    recalc();

    var prefersReducedMotion = window.matchMedia
      && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    setUserPaused(Boolean(prefersReducedMotion));
  }

  function init() {
    els.root = document.getElementById('featured-carousel');
    if (!els.root) {
      return;
    }
    els.viewport = document.getElementById('featured-viewport');
    els.track = document.getElementById('featured-track');
    els.dots = document.getElementById('featured-dots');
    els.prev = document.getElementById('featured-prev');
    els.next = document.getElementById('featured-next');
    els.pause = document.getElementById('featured-pause');
    els.viewport.tabIndex = 0;
    els.viewport.setAttribute('aria-label', 'Eventos destacados. Usa las flechas izquierda y derecha para navegar.');

    bindInteractions();
    loadFeatured();
  }

  document.addEventListener('DOMContentLoaded', init);
})(window, document);
