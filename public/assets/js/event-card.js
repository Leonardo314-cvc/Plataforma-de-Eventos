/**
 * Shared Event Card component (Slice A1 — reusable by Dev B in my-favorites.php).
 * Source of truth: docs/03-diseno.md §7.2, §7.3, §9.2, §9.4
 *
 * Exposes window.renderEventCard(event, options) -> HTMLElement
 */
(function (window, document) {
  'use strict';

  var MONTHS_ES = [
    'ene', 'feb', 'mar', 'abr', 'may', 'jun',
    'jul', 'ago', 'sep', 'oct', 'nov', 'dic',
  ];

  var MODALITY_META = {
    in_person: { label: 'Presencial', badgeClass: 'badge--neutral' },
    online: { label: 'Online', badgeClass: 'badge--info' },
    hybrid: { label: 'Híbrido', badgeClass: 'badge--hybrid' },
  };

  function getPublicBase() {
    if (window.AppAPI && typeof window.AppAPI.getPublicBaseUrl === 'function') {
      return window.AppAPI.getPublicBaseUrl();
    }
    return '/public';
  }

  function resolvePublicAsset(relativePath) {
    var base = getPublicBase();
    var clean = String(relativePath || '').replace(/^\/+/, '');
    return (base ? base + '/' : '/') + clean;
  }

  /**
   * Format 'YYYY-MM-DD HH:MM:SS' as '20 dic 2026 · 20:00' (docs/03-diseno.md §9.4).
   */
  function formatEventDate(datetimeStr) {
    if (typeof datetimeStr !== 'string') {
      return '';
    }
    var match = datetimeStr.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
    if (!match) {
      return datetimeStr;
    }
    var year = match[1];
    var monthIdx = parseInt(match[2], 10) - 1;
    var day = parseInt(match[3], 10);
    var hour = match[4];
    var minute = match[5];
    var monthName = MONTHS_ES[monthIdx] || match[2];
    return day + ' ' + monthName + ' ' + year + ' · ' + hour + ':' + minute;
  }

  /**
   * Format PEN price as 'Gratis' or 'S/ 45.00' / 'S/ 1,250.50' (docs/03-diseno.md §9.4).
   */
  function formatEventPrice(priceValue) {
    var num = parseFloat(priceValue);
    if (isNaN(num) || num <= 0) {
      return 'Gratis';
    }
    var fixed = num.toFixed(2);
    var parts = fixed.split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return 'S/ ' + parts.join('.');
  }

  function formatLocationSummary(event) {
    var modality = event.modality || 'in_person';
    var city = event.city ? String(event.city).trim() : '';
    if (modality === 'online') {
      return 'Online';
    }
    if (modality === 'hybrid') {
      return city ? city + ' + Online' : 'Híbrido';
    }
    return city || (event.location_address ? String(event.location_address).trim() : 'Presencial');
  }

  function createHeartSvg(isFilled) {
    var svgNS = 'http://www.w3.org/2000/svg';
    var svg = document.createElementNS(svgNS, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('width', '20');
    svg.setAttribute('height', '20');
    svg.setAttribute('fill', isFilled ? 'currentColor' : 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');

    var path = document.createElementNS(svgNS, 'path');
    path.setAttribute(
      'd',
      'M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z'
    );
    svg.appendChild(path);
    return svg;
  }

  function createBadge(text, modifierClass) {
    var span = document.createElement('span');
    span.className = 'badge ' + modifierClass;
    span.textContent = text;
    return span;
  }

  function updateFavoriteButtonVisual(btn, isFav) {
    btn.classList.toggle('is-active', isFav);
    btn.setAttribute('aria-pressed', isFav ? 'true' : 'false');
    btn.setAttribute('aria-label', isFav ? 'Quitar de favoritos' : 'Guardar en favoritos');
    btn.textContent = '';
    btn.appendChild(createHeartSvg(isFav));
  }

  /**
   * Render an event card DOM element.
   *
   * @param {object} event Event payload item from events/list.php or favorites/list.php
   * @param {object} [options]
   * @param {boolean} [options.showFavoriteButton=true]
   * @param {function} [options.onFavoriteToggle] Callback(event, buttonEl, setFavoriteState)
   * @returns {HTMLElement}
   */
  function renderEventCard(event, options) {
    var opts = options || {};
    var showFavorite = opts.showFavoriteButton !== false;
    var detailUrl = resolvePublicAsset('event.php?id=' + encodeURIComponent(String(event.id)));
    var defaultCoverUrl = resolvePublicAsset('assets/img/events/default.jpg');
    var coverUrl = event.cover_url
      ? resolvePublicAsset(event.cover_url)
      : defaultCoverUrl;

    var article = document.createElement('article');
    article.className = 'event-card';
    article.dataset.eventId = String(event.id);

    // Media wrapper (image link + independent favorite button)
    var media = document.createElement('div');
    media.className = 'event-card__media';

    var imageLink = document.createElement('a');
    imageLink.className = 'event-card__media-link';
    imageLink.href = detailUrl;
    imageLink.setAttribute('tabindex', '-1');
    imageLink.setAttribute('aria-hidden', 'true');

    var img = document.createElement('img');
    img.className = 'event-card__img';
    img.src = coverUrl;
    img.alt = event.title ? String(event.title) : 'Portada del evento';
    img.loading = 'lazy';
    img.addEventListener('error', function () {
      if (img.dataset.fallbackApplied === '1') {
        return;
      }
      img.dataset.fallbackApplied = '1';
      img.src = defaultCoverUrl;
    });

    imageLink.appendChild(img);
    media.appendChild(imageLink);

    if (showFavorite) {
      var favBtn = document.createElement('button');
      favBtn.type = 'button';
      favBtn.className = 'event-card__favorite';
      var isFav = Boolean(event.is_favorite);
      updateFavoriteButtonVisual(favBtn, isFav);

      favBtn.addEventListener('click', function () {
        if (typeof opts.onFavoriteToggle === 'function') {
          opts.onFavoriteToggle(event, favBtn, function (nextState) {
            event.is_favorite = Boolean(nextState);
            updateFavoriteButtonVisual(favBtn, event.is_favorite);
          });
        }
      });

      media.appendChild(favBtn);
    }

    article.appendChild(media);

    // Card body
    var body = document.createElement('div');
    body.className = 'event-card__body';

    // Badges row: Category + Modality (+ Finalizado if past)
    var badges = document.createElement('div');
    badges.className = 'event-card__badges';

    var categoryName =
      event.category && event.category.name
        ? String(event.category.name)
        : event.category_name
          ? String(event.category_name)
          : '';
    if (categoryName) {
      badges.appendChild(createBadge(categoryName, 'badge--primary'));
    }

    var modalityInfo = MODALITY_META[event.modality] || MODALITY_META.in_person;
    badges.appendChild(createBadge(modalityInfo.label, modalityInfo.badgeClass));

    if (event.is_past) {
      badges.appendChild(createBadge('Finalizado', 'badge--neutral'));
    }

    body.appendChild(badges);

    // Title
    var titleEl = document.createElement('h3');
    titleEl.className = 'event-card__title';
    var titleLink = document.createElement('a');
    titleLink.className = 'event-card__title-link';
    titleLink.href = detailUrl;
    titleLink.textContent = event.title ? String(event.title) : 'Evento sin título';
    titleEl.appendChild(titleLink);
    body.appendChild(titleEl);

    // Meta: Date & Location
    var meta = document.createElement('div');
    meta.className = 'event-card__meta';

    var dateLine = document.createElement('p');
    dateLine.className = 'event-card__meta-item';
    dateLine.textContent = formatEventDate(event.start_datetime);
    meta.appendChild(dateLine);

    var locLine = document.createElement('p');
    locLine.className = 'event-card__meta-item';
    locLine.textContent = formatLocationSummary(event);
    meta.appendChild(locLine);

    body.appendChild(meta);

    // Footer: Price + Spots availability
    var footer = document.createElement('div');
    footer.className = 'event-card__footer';

    var priceEl = document.createElement('span');
    var formattedPrice = formatEventPrice(event.price);
    priceEl.className =
      formattedPrice === 'Gratis'
        ? 'event-card__price event-card__price--free'
        : 'event-card__price text-mono';
    priceEl.textContent = formattedPrice;
    footer.appendChild(priceEl);

    var spotsWrap = document.createElement('div');
    spotsWrap.className = 'event-card__spots';
    var spots = typeof event.available_spots === 'number' ? event.available_spots : 0;

    if (spots <= 0) {
      spotsWrap.appendChild(createBadge('Agotado', 'badge--danger'));
    } else if (spots <= 5) {
      spotsWrap.appendChild(createBadge('Últimos cupos (' + spots + ')', 'badge--accent'));
    } else {
      var spotsText = document.createElement('span');
      spotsText.className = 'event-card__spots-text';
      spotsText.textContent = spots + (spots === 1 ? ' cupo' : ' cupos');
      spotsWrap.appendChild(spotsText);
    }

    footer.appendChild(spotsWrap);
    body.appendChild(footer);
    article.appendChild(body);

    return article;
  }

  window.renderEventCard = renderEventCard;
  window.EventCard = {
    renderEventCard: renderEventCard,
    formatEventDate: formatEventDate,
    formatEventPrice: formatEventPrice,
  };
})(window, document);
