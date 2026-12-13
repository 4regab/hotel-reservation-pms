// Small progressive enhancements. Every page works without this file.
(function () {
  'use strict';

  // Phone menu (a native <details>): Escape or a click outside closes it, and focus goes back to the menu button.
  document.querySelectorAll('[data-menu]').forEach(function (menu) {
    var btn = menu.querySelector('summary');
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && menu.open) { menu.open = false; btn.focus(); }
    });
    document.addEventListener('click', function (ev) { if (menu.open && !menu.contains(ev.target)) menu.open = false; });
  });

  // Password visibility controls. Each button derives and changes only its aria-controls input.
  // A button is shown only while its input has text; an emptied field that was revealed goes back to masked.
  document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
    var input = document.getElementById(button.getAttribute('aria-controls'));
    if (!input || input.tagName !== 'INPUT') return;
    // The icon shows the field's current state: slashed eye while masked, open eye while revealed.
    var maskedIcon = button.querySelector('[data-password-icon="masked"]');
    var revealedIcon = button.querySelector('[data-password-icon="revealed"]');

    function render() {
      var visible = input.type === 'text';
      button.setAttribute('aria-pressed', visible ? 'true' : 'false');
      button.setAttribute('aria-label', button.getAttribute(visible ? 'data-hide-label' : 'data-show-label'));
      // SVG elements have no `hidden` property, so switch the attribute instead.
      if (maskedIcon) maskedIcon.toggleAttribute('hidden', visible);
      if (revealedIcon) revealedIcon.toggleAttribute('hidden', !visible);
    }

    function sync() {
      if (input.value === '' && input.type === 'text') input.type = 'password';
      render();
      button.hidden = input.value === '';
    }

    button.addEventListener('click', function () {
      input.type = input.type === 'text' ? 'password' : 'text';
      render();
    });
    input.addEventListener('input', sync);
    input.addEventListener('change', sync);
    window.addEventListener('pageshow', sync);
    // Some browsers fill saved passwords just after load without firing an event.
    window.addEventListener('load', function () { setTimeout(sync, 150); });
    sync();
  });

  // Keep check-out after check-in in date pickers.
  document.querySelectorAll('[data-date-pair]').forEach(function (form) {
    var inEl = form.querySelector('[data-checkin]');
    var outEl = form.querySelector('[data-checkout]');
    if (!inEl || !outEl) return;
    var same = form.hasAttribute('data-inclusive');   // staff filters: the last day may be the first day (a range of one day)
    function nextDay(v) {
      var d = new Date(v + 'T00:00:00Z');
      d.setUTCDate(d.getUTCDate() + (same ? 0 : 1));
      return d.toISOString().slice(0, 10);
    }
    inEl.addEventListener('change', function () {
      if (!inEl.value) return;
      var min = nextDay(inEl.value);
      outEl.min = min;
      if (!outEl.value || outEl.value < min) outEl.value = min;
    });
  });

  // Hold countdown. Visible text updates every second; screen readers hear only a few milestones.
  document.querySelectorAll('[data-countdown]').forEach(function (box) {
    var end = Date.now() + parseInt(box.getAttribute('data-countdown'), 10) * 1000;
    var text = box.querySelector('[data-countdown-text]');
    var live = box.querySelector('[data-countdown-live]');
    var note = box.querySelector('[data-countdown-note]');
    var milestones = { 300: '5 minutes left to pay.', 120: '2 minutes left to pay.', 60: '1 minute left to pay.', 30: '30 seconds left.', 10: '10 seconds left.' };
    var said = {};
    var timer = setInterval(tick, 500);
    function tick() {
      var left = Math.max(0, Math.round((end - Date.now()) / 1000));
      if (text) text.textContent = Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
      box.classList.toggle('is-low', left <= 120);   // the pill turns red for the last two minutes
      if (milestones[left] && !said[left] && live) {
        said[left] = true;
        live.setAttribute('aria-live', 'polite');
        live.textContent = milestones[left];
      }
      if (left === 0) {
        clearInterval(timer);
        if (note) note.textContent = 'Your hold has expired. Reloading.';
        if (live) { live.setAttribute('aria-live', 'assertive'); live.textContent = 'Your hold has expired.'; }
        document.querySelectorAll('form button, button[form]').forEach(function (b) { if (!b.closest('header')) b.disabled = true; });
        setTimeout(function () { location.reload(); }, 1500);
      }
    }
    tick();
  });

  // Poll a status URL until the booking reaches the wanted state, then reload the page.
  document.querySelectorAll('[data-status-poll]').forEach(function (box) {
    var url = box.getAttribute('data-status-poll');
    var target = box.getAttribute('data-status-target');
    var textEl = box.querySelector('[data-status-text]');
    var tries = 0;
    var timer = setInterval(function () {
      tries++;
      fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (d && d.status && d.status !== 'HELD') { clearInterval(timer); location.reload(); }
          else if (tries >= 45) {
            clearInterval(timer);
            if (textEl) textEl.textContent = 'This is taking longer than usual. Your payment is safe. Check My bookings in a few minutes, or reload this page.';
          }
        })
        .catch(function () { /* keep trying */ });
    }, 2000);
  });

  // A page that waits for a background update reloads itself a few times: <p data-reload-after="3000">
  var waiting = document.querySelector('[data-reload-after]');
  var reloadKey = 'reload:' + location.pathname;
  if (!waiting) {
    try { sessionStorage.removeItem(reloadKey); } catch (e) { /* private mode */ }
  } else {
    var tries = 0;
    try { tries = +(sessionStorage.getItem(reloadKey) || 0); } catch (e) { /* private mode */ }
    if (tries >= 6) {
      try { sessionStorage.removeItem(reloadKey); } catch (e) { /* private mode */ }
      waiting.textContent = 'This is taking longer than usual. Reload the page in a minute.';
    } else {
      try { sessionStorage.setItem(reloadKey, String(tries + 1)); } catch (e) { /* private mode */ }
      setTimeout(function () { location.reload(); }, parseInt(waiting.getAttribute('data-reload-after'), 10) || 3000);
    }
  }

  // Ask before risky actions: <form data-confirm="Cancel this booking?">
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    var msg = f && f.getAttribute && f.getAttribute('data-confirm');
    // "{amount}" in the question is replaced by what was typed in the form's amount box.
    if (msg && msg.indexOf('{amount}') !== -1) {
      var amt = f.querySelector('[name="amount"]');
      msg = msg.replace('{amount}', 'PHP ' + (amt ? amt.value.trim() : ''));
    }
    if (msg && !window.confirm(msg)) ev.preventDefault();
  });

  // Test checkout: card number spacing, brand, expiry slash, and checks before sending. The server checks again.
  document.querySelectorAll('[data-card-form]').forEach(function (form) {
    var num = form.querySelector('[data-card-number]');
    var exp = form.querySelector('[data-card-expiry]');
    var brand = form.querySelector('[data-card-brand]');
    function digits(v) { return v.replace(/\D+/g, ''); }
    function luhn(n) {
      var sum = 0;
      for (var i = 0; i < n.length; i++) {
        var d = +n[n.length - 1 - i];
        if (i % 2 === 1) { d *= 2; if (d > 9) d -= 9; }
        sum += d;
      }
      return n.length >= 12 && sum % 10 === 0;
    }
    num.addEventListener('input', function () {
      var n = digits(num.value).slice(0, 16);
      num.value = n.replace(/(\d{4})(?=\d)/g, '$1 ');
      brand.textContent = /^4/.test(n) ? 'Visa' : (/^(5[1-5]|2(2[2-9]|[3-6]\d|7[01]|720))/.test(n) ? 'Mastercard' : '');
    });
    exp.addEventListener('input', function () {
      var n = digits(exp.value).slice(0, 4);
      exp.value = n.length > 2 ? n.slice(0, 2) + '/' + n.slice(2) : n;
    });
    form.addEventListener('submit', function (ev) {
      var problems = [];
      var n = digits(num.value);
      var listed = (form.getAttribute('data-test-cards') || '').split(',');
      if (n.length !== 16 || (!luhn(n) && listed.indexOf(n) < 0)) problems.push([num, 'Enter a valid 16-digit card number.']);
      var m = /^(\d{2})\/(\d{2})$/.exec(exp.value);
      var now = new Date();
      if (!m || +m[1] < 1 || +m[1] > 12) problems.push([exp, 'Enter the expiry date as MM/YY.']);
      else if (new Date(2000 + +m[2], +m[1], 0, 23, 59) < now) problems.push([exp, 'This expiry date is in the past.']);
      var cvc = form.querySelector('[name=cardCvc]');
      if (!/^\d{3}$/.test(cvc.value.trim())) problems.push([cvc, 'Enter the 3-digit security code from the back of the card.']);
      var name = form.querySelector('[name=cardName]');
      if (!name.value.trim()) problems.push([name, 'Enter the name on the card.']);
      form.querySelectorAll('[data-client-error]').forEach(function (p) { p.remove(); });
      form.querySelectorAll('[aria-invalid]').forEach(function (i) { i.removeAttribute('aria-invalid'); });
      if (!problems.length) return;
      ev.preventDefault();
      ev.stopImmediatePropagation();
      problems.forEach(function (pr) {
        var p = document.createElement('p');
        p.className = 'mt-1.5 text-sm font-medium text-red-800';
        p.id = 'ce-' + pr[0].id;
        p.setAttribute('data-client-error', '');
        p.textContent = pr[1];
        (pr[0].closest('.relative') || pr[0]).insertAdjacentElement('afterend', p);
        pr[0].setAttribute('aria-invalid', 'true');
        pr[0].setAttribute('aria-describedby', p.id);
      });
      problems[0][0].focus();
    }, true);
  });

  // Test checkout: show a short "processing" state before the payment is sent, like a hosted checkout does.
  document.querySelectorAll('form[data-processing]').forEach(function (form) {
    var panel = document.querySelector('[data-processing-panel]');
    form.addEventListener('submit', function (ev) {
      if (form.dataset.sending || !panel) return;
      ev.preventDefault();
      form.dataset.sending = '1';
      var btn = ev.submitter;
      if (btn && btn.name) {
        var keep = document.createElement('input');
        keep.type = 'hidden'; keep.name = btn.name; keep.value = btn.value;
        form.appendChild(keep);
      }
      panel.classList.remove('hidden');
      panel.classList.add('flex');
      setTimeout(function () { form.submit(); }, 1200);
    });
  });

  // Coming back to a payment page with the Back button shows the page as it was, timer and Pay button included.
  // Reload it so the server decides what is still true (for example "already paid").
  window.addEventListener('pageshow', function (e) {
    if (e.persisted && document.querySelector('[data-countdown]')) location.reload();
  });

  // After the server sends a form back with mistakes, put the cursor on the first one.
  var firstBad = document.querySelector('form [aria-invalid="true"]');
  if (firstBad && !firstBad.closest('[data-card-form]')) firstBad.focus();

  document.querySelectorAll('[data-print]').forEach(function (b) {
    b.addEventListener('click', function () { window.print(); });
  });

  // Copy-to-clipboard helper for one-time secrets: <button data-copy="#id">
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var el = document.querySelector(b.getAttribute('data-copy'));
      if (el && navigator.clipboard) navigator.clipboard.writeText(el.textContent.trim()).then(function () { b.textContent = 'Copied'; });
    });
  });

  // ---- Pickers -------------------------------------------------------------------------------------------------------
  // A date-range calendar, +/- counters for guests and rooms, and a styled list for every other <select>.
  // Each sits on top of the real <input> or <select>, which keeps the value, so forms and visitors without script are unaffected.
  // On phones the calendar and lists open as a bottom sheet; on larger screens as a popover next to the field.
  var sheetQ = window.matchMedia('(max-width: 639.98px)');
  var wideQ = window.matchMedia('(min-width: 768px)');
  var shown = null, backdrop = null, seq = 0;
  var P = {
    cal: 'M6.75 3v2.25M17.25 3v2.25M3 8.25h18M4.5 5.25h15a1.5 1.5 0 011.5 1.5v12a1.5 1.5 0 01-1.5 1.5h-15A1.5 1.5 0 013 18.75v-12a1.5 1.5 0 011.5-1.5z',
    left: 'M15 18l-6-6 6-6', right: 'M9 18l6-6-6-6', down: 'M6 9l6 6 6-6',
    check: 'M4.5 12.75l6 6 9-13.5', minus: 'M5 12h14', plus: 'M12 5v14M5 12h14'
  };
  function mk(tag, cls, html) { var n = document.createElement(tag); if (cls) n.className = cls; if (html) n.innerHTML = html; return n; }
  function svg(path, cls) { return '<svg class="' + (cls || 'size-4') + ' shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' + path + '"/></svg>'; }

  function closePop(restore) {
    if (!shown) return;
    var s = shown;
    shown = null;
    s.pop.hidden = true;
    backdrop.hidden = true;
    s.anchor.setAttribute('aria-expanded', 'false');
    if (restore) s.anchor.focus();
  }
  function place() {
    if (!shown) return;
    var pop = shown.pop, a = shown.anchor.getBoundingClientRect();
    pop.style.setProperty('--pw', a.width + 'px');
    if (sheetQ.matches) return;
    var w = pop.offsetWidth, h = pop.offsetHeight, vw = document.documentElement.clientWidth;
    var below = a.bottom + 8 + h <= window.innerHeight || a.top - 8 - h < 0;
    pop.style.setProperty('--px', (Math.min(Math.max(a.left, 8), vw - w - 8) + window.scrollX) + 'px');
    pop.style.setProperty('--py', ((below ? a.bottom + 8 : a.top - 8 - h) + window.scrollY) + 'px');
  }
  function openPop(pop, anchor) {
    if (shown && shown.pop === pop) {
      shown.anchor.setAttribute('aria-expanded', 'false');
      shown.anchor = anchor;
    } else {
      closePop(false);
      if (!backdrop) {
        backdrop = mk('div', 'pop-backdrop');
        backdrop.hidden = true;
        backdrop.addEventListener('click', function () { closePop(true); });
        document.body.appendChild(backdrop);
      }
      if (!pop.parentNode) document.body.appendChild(pop);
      pop.hidden = false;
      backdrop.hidden = false;
      shown = { pop: pop, anchor: anchor };
    }
    anchor.setAttribute('aria-expanded', 'true');
    place();
  }
  // Phones use the backdrop to close, so a tap outside never also clicks whatever is underneath.
  document.addEventListener('pointerdown', function (ev) {
    if (shown && !sheetQ.matches && !shown.pop.contains(ev.target) && !shown.anchor.contains(ev.target)) closePop(false);
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && shown) { ev.preventDefault(); closePop(true); }
  });
  window.addEventListener('resize', place);

  // Date range: one calendar for check-in and check-out. The two real inputs become hidden and keep the values.
  document.querySelectorAll('[data-date-pair]').forEach(function (form) {
    var inEl = form.querySelector('[data-checkin]');
    var outEl = form.querySelector('[data-checkout]');
    if (!inEl || !outEl || inEl.type !== 'date') return;
    var min = inEl.min || '0000-01-01';
    var titleF = new Intl.DateTimeFormat('en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' });
    var longF = new Intl.DateTimeFormat('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
    var shortF = new Intl.DateTimeFormat('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
    function at(s, n) { var t = new Date(s + 'T00:00:00Z'); t.setUTCDate(t.getUTCDate() + (n || 0)); return t; }
    function ymd(t) { return t.toISOString().slice(0, 10); }
    function mi(s) { return +s.slice(0, 4) * 12 + (+s.slice(5, 7) - 1); }   // month number, so months compare as plain numbers
    var minMi = mi(min);
    var same = form.hasAttribute('data-inclusive');
    var todayStr = new Date().toISOString().slice(0, 10);

    function trigger(input) {
      var b = mk('button', 'input dp-trigger', '<span class="min-w-0 truncate"></span>' + svg(P.cal, 'size-4 opacity-70'));
      b.type = 'button';
      b.id = input.id;
      input.removeAttribute('id');
      input.type = 'hidden';
      b.setAttribute('aria-haspopup', 'dialog');
      b.setAttribute('aria-expanded', 'false');
      input.after(b);
      return b;
    }
    var tIn = trigger(inEl);
    var tOut = trigger(outEl);
    var noYearF = new Intl.DateTimeFormat('en-GB', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
  var otherYearF = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });   // no weekday, so the year fits in the narrow phone field
    // The year is left out for dates in the current year: it is clutter on a small screen. A bad or empty date never breaks the page.
    function show(v) { var t = at(v); return isNaN(t) ? 'Add date' : (t.getUTCFullYear() === new Date().getUTCFullYear() ? noYearF : otherYearF).format(t); }
    function sync() {
      tIn.firstChild.textContent = show(inEl.value);
      tOut.firstChild.textContent = show(outEl.value);
    }

    var pop = mk('div', 'pop dp');
    pop.hidden = true;
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', 'Choose your dates');
    pop.innerHTML = '<div class="pop-grip sm:hidden" aria-hidden="true"></div><div class="dp-body">' +
      '<button type="button" class="dp-nav dp-prev" aria-label="Previous month">' + svg(P.left) + '</button>' +
      '<button type="button" class="dp-nav dp-next" aria-label="Next month">' + svg(P.right) + '</button>' +
      '<div class="dp-months"></div></div>' +
      '<div class="dp-foot"><p class="dp-hint" role="status" aria-live="polite"></p><button type="button" class="btn btn-secondary btn-sm sm:hidden">Close</button></div>';
    var months = pop.querySelector('.dp-months');
    var note = mk('p', 'dp-note');
    note.hidden = true;
    note.textContent = 'Crossed-out nights are fully booked.';
    pop.querySelector('.dp-body').after(note);
    var prev = pop.querySelector('.dp-prev');
    var next = pop.querySelector('.dp-next');
    var hint = pop.querySelector('.dp-hint');
    var soldOut = {}, soldLoaded = false;   // nights with no free room, loaded once when the calendar first opens
    var step = 'in', a = '', b = '', vi = 0;   // step: which date the next tap sets; a, b: the range shown; vi: first month shown

    function month(i) {
      var y = Math.floor(i / 12), m = i % 12, box = mk('div', 'dp-month'), grid = mk('div', 'dp-grid'), title = mk('p', 'dp-title');
      title.textContent = titleF.format(new Date(Date.UTC(y, m, 1)));
      box.appendChild(title);
      ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'].forEach(function (w) {
        var s = mk('span', 'dp-dow');
        s.textContent = w;
        s.setAttribute('aria-hidden', 'true');
        grid.appendChild(s);
      });
      for (var pad = new Date(Date.UTC(y, m, 1)).getUTCDay(); pad > 0; pad--) grid.appendChild(mk('span'));
      for (var d = 1, n = new Date(Date.UTC(y, m + 1, 0)).getUTCDate(); d <= n; d++) {
        var s = ymd(new Date(Date.UTC(y, m, d))), c = 'dp-day';
        if (s === min) c += ' is-today';
        if (s === a) c += b ? ' is-start has-end' : ' is-start';
        if (s === b) c += ' is-end has-start';
        if (a && b && s > a && s < b) c += ' is-range';
        var day = mk('button', c);
        day.type = 'button';
        day.textContent = d;
        day.dataset.d = s;
        day.disabled = s < min;
        if (soldOut[s]) { day.classList.add('is-soldout'); }
        day.setAttribute('aria-label', longF.format(at(s)) + (soldOut[s] ? ', fully booked' : ''));
        if (s === a || s === b) day.setAttribute('aria-pressed', 'true');
        grid.appendChild(day);
      }
      box.appendChild(grid);
      return box;
    }
    function render() {
      months.textContent = '';
      months.appendChild(month(vi));
      months.appendChild(month(vi + 1));   // the second month is hidden by CSS below 768px
      prev.disabled = vi <= minMi;
      var n = a && b ? Math.round((at(b) - at(a)) / 864e5) : 0;
      hint.textContent = a && b ? (same ? (n + 1) + (n === 0 ? ' day' : ' days') : n + (n === 1 ? ' night' : ' nights')) + ': ' + shortF.format(at(a)) + ' to ' + shortF.format(at(b))
        : step === 'out' ? (same ? 'Now choose the last day' : 'Now choose your check-out date') : (same ? 'Choose the first day' : 'Choose your check-in date');
    }
    function focusDay(s) {
      var t = months.querySelector('[data-d="' + s + '"]:not(:disabled)') || months.querySelector('.dp-day:not(:disabled)');
      if (t) t.focus();
    }
    function moveTo(s) {
      if (s < min) return;
      var i = mi(s), vis = wideQ.matches ? 2 : 1;
      if (i < vi) vi = i; else if (i >= vi + vis) vi = i - vis + 1;
      render();
      focusDay(s);
    }
    function pick(s) {
      if (step === 'in' || (same ? s < a : s <= a)) {
        a = s; b = ''; step = 'out';
        inEl.value = s;
        if (outEl.value < s || (!same && outEl.value === s)) outEl.value = ymd(at(s, same ? 0 : 1));   // the stay is always at least one night, even if the calendar is closed now
        sync(); render(); focusDay(s);
        inEl.dispatchEvent(new Event('change', { bubbles: true }));
      } else {
        b = s; step = 'in';
        outEl.value = s;
        sync();
        outEl.dispatchEvent(new Event('change', { bubbles: true }));
        closePop(true);
      }
    }
    months.addEventListener('click', function (e) {
      var t = e.target.closest('.dp-day');
      if (t && !t.disabled) pick(t.dataset.d);
    });
    months.addEventListener('mouseover', function (e) {   // while choosing check-out, shade the nights up to the pointer
      var t = e.target.closest('.dp-day');
      if (!t || step !== 'out' || b) return;
      months.querySelectorAll('.dp-day').forEach(function (x) { x.classList.toggle('is-preview', x.dataset.d > a && x.dataset.d <= t.dataset.d); });
    });
    months.addEventListener('mouseleave', function () {
      months.querySelectorAll('.is-preview').forEach(function (x) { x.classList.remove('is-preview'); });
    });
    months.addEventListener('keydown', function (e) {
      var t = e.target.closest('.dp-day');
      var n = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
      if (!t || (n === undefined && e.key !== 'PageUp' && e.key !== 'PageDown')) return;
      e.preventDefault();
      if (n !== undefined) { moveTo(ymd(at(t.dataset.d, n))); return; }
      var d = at(t.dataset.d);
      d.setUTCMonth(d.getUTCMonth() + (e.key === 'PageDown' ? 1 : -1));
      moveTo(ymd(d));
    });
    prev.addEventListener('click', function () { if (vi > minMi) { vi--; render(); } });
    next.addEventListener('click', function () { vi++; render(); });
    pop.querySelector('.dp-foot .btn').addEventListener('click', function () { closePop(true); });

    function loadSoldOut() {
      if (soldLoaded) return;
      soldLoaded = true;
      fetch('/availability/sold-out', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : { nights: [] }; })
        .then(function (d) {
          (d.nights || []).forEach(function (n) { soldOut[n] = true; });
          if (d.nights && d.nights.length) { note.hidden = false; if (shown && shown.pop === pop) render(); }
        })
        .catch(function () { /* the calendar works without it */ });
    }
    function openFor(which) {
      loadSoldOut();
      var btn = which === 'in' ? tIn : tOut;
      if (shown && shown.anchor === btn) { closePop(true); return; }
      step = which; a = inEl.value; b = outEl.value;
      vi = Math.max(minMi, mi((which === 'out' && !wideQ.matches ? b : a) || a || b || todayStr));
      render();
      openPop(pop, btn);
      focusDay(which === 'in' ? a : b);
    }
    tIn.addEventListener('click', function () { openFor('in'); });
    tOut.addEventListener('click', function () { openFor('out'); });
    sync();
  });

  // Guests and rooms: a - / + counter. The real <select> stays hidden and keeps the value.
  document.querySelectorAll('select[data-stepper]').forEach(function (sel) {
    var last = sel.options.length - 1, lo = +sel.options[0].value, hi = +sel.options[last].value;
    var one = sel.options[0].text.replace(/^\d+\s*/, ''), many = sel.options[last].text.replace(/^\d+\s*/, '');
    var label = document.querySelector('label[for="' + sel.id + '"]');
    var box = mk('div', 'stepper'), dec = mk('button', 'step-btn', svg(P.minus)), inc = mk('button', 'step-btn', svg(P.plus)), val = mk('span', 'step-val');
    dec.type = 'button'; inc.type = 'button';
    dec.setAttribute('aria-label', 'Fewer ' + many);
    inc.setAttribute('aria-label', 'More ' + many);
    val.setAttribute('aria-live', 'polite');
    box.setAttribute('role', 'group');
    if (label) {
      label.id = label.id || 'pk' + (++seq);
      label.removeAttribute('for');
      box.setAttribute('aria-labelledby', label.id);
    }
    box.append(dec, val, inc);
    sel.classList.add('sr-only');
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');
    sel.after(box);
    function set(v, user) {
      v = Math.min(hi, Math.max(lo, v));
      sel.value = String(v);
      val.textContent = v + ' ' + (v === 1 ? one : many);
      dec.disabled = v <= lo;
      inc.disabled = v >= hi;
      if (user) {
        if (document.activeElement === document.body) (v <= lo ? inc : dec).focus();   // the button just locked had focus
        sel.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }
    dec.addEventListener('click', function () { set(+sel.value - 1, true); });
    inc.addEventListener('click', function () { set(+sel.value + 1, true); });
    set(+sel.value, false);
  });

  // Every other <select> (staff filters, role, room): the same white list, with arrow keys and type-ahead.
  document.querySelectorAll('select:not([data-stepper]):not([multiple])').forEach(function (sel) {
    var btn = mk('button', sel.className + ' sel-trigger', '<span class="min-w-0 truncate"></span>' + svg(P.down, 'size-4 opacity-70'));
    btn.type = 'button';
    btn.setAttribute('aria-haspopup', 'listbox');
    btn.setAttribute('aria-expanded', 'false');
    if (sel.id) { btn.id = sel.id; sel.removeAttribute('id'); }
    ['aria-describedby', 'aria-invalid'].forEach(function (n) { if (sel.hasAttribute(n)) btn.setAttribute(n, sel.getAttribute(n)); });
    btn.disabled = sel.disabled;
    var lab = btn.id ? document.querySelector('label[for="' + btn.id + '"]') : null;
    var pop = mk('div', 'pop sel'), ul = mk('ul');
    pop.hidden = true;
    ul.setAttribute('role', 'listbox');
    if (lab) ul.setAttribute('aria-label', lab.textContent.trim());
    pop.append(mk('div', 'pop-grip sm:hidden'), ul);
    [].forEach.call(sel.options, function (o, i) {
      var li = mk('li', 'sel-opt', '<span class="min-w-0 flex-1"></span>' + svg(P.check, 'tick size-4'));
      li.firstChild.textContent = o.text;
      li.setAttribute('role', 'option');
      li.tabIndex = -1;
      li.dataset.i = i;
      if (o.disabled) li.setAttribute('aria-disabled', 'true');
      ul.appendChild(li);
    });
    function sync() {
      btn.firstChild.textContent = sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex].text : '';
      [].forEach.call(ul.children, function (li, i) { li.setAttribute('aria-selected', i === sel.selectedIndex ? 'true' : 'false'); });
    }
    function choose(li) {
      if (li.getAttribute('aria-disabled')) return;
      sel.selectedIndex = +li.dataset.i;
      sync();
      sel.dispatchEvent(new Event('change', { bubbles: true }));
      closePop(true);
    }
    function toggle() {
      if (shown && shown.anchor === btn) { closePop(true); return; }
      openPop(pop, btn);
      (ul.children[sel.selectedIndex] || ul.firstChild).focus();
    }
    btn.addEventListener('click', toggle);
    btn.addEventListener('keydown', function (e) {
      if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && !(shown && shown.anchor === btn)) { e.preventDefault(); toggle(); }
    });
    var typed = '', timer = 0;
    ul.addEventListener('keydown', function (e) {
      var items = [].filter.call(ul.children, function (li) { return !li.getAttribute('aria-disabled'); });
      var i = items.indexOf(document.activeElement), k = e.key;
      if (k === 'ArrowDown') i = Math.min(items.length - 1, i + 1);
      else if (k === 'ArrowUp') i = Math.max(0, i - 1);
      else if (k === 'Home') i = 0;
      else if (k === 'End') i = items.length - 1;
      else if (k === 'Enter' || k === ' ') { e.preventDefault(); if (i >= 0) choose(items[i]); return; }
      else if (k === 'Tab') { closePop(true); return; }
      else if (k.length === 1) {
        clearTimeout(timer);
        typed += k.toLowerCase();
        timer = setTimeout(function () { typed = ''; }, 600);
        var hit = items.filter(function (li) { return li.textContent.toLowerCase().indexOf(typed) === 0; })[0];
        if (hit) hit.focus();
        return;
      } else return;
      e.preventDefault();
      if (items[i]) items[i].focus();
    });
    ul.addEventListener('click', function (e) {
      var li = e.target.closest('.sel-opt');
      if (li) choose(li);
    });
    sel.classList.add('sr-only');
    sel.tabIndex = -1;
    sel.setAttribute('aria-hidden', 'true');
    sel.addEventListener('invalid', function () { btn.focus(); });   // a required list that is still empty
    sel.addEventListener('change', sync);
    if (sel.form) sel.form.addEventListener('reset', function () { setTimeout(sync); });
    sel.after(btn);
    sync();
  });
  // Guests and rooms in one popover ("2 guests · 1 room"), like the "Who" field on the sites guests know.
  // The two real <select>s (already turned into counters above) move into the popover and keep the values.
  document.querySelectorAll('[data-who]').forEach(function (box) {
    var sels = [].slice.call(box.querySelectorAll('select[data-stepper]'));
    if (sels.length < 2) return;
    var rows = sels.map(function (sel) {
      var counter = sel.nextElementSibling;
      var label = box.querySelector('[data-who-label="' + sel.name + '"]');
      return { sel: sel, counter: counter, title: label ? label.textContent.trim() : sel.name, note: label ? label.getAttribute('data-note') : '' };
    });
    var pop = mk('div', 'pop who');
    pop.hidden = true;
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', 'Guests and rooms');
    pop.appendChild(mk('div', 'pop-grip sm:hidden'));
    rows.forEach(function (r) {
      var row = mk('div', 'who-row'), text = mk('div', ''), t = mk('p', 'font-semibold text-ink-950'), n = mk('p', 'who-note');
      t.textContent = r.title;
      t.id = 'who-' + r.sel.name + '-' + (++seq);
      r.counter.setAttribute('aria-labelledby', t.id);   // the label it had is gone with the plain selects
      n.textContent = r.note || '';
      text.appendChild(t);
      if (r.note) text.appendChild(n);
      row.append(text, r.counter);
      pop.appendChild(row);
    });
    var done = mk('button', 'btn btn-secondary btn-sm mt-2 w-full sm:hidden');
    done.type = 'button';
    done.textContent = 'Done';
    done.addEventListener('click', function () { closePop(true); });
    pop.appendChild(done);
    var trigger = mk('button', 'input who-trigger sel-trigger', '<span class="min-w-0 truncate"></span>' + svg(P.down, 'size-4 opacity-70'));
    trigger.type = 'button';
    trigger.id = box.getAttribute('data-who');
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.setAttribute('aria-expanded', 'false');
    function words(r) { var v = +r.sel.value; var one = r.sel.options[0].text.replace(/^\d+\s*/, ''), many = r.sel.options[r.sel.options.length - 1].text.replace(/^\d+\s*/, ''); return v + ' ' + (v === 1 ? one : many); }
    function sync() { trigger.firstChild.textContent = rows.map(words).join(' · '); }
    sels.forEach(function (s) { s.addEventListener('change', sync); });
    trigger.addEventListener('click', function () {
      if (shown && shown.anchor === trigger) { closePop(true); return; }
      openPop(pop, trigger);
      var first = pop.querySelector('.step-btn:not(:disabled)');
      if (first) first.focus();
    });
    box.querySelector('.who-fallback').replaceWith(trigger);
    // The hidden <select>s lived in the fallback just removed; put them back in the form so Search sends the chosen values.
    sels.forEach(function (s) { box.appendChild(s); });
    sync();
  });

  // Photo gallery: a counter ("2 / 5") and previous / next buttons next to the snapping row of photos.
  document.querySelectorAll('[data-gallery]').forEach(function (g) {
    var track = g.querySelector('.gal-track');
    var slides = [].slice.call(track.children);
    var count = g.querySelector('.gal-count');
    var prev = g.querySelector('.gal-btn.prev');
    var next = g.querySelector('.gal-btn.next');
    function current() {
      var left = track.scrollLeft, best = 0, gap = Infinity;
      slides.forEach(function (s, i) { var d = Math.abs(s.offsetLeft - track.offsetLeft - left); if (d < gap) { gap = d; best = i; } });
      return best;
    }
    function update() {
      var i = current();
      var atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
      if (count) count.textContent = (atEnd ? slides.length : i + 1) + ' / ' + slides.length;
      if (prev) prev.disabled = track.scrollLeft <= 4;
      if (next) next.disabled = atEnd;
    }
    function go(dir) {
      var i = Math.min(slides.length - 1, Math.max(0, current() + dir));
      track.scrollTo({ left: slides[i].offsetLeft - track.offsetLeft, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }
    track.addEventListener('scroll', function () { requestAnimationFrame(update); }, { passive: true });
    if (prev) prev.addEventListener('click', function () { go(-1); });
    if (next) next.addEventListener('click', function () { go(1); });
    window.addEventListener('resize', update);
    update();
  });

  // Phone menu: tapping the dimmed page behind it closes it too.
  document.addEventListener('click', function (ev) {
    var open = document.querySelector('details[data-menu][open]');
    if (open && ev.target === open) open.open = false;
  });

  // ==== staff bot (phase 2) ====
  // Press "/" (when no field has focus) to jump to the booking search in the staff menu.
  document.addEventListener('keydown', function (ev) {
    if (ev.key !== '/' || ev.metaKey || ev.ctrlKey || ev.altKey) return;
    var t = ev.target;
    if (t && (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName) || t.isContentEditable)) return;
    var boxes = document.querySelectorAll('.staff-search input');
    for (var i = 0; i < boxes.length; i++) {
      if (boxes[i].offsetParent !== null) { ev.preventDefault(); boxes[i].focus(); return; }
    }
  });
  // Staff menu sheet: focus moves into the sheet on open, Tab stays inside it, the button says "Close menu" while open.
  document.querySelectorAll('details.staff-sheet-host').forEach(function (menu) {
    var btn = menu.querySelector('summary');
    var sheet = menu.querySelector('.staff-sheet');
    if (!btn || !sheet) return;
    function focusables() {
      return Array.prototype.slice.call(sheet.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select, textarea')).filter(function (el) { return el.offsetParent !== null; });
    }
    menu.addEventListener('toggle', function () {
      btn.setAttribute('aria-label', menu.open ? 'Close menu' : 'Menu');
      var lbl = btn.lastElementChild; if (lbl) lbl.textContent = menu.open ? 'Close' : 'Menu';
      if (menu.open) { var f = focusables(); if (f.length) f[0].focus(); }
      else if (sheet.contains(document.activeElement)) btn.focus();
    });
    menu.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Tab' || !menu.open) return;
      var f = [btn].concat(focusables());
      var i = f.indexOf(document.activeElement);
      if (ev.shiftKey && i <= 0) { ev.preventDefault(); f[f.length - 1].focus(); }
      else if (!ev.shiftKey && i === f.length - 1) { ev.preventDefault(); f[0].focus(); }
    });
  });
  // Housekeeping "Report a problem": open the panel on this page (no reload), pick the room and move focus to the form.
  // Close, Cancel or Escape hide it again, clear the form and give focus back to the button that opened it.
  var reportOpener = null;
  function closeReport(panel) {
    panel.hidden = true;
    var form = panel.querySelector('form'); if (form) form.reset();
    var back = reportOpener && document.contains(reportOpener) ? reportOpener : document.querySelector('a[data-report-room=""]');
    reportOpener = null;
    if (back) back.focus();
    // A page opened at ?report= would show the panel again on reload; drop it from the address.
    if (/[?&]report=/.test(location.search) && history.replaceState) history.replaceState(null, '', location.pathname + location.hash.replace('#report', ''));
  }
  document.addEventListener('click', function (ev) {
    var panel = document.getElementById('report');
    if (!panel || !ev.target.closest) return;
    if (ev.target.closest('a[data-report-close]')) { ev.preventDefault(); closeReport(panel); return; }
    var a = ev.target.closest('a[data-report-room]');
    if (!a) return;
    ev.preventDefault();
    var more = a.closest('details[data-menu="more"]');
    // The link inside a More menu disappears when the menu closes, so focus returns to that menu's button.
    reportOpener = more ? more.querySelector('summary') : a;
    if (more) more.open = false;
    panel.hidden = false;
    var sel = panel.querySelector('select[name="roomId"]');
    var id = a.getAttribute('data-report-room');
    if (sel && id && id !== '1') sel.value = id;
    panel.scrollIntoView({ block: 'start' });
    var why = panel.querySelector('textarea[name="reason"]');
    if (why) why.focus({ preventScroll: true });
  });
  document.addEventListener('keydown', function (ev) {
    var panel = document.getElementById('report');
    // The date picker inside the panel handles Escape itself first (and marks it handled); only close when nothing else did.
    if (ev.key !== 'Escape' || ev.defaultPrevented || !panel || panel.hidden || !panel.contains(document.activeElement)) return;
    closeReport(panel);
  });
  // ==== end staff bot (phase 2) ====
})();
