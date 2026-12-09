(function () {
  'use strict';

  var STORAGE_INSTALLED = 'ngw_pwa_installed';
  var STORAGE_LANG = 'ngw_pwa_lang';

  var deferredPrompt = window.__ngwDeferredInstallPrompt || null;

  function safeStorageGet(store, key) {
    try {
      return store ? store.getItem(key) : null;
    } catch (e) {
      return null;
    }
  }

  function safeStorageSet(store, key, val) {
    try {
      if (store) store.setItem(key, val);
    } catch (e) {}
  }

  function getLang() {
    if (window.NGW_UI_CONFIG && window.NGW_UI_CONFIG.lang === 'bn') {
      return 'bn';
    }
    var bodyLang = document.body && document.body.getAttribute('data-ngw-lang');
    if (bodyLang === 'bn') return 'bn';
    if (bodyLang === 'en') return 'en';
    var saved = safeStorageGet(window.localStorage, STORAGE_LANG);
    return saved === 'bn' ? 'bn' : 'en';
  }

  function syncStoredLang() {
    safeStorageSet(window.localStorage, STORAGE_LANG, getLang());
  }

  function isStandaloneMode() {
    try {
      if (window.navigator && window.navigator.standalone === true) return true;
      if (window.matchMedia) {
        if (window.matchMedia('(display-mode: standalone)').matches) return true;
        if (window.matchMedia('(display-mode: window-controls-overlay)').matches) return true;
      }
      if (document.referrer && document.referrer.indexOf('android-app://') === 0) return true;
    } catch (e) {}
    return false;
  }

  function isLoginPage() {
    if (document.body && document.body.getAttribute('data-ngw-page') === 'login') return true;
    return !document.getElementById('sidenav') && !!document.querySelector('.login-box form');
  }

  function isSecureOrigin() {
    try {
      if (window.isSecureContext) return true;
      var host = (window.location.hostname || '').toLowerCase();
      return window.location.protocol === 'https:' || host === 'localhost' || host === '127.0.0.1';
    } catch (e) {
      return true;
    }
  }

  function detectClientEnv() {
    var ua = navigator.userAgent || '';
    var ual = ua.toLowerCase();
    var isIos = /iphone|ipad|ipod/.test(ual) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var isAndroid = /android/.test(ual);
    var isInApp = /(fban|fbav|fb_iab|instagram|whatsapp|telegram|line\/|snapchat|tiktok|micromessenger|; wv\))/i.test(ua);
    var isIosChrome = isIos && /crios\//i.test(ua);
    var isIosFirefox = isIos && /fxios\//i.test(ua);
    var isIosEdge = isIos && /edgios\//i.test(ua);
    var isIosSafari = isIos && !isIosChrome && !isIosFirefox && !isIosEdge && !isInApp;
    var isSamsung = /samsungbrowser\//i.test(ua);
    var isFirefox = /firefox\//i.test(ua) && !isIos;
    var isHuaweiOrMi = /(huaweibrowser|miuibrowser|ucbrowser|opr\/|opera)/i.test(ua);

    return {
      isIos: isIos,
      isIosSafari: isIosSafari,
      isIosOther: isIos && !isIosSafari,
      isAndroid: isAndroid,
      isInApp: isInApp,
      isSamsung: isSamsung,
      isFirefox: isFirefox,
      isHuaweiOrMi: isHuaweiOrMi,
      isSecure: isSecureOrigin()
    };
  }

  function registerServiceWorker() {
    if (!('serviceWorker' in navigator) || !isSecureOrigin()) return;
    var register = function () {
      navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(function () {});
    };
    if (document.readyState === 'complete') {
      register();
    } else {
      window.addEventListener('load', register, { once: true });
    }
  }

  function injectStyles() {
    if (document.getElementById('ngw-pwa-styles')) return;
    var css = [
      'body.ngw-pwa-standalone #sidenav.sidenav > a#ngw-pwa-sidebar-install,',
      'body.ngw-pwa-standalone a#ngw-pwa-sidebar-install,',
      'a#ngw-pwa-sidebar-install[hidden] { display: none !important; }',

      'body[data-ngw-ui="aurora"] #sidenav.sidenav > a#ngw-pwa-sidebar-install > i:first-child { color: #38bdf8 !important; }',
      'body[data-ngw-ui="modern"] #sidenav a#ngw-pwa-sidebar-install i.fa { color: #0ea5e9; }',

      '.ngw-login-offline-alert {',
      '  display: none; align-items: flex-start; gap: 10px; padding: 10px 12px;',
      '  margin: 0 0 12px; border-radius: 10px; text-align: left;',
      '  background: rgba(245, 158, 11, 0.16); border: 1px solid rgba(251, 191, 36, 0.55);',
      '  color: #fef3c7; font-size: 13px; line-height: 1.45; font-weight: 600;',
      '}',
      '.ngw-login-offline-alert.is-visible { display: flex; }',
      '.ngw-login-offline-alert i { font-size: 16px; margin-top: 2px; color: #fbbf24; flex-shrink: 0; }',
      '.ngw-login-offline-alert.is-shake { animation: ngwPwaShake 0.36s ease; }',
      '@keyframes ngwPwaShake { 0%,100%{transform:translateX(0)} 25%{transform:translateX(-5px)} 75%{transform:translateX(5px)} }',

      '.ngw-net-banner {',
      '  position: fixed; left: 50%; bottom: 14px; transform: translate(-50%, 20px);',
      '  z-index: 99998; display: flex; align-items: center; gap: 10px;',
      '  max-width: min(92vw, 440px); padding: 10px 14px; border-radius: 12px;',
      '  background: rgba(15, 23, 42, 0.94); border: 1px solid rgba(251, 191, 36, 0.52);',
      '  color: #fef3c7; font-size: 13px; font-weight: 600; line-height: 1.35;',
      '  box-shadow: 0 14px 36px rgba(0, 0, 0, 0.45); backdrop-filter: blur(12px);',
      '  opacity: 0; pointer-events: none; transition: opacity 0.2s ease, transform 0.2s ease;',
      '}',
      '.ngw-net-banner.is-online { border-color: rgba(52, 211, 153, 0.55); color: #d1fae5; }',
      '.ngw-net-banner.is-visible { opacity: 1; transform: translate(-50%, 0); pointer-events: auto; }',
      '.ngw-net-banner-retry {',
      '  border: none; background: rgba(251, 191, 36, 0.2); color: #fde68a;',
      '  font-size: 12px; font-weight: 700; padding: 5px 10px; border-radius: 8px; cursor: pointer;',
      '  white-space: nowrap;',
      '}',

      '.ngw-pwa-modal-backdrop {',
      '  position: fixed; inset: 0; z-index: 100001;',
      '  display: flex; align-items: center; justify-content: center; padding: 16px;',
      '  background: rgba(2, 8, 20, 0.68); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);',
      '  opacity: 0; pointer-events: none; transition: opacity 0.2s ease;',
      '}',
      '.ngw-pwa-modal-backdrop.is-open { opacity: 1; pointer-events: auto; }',
      '.ngw-pwa-modal {',
      '  width: 100%; max-width: 420px; border-radius: 18px; padding: 20px;',
      '  background: #0f172a; color: #f8fafc;',
      '  border: 1px solid rgba(56, 189, 248, 0.34);',
      '  box-shadow: 0 26px 64px rgba(0, 0, 0, 0.56), inset 0 1px 0 rgba(255, 255, 255, 0.12);',
      '  transform: translateY(10px) scale(0.98); transition: transform 0.2s ease;',
      '  font-family: inherit;',
      '}',
      '.ngw-pwa-modal-backdrop.is-open .ngw-pwa-modal { transform: translateY(0) scale(1); }',
      'body[data-ngw-ui="modern"][data-ngw-variant="compact"] .ngw-pwa-modal { background: #141210; border: 2px solid #f59e0b; border-radius: 14px; }',
      'body[data-ngw-ui="aurora"] .ngw-pwa-modal { background: rgba(8, 24, 46, 0.94); border: 1px solid rgba(125, 211, 252, 0.42); backdrop-filter: blur(22px); }',
      '.ngw-pwa-modal-head { display: flex; align-items: center; gap: 14px; margin-bottom: 12px; }',
      '.ngw-pwa-modal-icon { width: 52px; height: 52px; border-radius: 13px; flex-shrink: 0; background: #ffffff; object-fit: contain; padding: 3px; border: 1px solid rgba(56, 189, 248, 0.35); box-shadow: 0 8px 20px rgba(2, 132, 199, 0.28); }',
      '.ngw-pwa-modal-title { margin: 0 0 3px; font-size: 17px; font-weight: 800; color: #ffffff; line-height: 1.25; }',
      '.ngw-pwa-modal-sub { margin: 0; font-size: 12.5px; color: #94a3b8; font-weight: 600; }',
      '.ngw-pwa-modal-desc { margin: 0 0 14px; font-size: 13.5px; line-height: 1.5; color: #cbd5e1; }',
      '.ngw-pwa-guide-box { display: none; margin: 0 0 14px; padding: 12px 14px; border-radius: 12px; background: rgba(14, 165, 233, 0.13); border: 1px solid rgba(56, 189, 248, 0.34); font-size: 13px; line-height: 1.55; color: #e0f2fe; }',
      '.ngw-pwa-guide-box.is-warn { background: rgba(245, 158, 11, 0.14); border-color: rgba(251, 191, 36, 0.42); color: #fef3c7; }',
      '.ngw-pwa-guide-box.is-visible { display: block; }',
      '.ngw-pwa-guide-box ol { margin: 6px 0 0 18px; padding: 0; }',
      '.ngw-pwa-guide-box li { margin-bottom: 5px; }',
      '.ngw-pwa-modal-actions { display: flex; gap: 10px; flex-wrap: wrap; }',
      '#ngw-pwa-install-modal .ngw-pwa-btn-install { flex: 1 1 150px !important; min-height: 44px !important; border: none !important; border-radius: 11px !important; padding: 0 18px !important; background: linear-gradient(135deg, #06b6d4 0%, #0284c7 100%) !important; color: #ffffff !important; font-size: 14px !important; font-weight: 700 !important; cursor: pointer !important; box-shadow: 0 8px 22px rgba(6, 182, 212, 0.35) !important; text-shadow: none !important; }',
      '#ngw-pwa-install-modal .ngw-pwa-btn-install:hover { filter: brightness(1.08); }',
      '#ngw-pwa-install-modal .ngw-pwa-btn-later { flex: 1 1 120px !important; min-height: 44px !important; border: 1px solid rgba(148, 163, 184, 0.32) !important; border-radius: 11px !important; padding: 0 16px !important; background: rgba(148, 163, 184, 0.14) !important; color: #e2e8f0 !important; font-size: 13.5px !important; font-weight: 600 !important; cursor: pointer !important; box-shadow: none !important; }',
      '#ngw-pwa-install-modal .ngw-pwa-btn-later:hover { background: rgba(148, 163, 184, 0.22) !important; }',
      '@media (max-width: 600px) { .ngw-pwa-modal-backdrop { align-items: flex-end; padding: 12px; } .ngw-pwa-modal { border-radius: 18px; } }'
    ].join('\n');

    var style = document.createElement('style');
    style.id = 'ngw-pwa-styles';
    style.textContent = css;
    document.head.appendChild(style);
  }

  function getCopy(lang) {
    if (lang === 'bn') {
      return {
        offlineLogin: 'ইন্টারনেট সংযোগ নেই! মোবাইল ডেটা বা ওয়াই-ফাই চালু করে লগইন চেষ্টা করুন।',
        offlineToast: 'ইন্টারনেট সংযোগ বিচ্ছিন্ন রয়েছে — নেটওয়ার্ক চেক করুন।',
        onlineToast: 'পুনরায় ইন্টারনেট সংযোগ যুক্ত হয়েছে।',
        retry: 'রিলোড',
        installTitle: 'NextGan WiFi অ্যাপ ইনস্টল করুন',
        installSub: 'Android, iPhone ও Desktop App',
        installDesc: 'হোম-স্ক্রিন থেকে এক ট্যাপেই দ্রুত ওপেন হবে এবং নেটওয়ার্ক দুর্বল থাকলেও স্থিরভাবে কাজ করবে।',
        installBtn: 'অ্যাপ ইনস্টল করুন',
        closeBtn: 'বন্ধ করুন',
        gotItBtn: 'বুঝেছি',
        inAppTitle: 'সরাসরি ব্রাউজারে ওপেন করুন:',
        inAppSteps: [
          'আপনি এখন WhatsApp / Facebook / অ্যাপের ভেতরের ব্রাউজারে আছেন, যেখান থেকে অ্যাপ ইনস্টল হয় না।',
          'উপরের মেনু (⋮ বা ⋯) ট্যাপ করে "Open in Chrome" অথবা "Open in Safari" নির্বাচন করুন।',
          'এরপর ব্রাউজার থেকে Install App বাটনে ট্যাপ করলে সহজেই ইনস্টল হয়ে যাবে।'
        ],
        httpTitle: 'HTTPS সংযোগ প্রয়োজন:',
        httpSteps: [
          'এই লিংকটি নিরাপদ HTTPS ডোমেইনে না থাকায় মোবাইল ব্রাউজার অটো-ইনস্টল বন্ধ রেখেছে।',
          'ব্রাউজারের উপরের মেনু (⋮) থেকে "Add to Home screen" চাপলে শর্টকাট হিসেবে যুক্ত হবে।',
          'এক ক্লিকে পূর্ণ অ্যাপ ইনস্টলের জন্য HTTPS (https://...) ডোমেইন দিয়ে ওপেন করুন।'
        ],
        iosSafariTitle: 'iPhone / iPad (Safari)-এ ইনস্টল করার নিয়ম:',
        iosSafariSteps: [
          'Safari ব্রাউজারের নিচে মাঝের Share (শেয়ার ⬆) বাটনে ট্যাপ করুন।',
          'নিচে স্ক্রল করে "Add to Home Screen" সিলেক্ট করুন।',
          'উপরে ডানদিকে "Add" চাপলেই অ্যাপটি হোম-স্ক্রিনে যুক্ত হয়ে যাবে।'
        ],
        iosOtherTitle: 'iPhone / iPad-এ ইনস্টল করার নিয়ম:',
        iosOtherSteps: [
          'iPhone-এ সরাসরি ইনস্টল করতে Safari ব্রাউজার দিয়ে লিংকটি ওপেন করুন (অথবা উপরের Share ⬆ আইকনে ট্যাপ করুন)।',
          'তালিকা থেকে "Add to Home Screen" সিলেক্ট করে "Add" চাপুন।'
        ],
        samsungTitle: 'Samsung Internet-এ ইনস্টল করার নিয়ম:',
        samsungSteps: [
          'নিচের ডানদিকে মেনু (≡) অথবা অ্যাড্রেস বারের ডাউনলোড আইকনে ট্যাপ করুন।',
          '"Add page to" → "Home screen" সিলেক্ট করে "Add" চাপুন।'
        ],
        firefoxTitle: 'Firefox-এ ইনস্টল করার নিয়ম:',
        firefoxSteps: [
          'ব্রাউজারের মেনু আইকনে (⋮) ট্যাপ করুন।',
          '"Install" অথবা "Add to Home screen" সিলেক্ট করুন।'
        ],
        androidMenuTitle: 'অ্যান্ড্রয়েড ফোনে ইনস্টল করার নিয়ম:',
        androidMenuSteps: [
          'Google Chrome ব্রাউজারের উপরে ডানদিকের ৩-ডট মেনু (⋮) ট্যাপ করুন।',
          '"Install app" অথবা "Add to Home screen" অপশনে ট্যাপ করে "Install" চাপুন।',
          'নোট: অ্যাপটি যদি আগে থেকেই ইনস্টল করা থাকে, তবে ফোনের হোম-স্ক্রিন বা অ্যাপ ড্রয়ার চেক করুন।'
        ],
        desktopTitle: 'কম্পিউটার ব্রাউজারে ইনস্টল করার নিয়ম:',
        desktopSteps: [
          'অ্যাড্রেস বারের ডানদিকে থাকা Install আইকন অথবা ব্রাউজার মেনু (⋮ / ⋯) ক্লিক করুন।',
          '"Install NextGan WiFi" বা "Install app" সিলেক্ট করুন।'
        ]
      };
    }
    return {
      offlineLogin: 'No internet connection! Turn on Wi-Fi or mobile data before signing in.',
      offlineToast: 'You are offline — check Wi-Fi or mobile data.',
      onlineToast: 'Internet connection restored.',
      retry: 'Reload',
      installTitle: 'Install NextGan WiFi App',
      installSub: 'Android, iPhone & Desktop App',
      installDesc: 'Launch in one tap from your home screen with faster static asset loading and instant offline alerts.',
      installBtn: 'Install App',
      closeBtn: 'Close',
      gotItBtn: 'Got It',
      inAppTitle: 'Open in Chrome or Safari First:',
      inAppSteps: [
        'You are viewing this page inside an in-app browser (such as WhatsApp or Facebook), which blocks app installation.',
        'Tap the menu (⋮ or ⋯) and choose "Open in Chrome" or "Open in Safari".',
        'Then tap Install App to install directly to your home screen.'
      ],
      httpTitle: 'HTTPS Required for One-Tap Install:',
      httpSteps: [
        'Mobile browsers only allow one-tap PWA install on secure HTTPS domains.',
        'You can still tap the browser menu (⋮) and choose "Add to Home screen".',
        'For full app installation, open this software using its HTTPS (https://) address.'
      ],
      iosSafariTitle: 'Install on iPhone / iPad (Safari):',
      iosSafariSteps: [
        'Tap the Share icon (⬆) at the bottom of Safari.',
        'Scroll down and tap "Add to Home Screen".',
        'Tap "Add" in the top-right corner.'
      ],
      iosOtherTitle: 'Install on iPhone / iPad:',
      iosOtherSteps: [
        'On iOS, open this link in Safari (or tap the Share ⬆ icon in your address bar).',
        'Choose "Add to Home Screen" and tap "Add".'
      ],
      samsungTitle: 'Install in Samsung Internet:',
      samsungSteps: [
        'Tap the bottom-right menu (≡) or the install icon in the address bar.',
        'Choose "Add page to" → "Home screen", then tap "Add".'
      ],
      firefoxTitle: 'Install in Firefox:',
      firefoxSteps: [
        'Tap the browser menu (⋮).',
        'Select "Install" or "Add to Home screen".'
      ],
      androidMenuTitle: 'Install via Android Browser Menu:',
      androidMenuSteps: [
        'Tap the three-dot menu (⋮) in the top-right corner of Chrome.',
        'Tap "Install app" or "Add to Home screen" and confirm.',
        'Note: If the app is already installed on this phone, open it from your app drawer.'
      ],
      desktopTitle: 'Install on Desktop Browser:',
      desktopSteps: [
        'Click the Install icon in the address bar or open the browser menu (⋮ / ⋯).',
        'Select "Install NextGan WiFi" or "Install app".'
      ]
    };
  }

  function closeMobileSidebarIfOpen() {
    try {
      document.body.classList.remove('ngw-gl-drawer-open');
      if (window.innerWidth <= 980 && typeof window.closeNav === 'function') {
        var sn = document.getElementById('sidenav');
        if (sn && sn.style.width && sn.style.width !== '0px') {
          window.closeNav();
        }
      }
    } catch (e) {}
  }

  function initLoginOfflineGuard() {
    var form = document.querySelector('.login-box form');
    if (!form) return;

    var alertBox = document.getElementById('ngw-login-offline-alert');
    if (!alertBox) {
      alertBox = document.createElement('div');
      alertBox.id = 'ngw-login-offline-alert';
      alertBox.className = 'ngw-login-offline-alert';
      alertBox.setAttribute('role', 'alert');
      alertBox.innerHTML =
        '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fbbf24" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;margin-top:1px;" aria-hidden="true">' +
          '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>' +
          '<line x1="12" y1="9" x2="12" y2="13"></line>' +
          '<line x1="12" y1="17" x2="12.01" y2="17"></line>' +
        '</svg><span></span>';
      form.parentNode.insertBefore(alertBox, form);
    }

    function updateLoginOnlineState() {
      var t = getCopy(getLang());
      var span = alertBox.querySelector('span');
      if (span) span.textContent = t.offlineLogin;
      var offline = navigator.onLine === false;
      alertBox.classList.toggle('is-visible', offline);
    }

    updateLoginOnlineState();
    window.addEventListener('offline', updateLoginOnlineState);
    window.addEventListener('online', updateLoginOnlineState);

    form.addEventListener('submit', function (ev) {
      if (navigator.onLine === false) {
        ev.preventDefault();
        updateLoginOnlineState();
        alertBox.classList.remove('is-shake');
        void alertBox.offsetWidth;
        alertBox.classList.add('is-shake');
      }
    });
  }

  function initConnectivityBanner() {
    if (document.getElementById('ngw-net-banner')) return;
    var banner = document.createElement('div');
    banner.id = 'ngw-net-banner';
    banner.className = 'ngw-net-banner';
    banner.setAttribute('role', 'status');
    banner.setAttribute('aria-live', 'polite');
    banner.innerHTML =
      '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;" aria-hidden="true">' +
        '<path d="M5 12.55a11 11 0 0 1 14.08 0"></path>' +
        '<path d="M1.42 9a16 16 0 0 1 21.16 0"></path>' +
        '<path d="M8.53 16.11a6 6 0 0 1 6.95 0"></path>' +
        '<circle cx="12" cy="20" r="1" fill="currentColor"></circle>' +
      '</svg>' +
      '<span class="ngw-net-banner-text"></span>' +
      '<button type="button" class="ngw-net-banner-retry"></button>';
    document.body.appendChild(banner);

    var textEl = banner.querySelector('.ngw-net-banner-text');
    var retryBtn = banner.querySelector('.ngw-net-banner-retry');
    var onlineHideTimer = null;

    retryBtn.addEventListener('click', function () {
      window.location.reload();
    });

    function showOffline() {
      if (onlineHideTimer) clearTimeout(onlineHideTimer);
      var t = getCopy(getLang());
      textEl.textContent = t.offlineToast;
      retryBtn.textContent = t.retry;
      retryBtn.style.display = 'inline-block';
      banner.classList.remove('is-online');
      banner.classList.add('is-visible');
    }

    function showBackOnline() {
      var t = getCopy(getLang());
      textEl.textContent = t.onlineToast;
      retryBtn.style.display = 'none';
      banner.classList.add('is-online');
      banner.classList.add('is-visible');
      if (onlineHideTimer) clearTimeout(onlineHideTimer);
      onlineHideTimer = setTimeout(function () {
        banner.classList.remove('is-visible');
      }, 2800);
    }

    if (navigator.onLine === false) {
      showOffline();
    }
    window.addEventListener('offline', showOffline);
    window.addEventListener('online', function () {
      if (banner.classList.contains('is-visible')) {
        showBackOnline();
      }
    });
  }

  function renderInstallModalState() {
    var backdrop = document.getElementById('ngw-pwa-install-modal');
    if (!backdrop) return;
    var t = getCopy(getLang());
    var env = detectClientEnv();
    var guide = document.getElementById('ngw-pwa-guide-box');
    var installBtn = document.getElementById('ngw-pwa-btn-install');
    var closeBtn = document.getElementById('ngw-pwa-btn-later');

    backdrop.querySelector('.ngw-pwa-modal-title').textContent = t.installTitle;
    backdrop.querySelector('.ngw-pwa-modal-sub').textContent = t.installSub;
    backdrop.querySelector('.ngw-pwa-modal-desc').textContent = t.installDesc;
    installBtn.textContent = t.installBtn;

    if (deferredPrompt) {
      installBtn.style.display = '';
      closeBtn.textContent = t.closeBtn;
      guide.classList.remove('is-visible', 'is-warn');
      guide.innerHTML = '';
      return;
    }

    // Native one-tap prompt is not exposed by this browser/context:
    // hide the non-functional Install button and show exact device-specific instructions immediately.
    installBtn.style.display = 'none';
    closeBtn.textContent = t.gotItBtn;

    var title = t.desktopTitle;
    var steps = t.desktopSteps;
    var isWarn = false;

    if (env.isInApp) {
      title = t.inAppTitle;
      steps = t.inAppSteps;
      isWarn = true;
    } else if (!env.isSecure) {
      title = t.httpTitle;
      steps = t.httpSteps;
      isWarn = true;
    } else if (env.isIosSafari) {
      title = t.iosSafariTitle;
      steps = t.iosSafariSteps;
    } else if (env.isIosOther) {
      title = t.iosOtherTitle;
      steps = t.iosOtherSteps;
    } else if (env.isSamsung) {
      title = t.samsungTitle;
      steps = t.samsungSteps;
    } else if (env.isFirefox) {
      title = t.firefoxTitle;
      steps = t.firefoxSteps;
    } else if (env.isAndroid) {
      title = t.androidMenuTitle;
      steps = t.androidMenuSteps;
    }

    guide.innerHTML = '';
    var strong = document.createElement('strong');
    strong.textContent = title;
    var ol = document.createElement('ol');
    for (var i = 0; i < steps.length; i++) {
      var li = document.createElement('li');
      li.textContent = steps[i];
      ol.appendChild(li);
    }
    guide.appendChild(strong);
    guide.appendChild(ol);
    guide.classList.toggle('is-warn', isWarn);
    guide.classList.add('is-visible');
  }

  function triggerNativeInstall() {
    if (!deferredPrompt) return false;
    var promptEvt = deferredPrompt;
    deferredPrompt = null;
    window.__ngwDeferredInstallPrompt = null;
    try {
      var res = promptEvt.prompt();
      if (res && typeof res.catch === 'function') {
        res.catch(function () {});
      }
      if (promptEvt.userChoice && typeof promptEvt.userChoice.then === 'function') {
        promptEvt.userChoice.then(function (choice) {
          if (choice && choice.outcome === 'accepted') {
            markAppInstalled();
          } else {
            closeInstallModal();
          }
        }).catch(function () {
          closeInstallModal();
        });
      } else {
        closeInstallModal();
      }
      return true;
    } catch (e) {
      return false;
    }
  }

  function createOrOpenInstallModal(fromSidebar) {
    if (fromSidebar !== true) {
      // Automatic PWA install popups remain permanently disabled.
      return;
    }
    closeMobileSidebarIfOpen();
    var backdrop = document.getElementById('ngw-pwa-install-modal');

    if (!backdrop) {
      backdrop = document.createElement('div');
      backdrop.id = 'ngw-pwa-install-modal';
      backdrop.className = 'ngw-pwa-modal-backdrop';
      backdrop.setAttribute('role', 'dialog');
      backdrop.setAttribute('aria-modal', 'true');
      backdrop.setAttribute('aria-labelledby', 'ngw-pwa-modal-title');
      backdrop.innerHTML =
        '<div class="ngw-pwa-modal">' +
          '<div class="ngw-pwa-modal-head">' +
            '<img class="ngw-pwa-modal-icon" src="/img/pwa/pwa-192x192.png?v=20261130a" alt="NextGan WiFi App Icon">' +
            '<div>' +
              '<h3 id="ngw-pwa-modal-title" class="ngw-pwa-modal-title"></h3>' +
              '<p class="ngw-pwa-modal-sub"></p>' +
            '</div>' +
          '</div>' +
          '<p class="ngw-pwa-modal-desc"></p>' +
          '<div class="ngw-pwa-guide-box" id="ngw-pwa-guide-box"></div>' +
          '<div class="ngw-pwa-modal-actions">' +
            '<button type="button" class="ngw-pwa-btn-install" id="ngw-pwa-btn-install"></button>' +
            '<button type="button" class="ngw-pwa-btn-later" id="ngw-pwa-btn-later"></button>' +
          '</div>' +
        '</div>';
      document.body.appendChild(backdrop);

      backdrop.addEventListener('click', function (ev) {
        if (ev.target === backdrop) {
          closeInstallModal();
        }
      });

      document.getElementById('ngw-pwa-btn-later').addEventListener('click', closeInstallModal);
      document.getElementById('ngw-pwa-btn-install').addEventListener('click', function () {
        if (!triggerNativeInstall()) {
          renderInstallModalState();
        }
      });
    }

    renderInstallModalState();

    requestAnimationFrame(function () {
      backdrop.classList.add('is-open');
    });
  }

  function closeInstallModal() {
    var backdrop = document.getElementById('ngw-pwa-install-modal');
    if (backdrop) {
      backdrop.classList.remove('is-open');
    }
  }

  function markAppInstalled() {
    safeStorageSet(window.localStorage, STORAGE_INSTALLED, '1');
    document.body.classList.add('ngw-pwa-standalone');
    var btn = document.getElementById('ngw-pwa-sidebar-install');
    if (btn) {
      btn.setAttribute('hidden', 'hidden');
    }
    closeInstallModal();
  }

  function wireSidebarInstallButton() {
    var btn = document.getElementById('ngw-pwa-sidebar-install');
    if (!btn) return;
    if (isStandaloneMode()) {
      document.body.classList.add('ngw-pwa-standalone');
      btn.setAttribute('hidden', 'hidden');
      return;
    }
    btn.removeAttribute('hidden');
    if (btn.getAttribute('data-ngw-bound') === '1') return;
    btn.setAttribute('data-ngw-bound', '1');
    btn.addEventListener('click', function (ev) {
      ev.preventDefault();
      if (!deferredPrompt && window.__ngwDeferredInstallPrompt) {
        deferredPrompt = window.__ngwDeferredInstallPrompt;
      }
      if (deferredPrompt) {
        closeMobileSidebarIfOpen();
        if (triggerNativeInstall()) {
          return;
        }
      }
      createOrOpenInstallModal(true);
    });
  }

  window.addEventListener('beforeinstallprompt', function (ev) {
    ev.preventDefault();
    deferredPrompt = ev;
    window.__ngwDeferredInstallPrompt = ev;
    if (document.getElementById('ngw-pwa-install-modal')) {
      renderInstallModalState();
    }
    return false;
  });

  window.addEventListener('appinstalled', function () {
    markAppInstalled();
  });

  function boot() {
    if (!deferredPrompt && window.__ngwDeferredInstallPrompt) {
      deferredPrompt = window.__ngwDeferredInstallPrompt;
    }
    syncStoredLang();
    registerServiceWorker();
    injectStyles();

    var rogue = document.getElementById('ngw-pwa-install-modal');
    if (rogue) {
      rogue.classList.remove('is-open');
      rogue.remove();
    }

    if (isLoginPage()) {
      initLoginOfflineGuard();
      return;
    }

    if (isStandaloneMode()) {
      document.body.classList.add('ngw-pwa-standalone');
    }

    initConnectivityBanner();
    wireSidebarInstallButton();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
