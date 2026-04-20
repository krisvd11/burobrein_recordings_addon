(function () {
  const config = window.breinRecordingsConfig || {};
  if (!config.enabled || !config.ajaxUrl || !config.nonce) return;

  const currentPath = `${window.location.pathname}${window.location.search || ''}`;
  const pageTitle = (document.title || '').trim();
  const nowMs = () => Date.now();

  const sendEvent = (payload) => {
    try {
      const body = new URLSearchParams();
      body.append('action', 'brein_track_recording_event');
      body.append('nonce', config.nonce);
      Object.entries(payload).forEach(([key, value]) => {
        if (typeof value === 'string' && value !== '') {
          body.append(key, value);
        }
      });

      fetch(config.ajaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
        body: body.toString(),
        keepalive: true,
      }).catch(() => {});
    } catch (error) {
      // Silent fail; recordings are additive only.
    }
  };

  const getClickTarget = (node) => {
    if (!(node instanceof Element)) return null;
    return node.closest('a, button, [role="button"], input[type="submit"], input[type="button"]');
  };

  const getSelector = (element) => {
    if (!(element instanceof Element)) return '';
    if (element.id) return `#${element.id}`;

    const parts = [];
    let current = element;

    while (current instanceof Element && parts.length < 5) {
      let part = current.tagName.toLowerCase();
      const className = typeof current.className === 'string'
        ? current.className.trim().split(/\s+/).filter(Boolean).slice(0, 2).join('.')
        : '';

      if (className) {
        part += `.${className}`;
      } else if (current.parentElement) {
        const siblings = Array.from(current.parentElement.children).filter((child) => child.tagName === current.tagName);
        if (siblings.length > 1) {
          part += `:nth-of-type(${siblings.indexOf(current) + 1})`;
        }
      }

      parts.unshift(part);
      current = current.parentElement;
    }

    return parts.join(' > ');
  };

  const getElementLabel = (element) => {
    if (!element) return '';

    const aria = (element.getAttribute('aria-label') || '').trim();
    if (aria) return aria;

    const text = (element.textContent || '').replace(/\s+/g, ' ').trim();
    if (text) return text.slice(0, 120);

    const id = (element.getAttribute('id') || '').trim();
    if (id) return `#${id}`;

    const className = typeof element.className === 'string' ? element.className.trim().split(/\s+/).filter(Boolean)[0] : '';
    if (className) return `.${className}`;

    return (element.tagName || '').toLowerCase();
  };

  document.addEventListener('click', (event) => {
    if (event.target instanceof Element && event.target.closest('.brein-cookie-popup')) {
      return;
    }

    const target = getClickTarget(event.target);
    if (!target) return;

    sendEvent({
      event_type: 'click',
      path: currentPath,
      page_title: pageTitle,
      element_label: getElementLabel(target),
      element_href: target instanceof HTMLAnchorElement ? target.href : '',
      timestamp_ms: String(nowMs()),
      selector: getSelector(target),
      viewport_width: String(window.innerWidth || 0),
      viewport_height: String(window.innerHeight || 0),
      x: String(event.clientX || 0),
      y: String(event.clientY || 0),
      referrer: document.referrer || '',
    });
  }, { passive: true });

  let scrollTimer = null;
  let lastScrollSentAt = 0;
  const sendScroll = () => {
    lastScrollSentAt = nowMs();
    sendEvent({
      event_type: 'scroll',
      path: currentPath,
      page_title: pageTitle,
      timestamp_ms: String(lastScrollSentAt),
      scroll_y: String(Math.max(0, Math.round(window.scrollY || window.pageYOffset || 0))),
      viewport_width: String(window.innerWidth || 0),
      viewport_height: String(window.innerHeight || 0),
      referrer: document.referrer || '',
    });
  };

  window.addEventListener('scroll', () => {
    const time = nowMs();
    if ((time - lastScrollSentAt) >= 180) {
      sendScroll();
    }

    if (scrollTimer) {
      window.clearTimeout(scrollTimer);
    }

    scrollTimer = window.setTimeout(() => {
      sendScroll();
    }, 220);
  }, { passive: true });

  window.addEventListener('pagehide', () => {
    sendScroll();
  });

  let lastMoveSentAt = 0;
  document.addEventListener('mousemove', (event) => {
    const time = nowMs();
    if ((time - lastMoveSentAt) < 120) {
      return;
    }

    lastMoveSentAt = time;
    sendEvent({
      event_type: 'mousemove',
      path: currentPath,
      page_title: pageTitle,
      timestamp_ms: String(time),
      viewport_width: String(window.innerWidth || 0),
      viewport_height: String(window.innerHeight || 0),
      x: String(event.clientX || 0),
      y: String(event.clientY || 0),
      referrer: document.referrer || '',
    });
  }, { passive: true });
})();
