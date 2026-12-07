// Logout confirmation modal
(function(){
  const logoutLink = document.getElementById('logoutLink');
  if (!logoutLink) return;

  // Create modal elements
  const overlay = document.createElement('div');
  overlay.style.position = 'fixed';
  overlay.style.inset = '0';
  overlay.style.background = 'rgba(2,6,23,0.65)';
  overlay.style.backdropFilter = 'blur(4px)';
  overlay.style.display = 'none';
  overlay.style.alignItems = 'center';
  overlay.style.justifyContent = 'center';
  overlay.style.zIndex = '1000';

  const modal = document.createElement('div');
  modal.style.width = 'min(520px, 92vw)';
  modal.style.background = 'rgba(255,255,255,0.06)';
  modal.style.border = '1px solid rgba(255,255,255,0.12)';
  modal.style.borderRadius = '14px';
  modal.style.padding = '22px 22px 18px';
  modal.style.color = '#e2e8f0';
  modal.style.boxShadow = '0 20px 60px rgba(0,0,0,0.45)';
  modal.style.backdropFilter = 'blur(8px)';

  const title = document.createElement('h3');
  title.textContent = 'Confirm Logout';
  title.style.margin = '0 0 8px';
  title.style.fontSize = '1.2rem';
  title.style.fontWeight = '600';

  const desc = document.createElement('p');
  desc.textContent = 'Are you sure you want to log out? You’ll need to sign in again to access developer resources.';
  desc.style.margin = '0 0 18px';
  desc.style.color = '#94a3b8';
  desc.style.fontSize = '.95rem';
  desc.style.lineHeight = '1.55';

  const btnRow = document.createElement('div');
  btnRow.style.display = 'flex';
  btnRow.style.justifyContent = 'flex-end';
  btnRow.style.gap = '10px';

  const cancelBtn = document.createElement('button');
  cancelBtn.type = 'button';
  cancelBtn.textContent = 'Cancel';
  cancelBtn.style.padding = '10px 18px';
  cancelBtn.style.borderRadius = '8px';
  cancelBtn.style.fontWeight = '600';
  cancelBtn.style.letterSpacing = '.3px';
  cancelBtn.style.border = '1px solid rgba(255,255,255,0.15)';
  cancelBtn.style.background = 'rgba(255,255,255,0.06)';
  cancelBtn.style.color = '#f1f5f9';
  cancelBtn.style.cursor = 'pointer';

  const confirmBtn = document.createElement('a');
  confirmBtn.textContent = 'Logout';
  confirmBtn.href = logoutLink.getAttribute('href');
  confirmBtn.style.textDecoration = 'none';
  confirmBtn.style.padding = '10px 18px';
  confirmBtn.style.borderRadius = '8px';
  confirmBtn.style.fontWeight = '700';
  confirmBtn.style.letterSpacing = '.3px';
  confirmBtn.style.background = '#1d4ed8';
  confirmBtn.style.border = '1px solid #1d4ed8';
  confirmBtn.style.color = '#fff';

  btnRow.appendChild(cancelBtn);
  btnRow.appendChild(confirmBtn);
  modal.appendChild(title);
  modal.appendChild(desc);
  modal.appendChild(btnRow);
  overlay.appendChild(modal);
  document.body.appendChild(overlay);

  function openModal(){ overlay.style.display = 'flex'; }
  function closeModal(){ overlay.style.display = 'none'; }
  cancelBtn.addEventListener('click', closeModal);
  overlay.addEventListener('click', (e) => { if (e.target === overlay) closeModal(); });

  logoutLink.addEventListener('click', (e) => {
    e.preventDefault();
    openModal();
  });
})();
