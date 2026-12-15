/**
 * Dashboard search: as you type, only the tiles whose name matches stay
 * visible. Enter opens the page when exactly one tile is left; Escape clears.
 */
(function () {
  const input = document.getElementById('tileSearch');
  const clear = document.getElementById('tileSearchClear');
  const empty = document.getElementById('tileSearchEmpty');
  const tiles = Array.from(document.querySelectorAll('.tiles--list .tile'));
  if (!input || !tiles.length) return;

  // Lower case, and dots dropped so "sops" finds "S.O.Ps"
  const norm = s => s.toLowerCase().replace(/\./g, '').replace(/\s+/g, ' ').trim();
  const haystacks = tiles.map(t => norm(t.dataset.search || t.textContent));

  function visibleTiles() {
    return tiles.filter(t => !t.hidden);
  }

  function apply() {
    const words = norm(input.value).split(' ').filter(Boolean);
    let shown = 0;
    tiles.forEach((tile, i) => {
      const match = words.every(w => haystacks[i].includes(w));
      tile.hidden = !match;
      if (match) shown++;
    });
    clear.hidden = input.value === '';
    if (shown === 0) {
      empty.textContent = 'No page matches "' + input.value.trim() + '".';
      empty.hidden = false;
    } else {
      empty.hidden = true;
      empty.textContent = '';
    }
  }

  input.addEventListener('input', apply);

  input.addEventListener('keydown', e => {
    if (e.key === 'Enter') {
      const shown = visibleTiles();
      if (shown.length === 1) window.location.href = shown[0].href;
      else if (shown.length > 1) shown[0].focus();
      e.preventDefault();
    } else if (e.key === 'Escape' && input.value !== '') {
      input.value = '';
      apply();
      e.preventDefault();
    }
  });

  clear.addEventListener('click', () => {
    input.value = '';
    apply();
    input.focus();
  });

  // A browser restoring the field on Back should filter to match
  apply();
})();

/**
 * Notification "View all": shows that section's list in a bigger window.
 * Escape, the × button or a click outside the window closes it. Only the
 * items themselves lead to other pages.
 */
(function () {
  const modal = document.getElementById('dashModal');
  if (!modal || typeof modal.showModal !== 'function') return;
  const title = document.getElementById('dashModalTitle');
  const icon = document.getElementById('dashModalIcon');
  const body = document.getElementById('dashModalBody');

  document.querySelectorAll('.dash-panel-section [data-view-all]').forEach(btn => {
    btn.addEventListener('click', () => {
      const section = btn.closest('.dash-panel-section');
      title.textContent = section.querySelector('.dash-panel-head h3').textContent;
      icon.innerHTML = section.querySelector('.dash-panel-icon').innerHTML;
      body.innerHTML = section.querySelector('.dash-panel-body').innerHTML;
      // Room for the whole text here, where the panel shows it cut short
      body.querySelectorAll('[data-full]').forEach(el => { el.textContent = el.dataset.full; });
      modal.dataset.section = section.dataset.section || '';
      body.scrollTop = 0;
      modal.showModal();
    });
  });

  document.getElementById('dashModalClose').addEventListener('click', () => modal.close());
  // A click on the dimmed backdrop lands on the dialog element itself
  modal.addEventListener('click', e => { if (e.target === modal) modal.close(); });
  modal.addEventListener('close', () => { body.innerHTML = ''; });
})();

/**
 * Notification sections are as tall as their content. When the panel is too
 * short for all of them they shrink and scroll inside themselves; this keeps
 * each one at least a few lines tall (or its full height, if that is less),
 * so a long section never squeezes a short one out of sight.
 */
(function () {
  const MIN = 150;
  document.querySelectorAll('.dash-panel-section').forEach(section => {
    section.style.minHeight = Math.min(section.scrollHeight, MIN) + 'px';
  });
})();
