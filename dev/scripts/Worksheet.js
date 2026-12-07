const PAGE_DATA = JSON.parse(document.getElementById('page-data').textContent);
const STD_WEEK = 40;

function getInitials(name) {
  return (name || '?').split(' ').filter(Boolean).map(w => w[0].toUpperCase()).slice(0,2).join('');
}
document.getElementById('avatar-initials').textContent = getInitials(PAGE_DATA.name);

function setTotals(total) {
  const t = Number(total) || 0;
  document.getElementById('total-hours').textContent = t.toFixed(2);
  document.getElementById('metric-total').textContent = t.toFixed(2);
  const pct = Math.min(100, Math.round((t / STD_WEEK) * 100));
  document.getElementById('metric-pct').textContent = pct + '%';
  document.getElementById('progress-bar').style.width = pct + '%';
}

function recalcTotals() {
  const hours = Array.from(document.querySelectorAll('input[name="hours[]"]')).map(i => {
    const v = String(i.value || '').trim().replace(',', '.');
    const n = parseFloat(v);
    return Number.isFinite(n) ? n : 0;
  });
  const total = hours.reduce((a,b) => a+b, 0);
  setTotals(total);
}

function formatDateShort(d) {
  return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
}
function formatDateFull(d) {
  return d.toLocaleDateString(undefined, { month: 'long', day: 'numeric', year: 'numeric' });
}
function pad(n) { return String(n).padStart(2,'0'); }

function getWeekNum(d) {
  const tmp = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()));
  tmp.setUTCDate(tmp.getUTCDate() + 4 - (tmp.getUTCDay() || 7));
  const y = tmp.getUTCFullYear();
  const w = Math.ceil((((tmp - new Date(Date.UTC(y,0,1))) / 86400000) + 1) / 7);
  return `Week ${w}, ${y}`;
}

// currentSunday holds the start (Sunday) of the currently displayed week
let currentSunday = null;

