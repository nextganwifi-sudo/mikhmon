(function () {
  'use strict';

  var DEFAULT_PAGE_SIZE = 50;
  var ALLOWED_SIZES = [50, 100, 200];
  var STORAGE_KEY = 'ngw_table_page_size';
  var MIN_ROWS_FOR_BAR = 20;

  var registry = Object.create(null);

  function getSavedPageSize() {
    try {
      var raw = parseInt(localStorage.getItem(STORAGE_KEY) || '', 10);
      if (ALLOWED_SIZES.indexOf(raw) !== -1) return raw;
    } catch (e) {}
    return DEFAULT_PAGE_SIZE;
  }

  function savePageSize(sz) {
    try {
      if (ALLOWED_SIZES.indexOf(sz) !== -1) {
        localStorage.setItem(STORAGE_KEY, String(sz));
      }
    } catch (e) {}
  }

  function isBn() {
    return document.body && document.body.getAttribute('data-ngw-lang') === 'bn';
  }

  function formatNum(n) {
    try {
      return Number(n).toLocaleString();
    } catch (e) {
      return String(n);
    }
  }

  function resolveTable(tableOrId) {
    if (!tableOrId) return null;
    if (typeof tableOrId === 'string') return document.getElementById(tableOrId);
    return tableOrId;
  }

  function getTableKey(table) {
    if (!table) return '';
    if (table.id) return table.id;
    if (!table._ngwPagerKey) {
      table._ngwPagerKey = 'ngw-tbl-' + Math.random().toString(36).slice(2, 9);
    }
    return table._ngwPagerKey;
  }

  function isSpecialRow(tr) {
    if (!tr || tr.nodeType !== 1) return true;
    if (tr.id === 'ngwActEmptySearchRow') return true;
    if (tr.getAttribute('data-ngw-pager-static') === '1') return true;
    if (tr.cells && tr.cells.length === 1) {
      var cs = parseInt(tr.cells[0].getAttribute('colspan') || '1', 10);
      if (cs > 1) return true;
    }
    return false;
  }

  function buildSearchText(tr) {
    var attr = tr.getAttribute('data-search');
    var txt = (tr.textContent || '');
    return ((attr ? attr + ' ' : '') + txt).toLowerCase();
  }

  function compareCellText(aStr, bStr) {
    var aTrim = aStr.trim();
    var bTrim = bStr.trim();
    if (aTrim === bTrim) return 0;

    // Fast IPv4 comparison when both look like IPv4 addresses
    var ipRe = /^\d{1,3}(?:\.\d{1,3}){3}$/;
    if (ipRe.test(aTrim) && ipRe.test(bTrim)) {
      var ap = aTrim.split('.');
      var bp = bTrim.split('.');
      for (var i = 0; i < 4; i++) {
        var diff = parseInt(ap[i], 10) - parseInt(bp[i], 10);
        if (diff !== 0) return diff;
      }
      return 0;
    }

    return aTrim.localeCompare(bTrim, undefined, { numeric: true, sensitivity: 'base' });
  }

  function createBarEl(entry) {
    var bar = document.createElement('div');
    bar.className = 'ngw-pager-bar';
    bar.setAttribute('data-ngw-pager-for', entry.key);
    bar.setAttribute('role', 'navigation');
    bar.setAttribute('aria-label', isBn() ? 'টেবিল পেজিনেশন' : 'Table Pagination');

    var info = document.createElement('div');
    info.className = 'ngw-pager-info';

    var controls = document.createElement('div');
    controls.className = 'ngw-pager-controls';

    var sizeWrap = document.createElement('label');
    sizeWrap.className = 'ngw-pager-size-wrap';

    var sizeLbl = document.createElement('span');
    sizeLbl.className = 'ngw-pager-size-lbl';
    sizeLbl.textContent = isBn() ? 'প্রতি পেজে:' : 'Show:';

    var sel = document.createElement('select');
    sel.className = 'ngw-pager-size-select';
    sel.setAttribute('aria-label', isBn() ? 'প্রতি পেজে কতটি রো দেখাবে' : 'Rows per page');
    for (var i = 0; i < ALLOWED_SIZES.length; i++) {
      var opt = document.createElement('option');
      opt.value = String(ALLOWED_SIZES[i]);
      opt.textContent = String(ALLOWED_SIZES[i]);
      sel.appendChild(opt);
    }
    sel.value = String(entry.pageSize);
    sel.addEventListener('change', function () {
      var nextSize = parseInt(sel.value, 10) || DEFAULT_PAGE_SIZE;
      entry.pageSize = nextSize;
      entry.page = 1;
      savePageSize(nextSize);
      render(entry);
    });

    sizeWrap.appendChild(sizeLbl);
    sizeWrap.appendChild(sel);

    var nav = document.createElement('div');
    nav.className = 'ngw-pager-nav';

    var prevBtn = document.createElement('button');
    prevBtn.type = 'button';
    prevBtn.className = 'ngw-pager-btn ngw-gl-raw';
    prevBtn.setAttribute('data-pager-act', 'prev');
    prevBtn.setAttribute('title', isBn() ? 'আগের পেজ' : 'Previous Page');
    prevBtn.setAttribute('aria-label', isBn() ? 'আগের পেজ' : 'Previous Page');
    prevBtn.innerHTML = '<i class="fa fa-chevron-left" aria-hidden="true"></i> <span class="ngw-pager-btn-txt">' + (isBn() ? 'আগে' : 'Prev') + '</span>';
    prevBtn.addEventListener('click', function () {
      if (entry.page > 1) {
        entry.page--;
        render(entry, true);
      }
    });

    var pageChip = document.createElement('span');
    pageChip.className = 'ngw-pager-page';

    var nextBtn = document.createElement('button');
    nextBtn.type = 'button';
    nextBtn.className = 'ngw-pager-btn ngw-gl-raw';
    nextBtn.setAttribute('data-pager-act', 'next');
    nextBtn.setAttribute('title', isBn() ? 'পরের পেজ' : 'Next Page');
    nextBtn.setAttribute('aria-label', isBn() ? 'পরের পেজ' : 'Next Page');
    nextBtn.innerHTML = '<span class="ngw-pager-btn-txt">' + (isBn() ? 'পরে' : 'Next') + '</span> <i class="fa fa-chevron-right" aria-hidden="true"></i>';
    nextBtn.addEventListener('click', function () {
      var totalPages = Math.max(1, Math.ceil(entry.filteredRows.length / entry.pageSize));
      if (entry.page < totalPages) {
        entry.page++;
        render(entry, true);
      }
    });

    nav.appendChild(prevBtn);
    nav.appendChild(pageChip);
    nav.appendChild(nextBtn);

    controls.appendChild(sizeWrap);
    controls.appendChild(nav);

    bar.appendChild(info);
    bar.appendChild(controls);

    entry.bar = bar;
    entry.infoEl = info;
    entry.sizeSelect = sel;
    entry.prevBtn = prevBtn;
    entry.nextBtn = nextBtn;
    entry.pageChip = pageChip;

    return bar;
  }

  function mountBar(entry) {
    if (!entry.table) return;
    if (!entry.bar) createBarEl(entry);
    var scrollContainer = entry.table.closest ? entry.table.closest('.overflow, .card-body.overflow, .table-responsive') : null;
    var anchor = scrollContainer || entry.table;
    if (anchor && anchor.parentNode) {
      var next = anchor.nextElementSibling;
      if (next && next.classList && next.classList.contains('ngw-pager-bar') && next.getAttribute('data-ngw-pager-for') === entry.key) {
        return;
      }
      anchor.parentNode.insertBefore(entry.bar, anchor.nextSibling);
    }
  }

  function scrollTableTop(entry) {
    try {
      var sc = entry.table.closest ? entry.table.closest('.overflow, .card-body.overflow') : null;
      if (sc && sc.scrollTop > 0) sc.scrollTop = 0;
    } catch (e) {}
  }

  function computeFiltered(entry) {
    var q = (entry.query || '').trim().toLowerCase();
    var tokens = q !== '' ? (entry.multiToken ? q.split(/\s+/).filter(Boolean) : [q]) : [];
    var pred = entry.predicate;
    var matched = [];

    for (var i = 0; i < entry.allRows.length; i++) {
      var row = entry.allRows[i];
      if (pred && !pred(row, q)) continue;
      if (tokens.length > 0) {
        var hay = row._ngwSearch;
        var ok = true;
        for (var t = 0; t < tokens.length; t++) {
          if (hay.indexOf(tokens[t]) === -1) {
            ok = false;
            break;
          }
        }
        if (!ok) continue;
      }
      matched.push(row);
    }

    entry.filteredRows = matched;
  }

  function render(entry, doScrollTop) {
    var tbody = entry.table && entry.table.tBodies ? entry.table.tBodies[0] : null;
    if (!tbody) return;

    computeFiltered(entry);

    var total = entry.allRows.length;
    var matched = entry.filteredRows.length;
    var pageSize = entry.pageSize || DEFAULT_PAGE_SIZE;
    var totalPages = Math.max(1, Math.ceil(matched / pageSize));

    if (entry.page > totalPages) entry.page = totalPages;
    if (entry.page < 1) entry.page = 1;

    var startIdx = (entry.page - 1) * pageSize;
    var endIdx = Math.min(matched, startIdx + pageSize);

    // Detach current rows and mount ONLY this page's slice for crisp rendering across all 4 UIs
    var frag = document.createDocumentFragment();
    for (var i = startIdx; i < endIdx; i++) {
      var r = entry.filteredRows[i];
      r.style.display = '';
      frag.appendChild(r);
    }
    for (var s = 0; s < entry.specialRows.length; s++) {
      frag.appendChild(entry.specialRows[s]);
    }

    while (tbody.firstChild) {
      tbody.removeChild(tbody.firstChild);
    }
    tbody.appendChild(frag);

    if (doScrollTop) scrollTableTop(entry);

    mountBar(entry);
    var shouldShowBar = total > MIN_ROWS_FOR_BAR || (entry.pageSize !== DEFAULT_PAGE_SIZE && total > 0);
    if (entry.bar) {
      entry.bar.style.display = shouldShowBar ? 'flex' : 'none';
      if (entry.sizeSelect && String(entry.sizeSelect.value) !== String(pageSize)) {
        entry.sizeSelect.value = String(pageSize);
      }
      var showStart = matched === 0 ? 0 : (startIdx + 1);
      var showEnd = matched === 0 ? 0 : endIdx;
      var qActive = (entry.query || '').trim() !== '' || (matched !== total);
      if (isBn()) {
        entry.infoEl.textContent = qActive
          ? (formatNum(showStart) + '–' + formatNum(showEnd) + ' / ' + formatNum(matched) + ' ম্যাচ (মোট ' + formatNum(total) + ')')
          : (formatNum(showStart) + '–' + formatNum(showEnd) + ' / মোট ' + formatNum(total));
        entry.pageChip.textContent = formatNum(entry.page) + ' / ' + formatNum(totalPages);
      } else {
        entry.infoEl.textContent = qActive
          ? ('Showing ' + formatNum(showStart) + '–' + formatNum(showEnd) + ' of ' + formatNum(matched) + ' matches (' + formatNum(total) + ' total)')
          : ('Showing ' + formatNum(showStart) + '–' + formatNum(showEnd) + ' of ' + formatNum(total));
        entry.pageChip.textContent = 'Page ' + formatNum(entry.page) + ' / ' + formatNum(totalPages);
      }
      entry.prevBtn.disabled = entry.page <= 1;
      entry.nextBtn.disabled = entry.page >= totalPages;
    }

    if (typeof entry.onUpdate === 'function') {
      try {
        entry.onUpdate({
          total: total,
          matched: matched,
          start: matched === 0 ? 0 : startIdx + 1,
          end: matched === 0 ? 0 : endIdx,
          page: entry.page,
          totalPages: totalPages,
          pageSize: pageSize,
          query: (entry.query || '').trim()
        });
      } catch (e) {}
    }
  }

  function removeStaleBars(key, keepBar) {
    var existing = document.querySelectorAll('.ngw-pager-bar[data-ngw-pager-for="' + key + '"]');
    for (var i = 0; i < existing.length; i++) {
      if (existing[i] !== keepBar && existing[i].parentNode) {
        existing[i].parentNode.removeChild(existing[i]);
      }
    }
  }

  function collectRows(tbody) {
    var allRows = [];
    var specialRows = [];
    if (!tbody) return { allRows: allRows, specialRows: specialRows };
    var raw = Array.prototype.slice.call(tbody.rows, 0);
    for (var i = 0; i < raw.length; i++) {
      var tr = raw[i];
      if (isSpecialRow(tr)) {
        specialRows.push(tr);
      } else {
        if (!tr._ngwSearch) tr._ngwSearch = buildSearchText(tr);
        allRows.push(tr);
      }
    }
    return { allRows: allRows, specialRows: specialRows };
  }

  function initTable(tableOrId, opts) {
    var table = resolveTable(tableOrId);
    if (!table || !table.tBodies || !table.tBodies[0]) return null;
    if (table.getAttribute('data-ngw-no-pager') === '1') return null;

    var key = getTableKey(table);
    var existing = registry[key];
    var isFreshDom = !existing || existing.table !== table;

    opts = opts || {};
    var tbody = table.tBodies[0];
    var rowsBundle = isFreshDom ? collectRows(tbody) : { allRows: existing.allRows, specialRows: existing.specialRows };

    var entry = existing || {
      key: key,
      page: 1,
      pageSize: getSavedPageSize(),
      query: '',
      multiToken: false,
      predicate: null,
      onUpdate: null,
      bar: null,
      filteredRows: []
    };

    if (isFreshDom) {
      entry.table = table;
      entry.allRows = rowsBundle.allRows;
      entry.specialRows = rowsBundle.specialRows;
      if (entry.bar) removeStaleBars(key, null);
      entry.bar = null;
      table.setAttribute('data-ngw-paged', '1');
    }

    if (typeof opts.query === 'string') entry.query = opts.query;
    if (typeof opts.multiToken === 'boolean') entry.multiToken = opts.multiToken;
    if (typeof opts.predicate === 'function' || opts.predicate === null) entry.predicate = opts.predicate;
    if (typeof opts.onUpdate === 'function' || opts.onUpdate === null) entry.onUpdate = opts.onUpdate;
    if (typeof opts.page === 'number' && opts.page >= 1) entry.page = opts.page;
    if (typeof opts.pageSize === 'number' && ALLOWED_SIZES.indexOf(opts.pageSize) !== -1) entry.pageSize = opts.pageSize;

    registry[key] = entry;
    removeStaleBars(key, entry.bar);

    // Bind default #filterTable input if present and no custom input binding disabled it
    if (table.id === 'dataTable' && opts.bindDefaultFilter !== false) {
      bindFilterInput(table, 'filterTable');
    }

    render(entry);
    return entry;
  }

  function bindFilterInput(tableOrId, inputOrId) {
    var table = resolveTable(tableOrId);
    if (!table) return;
    var key = getTableKey(table);
    var entry = registry[key];
    if (!entry) return;
    var inp = typeof inputOrId === 'string' ? document.getElementById(inputOrId) : inputOrId;
    if (!inp || inp.getAttribute('data-ngw-pager-bound') === key) return;
    inp.setAttribute('data-ngw-pager-bound', key);
    var handler = function () {
      entry.query = inp.value || '';
      entry.page = 1;
      render(entry, true);
    };
    inp.addEventListener('input', handler);
    inp.addEventListener('keyup', handler);
    if (inp.value && inp.value.trim() !== '') {
      entry.query = inp.value;
    }
  }

  function autoAttach() {
    var ids = ['dataTable', 'tFilter'];
    for (var i = 0; i < ids.length; i++) {
      var el = document.getElementById(ids[i]);
      if (el && el.tagName === 'TABLE' && el.getAttribute('data-ngw-no-pager') !== '1') {
        initTable(el);
      }
    }
  }

  window.ngwTablePager = {
    init: initTable,
    refresh: function (tableOrId, opts) {
      var table = resolveTable(tableOrId);
      if (!table) return null;
      var key = getTableKey(table);
      if (registry[key]) {
        // Force fresh row snapshot from newly replaced DOM table
        registry[key].table = null;
      }
      return initTable(table, opts);
    },
    handles: function (tableOrId) {
      var table = resolveTable(tableOrId);
      if (!table) return false;
      var key = table.id || table._ngwPagerKey || '';
      return !!(key && registry[key] && registry[key].table === table);
    },
    setQuery: function (tableOrId, q, resetPage) {
      var table = resolveTable(tableOrId);
      if (!table) return;
      var entry = registry[getTableKey(table)];
      if (!entry) return;
      entry.query = typeof q === 'string' ? q : '';
      if (resetPage !== false) entry.page = 1;
      render(entry, resetPage !== false);
    },
    setFilter: function (tableOrId, predicate, q, resetPage) {
      var table = resolveTable(tableOrId);
      if (!table) return;
      var entry = registry[getTableKey(table)];
      if (!entry) return;
      if (typeof predicate === 'function' || predicate === null) entry.predicate = predicate;
      if (typeof q === 'string') entry.query = q;
      if (resetPage !== false) entry.page = 1;
      render(entry, resetPage !== false);
    },
    sort: function (tableOrId, colIdx, dir) {
      var table = resolveTable(tableOrId);
      if (!table) return false;
      var entry = registry[getTableKey(table)];
      if (!entry || entry.table !== table) return false;
      var mult = -(+dir || -1);
      entry.allRows.sort(function (a, b) {
        var ac = a.cells && a.cells[colIdx] ? a.cells[colIdx].textContent : '';
        var bc = b.cells && b.cells[colIdx] ? b.cells[colIdx].textContent : '';
        return mult * compareCellText(ac, bc);
      });
      entry.page = 1;
      render(entry, true);
      return true;
    },
    getState: function (tableOrId) {
      var table = resolveTable(tableOrId);
      if (!table) return null;
      var entry = registry[getTableKey(table)];
      if (!entry) return null;
      return {
        page: entry.page,
        pageSize: entry.pageSize,
        total: entry.allRows.length,
        matched: entry.filteredRows.length,
        query: entry.query
      };
    },
    autoAttach: autoAttach
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', autoAttach);
  } else {
    autoAttach();
  }
})();
