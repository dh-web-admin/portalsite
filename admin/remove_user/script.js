(function(){
  var form = document.getElementById('removeForm');
  var emailInput = document.getElementById('email');
  form.addEventListener('submit', function(e){
    var emailVal = emailInput.value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
      e.preventDefault();
      alert('Please enter a valid email address.');
      emailInput.focus();
    }
  });
})();
