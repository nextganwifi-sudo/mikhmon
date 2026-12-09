(function () {
  'use strict';

  function isGlassOs() {
    return document.body && document.body.getAttribute('data-ngw-ui') === 'aurora';
  }

  function isMobileViewport() {
    return window.innerWidth <= 980;
  }

  function cleanLegacyInlineLayout() {
    var sidenav = document.getElementById('sidenav');
    var main = document.getElementById('main');
    var openNav = document.getElementById('openNav');
    var closeNav = document.getElementById('closeNav');

    if (sidenav) {
      sidenav.style.removeProperty('width');
      sidenav.style.removeProperty('display');
      var items = sidenav.querySelectorAll(':scope > a.menu, :scope > .dropdown-btn');
      for (var i = 0; i < items.length; i++) {
        items[i].style.removeProperty('display');
      }
    }
    if (main) {
      main.style.removeProperty('margin-left');
    }
    if (openNav) {
      openNav.style.removeProperty('display');
    }
    if (closeNav) {
      closeNav.style.removeProperty('display');
    }
  }

  function neutralizeLegacyResizeHandler() {
    if (!document.body) return;
    document.body.onresize = function () {
      cleanLegacyInlineLayout();
      if (!isMobileViewport()) {
        document.body.classList.remove('ngw-gl-drawer-open');
      }
    };
    window.addEventListener('resize', function () {
      cleanLegacyInlineLayout();
      if (!isMobileViewport()) {
        document.body.classList.remove('ngw-gl-drawer-open');
      }
    });
  }

  function ensureBackdrop() {
    var existing = document.querySelector('.ngw-gl-drawer-backdrop');
    var sidenav = document.getElementById('sidenav');
    if (existing) {
      if (sidenav && sidenav.parentNode && existing.parentNode !== sidenav.parentNode) {
        sidenav.parentNode.insertBefore(existing, sidenav);
      }
      return existing;
    }
    var bd = document.createElement('div');
    bd.className = 'ngw-gl-drawer-backdrop';
    bd.setAttribute('aria-hidden', 'true');
    bd.addEventListener('click', function () {
      document.body.classList.remove('ngw-gl-drawer-open');
    });
    if (sidenav && sidenav.parentNode) {
      sidenav.parentNode.insertBefore(bd, sidenav);
    } else {
      document.body.appendChild(bd);
    }
    return bd;
  }

  function ensureMobileDrawerHeader() {
    var sidenav = document.getElementById('sidenav');
    if (!sidenav || sidenav.querySelector('.ngw-gl-drawer-head')) return;
    var isBn = window.NGW_UI_CONFIG && window.NGW_UI_CONFIG.lang === 'bn';
    var head = document.createElement('div');
    head.className = 'ngw-gl-drawer-head';
    head.innerHTML =
      '<span class="ngw-gl-drawer-title"><i class="fa fa-bars" aria-hidden="true"></i><span>' +
        (isBn ? 'নেভিগেশন মেনু' : 'Navigation Menu') +
      '</span></span>' +
      '<button type="button" class="ngw-gl-drawer-close" aria-label="Close menu">&times;</button>';
    var closeBtn = head.querySelector('.ngw-gl-drawer-close');
    if (closeBtn) {
      closeBtn.addEventListener('click', function (ev) {
        ev.preventDefault();
        ev.stopPropagation();
        document.body.classList.remove('ngw-gl-drawer-open');
      });
    }
    sidenav.insertBefore(head, sidenav.firstChild);
  }

  function bindNavToggle() {
    ensureBackdrop();
    ensureMobileDrawerHeader();

    document.addEventListener('click', function (ev) {
      if (!isGlassOs()) return;
      var btn = ev.target && ev.target.closest ? ev.target.closest('#openNav, #closeNav') : null;
      if (!btn) return;

      ev.preventDefault();
      ev.stopPropagation();
      if (typeof ev.stopImmediatePropagation === 'function') {
        ev.stopImmediatePropagation();
      }

      cleanLegacyInlineLayout();
      if (isMobileViewport()) {
        document.body.classList.toggle('ngw-gl-drawer-open');
      } else {
        document.body.classList.toggle('ngw-gl-rail-collapsed');
      }
    }, true);

    // Close mobile drawer when navigating via a real link inside #sidenav
    document.addEventListener('click', function (ev) {
      if (!isGlassOs() || !isMobileViewport()) return;
      var link = ev.target && ev.target.closest ? ev.target.closest('#sidenav a[href]') : null;
      if (!link) return;
      var href = (link.getAttribute('href') || '').trim();
      if (href && href !== '#' && href.indexOf('javascript:') !== 0) {
        document.body.classList.remove('ngw-gl-drawer-open');
      }
    });
  }

  function bindEscapeClose() {
    document.addEventListener('keydown', function (ev) {
      if (!isGlassOs()) return;
      if (ev.key === 'Escape' && document.body.classList.contains('ngw-gl-drawer-open')) {
        document.body.classList.remove('ngw-gl-drawer-open');
      }
    });
  }

  function boot() {
    if (!isGlassOs()) return;
    cleanLegacyInlineLayout();
    neutralizeLegacyResizeHandler();
    bindNavToggle();
    bindEscapeClose();

    // Re-clean after delayed legacy scripts finish binding
    setTimeout(cleanLegacyInlineLayout, 80);
    setTimeout(cleanLegacyInlineLayout, 350);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
