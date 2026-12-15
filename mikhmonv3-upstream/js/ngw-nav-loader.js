/* ==========================================================================
   NextGan WiFi Solution — Global Navigation Loader & Double-Click Guard
   Works automatically across all 4 UIs (Classic, Modern, Nova Command, Aurora)
   ========================================================================== */
(function () {
  'use strict';

  if (window.__ngwNavLoaderInit) return;
  window.__ngwNavLoaderInit = true;

  var navPending = false;
  var overlayEl = null;
  var titleEl = null;
  var subEl = null;
  var dismissBtn = null;
  var slowTimer = null;
  var safetyTimer = null;
  var lockedEls = [];

  var DOWNLOAD_URL_RE = /(?:export_package|export-users|export_users|export_csv|export=|download_action|download=|backup_download|get_backup|voucher\/print|print\.php|print=|report\/export|\.(?:zip|csv|rsc|json|pdf|sql|txt|tar|gz))(?:[?&#]|$)/i;

  function isBn() {
    var b = document.body;
    return !!(b && b.getAttribute('data-ngw-lang') === 'bn');
  }

  function cleanLabel(raw) {
    if (!raw) return '';
    var s = String(raw).replace(/\s+/g, ' ').trim();
    if (!s || s.length < 2) return '';
    if (s.length > 36) s = s.slice(0, 35) + '…';
    return s;
  }

  function ensureOverlay() {
    if (overlayEl && overlayEl.parentNode) return overlayEl;
    if (!document.body) return null;

    var el = document.createElement('div');
    el.id = 'ngw-nav-loader';
    el.setAttribute('role', 'status');
    el.setAttribute('aria-live', 'polite');
    el.setAttribute('aria-hidden', 'true');
    el.innerHTML =
      '<div class="ngw-nl-top-bar"><div class="ngw-nl-top-fill"></div></div>' +
      '<div class="ngw-nl-card">' +
        '<div class="ngw-nl-orbit" aria-hidden="true">' +
          '<div class="ngw-nl-ring"></div>' +
          '<div class="ngw-nl-ring-inner"></div>' +
          '<div class="ngw-nl-core"></div>' +
        '</div>' +
        '<p class="ngw-nl-title" id="ngwNlTitle"></p>' +
        '<p class="ngw-nl-sub" id="ngwNlSub"></p>' +
        '<div class="ngw-nl-meter" aria-hidden="true"><div class="ngw-nl-meter-bar"></div></div>' +
        '<button type="button" class="ngw-nl-dismiss ngw-gl-raw" id="ngwNlDismiss"></button>' +
      '</div>';

    document.body.appendChild(el);
    overlayEl = el;
    titleEl = el.querySelector('#ngwNlTitle');
    subEl = el.querySelector('#ngwNlSub');
    dismissBtn = el.querySelector('#ngwNlDismiss');

    if (dismissBtn) {
      dismissBtn.addEventListener('click', function () {
        hideLoader();
      });
    }
    return overlayEl;
  }

  function clearTimers() {
    if (slowTimer) { clearTimeout(slowTimer); slowTimer = null; }
    if (safetyTimer) { clearTimeout(safetyTimer); safetyTimer = null; }
  }

  function unlockElements() {
    for (var i = 0; i < lockedEls.length; i++) {
      var item = lockedEls[i];
      if (item && item.classList) {
        item.classList.remove('ngw-click-locked');
        item.removeAttribute('aria-busy');
      }
    }
    lockedEls = [];
  }

  function lockElement(el) {
    if (!el || !el.classList) return;
    el.classList.add('ngw-click-locked');
    el.setAttribute('aria-busy', 'true');
    lockedEls.push(el);
  }

  function showLoader(titleText, subText, triggerEl) {
    var bn = isBn();
    var el = ensureOverlay();
    navPending = true;
    if (triggerEl) lockElement(triggerEl);

    if (!el) return;

    if (titleEl) {
      titleEl.textContent = titleText || (bn ? 'পেজ লোড হচ্ছে...' : 'Loading...');
    }
    if (subEl) {
      subEl.textContent = subText || (bn ? 'অনুগ্রহ করে একটু অপেক্ষা করুন...' : 'Please wait a moment...');
    }
    if (dismissBtn) {
      dismissBtn.textContent = bn ? 'বাতিল করুন' : 'Cancel';
      dismissBtn.classList.remove('is-visible');
    }

    el.setAttribute('aria-hidden', 'false');
    el.classList.add('is-active');

    clearTimers();
    slowTimer = setTimeout(function () {
      if (navPending && subEl) {
        subEl.textContent = bn
          ? 'রাউটার থেকে তথ্য আসছে, আরেকটু অপেক্ষা করুন...'
          : 'Waiting for router response...';
      }
      if (navPending && dismissBtn) {
        dismissBtn.classList.add('is-visible');
      }
    }, 6500);

    safetyTimer = setTimeout(function () {
      if (navPending) hideLoader();
    }, 22000);
  }

  function hideLoader() {
    navPending = false;
    clearTimers();
    unlockElements();
    if (overlayEl) {
      overlayEl.classList.remove('is-active');
      overlayEl.setAttribute('aria-hidden', 'true');
    }
    if (dismissBtn) {
      dismissBtn.classList.remove('is-visible');
    }
  }

  function isSamePageHashOnly(href) {
    try {
      var dest = new URL(href, window.location.href);
      var curr = window.location;
      if (dest.origin !== curr.origin) return false;
      return dest.pathname === curr.pathname && dest.search === curr.search && dest.hash !== '';
    } catch (e) {
      return false;
    }
  }

  function isExternalOrigin(href) {
    try {
      var dest = new URL(href, window.location.href);
      return dest.origin !== window.location.origin;
    } catch (e) {
      return false;
    }
  }

  function shouldTrackAnchor(a, ev) {
    if (!a || ev.defaultPrevented) return false;
    if (ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return false;
    if (a.hasAttribute('download') || a.getAttribute('data-no-loader') !== null) return false;
    if (a.closest && a.closest('[data-no-loader]')) return false;

    var target = (a.getAttribute('target') || '').trim().toLowerCase();
    if (target && target !== '_self') return false;

    var rawHref = (a.getAttribute('href') || '').trim();
    if (!rawHref || rawHref === '#' || rawHref.charAt(0) === '#') return false;
    if (/^(?:javascript|mailto|tel|blob|data):/i.test(rawHref)) return false;

    // Router Connect links already have NextGan's dedicated Connect HUD
    if (a.classList.contains('connect')) return false;
    var onclickAttr = a.getAttribute('onclick') || '';
    if (/\bconnect\s*\(/i.test(onclickAttr)) return false;

    // Never trap external origins, same-page hash jumps, or file download / print routes
    if (isExternalOrigin(rawHref) || isSamePageHashOnly(rawHref)) return false;
    if (DOWNLOAD_URL_RE.test(rawHref)) return false;

    return true;
  }

  function shouldTrackForm(form, ev) {
    if (!form || ev.defaultPrevented) return false;
    if (form.getAttribute('data-no-loader') !== null) return false;
    if (form.closest && form.closest('[data-no-loader]')) return false;

    var target = (form.getAttribute('target') || '').trim().toLowerCase();
    if (target && target !== '_self') return false;

    var action = (form.getAttribute('action') || '').trim();
    if (action && (isExternalOrigin(action) || DOWNLOAD_URL_RE.test(action))) return false;

    // Skip if submitter button explicitly opts out or triggers an export/download
    var submitter = ev.submitter || document.activeElement;
    if (submitter) {
      if (submitter.getAttribute && submitter.getAttribute('data-no-loader') !== null) return false;
      var sName = ((submitter.getAttribute && submitter.getAttribute('name')) || '').toLowerCase();
      var sVal = ((submitter.getAttribute && submitter.getAttribute('value')) || '').toLowerCase();
      if (/(?:download|export|print|backup)/.test(sName) || /(?:download|export|print|csv|rsc|zip)/.test(sVal)) {
        return false;
      }
      var formTarget = (submitter.getAttribute && submitter.getAttribute('formtarget') || '').trim().toLowerCase();
      if (formTarget && formTarget !== '_self') return false;
      var formAction = (submitter.getAttribute && submitter.getAttribute('formaction') || '').trim();
      if (formAction && DOWNLOAD_URL_RE.test(formAction)) return false;
    }

    if (!form.noValidate && typeof form.checkValidity === 'function') {
      try {
        if (!form.checkValidity()) return false;
      } catch (e) {}
    }

    return true;
  }

  function scheduleMicrotask(fn) {
    if (typeof Promise === 'function') {
      Promise.resolve().then(fn);
    } else {
      setTimeout(fn, 0);
    }
  }

  // Capture-phase click handler:
  // 1) Immediately blocks duplicate clicks while navigation is pending.
  // 2) Evaluates ev.defaultPrevented in a microtask right after all inline/jQuery handlers finish
  //    (so links inside stopPropagation() dropdowns work AND confirm()/AJAX preventDefault() are respected).
  document.addEventListener('click', function (ev) {
    if (navPending) {
      if (ev.target && ev.target.closest && ev.target.closest('#ngwNlDismiss')) return;
      ev.preventDefault();
      ev.stopImmediatePropagation();
      return;
    }

    var target = ev.target;
    if (!target || !target.closest) return;

    var a = target.closest('a[href]');
    if (!a || !shouldTrackAnchor(a, ev)) return;

    scheduleMicrotask(function () {
      if (ev.defaultPrevented || navPending) return;
      var bn = isBn();
      var label = cleanLabel(a.getAttribute('data-loader-label') || a.getAttribute('title') || a.textContent);
      var title = label
        ? (bn ? (label + ' খোলা হচ্ছে...') : ('Opening ' + label + '...'))
        : (bn ? 'পেজ লোড হচ্ছে...' : 'Loading...');
      showLoader(title, bn ? 'অনুগ্রহ করে একটু অপেক্ষা করুন...' : 'Please wait a moment...', a);
    });
  }, true);

  // Capture-phase submit handler:
  // 1) Blocks duplicate submits while navigation is pending.
  // 2) Runs microtask after form listeners so AJAX forms calling preventDefault() are untouched,
  //    and never sets button.disabled=true so POST submitter name/value is always preserved.
  document.addEventListener('submit', function (ev) {
    if (navPending) {
      ev.preventDefault();
      ev.stopImmediatePropagation();
      return;
    }

    var form = ev.target;
    if (!form || form.tagName !== 'FORM') return;
    if (!shouldTrackForm(form, ev)) return;

    var submitter = ev.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
    scheduleMicrotask(function () {
      if (ev.defaultPrevented || navPending) return;
      var bn = isBn();
      var btnLabel = submitter
        ? cleanLabel(submitter.getAttribute('data-loader-label') || submitter.textContent || submitter.value)
        : '';
      var title = btnLabel
        ? (bn ? (btnLabel + ' — প্রক্রিয়াধীন...') : (btnLabel + '...'))
        : (bn ? 'তথ্য প্রক্রিয়াকরণ হচ্ছে...' : 'Processing request...');
      showLoader(title, bn ? 'অনুগ্রহ করে অপেক্ষা করুন, দ্বিতীয়বার ক্লিক করবেন না...' : 'Please wait, do not click again...', submitter || form);
    });
  }, true);

  // Always clear overlay & unlock buttons on browser Back/Forward (bfcache) restore
  window.addEventListener('pageshow', function () {
    hideLoader();
  });

  // Expose clean global hooks for programmatic navigation if needed
  window.ngwShowPageLoader = function (titleText, subText) {
    showLoader(titleText, subText, null);
  };
  window.ngwHidePageLoader = hideLoader;
})();
