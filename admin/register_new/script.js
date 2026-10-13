    (function(){
        // Client-side validation and password toggle keep working below
        var form = document.getElementById('registerForm');
        var email = document.getElementById('email');
        var nonUserCheckbox = document.getElementById('nonUserTopCheckbox');
        var nonUserHidden = document.getElementById('nonUserHidden');
        var passwordSection = document.getElementById('passwordSection');
    var passwordHidden = document.getElementById('passwordHidden');
    var generateBtn = document.getElementById('generatePasswordBtn');
    var generatedWrap = document.getElementById('generatedPasswordWrap');
    var generatedSpan = document.getElementById('generatedPassword');
    var copyBtn = document.getElementById('copyPasswordBtn');
    var generatedMsg = document.getElementById('passwordGeneratedMsg');
    var isGenerating = false; // guard against rapid double-clicks
        var successMsg = document.getElementById('successMsg');

        if (successMsg) {
            successMsg.style.fontSize = '1.5rem';
            successMsg.style.fontWeight = '700';
        }

        // initialize visibility based on checkbox
        var heading = document.querySelector('.register-container h1');
        var submitBtn = document.getElementById('submitBtn');
        function updateVisibility() {
            var checked = nonUserCheckbox && nonUserCheckbox.checked;
            var emailGroup = email ? email.closest('.form-group') : null;
            var emailFields = document.querySelector('.email-fields');
            if (checked) {
                if (emailGroup) emailGroup.style.display = 'none';
                if (emailFields) emailFields.style.display = 'none';
                if (passwordSection) passwordSection.style.display = 'none';
                if (heading) heading.textContent = 'Register New Employee';
                if (submitBtn) submitBtn.textContent = 'Register Employee';
                if (nonUserHidden) nonUserHidden.value = '1';
            } else {
                if (emailGroup) emailGroup.style.display = '';
                if (emailFields) emailFields.style.display = '';
                if (passwordSection) passwordSection.style.display = '';
                if (heading) heading.textContent = 'Register New User';
                if (submitBtn) submitBtn.textContent = 'Register User';
                if (nonUserHidden) nonUserHidden.value = '0';
            }
        }
        if (nonUserCheckbox) {
            nonUserCheckbox.addEventListener('change', function(){
                updateVisibility();
            });
            updateVisibility();
        }

        form.addEventListener('submit', function(e){
            var errors = [];
            var emailVal = email ? email.value.trim() : '';
            var pwdVal = passwordHidden.value;
            var nonUser = nonUserCheckbox && nonUserCheckbox.checked;

            if (!nonUser) {
                if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
                    errors.push('Please enter a valid email address.');
                }

                if (!pwdVal) {
                    errors.push('Please generate a password before registering.');
                } else if (pwdVal.length < 8 || !/[0-9]/.test(pwdVal) || !/[A-Z]/.test(pwdVal) || !/[!@#$%^&*()_+\-=[\]{};:'"\\|,.<>\/\?]/.test(pwdVal)) {
                    errors.push('Generated password does not meet requirements. Please regenerate.');
                }
            }

            if (errors.length) {
                e.preventDefault();
                var existing = document.querySelector('.error');
                if (existing) existing.remove();
                var div = document.createElement('div');
                div.className = 'error';
                div.textContent = errors[0];
                form.parentNode.insertBefore(div, form);
                window.scrollTo({top: 0, behavior: 'smooth'});
            }
        });

        function generatePassword() {
            const length = 12; // stronger default length
            const upper = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
            const lower = 'abcdefghijklmnopqrstuvwxyz';
            const nums = '0123456789';
            const specials = '!@#$%^&*()_+-={}[]|:;<>,.?/';
            const all = upper + lower + nums + specials;
            let pwd = '';
            // Ensure at least one of each required set
            pwd += upper[Math.floor(Math.random()*upper.length)];
            pwd += nums[Math.floor(Math.random()*nums.length)];
            pwd += specials[Math.floor(Math.random()*specials.length)];
            // Fill remaining
            for (let i = pwd.length; i < length; i++) {
                pwd += all[Math.floor(Math.random()*all.length)];
            }
            // Shuffle characters
            pwd = pwd.split('').sort(()=>Math.random()-0.5).join('');
            return pwd;
        }

        generateBtn.addEventListener('click', function(){
            if (isGenerating) return;
            isGenerating = true;
            const newPwd = generatePassword();
            passwordHidden.value = newPwd;
            generatedSpan.textContent = newPwd;
            generatedWrap.style.display = 'block';
            // Disable button (keep original label) and show confirmation text
            generateBtn.disabled = true; // CSS :disabled handles styling globally
            generateBtn.setAttribute('disabled', 'disabled'); // ensure attribute present in DOM
            generateBtn.classList.add('btn-disabled'); // extra class as safety for styling
            if (generatedMsg) generatedMsg.style.display = 'block';
        });

        copyBtn.addEventListener('click', function(){
            const text = generatedSpan.textContent;
            if (!text) return;
            navigator.clipboard.writeText(text).then(function(){
                copyBtn.textContent = 'Copied';
                setTimeout(()=>{ copyBtn.textContent = 'Copy'; }, 1800);
            }).catch(function(){
                copyBtn.textContent = 'Failed';
                setTimeout(()=>{ copyBtn.textContent = 'Copy'; }, 1800);
            });
        });
    })();
