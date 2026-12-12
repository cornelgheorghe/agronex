/* AgroNex: menu, eligibility window, APIA calculator, filters, regional weather,
   "add to calendar", notifications and the photos of posts. No external scripts. */
(function () {
  'use strict';

  var $ = function (sel, root) { return (root || document).querySelector(sel); };
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
  var fold = function (s) {
    return String(s || '').toLowerCase()
      .replace(/[ăâ]/g, 'a').replace(/î/g, 'i').replace(/[șş]/g, 's').replace(/[țţ]/g, 't');
  };
  var formatRo = function (n) { return Math.round(n).toLocaleString('ro-RO'); };
  var escapeHtml = function (s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  };

  /* ---------- Notification (instead of alert) ---------- */
  var toastTimeout;
  function showToast(message) {
    var toast = $('#toastNotification');
    if (!toast) return;
    $('#toastMessage').textContent = message;
    toast.classList.remove('hidden');
    clearTimeout(toastTimeout);
    toastTimeout = setTimeout(function () { toast.classList.add('hidden'); }, 3800);
  }
  window.agronexToast = showToast;

  /* ---------- Mobile menu ---------- */
  var toggle = $('[data-menu-toggle]');
  var drawer = $('#mobileDrawer');
  function setMenu(open) {
    if (!toggle || !drawer) return;
    drawer.classList.toggle('hidden', !open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    toggle.setAttribute('aria-label', open ? 'Închide meniul' : 'Deschide meniul');
    $('[data-menu-icon="open"]', toggle).hidden = open;
    $('[data-menu-icon="close"]', toggle).hidden = !open;
  }
  if (toggle) {
    toggle.addEventListener('click', function () { setMenu(drawer.classList.contains('hidden')); });
    window.matchMedia('(min-width: 1280px)').addEventListener('change', function (e) { if (e.matches) setMenu(false); });
  }

  /* ---------- Eligibility window ---------- */
  var modal = $('#eligibilityModal');
  var lastFocus = null;
  var eligibility = { calls: [], funding: '/finantari' };
  try { eligibility = JSON.parse($('#eligibilityData').textContent); } catch (e) { /* keeps the defaults */ }

  function openModal() {
    lastFocus = document.activeElement;
    $('#eligibilityResult').classList.add('hidden');
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    $('#eligEntity').focus();
  }
  function closeModal() {
    modal.classList.add('hidden');
    document.body.style.overflow = '';
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }
  document.addEventListener('click', function (e) {
    var open = e.target.closest('[data-eligibility-open]');
    if (open && modal) { e.preventDefault(); setMenu(false); openModal(); return; }
    if (e.target.closest('[data-eligibility-close]') || e.target === modal) closeModal();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (modal && !modal.classList.contains('hidden')) closeModal();
    else setMenu(false);
  });

  var KEYWORDS = {
    entity: {
      pfa: ['intreprinderi individuale', 'intreprindere individuala', 'intreprinderi familiale', 'persoane fizice autorizate', 'persoana fizica autorizata', 'pfa'],
      srl: ['imm', 'societat', 'intreprinderi mici', 'microintreprinder', 'companii', 'srl'],
      coop: ['cooperativ', 'grup de producatori', 'grupuri de producatori', 'organizatii de producatori', 'asociatii'],
      fizica: ['persoane fizice', 'persoana fizica', 'fermieri']
    },
    sector: {
      vegetal: ['culturi', 'vegetal', 'legume', 'fructe', 'pomicol', 'viticol', 'cereale', 'motorina', 'teren'],
      zootehnie: ['bovin', 'suin', 'ovin', 'caprin', 'zootehn', 'animale', 'crescator', 'pasari', 'lapte'],
      apicultura: ['apicol', 'apicultor', 'albin', 'miere'],
      acvacultura: ['acvacultur', 'pescuit', 'pescari', 'peste'],
      procesare: ['procesare', 'industrie alimentara', 'prelucrare', 'alimentar']
    },
    goal: {
      sprijin: ['ajutor de stat', 'schema', 'sprijin', 'subventi', 'acciz', 'motorina', 'despagub', 'ajutor'],
      instalare: ['tineri', 'tanar', 'instalare'],
      utilaje: ['utilaje', 'echipamente', 'investitii', 'modernizare', 'tractoare'],
      procesare: ['procesare', 'depozitare', 'valoare adaugata', 'conditionare'],
      irigatii: ['irigat', 'apa']
    }
  };
  function hits(text, words) { return words.some(function (w) { return text.indexOf(w) !== -1; }); }

  var form = $('#eligibilityForm');
  if (form) form.addEventListener('submit', function (e) {
    e.preventDefault();
    var entity = $('#eligEntity').value, age = $('#eligAge').value, sector = $('#eligSector').value, goal = $('#eligGoal').value;
    var matches = eligibility.calls.map(function (call) {
      var text = fold(call.text), who = fold(call.beneficiaries), score = 0;
      if (age === 'over40' && /\btineri|\btanar/.test(fold(call.title))) return null;
      if (who === '' || hits(who, KEYWORDS.entity[entity])) score += 1; else score -= 1;
      if (hits(text, KEYWORDS.sector[sector])) score += 2;
      if (hits(text, KEYWORDS.goal[goal])) score += 1;
      if (age === 'under40' && /\btineri|\btanar/.test(text)) score += 1;
      return score >= 2 ? { call: call, score: score } : null;
    }).filter(Boolean).sort(function (a, b) { return b.score - a.score; }).slice(0, 4);

    var list = $('#eligMatchList');
    list.innerHTML = matches.map(function (m) {
      return '<li><a class="font-semibold text-forest-800 hover:text-harvest-700 underline underline-offset-2" href="' + escapeHtml(m.call.url) + '" target="_blank" rel="noopener">' + escapeHtml(m.call.title) + '</a>'
        + '<span class="block text-[11px] text-slate-500">' + escapeHtml(m.call.program + ' · ' + m.call.status) + '</span></li>';
    }).join('');
    if (matches.length) {
      $('#eligMatchTitle').textContent = matches.length === 1 ? 'Am găsit o finanțare care ți se potrivește' : 'Am găsit ' + matches.length + ' finanțări care ți se potrivesc';
      $('#eligMatchDesc').innerHTML = 'Condițiile exacte de eligibilitate sunt în ghidul solicitantului al fiecărei finanțări. <a class="font-semibold text-forest-700 underline" href="' + escapeHtml(eligibility.funding) + '">Vezi toate finanțările</a>.';
    } else {
      $('#eligMatchTitle').textContent = 'Nicio finanțare deschisă nu se potrivește acum';
      $('#eligMatchDesc').innerHTML = 'Lista se actualizează automat din oportunitati-ue.gov.ro. <a class="font-semibold text-forest-700 underline" href="' + escapeHtml(eligibility.funding) + '">Vezi toate finanțările deschise și în pregătire</a>.';
    }
    var result = $('#eligibilityResult');
    result.classList.remove('hidden');
    result.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  });

  /* ---------- APIA calculator ---------- */
  var calc = $('[data-apia-calc]');
  if (calc) {
    var input = $('#hectareInput', calc), slider = $('#hectareSlider', calc);
    var rate = parseFloat(calc.dataset.rate);
    var calculate = function () {
      var ha = parseFloat(input.value) || 0, total = 0;
      $$('[data-scheme]', calc).forEach(function (box) {
        var maxFarm = parseFloat(box.dataset.maxFarm || '0'), maxHa = parseFloat(box.dataset.maxHa || '0');
        var row = box.closest('label');
        var allowed = !(maxFarm && ha > maxFarm);
        box.disabled = box.dataset.mandatory === '1' || !allowed;
        if (row) row.classList.toggle('opacity-50', !allowed);
        if (!allowed || !box.checked) return;
        total += (maxHa ? Math.min(ha, maxHa) : ha) * parseFloat(box.dataset.rate);
      });
      $('#totalEur', calc).textContent = formatRo(total) + ' €';
      $('#totalLei', calc).textContent = formatRo(total * rate) + ' LEI';
      calc.dataset.total = total.toFixed(2);
    };
    var sync = function (val) {
      var ha = parseFloat(val);
      if (isNaN(ha) || ha < 1) ha = 1;
      if (ha > 5000) ha = 5000;
      input.value = ha;
      slider.value = Math.min(ha, 500);
      calculate();
    };
    input.addEventListener('change', function () { sync(input.value); });
    input.addEventListener('input', function () { if (input.value !== '') sync(input.value); });
    slider.addEventListener('input', function () { sync(slider.value); });
    $$('[data-scheme]', calc).forEach(function (box) { box.addEventListener('change', calculate); });
    calculate();

    var download = $('[data-calc-download]', calc);
    if (download) download.addEventListener('click', function () {
      var ha = parseFloat(input.value) || 0, lines = [];
      lines.push('AgroNex — Fișă estimativă subvenții APIA, campania ' + calc.dataset.campaign);
      lines.push('Suprafață eligibilă declarată: ' + ha + ' ha');
      lines.push('');
      $$('[data-scheme]', calc).forEach(function (box) {
        if (!box.checked || box.disabled && box.dataset.mandatory !== '1') return;
        var maxHa = parseFloat(box.dataset.maxHa || '0'), surface = maxHa ? Math.min(ha, maxHa) : ha;
        lines.push('- ' + box.dataset.label + ': ' + surface + ' ha × ' + parseFloat(box.dataset.rate).toFixed(2).replace('.', ',') + ' €/ha = ' + formatRo(surface * parseFloat(box.dataset.rate)) + ' €');
      });
      var total = parseFloat(calc.dataset.total || '0');
      lines.push('');
      lines.push('Total estimat: ' + formatRo(total) + ' € ≈ ' + formatRo(total * rate) + ' lei (' + calc.dataset.rateLabel + ': ' + String(rate).replace('.', ',') + ' lei/€)');
      lines.push('Avans (' + calc.dataset.advance + '%): ' + formatRo(total * calc.dataset.advance / 100) + ' €');
      lines.push('');
      lines.push('Sursa sumelor: ' + calc.dataset.source + '. Sume estimate; suma finală o stabilește APIA după controale.');
      lines.push('Generat pe agronex.ro la ' + new Date().toLocaleDateString('ro-RO') + '.');
      var blob = new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/plain;charset=utf-8' });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'fisa-subventii-apia-' + calc.dataset.campaign + '.txt';
      document.body.appendChild(a); a.click(); a.remove();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
      showToast('Fișa estimativă APIA a fost descărcată.');
    });
  }

  /* ---------- Funding filters ---------- */
  var filters = $('#fundFilters');
  if (filters) {
    var ON = ['bg-forest-700', 'text-white'], OFF = ['bg-white', 'text-slate-700', 'border', 'border-slate-200', 'hover:bg-slate-50'];
    filters.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-fund-filter]');
      if (!btn) return;
      $$('[data-fund-filter]', filters).forEach(function (b) {
        b.classList.remove.apply(b.classList, ON); b.classList.add.apply(b.classList, OFF);
        b.setAttribute('aria-pressed', 'false');
      });
      btn.classList.remove.apply(btn.classList, OFF); btn.classList.add.apply(btn.classList, ON);
      btn.setAttribute('aria-pressed', 'true');
      var category = btn.dataset.fundFilter, shown = 0;
      $$('#fundsGrid [data-category]').forEach(function (card) {
        var show = category === 'toate' || card.dataset.category === category;
        card.classList.toggle('hidden', !show);
        if (show) shown++;
      });
      var empty = $('#fundsEmpty');
      if (empty) empty.classList.toggle('hidden', shown > 0);
    });
  }

  /* ---------- Regional weather ---------- */
  var selector = $('#regionSelector');
  if (selector) {
    var regions = {};
    try { regions = JSON.parse($('#weatherData').textContent); } catch (e) { /* none */ }
    selector.addEventListener('change', function () {
      var d = regions[selector.value];
      if (!d) return;
      $('#weatherRegionTitle').textContent = d.title;
      $('#weatherTemp').textContent = d.temp;
      $('#weatherDesc').textContent = d.desc;
      $('#weatherIcon').innerHTML = d.icon;
      $('#soilMoisture').textContent = d.soil;
      $('#soilMoisture').className = 'font-bold text-sm mt-0.5 ' + d.soilClass;
      $('#rainForecast').textContent = d.rain;
      $('#windSpeed').textContent = d.wind;
      $('#weatherPlace').textContent = d.place;
      $('#agroAdvice').innerHTML = '<strong>Recomandare agronomică:</strong> ' + escapeHtml(d.advice);
    });
  }

  /* ---------- Add an event to the calendar (.ics) ---------- */
  var icsDate = function (value, allDay) {
    var p = value.split(/[- :T]/);
    return allDay ? p[0] + p[1] + p[2] : p[0] + p[1] + p[2] + 'T' + (p[3] || '00') + (p[4] || '00') + '00';
  };
  var icsText = function (s) { return String(s || '').replace(/\\/g, '\\\\').replace(/;/g, '\\;').replace(/,/g, '\\,').replace(/\r?\n/g, '\\n'); };
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-ics]');
    if (!btn) return;
    var d = btn.dataset, allDay = d.allDay === '1';
    var end = d.end;
    if (allDay) { var t = new Date(d.end.slice(0, 10) + 'T12:00:00'); t.setDate(t.getDate() + 1); end = t.toISOString().slice(0, 10); }
    var lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//AgroNex//Calendar//RO', 'CALSCALE:GREGORIAN', 'BEGIN:VEVENT',
      'UID:' + icsDate(d.start, false) + '-' + fold(d.title).replace(/[^a-z0-9]+/g, '-').slice(0, 40) + '@agronex.ro',
      'DTSTAMP:' + new Date().toISOString().replace(/[-:]/g, '').slice(0, 15) + 'Z',
      (allDay ? 'DTSTART;VALUE=DATE:' : 'DTSTART;TZID=Europe/Bucharest:') + icsDate(d.start, allDay),
      (allDay ? 'DTEND;VALUE=DATE:' : 'DTEND;TZID=Europe/Bucharest:') + icsDate(end, allDay),
      'SUMMARY:' + icsText(d.title), 'LOCATION:' + icsText(d.place), 'URL:' + d.url, 'DESCRIPTION:' + icsText(d.url),
      'END:VEVENT', 'END:VCALENDAR'];
    var blob = new Blob([lines.join('\r\n')], { type: 'text/calendar;charset=utf-8' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = fold(d.title).replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60) + '.ics';
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    btn.classList.remove('bg-slate-900', 'hover:bg-forest-700', 'text-white');
    btn.classList.add('bg-emerald-50', 'text-emerald-700', 'border', 'border-emerald-200');
    $('[data-ics-label]', btn).textContent = 'Salvat în Agendă';
    $('[data-ics-icon="add"]', btn).hidden = true;
    $('[data-ics-icon="done"]', btn).hidden = false;
    showToast('„' + d.title + '” a fost salvat. Deschide fișierul ca să-l adaugi în calendarul tău.');
  });

  /* ---------- Module tabs on the home page ---------- */
  $$('[data-scroll-to]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      var el = document.getElementById(btn.dataset.scrollTo);
      if (el) { e.preventDefault(); el.scrollIntoView({ behavior: 'smooth' }); history.replaceState(null, '', '#' + btn.dataset.scrollTo); }
    });
  });

  /* ---------- Post photos: made small here before sending (at most 1600 px, and a 480 px thumbnail),
     so uploads are quick on a phone and the server needs no image library. Drawing on a canvas also
     drops the photo's metadata, GPS position included. ---------- */
  var shrink = function (file, side, quality) {
    return new Promise(function (resolve, reject) {
      var url = URL.createObjectURL(file);
      var img = new Image();
      img.onload = function () {
        var scale = Math.min(1, side / Math.max(img.naturalWidth, img.naturalHeight));
        var canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(img.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
        var ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        URL.revokeObjectURL(url);
        canvas.toBlob(function (blob) { blob ? resolve(blob) : reject(new Error('encode')); }, 'image/jpeg', quality);
      };
      img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('decode')); };
      img.src = url;
    });
  };
  $$('[data-photo-input]').forEach(function (input) {
    var form = input.form;
    var preview = $('[data-photo-preview]', form);
    var submit = $('[data-submit]', form);
    var max = Math.max(0, parseInt(input.dataset.max, 10) || 0);
    if (!window.DataTransfer || !HTMLCanvasElement.prototype.toBlob) return;
    var thumbs = document.createElement('input');
    thumbs.type = 'file'; thumbs.name = 'thumbs[]'; thumbs.multiple = true; thumbs.hidden = true;
    input.after(thumbs);
    if (max === 0) { input.disabled = true; }

    input.addEventListener('change', function () {
      var files = Array.prototype.slice.call(input.files);
      if (files.length > max) {
        showToast(max === 0 ? 'Ai deja numărul maxim de poze. Șterge una ca să adaugi alta.' : 'Poți adăuga cel mult ' + max + (max === 1 ? ' poză' : ' poze') + '. Le-am păstrat pe primele.');
        files = files.slice(0, max);
      }
      var big = new DataTransfer(), small = new DataTransfer(), shown = [];
      preview.innerHTML = '';
      if (submit) { submit.disabled = true; submit.dataset.label = submit.dataset.label || submit.innerHTML; submit.textContent = 'Pregătesc pozele…'; }
      files.reduce(function (chain, file, i) {
        return chain.then(function () {
          return shrink(file, 1600, 0.85).then(function (blob) {
            return shrink(blob, 480, 0.8).then(function (thumb) {
              big.items.add(new File([blob], 'poza-' + (i + 1) + '.jpg', { type: 'image/jpeg' }));
              small.items.add(new File([thumb], 'poza-' + (i + 1) + '-mica.jpg', { type: 'image/jpeg' }));
              shown.push(URL.createObjectURL(thumb));
            });
          }, function () {
            showToast('Poza „' + file.name + '” nu poate fi citită aici. Alege o poză JPG.');
          });
        });
      }, Promise.resolve()).then(function () {
        input.files = big.files;
        thumbs.files = small.files;
        shown.forEach(function (src, i) {
          var cell = document.createElement('div');
          cell.className = 'rounded-2xl overflow-hidden border border-slate-200 bg-slate-100';
          cell.innerHTML = '<img src="' + src + '" alt="Poza nouă ' + (i + 1) + '" class="w-full aspect-video object-cover">';
          preview.appendChild(cell);
        });
      }).finally(function () {
        if (submit) { submit.disabled = false; submit.innerHTML = submit.dataset.label; }
      });
    });
  });

  /* ---------- Post page: photo gallery ---------- */
  $$('[data-gallery]').forEach(function (gallery) {
    var main = $('[data-gallery-image]', gallery), link = $('[data-gallery-main]', gallery);
    $$('[data-gallery-thumb]', gallery).forEach(function (btn) {
      btn.addEventListener('click', function () {
        main.src = btn.dataset.galleryThumb; link.href = btn.dataset.galleryThumb;
        $$('[data-gallery-thumb]', gallery).forEach(function (b) { b.classList.toggle('border-forest-600', b === btn); b.classList.toggle('border-transparent', b !== btn); });
      });
    });
  });

  /* ---------- Article page: reading progress, copy link, mini APIA calculator ---------- */
  var progress = $('[data-reading-progress]'), articleBox = $('[data-article]');
  if (progress && articleBox) {
    var onScroll = function () {
      var rect = articleBox.getBoundingClientRect(), total = rect.height - window.innerHeight;
      var done = total > 0 ? Math.min(1, Math.max(0, -rect.top / total)) : (rect.top < 0 ? 1 : 0);
      progress.style.width = (done * 100).toFixed(1) + '%';
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }
  $$('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var label = $('[data-copy-label]', btn);
      var done = function () { if (label) { label.textContent = 'Link copiat'; setTimeout(function () { label.textContent = 'Copiază linkul'; }, 2500); } };
      if (navigator.clipboard) navigator.clipboard.writeText(btn.dataset.copy).then(done, function () { window.prompt('Copiază linkul:', btn.dataset.copy); });
      else window.prompt('Copiază linkul:', btn.dataset.copy);
    });
  });
  var mini = $('[data-mini-calc]');
  if (mini) {
    var miniSlider = $('[data-mini-slider]', mini), miniRate = parseFloat(mini.dataset.rate);
    var miniCalc = function () {
      var ha = parseInt(miniSlider.value, 10) || 1, total = 0;
      $$('[data-mini-scheme]', mini).forEach(function (s) {
        var maxFarm = parseFloat(s.dataset.maxFarm || '0'), maxHa = parseFloat(s.dataset.maxHa || '0');
        if (maxFarm && ha > maxFarm) return;
        total += (maxHa ? Math.min(ha, maxHa) : ha) * parseFloat(s.dataset.rate);
      });
      $('[data-mini-ha]', mini).textContent = ha + ' ha';
      $('[data-mini-eur]', mini).textContent = formatRo(total) + ' €';
      $('[data-mini-lei]', mini).textContent = '≈ ' + formatRo(total * miniRate) + ' lei';
    };
    miniSlider.addEventListener('input', miniCalc);
    miniCalc();
  }

  /* ---------- Print buttons (ad reports) ---------- */
  $$('[data-print]').forEach(function (btn) { btn.addEventListener('click', function () { window.print(); }); });

  /* ---------- Forms that delete something: ask first ---------- */
  $$('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) { if (!window.confirm(form.dataset.confirm)) e.preventDefault(); });
  });
})();