async function renderWeek(sunday){
  currentSunday = new Date(sunday);
  const rows = document.querySelectorAll('#worksheet-table tbody tr');
  const dayNames = ['SUN','MON','TUE','WED','THU','FRI','SAT'];

  for (let i=0;i<rows.length;i++){
    const d = new Date(currentSunday);
    d.setDate(currentSunday.getDate() + i);
    const dateInput = rows[i].querySelector('input[name="date[]"]');
    const daySelect = rows[i].querySelector('select[name="day[]"]');
    const dayChip = rows[i].querySelector('[data-day-chip]');
    const dateDisplay = rows[i].querySelector('[data-date-display]');

    if (dateInput) dateInput.value = `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
    if (daySelect) daySelect.value = dayNames[i];
    if (dayChip){ dayChip.textContent = dayNames[i]; dayChip.classList.toggle('weekend', dayNames[i]==='SAT' || dayNames[i]==='SUN'); }
    if (dateDisplay) dateDisplay.textContent = formatDateShort(d);
  }

  const saturday = new Date(currentSunday); saturday.setDate(currentSunday.getDate()+6);
  const weekDatesEl = document.getElementById('week-dates');
  const weekNumEl = document.getElementById('week-num');
  weekDatesEl.textContent = `${formatDateShort(currentSunday)} – ${formatDateShort(saturday)}`;
  weekNumEl.textContent = getWeekNum(currentSunday);
  document.getElementById('today-string').textContent = formatDateFull(new Date());

  // highlight current week vs other weeks
  try{
    const todayDate = new Date();
    const thisSunday = new Date(todayDate);
    thisSunday.setDate(todayDate.getDate() - todayDate.getDay());
    const isThisWeek = currentSunday.toISOString().slice(0,10) === thisSunday.toISOString().slice(0,10);
    if (isThisWeek){ weekDatesEl.classList.add('current'); weekDatesEl.classList.remove('other'); weekNumEl.classList.add('current'); weekNumEl.classList.remove('other'); }
    else { weekDatesEl.classList.add('other'); weekDatesEl.classList.remove('current'); weekNumEl.classList.add('other'); weekNumEl.classList.remove('current'); }
  }catch(e){}

  // try loading per-week data from server first (falls back to localStorage, then clear)
  const sundayKeyDate = currentSunday.toISOString().slice(0,10);
  const weekKey = 'worksheet_week_' + sundayKeyDate;

  try{
    const resp = await fetch('../api/get_worksheet.php?week_start=' + encodeURIComponent(sundayKeyDate));
    if (resp && resp.ok){
      const j = await resp.json();
      if (j && j.success && j.data && j.data.rows){
          const rowsEls = document.querySelectorAll('#worksheet-table tbody tr');
          j.data.rows.forEach((r,i)=>{
            if (!rowsEls[i]) return;
            rowsEls[i].querySelector('textarea[name="description[]"]').value = r.description || '';
            // normalize hours into input value
            const hrsInput = rowsEls[i].querySelector('input[name="hours[]"]');
            if (hrsInput) {
              hrsInput.value = (r.hours !== undefined && r.hours !== null) ? String(r.hours) : '';
            }
          });

          // compute total from rows; fall back to payload.total_hours if rows are empty
          let totalFromRows = 0;
          j.data.rows.forEach(r => {
            const v = String((r && r.hours) || '').trim().replace(',', '.');
            const n = parseFloat(v);
            if (Number.isFinite(n)) totalFromRows += n;
          });
          if (totalFromRows > 0) setTotals(totalFromRows);
          else if (j.data.total_hours) setTotals(j.data.total_hours);
          else recalcTotals();

          return;
        }
    }
  }catch(e){ /* ignore and fallback to local */ }

  try{
    const d = JSON.parse(localStorage.getItem(weekKey) || 'null');
    const rowsEls = document.querySelectorAll('#worksheet-table tbody tr');
    if (d && d.rows){
      d.rows.forEach((r,i)=>{ if (!rowsEls[i]) return; rowsEls[i].querySelector('textarea[name="description[]"]').value = r.description || ''; rowsEls[i].querySelector('input[name="hours[]"]').value = r.hours || ''; });
      recalcTotals();
      return;
    }
  }catch(e){}

  // no per-week data: clear descriptions and hours
  document.querySelectorAll('#worksheet-table tbody textarea, #worksheet-table tbody input[name="hours[]"]')
    .forEach(el => el.value = '');
  recalcTotals();
}

function prevWeek(){ if (!currentSunday) return; const d = new Date(currentSunday); d.setDate(d.getDate()-7); renderWeek(d); }
function nextWeek(){ if (!currentSunday) return; const d = new Date(currentSunday); d.setDate(d.getDate()+7); renderWeek(d); }

function collectData() {
  const rows = document.querySelectorAll('#worksheet-table tbody tr');
  return Array.from(rows).map(r => ({
    day: r.querySelector('select[name="day[]"]').value,
    date: r.querySelector('input[name="date[]"]').value,
    description: r.querySelector('textarea[name="description[]"]').value,
    hours: r.querySelector('input[name="hours[]"]').value,
  }));
}

function showToast(msg, type) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.className = 'toast show ' + (type || '');
  clearTimeout(t._timer);
  t._timer = setTimeout(() => { t.className = 'toast'; }, 2800);
}

async function saveSheet() {
  const sundayForPayload = (currentSunday || (function(){const t=new Date(); const dow=t.getDay(); t.setDate(t.getDate()-dow); return t; })());
  const weekStart = `${sundayForPayload.getFullYear()}-${pad(sundayForPayload.getMonth()+1)}-${pad(sundayForPayload.getDate())}`;
  const weekEndDate = new Date(sundayForPayload);
  weekEndDate.setDate(weekEndDate.getDate() + 6);
  const weekEnd = `${weekEndDate.getFullYear()}-${pad(weekEndDate.getMonth()+1)}-${pad(weekEndDate.getDate())}`;

  const data = {
    employee: PAGE_DATA.name,
    rows: collectData(),
    total_hours: document.getElementById('total-hours').textContent,
    week_start: weekStart,
    week_end: weekEnd
  };
  try { localStorage.setItem('worksheet_draft', JSON.stringify(data)); } catch(e) {}
  // also store per-week draft keyed by currentSunday
  try{
    const sundayKeyDate = (currentSunday || (function(){const t=new Date(); const dow=t.getDay(); t.setDate(t.getDate()-dow); return t; })()).toISOString().slice(0,10);
    const weekKey = 'worksheet_week_' + sundayKeyDate;
    localStorage.setItem(weekKey, JSON.stringify(data));
  }catch(e){}
  try {
    const res = await fetch('../api/save_worksheet.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify(data)
    });
    const responseText = await res.text();
    let j = null;
    try { j = JSON.parse(responseText); } catch(e) {}

    if (!res.ok) {
      const msg = (j && (j.error || j.message)) ? (j.error || j.message) : ('HTTP ' + res.status);
      showToast('Save failed: ' + msg, 'error');
      return;
    }

    if (j && j.success) {
      showToast('Worksheet saved.', 'success');
    } else {
      const msg = (j && (j.error || j.message)) ? (j.error || j.message) : 'please try again';
      showToast('Save failed: ' + msg, 'error');
    }
  } catch(e) {
    showToast('Saved locally (network unavailable).', '');
  }
}

function escapeHtml(str){
  return String(str === undefined || str === null ? '' : str)
    .replace(/&/g,'&amp;')
    .replace(/</g,'&lt;')
    .replace(/>/g,'&gt;')
    .replace(/"/g,'&quot;')
    .replace(/'/g,'&#39;');
}

// Inlined so the logo always appears in print previews
const logoSvgHtml = PAGE_DATA.logoSvg;

function printWeek(){
  const rows = collectData();
  const emp = PAGE_DATA.name;
  const totalHours = document.getElementById('total-hours').textContent;

  function safeDateParts(value) {
    const parts = String(value || '').split('-').map(Number);
    if (parts.length !== 3 || parts.some(n => !Number.isFinite(n))) return null;
    return { y: parts[0], m: parts[1], d: parts[2] };
  }

  function formatSheetDate(value) {
    const p = safeDateParts(value);
    return p ? `${p.m}/${p.d}` : '';
  }

  function formatWeekEnding(value) {
    const p = safeDateParts(value);
    if (!p) return '';
    return `${p.m}/${p.d}/${p.y}`;
  }

  const weekEnding = rows[6] && rows[6].date ? formatWeekEnding(rows[6].date) : '';
  const dayOrder = ['SUN','MON','TUE','WED','THU','FRI','SAT'];
  const linesPerDay = { SUN: 2, MON: 5, TUE: 5, WED: 5, THU: 5, FRI: 5, SAT: 3 };

  const rowMap = {};
  rows.forEach(r => {
    rowMap[r.day] = {
      day: r.day || '',
      date: r.date || '',
      description: r.description || '',
      hours: r.hours || ''
    };
  });

  let bodyRows = '';
  let officeUsePrinted = false;

  dayOrder.forEach(day => {
    const r = rowMap[day] || { day, date: '', description: '', hours: '' };
    const lineCount = linesPerDay[day];

    for (let line = 0; line < lineCount; line++) {
      bodyRows += '<tr class="data-row">';

      bodyRows += '<td class="office-left">' +
        (!officeUsePrinted ? '<span class="office-left-label">Office Use</span>' : '') +
        '</td>';
      officeUsePrinted = true;

      if (line === 0) {
        bodyRows += '<td class="day-cell" rowspan="' + lineCount + '">' +
          '<span>' + escapeHtml(day) + '</span></td>';
        bodyRows += '<td class="date-cell" rowspan="' + lineCount + '">' +
          escapeHtml(formatSheetDate(r.date)) + '</td>';
      }

      bodyRows += '<td class="truck-cell">&nbsp;</td>';

      if (line === 0) {
        bodyRows += '<td class="description-cell" rowspan="' + lineCount + '">' +
          '<div class="description-text">' +
          escapeHtml(r.description).replace(/\r?\n/g, '<br>') +
          '</div></td>';
      }

      bodyRows += '<td class="hours-cell">' +
        (line === 0 ? escapeHtml(r.hours) : '&nbsp;') +
        '</td>';

      bodyRows += '<td class="office-small">&nbsp;</td>';
      bodyRows += '<td class="office-small">&nbsp;</td>';
      bodyRows += '</tr>';
    }
  });

  const html = `<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Weekly Time Tracker</title>
<link rel="stylesheet" href="${PAGE_DATA.printCss}">
</head>
<body>
<div class="sheet">
<div class="sheet-header">
<div class="brand-lockup">
  ${logoSvgHtml}
  <div class="brand-name">Dark Horse</div>
  <div class="brand-subtitle">Custom Spreader Trucks</div>
</div>
<div class="sheet-title">Weekly Time Tracker</div>
<div class="name-field">Name:<span class="field-line">${escapeHtml(emp)}</span></div>
<div class="week-field">Week Ending:<span class="field-line">${escapeHtml(weekEnding)}</span></div>
</div>

<table class="time-table">
<colgroup>
  <col class="office-col">
  <col class="day-col">
  <col class="date-col">
  <col class="truck-col">
  <col class="desc-col">
  <col class="hours-col">
  <col class="office-small-col">
  <col class="office-small-col">
</colgroup>
<thead>
  <tr>
    <th class="blank-head" rowspan="2"></th>
    <th class="blank-head" rowspan="2"></th>
    <th rowspan="2">Date</th>
    <th rowspan="2">Truck #/DSS Project</th>
    <th rowspan="2">Description</th>
    <th rowspan="2" style="text-align:center;">Hours</th>
    <th class="office-use-title" colspan="2">Office Use</th>
  </tr>
  <tr>
    <th class="office-sub">T</th>
    <th class="office-sub">PD</th>
  </tr>
</thead>
<tbody>
  ${bodyRows}
</tbody>
<tfoot>
  <tr class="totals-row">
    <td class="left-total-fill" colspan="4">&nbsp;</td>
    <td class="totals-label total-desc-fill">Totals</td>
    <td class="totals-value">${escapeHtml(totalHours)}</td>
    <td>&nbsp;</td>
    <td>&nbsp;</td>
  </tr>
</tfoot>
</table>
</div>
</body>
</html>`;

  // Create a hidden iframe, write the printable HTML into it, then call print()
  const iframe = document.createElement('iframe');
  iframe.style.position = 'fixed';
  iframe.style.right = '0';
  iframe.style.bottom = '0';
  iframe.style.width = '0';
  iframe.style.height = '0';
  iframe.style.border = '0';
  iframe.style.visibility = 'hidden';
  document.body.appendChild(iframe);

  try {
    // Use srcdoc for modern browsers
    iframe.srcdoc = html;
  } catch (e) {
    // Fallback: write into iframe document
    const idoc = iframe.contentWindow.document;
    idoc.open(); idoc.write(html); idoc.close();
  }

  iframe.onload = () => {
    try {
      const w = iframe.contentWindow;
      // Wait for images to load inside iframe before printing
      const imgs = iframe.contentDocument.images || [];
      const loadPromises = [];
      for (let i = 0; i < imgs.length; i++) {
        const img = imgs[i];
        if (!img.complete) {
          loadPromises.push(new Promise(res => { img.addEventListener('load', res); img.addEventListener('error', res); }));
        }
      }

      (loadPromises.length ? Promise.all(loadPromises) : Promise.resolve()).then(() => {
        try {
          w.focus();
          w.print();
        } catch (err) {
          showToast('Print failed: ' + (err.message || err), 'error');
        }
        setTimeout(() => { try { document.body.removeChild(iframe); } catch(e){} }, 600);
      });
    } catch (err) {
      showToast('Print failed: ' + (err.message || err), 'error');
      try { document.body.removeChild(iframe); } catch(e){}
    }
  };
}

function clearTable() {
  if (!confirm('Clear all descriptions and hours? Dates will be kept.')) return;
  document.querySelectorAll('#worksheet-table tbody textarea, #worksheet-table tbody input[name="hours[]"]').forEach(el => { el.value = ''; });
  recalcTotals();
}

document.addEventListener('input', e => {
  if (e.target && e.target.name === 'hours[]') recalcTotals();
});

(function init() {
  try {
    const today = new Date(); const dayOfWeek = today.getDay(); const sunday = new Date(today); sunday.setDate(today.getDate()-dayOfWeek);
    renderWeek(sunday);
  } catch(e) {}
})();
