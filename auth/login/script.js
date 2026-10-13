(function(){
  var pwd = document.getElementById('password');
  var btn = document.getElementById('togglePassword');
  if (!pwd || !btn) return;
  // Toggle handler
  btn.addEventListener('click', function(){
    try {
      var isHidden = pwd.type === 'password';
      pwd.type = isHidden ? 'text' : 'password';
      // update pressed state and accessible label/title
      btn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
      btn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
      btn.title = isHidden ? 'Hide password' : 'Show password';
      // update visible button text inside the input
      btn.textContent = isHidden ? 'Hide' : 'Show';
    } catch (e) { console.error(e); }
  });
  // Allow toggling via Space/Enter when button focused
  btn.addEventListener('keydown', function(ev){ if (ev.key === ' ' || ev.key === 'Enter') { ev.preventDefault(); btn.click(); } });
})();
