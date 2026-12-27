(function () {
  'use strict';
  var config = window.ngwVoucherBatch;
  var form = document.getElementById('voucher-generate-form');
  if (!config || !form) return;

  var panel = document.getElementById('voucher-batch-panel');
  var status = document.getElementById('voucher-batch-status');
  var iconEl = document.getElementById('voucher-batch-icon');
  var textEl = document.getElementById('voucher-batch-text');
  var pctEl = document.getElementById('voucher-batch-pct');
  var progress = document.getElementById('voucher-batch-progress');
  var resume = document.getElementById('voucher-batch-resume');
  var reloadBtn = document.getElementById('voucher-batch-reload');
  var generateBtn = document.getElementById('voucher-generate-btn') || form.querySelector('button[name="save"]');
  var headerLoader = document.getElementById('loader');

  var key = 'ngw-voucher-batch:' + config.router;
  var job = config.job;
  var busy = false;
  var submissionLocked = false;
  var batchCreatedOnServer = false;
  var batchCompleted = false;
  var startData = null;
  var completed = 0;
  var total = 0;
  var isBn = (config.lang === 'bn');

  function remember(value) {
    try { if (value) sessionStorage.setItem(key, value); else sessionStorage.removeItem(key); } catch (e) {}
  }

  function setGenerateBusy(isBusy) {
    if (!generateBtn) return;
    generateBtn.disabled = !!isBusy;
    if (isBusy) {
      generateBtn.setAttribute('aria-busy', 'true');
      generateBtn.classList.add('is-gen-disabled');
    } else {
      generateBtn.removeAttribute('aria-busy');
      generateBtn.classList.remove('is-gen-disabled');
    }
  }

  function setControlVisible(el, show, displayType) {
    if (!el) return;
    if (show) {
      el.classList.remove('ngw-gen-hidden');
      el.hidden = false;
      try { el.style.setProperty('display', displayType || 'inline-flex', 'important'); } catch (e) { el.style.display = displayType || 'inline-flex'; }
    } else {
      el.classList.add('ngw-gen-hidden');
      el.hidden = true;
      try { el.style.setProperty('display', 'none', 'important'); } catch (e) { el.style.display = 'none'; }
    }
  }

  function setPanelVisible(show) {
    // Always keep header #loader hidden so only ONE unified progress/spinner shows
    if (headerLoader) headerLoader.style.display = 'none';
    if (!panel) return;
    if (show) {
      panel.classList.remove('ngw-gen-hidden');
      panel.hidden = false;
      try { panel.style.setProperty('display', 'block', 'important'); } catch (e) { panel.style.display = 'block'; }
    } else {
      panel.classList.add('ngw-gen-hidden');
      panel.hidden = true;
      try { panel.style.setProperty('display', 'none', 'important'); } catch (e) { panel.style.display = 'none'; }
    }
  }

  function updateUnifiedStatus(mode, msg, showProgressBar) {
    if (headerLoader) headerLoader.style.display = 'none';
    setPanelVisible(true);

    if (status) {
      status.className = 'ngw-gen-status ngw-gen-status-' + mode;
    }
    if (iconEl) {
      if (mode === 'success') {
        iconEl.className = 'fa fa-circle-o-notch fa-spin';
      } else if (mode === 'error') {
        iconEl.className = 'fa fa-exclamation-triangle';
      } else {
        iconEl.className = 'fa fa-circle-o-notch fa-spin';
      }
    }
    if (textEl) {
      textEl.textContent = msg;
    } else if (status) {
      status.textContent = msg;
    }

    var safeTotal = total > 0 ? total : 0;
    var pct = safeTotal > 0 ? Math.min(100, Math.max(0, Math.round((completed / safeTotal) * 100))) : 0;
    if (pctEl) {
      if (safeTotal > 0 && mode !== 'error') {
        pctEl.textContent = pct + '%';
        pctEl.style.display = 'inline-block';
      } else if (mode === 'error' && completed > 0 && safeTotal > 0) {
        pctEl.textContent = pct + '%';
        pctEl.style.display = 'inline-block';
      } else {
        pctEl.textContent = '';
        pctEl.style.display = 'none';
      }
    }

    if (progress) {
      if (showProgressBar === false) {
        progress.style.display = 'none';
      } else {
        progress.style.display = 'block';
        progress.max = safeTotal > 0 ? safeTotal : 100;
        if (safeTotal > 0) {
          progress.value = Math.min(safeTotal, Math.max(0, completed));
        } else {
          progress.removeAttribute('value');
        }
      }
    }
  }

  function lock(value) {
    Array.prototype.forEach.call(form.elements, function (element) {
      if (element !== resume && element !== reloadBtn) {
        element.disabled = value;
      }
    });
    setGenerateBusy(value);
  }

  function onBeforeUnload(event) {
    if (busy && !batchCompleted) {
      event.preventDefault();
      event.returnValue = '';
      return '';
    }
  }

  function safeFetch(url, options) {
    if (typeof window.ngwPaceIgnore === 'function') {
      return window.ngwPaceIgnore(function () {
        return fetch(url, options);
      });
    }
    return fetch(url, options);
  }

  async function request(action) {
    var body = new FormData();
    if (action === 'start' && startData) startData.forEach(function (value, name) { body.append(name, value); });
    body.set('action', action); body.set('job', job); body.set('router', config.router); body.set('csrf', config.csrf);
    var controller = new AbortController();
    var timer = setTimeout(function () { controller.abort(); }, 35000);
    try {
      var response = await safeFetch('./process/voucher_batch.php', {
        method: 'POST',
        credentials: 'same-origin',
        body: body,
        signal: controller.signal
      });
      var data;
      try { data = await response.json(); } catch (e) {
        throw new Error(isBn ? 'সার্ভারের রেসপন্স বিচ্ছিন্ন হয়েছে। আপনার ব্যাচ সংরক্ষিত আছে।' : 'The server response was interrupted. Your batch is saved.');
      }
      if (typeof data.completed === 'number') completed = data.completed;
      if (typeof data.total === 'number') total = data.total;
      if (data.batch_created === true || completed > 0 || total > 0) batchCreatedOnServer = true;
      if (progress && total > 0) {
        progress.max = total;
        progress.value = Math.min(total, Math.max(0, completed));
      }
      if (!response.ok || data.error) {
        var error = new Error(data.error || (isBn ? 'সার্ভার এই ধাপটি সম্পন্ন করতে পারেনি।' : 'The server could not complete this step.'));
        error.retryable = data.retryable !== false;
        error.duplicatePrevented = data.duplicate_prevented === true;
        error.missingJob = data.missing_job === true;
        error.httpStatus = response.status;
        throw error;
      }
      window.dispatchEvent(new Event('ngw-voucher-progress'));
      return data;
    } finally { clearTimeout(timer); }
  }

  async function run(action) {
    if (busy || batchCompleted) return;
    busy = true;
    submissionLocked = true;
    setControlVisible(resume, false);
    setControlVisible(reloadBtn, false);
    lock(true);
    remember(job);
    window.addEventListener('beforeunload', onBeforeUnload);
    var retries = 0;
    try {
      while (true) {
        var liveMsg = isBn
          ? ('ভাউচার জেনারেট হচ্ছে: ' + completed + ' / ' + (total || '…') + '। অনুগ্রহ করে এই পেজটি খোলা রাখুন।')
          : ('Generating vouchers: ' + completed + ' / ' + (total || '…') + '. Keep this page open.');
        updateUnifiedStatus('running', liveMsg, true);
        var data;
        try {
          data = await request(action);
          retries = 0;
          // Update immediately with server's latest confirmed progress before next step starts
          if (!data.done) {
            var nextMsg = isBn
              ? ('ভাউচার জেনারেট হচ্ছে: ' + completed + ' / ' + (total || '…') + '। অনুগ্রহ করে এই পেজটি খোলা রাখুন।')
              : ('Generating vouchers: ' + completed + ' / ' + (total || '…') + '. Keep this page open.');
            updateUnifiedStatus('running', nextMsg, true);
          }
        } catch (error) {
          if (error.retryable === false || retries >= 2) throw error;
          retries++;
          updateUnifiedStatus(
            'running',
            isBn
              ? ('সংযোগ বিচ্ছিন্ন হয়েছে। একই ব্যাচ পুনরায় শুরু হচ্ছে (' + completed + ' / ' + (total || '…') + ')…')
              : ('Connection interrupted. Resuming the same batch (' + completed + ' / ' + (total || '…') + ')…'),
            true
          );
          await new Promise(function (resolve) { setTimeout(resolve, 1500); });
          continue;
        }
        if (data.done) {
          batchCompleted = true;
          completed = data.total;
          total = data.total;
          remember(null);
          window.removeEventListener('beforeunload', onBeforeUnload);
          // Keep the single unified spinner + 100% progress bar continuously visible until page reload finishes
          updateUnifiedStatus(
            'success',
            isBn
              ? ('সফলভাবে ' + data.total + ' টি ভাউচার জেনারেট হয়েছে। পেজ লোড হচ্ছে…')
              : ('Successfully generated ' + data.total + ' vouchers. Reloading page…'),
            true
          );
          window.location.replace(data.redirect);
          return;
        }
        action = 'step';
        startData = null;
      }
    } catch (error) {
      window.removeEventListener('beforeunload', onBeforeUnload);
      if (action === 'status' && error.missingJob) {
        remember(null);
        job = config.job;
        batchCreatedOnServer = false;
        submissionLocked = false;
        form.removeAttribute('data-ngw-submitted');
        lock(false);
        setPanelVisible(false);
        return;
      }
      if (error.retryable === false && !batchCreatedOnServer && completed === 0 && !error.duplicatePrevented) {
        remember(null);
        submissionLocked = false;
        form.removeAttribute('data-ngw-submitted');
        lock(false);
        updateUnifiedStatus('error', error.message, false);
        return;
      }
      if (error.duplicatePrevented) {
        remember(null);
        updateUnifiedStatus(
          'error',
          isBn
            ? 'ডুপ্লিকেট এড়াতে একই ব্যাচ দ্বিতীয়বার শুরু করা হয়নি। চলমান ব্যাচ শেষ হওয়া পর্যন্ত অপেক্ষা করুন অথবা পেজ রিলোড করুন।'
            : error.message,
          false
        );
        setControlVisible(reloadBtn, true, 'inline-flex');
      } else if (error.retryable !== false) {
        updateUnifiedStatus(
          'error',
          completed + ' / ' + (total || '?') + (isBn ? ' টি নিশ্চিত। ' : ' confirmed. ') + error.message,
          completed > 0
        );
        setControlVisible(resume, true, 'inline-flex');
        resume.onclick = function () { run(startData ? 'start' : 'step'); };
      } else {
        remember(null);
        updateUnifiedStatus(
          'error',
          completed + ' / ' + (total || '?') + (isBn ? ' টি নিশ্চিত। ' : ' confirmed. ') + error.message + (isBn
            ? ' হটস্পট ইউজার লিস্ট চেক করুন এবং নতুন ব্যাচ শুরু করার আগে পেজটি রিলোড করুন।'
            : ' Check Hotspot Users, then reload this page before starting another batch.'),
          completed > 0
        );
        setControlVisible(reloadBtn, true, 'inline-flex');
      }
    } finally {
      if (!batchCompleted) {
        busy = false;
      }
    }
  }

  if (generateBtn) {
    generateBtn.addEventListener('click', function (event) {
      if (busy || submissionLocked || batchCompleted || form.getAttribute('data-ngw-submitted') === '1') {
        event.preventDefault();
        event.stopImmediatePropagation();
        return false;
      }
    });
  }

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    if (busy || submissionLocked || batchCompleted || form.getAttribute('data-ngw-submitted') === '1') {
      return false;
    }
    if (!form.reportValidity()) return false;
    submissionLocked = true;
    form.setAttribute('data-ngw-submitted', '1');
    startData = new FormData(form);
    total = Number(startData.get('qty'));
    completed = 0;
    run('start');
  });

  window.addEventListener('pageshow', function (event) {
    if (event.persisted && (submissionLocked || batchCompleted || form.getAttribute('data-ngw-submitted') === '1')) {
      lock(true);
      window.location.reload();
    }
  });

  try {
    var saved = sessionStorage.getItem(key);
    if (saved && /^[a-f0-9]{32}$/.test(saved)) {
      job = saved;
      run('status');
    }
  } catch (e) {}
})();
