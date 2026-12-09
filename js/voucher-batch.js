(function () {
  'use strict';
  var config = window.ngwVoucherBatch;
  var form = document.getElementById('voucher-generate-form');
  if (!config || !form) return;
  var status = document.getElementById('voucher-batch-status');
  var progress = document.getElementById('voucher-batch-progress');
  var resume = document.getElementById('voucher-batch-resume');
  var reloadBtn = document.getElementById('voucher-batch-reload');
  var generateBtn = document.getElementById('voucher-generate-btn') || form.querySelector('button[name="save"]');
  var generatingBadge = document.getElementById('voucher-generating-badge');
  var generatingBadgeText = document.getElementById('voucher-generating-badge-text');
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

  function setGenerateHidden(hide) {
    if (!generateBtn) return;
    if (hide) {
      generateBtn.classList.add('ngw-gen-hidden');
      generateBtn.hidden = true;
      generateBtn.disabled = true;
      generateBtn.setAttribute('aria-hidden', 'true');
      generateBtn.tabIndex = -1;
      try { generateBtn.style.setProperty('display', 'none', 'important'); } catch (e) { generateBtn.style.display = 'none'; }
    } else {
      generateBtn.classList.remove('ngw-gen-hidden');
      generateBtn.hidden = false;
      generateBtn.disabled = false;
      generateBtn.removeAttribute('aria-hidden');
      generateBtn.removeAttribute('tabindex');
      try { generateBtn.style.removeProperty('display'); } catch (e) { generateBtn.style.display = ''; }
    }
  }

  function setGeneratingBadge(show, text, doneIcon) {
    if (headerLoader) headerLoader.style.display = show ? 'inline-block' : 'none';
    if (!generatingBadge) return;
    if (show) {
      generatingBadge.classList.remove('ngw-gen-hidden');
      generatingBadge.hidden = false;
      try { generatingBadge.style.setProperty('display', 'inline-flex', 'important'); } catch (e) { generatingBadge.style.display = 'inline-flex'; }
      var iconEl = generatingBadge.querySelector('i');
      if (iconEl) {
        iconEl.className = doneIcon ? 'fa fa-check' : 'fa fa-circle-o-notch fa-spin';
      }
      if (generatingBadgeText && text) generatingBadgeText.textContent = text;
    } else {
      generatingBadge.classList.add('ngw-gen-hidden');
      generatingBadge.hidden = true;
      try { generatingBadge.style.setProperty('display', 'none', 'important'); } catch (e) { generatingBadge.style.display = 'none'; }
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

  function lock(value) {
    Array.prototype.forEach.call(form.elements, function (element) {
      if (element !== resume && element !== reloadBtn) element.disabled = value;
    });
  }

  function onBeforeUnload(event) {
    if (busy && !batchCompleted) {
      event.preventDefault();
      event.returnValue = '';
      return '';
    }
  }

  async function request(action) {
    var body = new FormData();
    if (action === 'start' && startData) startData.forEach(function (value, name) { body.append(name, value); });
    body.set('action', action); body.set('job', job); body.set('router', config.router); body.set('csrf', config.csrf);
    var controller = new AbortController();
    var timer = setTimeout(function () { controller.abort(); }, 35000);
    try {
      var response = await fetch('./process/voucher_batch.php', {method: 'POST', credentials: 'same-origin', body: body, signal: controller.signal});
      var data;
      try { data = await response.json(); } catch (e) { throw new Error(isBn ? 'সার্ভারের রেসপন্স বিচ্ছিন্ন হয়েছে। আপনার ব্যাচ সংরক্ষিত আছে।' : 'The server response was interrupted. Your batch is saved.'); }
      if (typeof data.completed === 'number') completed = data.completed;
      if (typeof data.total === 'number') total = data.total;
      if (data.batch_created === true || completed > 0 || total > 0) batchCreatedOnServer = true;
      progress.max = total || 1; progress.value = completed;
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
    setGenerateHidden(true);
    setControlVisible(resume, false);
    setControlVisible(reloadBtn, false);
    progress.style.display = 'block';
    status.className = 'ngw-gen-status ngw-gen-status-running';
    lock(true);
    remember(job);
    window.addEventListener('beforeunload', onBeforeUnload);
    var retries = 0;
    try {
      while (true) {
        var badgeLabel = isBn
          ? ('ভাউচার জেনারেট হচ্ছে (' + completed + '/' + (total || '…') + ')')
          : ('Generating (' + completed + '/' + (total || '…') + ')');
        setGeneratingBadge(true, badgeLabel, false);
        status.textContent = isBn
          ? ('ভাউচার জেনারেট হচ্ছে: ' + completed + ' / ' + (total || '…') + '। অনুগ্রহ করে এই পেজটি খোলা রাখুন।')
          : ('Generating vouchers: ' + completed + ' / ' + (total || '…') + '. Keep this page open.');
        var data;
        try { data = await request(action); retries = 0; }
        catch (error) {
          if (error.retryable === false || retries >= 2) throw error;
          retries++;
          status.textContent = isBn
            ? ('সংযোগ বিচ্ছিন্ন হয়েছে। একই ব্যাচ পুনরায় শুরু হচ্ছে (' + completed + ' টি নিশ্চিত)…')
            : ('Connection interrupted. Resuming the same batch (' + completed + ' confirmed)…');
          await new Promise(function (resolve) { setTimeout(resolve, 1500); });
          continue;
        }
        if (data.done) {
          batchCompleted = true;
          remember(null);
          window.removeEventListener('beforeunload', onBeforeUnload);
          setGeneratingBadge(true, isBn ? ('সম্পন্ন (' + data.total + '/' + data.total + ')') : ('Completed (' + data.total + '/' + data.total + ')'), true);
          status.className = 'ngw-gen-status ngw-gen-status-success';
          status.textContent = isBn
            ? ('সফলভাবে ' + data.total + ' টি ভাউচার জেনারেট হয়েছে। পেজ লোড হচ্ছে…')
            : ('Successfully generated ' + data.total + ' vouchers. Opening Generate page…');
          window.location.replace(data.redirect);
          return;
        }
        action = 'step'; startData = null;
      }
    } catch (error) {
      window.removeEventListener('beforeunload', onBeforeUnload);
      setGeneratingBadge(false);
      if (action === 'status' && error.missingJob) {
        remember(null);
        job = config.job;
        batchCreatedOnServer = false;
        submissionLocked = false;
        form.removeAttribute('data-ngw-submitted');
        lock(false);
        setGenerateHidden(false);
        progress.style.display = 'none';
        status.className = '';
        status.textContent = '';
        return;
      }
      if (error.retryable === false && !batchCreatedOnServer && completed === 0 && !error.duplicatePrevented) {
        remember(null);
        submissionLocked = false;
        form.removeAttribute('data-ngw-submitted');
        lock(false);
        setGenerateHidden(false);
        progress.style.display = 'none';
        status.className = 'ngw-gen-status ngw-gen-status-error';
        status.textContent = error.message;
        return;
      }
      status.className = 'ngw-gen-status ngw-gen-status-error';
      if (error.duplicatePrevented) {
        remember(null);
        status.textContent = isBn
          ? 'ডুপ্লিকেট এড়াতে একই ব্যাচ দ্বিতীয়বার শুরু করা হয়নি। চলমান ব্যাচ শেষ হওয়া পর্যন্ত অপেক্ষা করুন অথবা পেজ রিলোড করুন।'
          : error.message;
        setControlVisible(reloadBtn, true, 'inline-flex');
      } else if (error.retryable !== false) {
        status.textContent = completed + ' / ' + (total || '?') + (isBn ? ' টি নিশ্চিত। ' : ' confirmed. ') + error.message;
        setControlVisible(resume, true, 'inline-flex');
        resume.onclick = function () { run(startData ? 'start' : 'step'); };
      } else {
        remember(null);
        status.textContent = completed + ' / ' + (total || '?') + (isBn ? ' টি নিশ্চিত। ' : ' confirmed. ') + error.message + (isBn
          ? ' হটস্পট ইউজার লিস্ট চেক করুন এবং নতুন ব্যাচ শুরু করার আগে পেজটি রিলোড করুন।'
          : ' Check Hotspot Users, then reload this page before starting another batch.');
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
    setGenerateHidden(true);
    setGeneratingBadge(true, isBn ? 'ভাউচার জেনারেট হচ্ছে...' : 'Generating vouchers...', false);
    run('start');
  });

  window.addEventListener('pageshow', function (event) {
    if (event.persisted && (submissionLocked || batchCompleted || form.getAttribute('data-ngw-submitted') === '1')) {
      setGenerateHidden(true);
      lock(true);
      window.location.reload();
    }
  });

  try {
    var saved = sessionStorage.getItem(key);
    if (saved && /^[a-f0-9]{32}$/.test(saved)) {
      job = saved;
      setGenerateHidden(true);
      run('status');
    }
  } catch (e) {}
})();
