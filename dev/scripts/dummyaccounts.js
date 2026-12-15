(function(){
  const logoutLink = document.getElementById('logoutLink');
  if (!logoutLink) return;
  const overlay = document.createElement('div'); overlay.style.position='fixed'; overlay.style.inset='0'; overlay.style.background='rgba(2,6,23,0.65)'; overlay.style.backdropFilter='blur(4px)'; overlay.style.display='none'; overlay.style.alignItems='center'; overlay.style.justifyContent='center'; overlay.style.zIndex='1000';
  const modal = document.createElement('div'); modal.style.width='min(520px,92vw)'; modal.style.background='rgba(255,255,255,0.06)'; modal.style.border='1px solid rgba(255,255,255,0.12)'; modal.style.borderRadius='14px'; modal.style.padding='22px'; modal.style.color='#e2e8f0'; modal.style.boxShadow='0 20px 60px rgba(0,0,0,0.45)'; modal.style.backdropFilter='blur(8px)';
  const title = document.createElement('h3'); title.textContent='Confirm Logout'; title.style.margin='0 0 8px'; title.style.fontSize='1.2rem'; title.style.fontWeight='600';
  const desc = document.createElement('p'); desc.textContent='Are you sure you want to log out? You’ll need to sign in again to access developer resources.'; desc.style.margin='0 0 18px'; desc.style.color='#94a3b8'; desc.style.fontSize='.95rem';
  const btnRow = document.createElement('div'); btnRow.style.display='flex'; btnRow.style.justifyContent='flex-end'; btnRow.style.gap='10px';
  const cancelBtn = document.createElement('button'); cancelBtn.type='button'; cancelBtn.textContent='Cancel'; cancelBtn.style.padding='10px 18px'; cancelBtn.style.borderRadius='8px'; cancelBtn.style.border='1px solid rgba(255,255,255,0.15)'; cancelBtn.style.background='rgba(255,255,255,0.06)'; cancelBtn.style.color='#f1f5f9'; cancelBtn.style.cursor='pointer';
  const confirmBtn = document.createElement('a'); confirmBtn.textContent='Logout'; confirmBtn.href = logoutLink.getAttribute('href'); confirmBtn.style.textDecoration='none'; confirmBtn.style.padding='10px 18px'; confirmBtn.style.borderRadius='8px'; confirmBtn.style.fontWeight='700'; confirmBtn.style.background='#1d4ed8'; confirmBtn.style.border='1px solid #1d4ed8'; confirmBtn.style.color='#fff';
  btnRow.appendChild(cancelBtn); btnRow.appendChild(confirmBtn); modal.appendChild(title); modal.appendChild(desc); modal.appendChild(btnRow); overlay.appendChild(modal); document.body.appendChild(overlay);
  function openModal(){ overlay.style.display='flex'; }
  function closeModal(){ overlay.style.display='none'; }
  cancelBtn.addEventListener('click', closeModal); overlay.addEventListener('click', (e)=>{ if (e.target===overlay) closeModal(); });
  logoutLink.addEventListener('click', (e)=>{ e.preventDefault(); openModal(); });
})();

/**
 * Dummy accounts: create (name + role) and delete without leaving the page.
 * "Login as" is a plain form post, so the browser follows it to the dashboard.
 */
(function () {
  const form = document.getElementById('daCreateForm');
  const formError = document.getElementById('daCreateError');
  const rows = document.getElementById('daRows');
  const empty = document.getElementById('daEmpty');
  const count = document.getElementById('daCount');
  const toast = document.getElementById('daToast');
  let toastTimer = null;

  function say(msg, isError) {
    toast.textContent = msg;
    toast.classList.toggle('da-toast--error', !!isError);
    toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.hidden = true; }, 3500);
  }

  function refreshCount() {
    const n = rows.querySelectorAll('.da-row').length;
    count.textContent = n;
    empty.hidden = n > 0;
  }

  async function post(url, data) {
    const r = await fetch(url, { method: 'POST', body: new URLSearchParams(data), credentials: 'same-origin' });
    let js = null;
    try { js = await r.json(); } catch (e) { /* not JSON */ }
    if (!js || !js.success) throw new Error((js && js.error) || 'Something went wrong. Please try again.');
    return js;
  }

  function el(tag, cls, text) {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
  }

  function buildRow(a) {
    const li = el('li', 'da-row da-row--new');
    li.dataset.id = a.id;
    li.appendChild(el('span', 'da-avatar', (a.name.trim()[0] || '?').toUpperCase())).setAttribute('aria-hidden', 'true');
    const who = el('span', 'da-who');
    who.appendChild(el('span', 'da-name', a.name));
    who.appendChild(el('span', 'da-email', a.email));
    li.appendChild(who);
    li.appendChild(el('span', 'da-role da-role--' + a.role, a.role_label));
    const actions = el('span', 'da-actions');
    const f = el('form');
    f.method = 'post';
    f.action = '../api/login_as_dummy.php';
    const id = el('input');
    id.type = 'hidden'; id.name = 'id'; id.value = a.id;
    const login = el('button', 'da-btn da-btn--login', 'Login as');
    login.type = 'submit';
    f.append(id, login);
    const del = el('button', 'da-btn da-btn--delete', 'Delete');
    del.type = 'button';
    del.dataset.delete = a.id;
    del.dataset.name = a.name;
    actions.append(f, del);
    li.appendChild(actions);
    return li;
  }

  if (form) form.addEventListener('submit', async e => {
    e.preventDefault();
    formError.hidden = true;
    const name = form.elements.name.value.trim();
    if (!name) {
      formError.textContent = 'Enter a name.';
      formError.hidden = false;
      form.elements.name.focus();
      return;
    }
    const btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    try {
      const js = await post('../api/create_dummy_account.php', { name: name, role: form.elements.role.value });
      rows.prepend(buildRow(js.account));
      refreshCount();
      form.elements.name.value = '';
      form.elements.name.focus();
      say('Created ' + js.account.name + ' (' + js.account.role_label + ').');
    } catch (err) {
      formError.textContent = err.message;
      formError.hidden = false;
    } finally {
      btn.disabled = false;
    }
  });

  if (rows) rows.addEventListener('click', async e => {
    const btn = e.target.closest('[data-delete]');
    if (!btn) return;
    if (!confirm('Delete ' + btn.dataset.name + '? This removes the account for good.')) return;
    btn.disabled = true;
    try {
      await post('../api/delete_dummy_account.php', { id: btn.dataset.delete });
      btn.closest('.da-row').remove();
      refreshCount();
      say('Deleted ' + btn.dataset.name + '.');
    } catch (err) {
      btn.disabled = false;
      say(err.message, true);
    }
  });

  if (new URLSearchParams(location.search).has('missing')) {
    say('That dummy account no longer exists.', true);
  }
})();
