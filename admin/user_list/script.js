    (function(){
        var search = document.getElementById('userSearch');
        var table = document.getElementById('userTable');
        if (search) {
            search.addEventListener('input', function(){
                var q = search.value.toLowerCase();
                var rows = table.querySelectorAll('tbody tr');
                rows.forEach(function(r){
                    // Skip popup rows or any rows without the expected cells
                    var nameCell = r.querySelector('td.col-name');
                    var emailCell = r.querySelector('td.col-email');
                    if (!nameCell || !emailCell) return; // leave as-is
                    var name = nameCell.textContent.toLowerCase();
                    var email = emailCell.textContent.toLowerCase();
                    r.style.display = (name.indexOf(q) !== -1 || email.indexOf(q) !== -1) ? '' : 'none';
                });
            });
        }

        // Toast notification helper
        function toasts(message, isError) {
            var t = document.createElement('div');
            t.textContent = message;
            t.style.position = 'fixed';
            t.style.right = '12px';
            t.style.bottom = '12px';
            t.style.padding = '8px 12px';
            t.style.background = isError ? '#f44336' : '#4caf50';
            t.style.color = '#fff';
            t.style.borderRadius = '4px';
            document.body.appendChild(t);
            setTimeout(function(){ t.remove(); }, 3000);
        }

        // Unlock a locked account. Clears the failed-attempt lockout only —
        // the user keeps their existing password.
        document.addEventListener('click', function(e){
            var btn = e.target.closest('.btn-unlock-user');
            if (!btn) return;

            var userId = btn.getAttribute('data-user-id');
            var userName = btn.getAttribute('data-user-name') || 'this user';
            if (!userId) return;
            if (!window.confirm('Unlock ' + userName + '?\n\nThey will be able to sign in again with their current password.')) return;

            btn.disabled = true;
            var form = new FormData();
            form.append('user_id', userId);

            fetch('../api/unlock_user.php', { method: 'POST', body: form, credentials: 'same-origin' })
                .then(function(r){ return r.json(); })
                .then(function(json){
                    if (!json || !json.success) {
                        throw new Error((json && json.error) || 'Unlock failed');
                    }
                    toasts('Account unlocked');
                    var row = btn.closest('tr');
                    var badge = row ? row.querySelector('.status-badge') : null;
                    if (badge) {
                        badge.textContent = 'Active';
                        badge.classList.remove('status-locked');
                        badge.classList.add('status-active');
                        badge.removeAttribute('title');
                    }
                    if (row) row.removeAttribute('data-locked');
                    btn.remove();
                })
                .catch(function(err){
                    toasts(err.message || 'Unlock failed', true);
                    btn.disabled = false;
                });
        });

        // Lock an active account. Keeps their password; they just cannot sign
        // in, and their current session is dropped on its next request.
        document.addEventListener('click', function(e){
            var btn = e.target.closest('.btn-lock-user');
            if (!btn) return;

            var userId = btn.getAttribute('data-user-id');
            var userName = btn.getAttribute('data-user-name') || 'this user';
            if (!userId) return;
            if (!window.confirm('Lock ' + userName + '?\n\nThey will be signed out and unable to log in. Their password is unchanged, and a password reset will NOT let them back in — only an admin can unlock them.')) return;

            btn.disabled = true;
            var form = new FormData();
            form.append('user_id', userId);

            fetch('../api/lock_user.php', { method: 'POST', body: form, credentials: 'same-origin' })
                .then(function(r){ return r.json(); })
                .then(function(json){
                    if (!json || !json.success) {
                        throw new Error((json && json.error) || 'Lock failed');
                    }
                    toasts('Account locked');
                    setTimeout(function(){ window.location.reload(); }, 600);
                })
                .catch(function(err){
                    toasts(err.message || 'Lock failed', true);
                    btn.disabled = false;
                });
        });

        // Unified Edit modal handlers
        var editModal = document.getElementById('userEditModal');
        var modalCloseBtn = document.getElementById('modalCloseBtn');
        var modalName = document.getElementById('modalName');
        var modalEmail = document.getElementById('modalEmail');
        var modalAddEmailBtn = document.getElementById('modalAddEmailBtn');
        var modalNewEmailInput = document.getElementById('modalNewEmailInput');
        var modalConfirmAddEmail = document.getElementById('modalConfirmAddEmail');
        var modalRole = document.getElementById('modalRole');
        var modalNewPassword = document.getElementById('modalNewPassword');
        var modalConfirmPassword = document.getElementById('modalConfirmPassword');
        var modalGenPassword = document.getElementById('modalGenPassword');
        var modalCopyPassword = document.getElementById('modalCopyPassword');
        var modalShowResetBtn = document.getElementById('modalShowResetBtn');
        var modalPasswordSection = document.getElementById('modalPasswordSection');
        var modalSaveBtn = document.getElementById('modalSaveBtn');
        var modalRemoveBtn = document.getElementById('modalRemoveBtn');
        var modalStatus = document.getElementById('modalStatus');

        function openEditModal(opts) {
            modalName.textContent = opts.name || '';
            var emailVal = opts.email || '';
            modalEmail.textContent = emailVal || '';
            // If no email present, show Add Email button and hide password reset
            if (!emailVal) {
                if (modalAddEmailBtn) modalAddEmailBtn.style.display = 'inline-block';
                if (modalShowResetBtn) modalShowResetBtn.style.display = 'none';
                if (modalPasswordSection) modalPasswordSection.style.display = 'none';
            } else {
                if (modalAddEmailBtn) modalAddEmailBtn.style.display = 'none';
                if (modalShowResetBtn) modalShowResetBtn.style.display = '';
            }
            modalRole.value = opts.role || '';
            modalNewPassword.value = '';
            modalConfirmPassword.value = '';
            modalStatus.style.display = 'none';
            editModal.style.display = 'flex';
            editModal.dataset.userId = opts.id || '';
        }

        function closeEditModal() { editModal.style.display = 'none'; }

        document.addEventListener('click', function(e){
            var btn = e.target.closest('.btn-edit-all');
            if (btn) {
                var id = btn.getAttribute('data-user-id');
                var email = btn.getAttribute('data-user-email');
                var name = btn.getAttribute('data-user-name');
                var role = btn.getAttribute('data-user-role');
                openEditModal({ id: id, email: email, name: name, role: role });
            }
        });

        if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeEditModal);

        // Show/hide the password inputs when Reset Password is clicked
        if (modalAddEmailBtn) modalAddEmailBtn.addEventListener('click', function(){
            // reveal the inline email input and confirm button
            modalNewEmailInput.style.display = 'inline-block';
            modalConfirmAddEmail.style.display = 'inline-block';
            modalAddEmailBtn.style.display = 'none';
            try{ modalNewEmailInput.focus(); }catch(e){}
        });

        if (modalConfirmAddEmail) modalConfirmAddEmail.addEventListener('click', function(){
            var newEmail = (modalNewEmailInput.value || '').trim();
            if (!newEmail || !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(newEmail)) { toasts('Enter a valid email', true); return; }
            var form = new FormData();
            form.append('id', editModal.dataset.userId || '');
            form.append('email', newEmail);
            // ensure the API receives a valid role (update_user.php requires role validation)
            try { form.append('role', (modalRole && modalRole.value) ? modalRole.value : ''); } catch(e) {}
            fetch('../api/update_user.php', { method: 'POST', body: form, credentials: 'same-origin' }).then(function(r){ return r.json(); }).then(function(json){ if (json.success) { modalEmail.textContent = newEmail; modalNewEmailInput.style.display = 'none'; modalConfirmAddEmail.style.display = 'none'; if (modalShowResetBtn) modalShowResetBtn.style.display = ''; toasts('Email added'); } else { toasts(json.error || 'Failed to add email', true); } }).catch(function(e){ console.error(e); toasts('Request failed', true); });
        });

        if (modalShowResetBtn) {
            modalShowResetBtn.addEventListener('click', function(){
                if (!modalPasswordSection) return;
                var visible = modalPasswordSection.style.display !== 'none';
                modalPasswordSection.style.display = visible ? 'none' : 'block';
                modalShowResetBtn.textContent = visible ? 'Reset Password' : 'Cancel Reset';
                if (!visible && modalNewPassword) try{ modalNewPassword.focus(); } catch(e){}
            });
        }

        // Password generator
        function generatePassword(len){ len = len||12; var upper='ABCDEFGHIJKLMNOPQRSTUVWXYZ', lower='abcdefghijklmnopqrstuvwxyz', nums='0123456789', specials='!@#$%^&*()'; var all = upper+lower+nums+specials; var pwd=''; pwd += upper[Math.floor(Math.random()*upper.length)]; pwd += nums[Math.floor(Math.random()*nums.length)]; pwd += specials[Math.floor(Math.random()*specials.length)]; for (var i=pwd.length;i<len;i++) pwd += all[Math.floor(Math.random()*all.length)]; return pwd.split('').sort(function(){return 0.5-Math.random();}).join(''); }
        if (modalGenPassword) modalGenPassword.addEventListener('click', function(){ var p = generatePassword(12); modalNewPassword.value = p; modalConfirmPassword.value = p; });
        if (modalCopyPassword) modalCopyPassword.addEventListener('click', function(){ var v = modalNewPassword.value||''; if (!v) { toasts('No password to copy', true); return; } navigator.clipboard && navigator.clipboard.writeText ? navigator.clipboard.writeText(v).then(function(){ toasts('Copied') }) : (function(){ var ta=document.createElement('textarea'); ta.value=v; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); document.body.removeChild(ta); toasts('Copied'); })(); });

        // Save changes (role +/- password)
        if (modalSaveBtn) modalSaveBtn.addEventListener('click', function(){
            var id = editModal.dataset.userId; if (!id) return;
            var roleVal = modalRole.value;
            var newPass = modalNewPassword.value || '';
            var confirm = modalConfirmPassword.value || '';
            if (newPass || confirm) {
                if (newPass.length < 8) { toasts('Password must be at least 8 characters', true); return; }
                if (!/[0-9]/.test(newPass) || !/[A-Z]/.test(newPass) || !/[!@#$%^&*()_+\-=[\]{};:'"\\|,.<>\/\?]/.test(newPass)) { toasts('Password must include number, uppercase, and special char', true); return; }
                if (newPass !== confirm) { toasts('Passwords do not match', true); return; }
            }
            var form = new FormData(); form.append('id', id); form.append('role', roleVal); if (newPass) form.append('password', newPass);
            fetch('../api/update_user.php', { method: 'POST', body: form, credentials: 'same-origin' }).then(function(r){ return r.json(); }).then(function(json){ if (json.success) { modalStatus.style.display='block'; modalStatus.style.color='#10b981'; modalStatus.textContent = 'Saved'; toasts('User updated'); setTimeout(function(){ window.location.reload(); }, 700); } else { modalStatus.style.display='block'; modalStatus.style.color='#f44336'; modalStatus.textContent = json.error || 'Update failed'; } }).catch(function(e){ console.error(e); modalStatus.style.display='block'; modalStatus.style.color='#f44336'; modalStatus.textContent = 'Update failed'; });
        });

        // Remove user
        if (modalRemoveBtn) modalRemoveBtn.addEventListener('click', function(){
            if (!confirm('Delete this user?')) return;
            var email = modalEmail.textContent || '';
            var id = editModal.dataset.userId || '';
            var form = new FormData();
            if (id) form.append('id', id); else form.append('email', email);
            fetch('../api/remove_user.php', { method: 'POST', body: form, credentials: 'same-origin' }).then(function(r){ return r.json(); }).then(function(json){
                if (json && json.success) {
                    toasts('User removed');
                    closeEditModal();
                    setTimeout(function(){ window.location.reload(); }, 700);
                } else {
                    toasts(json && json.error ? json.error : 'Remove failed', true);
                    console.log('Remove response:', json);
                }
            }).catch(function(e){ console.error(e); toasts('Remove failed', true); });
        });

        var openPopup = null; // current popup row element
        table.querySelectorAll('tbody tr').forEach(function(row){
            var btnEdit = row.querySelector('.btn-edit');
            var btnResetPass = row.querySelector('.btn-reset-pass');

            // Create popup HTML fragment for role editing
            var popupTemplate = function(currentRoleHtml){
                var tpl = document.createElement('tr');
                tpl.className = 'role-popup-row';
                // colspan should cover all data columns including hidden ID
                tpl.innerHTML = '<td colspan="5" style="padding:12px 10px;"><div style="display:flex; align-items:center; gap:12px;">' +
                    '<select class="popup-role-select">' + (function(){
                        var opts = '';
                        var roles = ['admin','projectmanager','estimator','accounting','superintendent','foreman','mechanic','operator','laborer','developer','data_entry'];
                        roles.forEach(function(r){
                            opts += '<option value="'+r+'">'+r+'</option>';
                        });
                        return opts;
                    })() +
                    '</select>' +
                    '<div style="margin-left:12px; display:flex; gap:8px;">' +
                    '<button class="nav-btn popup-apply" style="background:#4caf50; color:white; border:none; padding:8px 16px; border-radius:6px; font-weight:600; cursor:pointer; transition:background 0.2s;">Apply</button>' +
                    '<button class="nav-btn popup-cancel" style="background:#f44336; color:white; border:none; padding:8px 16px; border-radius:6px; font-weight:600; cursor:pointer; transition:background 0.2s;">Cancel</button>' +
                    '</div></div></td>';
                return tpl;
            };

            // Create password reset popup
            var passwordPopupTemplate = function(){
                var tpl = document.createElement('tr');
                tpl.className = 'password-popup-row';
                tpl.innerHTML = '<td colspan="5" style="padding:12px 10px; background:#f8f9fa;">' +
                                        '<div style="display:flex; flex-direction:column; gap:10px; max-width:520px;">' +
                                        '<strong>Reset Password</strong>' +
                                        '<div style="display:flex; gap:8px; align-items:center;">' +
                                        '<div style="flex:1; position:relative;">' +
                                        '<input type="password" class="popup-new-password" placeholder="New password" style="padding:8px; padding-right:100px; border:1px solid #ddd; border-radius:4px; width:100%; box-sizing:border-box;">' +
                                        '<button type="button" class="toggle-new-password" style="position:absolute; right:8px; top:50%; transform:translateY(-50%); background:none; border:none; cursor:pointer; padding:4px 8px; font-size:12px; font-weight:600; color:#667eea;">Show</button>' +
                                        '</div>' +
                                        '<div style="display:flex; gap:8px;">' +
                                            '<button type="button" class="btn-generate-password" style="padding:8px 10px; border-radius:6px; border:1px solid #d1d5db; background:#fff; cursor:pointer;">Generate</button>' +
                                            '<button type="button" class="btn-copy-password" style="padding:8px 10px; border-radius:6px; border:1px solid #d1d5db; background:#fff; cursor:pointer;">Copy</button>' +
                                        '</div>' +
                                        '</div>' +
                                        '<small style="color:#666; font-size:12px; margin-top:-5px;">At least 8 chars, 1 number, 1 uppercase, 1 special character</small>' +
                                        '<div style="display:flex; gap:8px; align-items:center;">' +
                                        '<div style="flex:1; position:relative;">' +
                                        '<input type="password" class="popup-confirm-password" placeholder="Confirm password" style="padding:8px; padding-right:100px; border:1px solid #ddd; border-radius:4px; width:100%; box-sizing:border-box;">' +
                                        '<button type="button" class="toggle-confirm-password" style="position:absolute; right:8px; top:50%; transform:translateY(-50%); background:none; border:none; cursor:pointer; padding:4px 8px; font-size:12px; font-weight:600; color:#667eea;">Show</button>' +
                                        '</div>' +
                                        '<div style="width:120px; text-align:right; color:#6b7280; font-size:12px;">&nbsp;</div>' +
                                        '</div>' +
                                        '<div style="display:flex; gap:12px; margin-top:5px;">' +
                                        '<button class="popup-save-password" style="flex:1; padding:10px; background:#4caf50; color:white; border:none; border-radius:6px; font-weight:600; cursor:pointer; transition:background 0.2s;">Save</button>' +
                                        '<button class="popup-cancel-password" style="flex:1; padding:10px; background:#f44336; color:white; border:none; border-radius:6px; font-weight:600; cursor:pointer; transition:background 0.2s;">Cancel</button>' +
                                        '</div></div></td>';
                return tpl;
            };

            if (btnEdit) btnEdit.addEventListener('click', function(){
                // close any existing popup
                if (openPopup) { openPopup.remove(); openPopup = null; }
                var currentRole = row.querySelector('.view-role').textContent.trim();
                var popup = popupTemplate();
                // set select to current role
                var sel = popup.querySelector('.popup-role-select'); sel.value = currentRole;

                // insert after row and focus select
                row.parentNode.insertBefore(popup, row.nextSibling);
                openPopup = popup;
                sel.focus && sel.focus();

                // wire save/cancel
                var saveBtn = popup.querySelector('.popup-apply');
                var cancelBtn = popup.querySelector('.popup-cancel');

                cancelBtn.addEventListener('click', function(){ popup.remove(); openPopup = null; });

                saveBtn.addEventListener('click', function(){
                    var newRole = sel.value;
                    var id = row.getAttribute('data-user-id');
                    var form = new FormData(); form.append('id', id); form.append('role', newRole);
                    fetch('../api/update_user.php', { method: 'POST', body: form, credentials: 'same-origin' })
                        .then(function(res){ return res.json(); })
                        .then(function(json){
                            if (json.success) {
                                var roleView = row.querySelector('.view-role');
                                var savedRole = (json.role && typeof json.role === 'string') ? json.role : newRole;
                                if (roleView) roleView.textContent = savedRole;
                                popup.remove(); openPopup = null; toasts('Role updated');
                                // Refresh the page to show updated data
                                setTimeout(function(){ window.location.reload(); }, 900);
                            } else { 
                                toasts(json.error || 'Update failed', true); 
                            }
                        }).catch(function(e){ 
                            console.error('Fetch error:', e); 
                            toasts('Update failed', true); 
                        });
                });
            });

            // Reset Password button handler
            if (btnResetPass) btnResetPass.addEventListener('click', function(){
                // close any existing popup
                if (openPopup) { openPopup.remove(); openPopup = null; }
                
                var popup = passwordPopupTemplate();
                row.parentNode.insertBefore(popup, row.nextSibling);
                openPopup = popup;
                
                var newPassInput = popup.querySelector('.popup-new-password');
                var confirmPassInput = popup.querySelector('.popup-confirm-password');
                var genBtn = popup.querySelector('.btn-generate-password');
                var copyBtn = popup.querySelector('.btn-copy-password');
                var saveBtn = popup.querySelector('.popup-save-password');
                var cancelBtn = popup.querySelector('.popup-cancel-password');
                var toggleNewBtn = popup.querySelector('.toggle-new-password');
                var toggleConfirmBtn = popup.querySelector('.toggle-confirm-password');
                
                newPassInput.focus && newPassInput.focus();
                
                // Toggle new password visibility
                toggleNewBtn.addEventListener('click', function(){
                    if (newPassInput.type === 'password') {
                        newPassInput.type = 'text';
                        toggleNewBtn.textContent = 'Hide';
                    } else {
                        newPassInput.type = 'password';
                        toggleNewBtn.textContent = 'Show';
                    }
                });
                
                // Toggle confirm password visibility
                toggleConfirmBtn.addEventListener('click', function(){
                    if (confirmPassInput.type === 'password') {
                        confirmPassInput.type = 'text';
                        toggleConfirmBtn.textContent = 'Hide';
                    } else {
                        confirmPassInput.type = 'password';
                        toggleConfirmBtn.textContent = 'Show';
                    }
                });

                // Password generator helper
                function generatePassword(length) {
                    length = length || 12;
                    var upper = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
                    var lower = 'abcdefghijklmnopqrstuvwxyz';
                    var numbers = '0123456789';
                    // Use a safe subset of special characters
                    var specials = '!@#$%^&*()';
                    // Ensure at least one of each required class
                    var all = upper + lower + numbers + specials;
                    var pwd = '';
                    // pick one required from each
                    pwd += upper.charAt(Math.floor(Math.random()*upper.length));
                    pwd += numbers.charAt(Math.floor(Math.random()*numbers.length));
                    pwd += specials.charAt(Math.floor(Math.random()*specials.length));
                    // fill the rest
                    for (var i = 3; i < length; i++) pwd += all.charAt(Math.floor(Math.random()*all.length));
                    // shuffle
                    pwd = pwd.split('').sort(function(){return 0.5 - Math.random();}).join('');
                    return pwd;
                }

                // Wire generate button
                if (genBtn) genBtn.addEventListener('click', function(){
                    var p = generatePassword(12);
                    newPassInput.value = p;
                    confirmPassInput.value = p;
                    // Show the generated password in plaintext by default
                    try { newPassInput.type = 'text'; confirmPassInput.type = 'text'; if (toggleNewBtn) toggleNewBtn.textContent = 'Hide'; if (toggleConfirmBtn) toggleConfirmBtn.textContent = 'Hide'; } catch(e) { /* ignore */ }
                });

                // Wire copy button (inline confirmation)
                if (copyBtn) copyBtn.addEventListener('click', function(){
                    var val = newPassInput.value || '';
                    if (!val) { toasts('No generated password to copy', true); return; }
                    var doCopy = function(text){
                        if (navigator.clipboard && navigator.clipboard.writeText) return navigator.clipboard.writeText(text);
                        return new Promise(function(resolve, reject){ try { var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); document.body.removeChild(ta); resolve(); } catch(e){ reject(e); } });
                    };
                    doCopy(val).then(function(){
                        // Inline confirmation element
                        var conf = document.createElement('span');
                        conf.className = 'copy-confirm';
                        conf.textContent = 'Copied!';
                        conf.style.marginLeft = '8px';
                        conf.style.color = '#10b981';
                        conf.style.fontSize = '13px';
                        conf.style.fontWeight = '600';
                        copyBtn.parentNode.appendChild(conf);
                        setTimeout(function(){ try{ conf.remove(); } catch(e){} }, 1600);
                    }).catch(function(){
                        toasts('Copy failed', true);
                    });
                });

                // Auto-generate on open (also show it)
                if (genBtn) { genBtn.click(); }
                
                cancelBtn.addEventListener('click', function(){ 
                    popup.remove(); 
                    openPopup = null; 
                });
                
                saveBtn.addEventListener('click', function(){
                    var newPass = newPassInput.value;
                    var confirmPass = confirmPassInput.value;
                    
                    if (!newPass || !confirmPass) {
                        toasts('Please fill in both password fields', true);
                        return;
                    }
                    
                    // Password validation: at least 8 chars, 1 number, 1 uppercase, 1 special char
                    if (newPass.length < 8) {
                        toasts('Password must be at least 8 characters', true);
                        return;
                    }
                    if (!/[0-9]/.test(newPass)) {
                        toasts('Password must contain at least one number', true);
                        return;
                    }
                    if (!/[A-Z]/.test(newPass)) {
                        toasts('Password must contain at least one uppercase letter', true);
                        return;
                    }
                    if (!/[!@#$%^&*()_+\-=[\]{};:'"\\|,.<>\/\?]/.test(newPass)) {
                        toasts('Password must contain at least one special character', true);
                        return;
                    }
                    
                    if (newPass !== confirmPass) {
                        toasts('Passwords do not match', true);
                        return;
                    }
                    
                    var id = row.getAttribute('data-user-id');
                    var form = new FormData();
                    form.append('id', id);
                    form.append('new_password', newPass);
                    
                    fetch('../api/update_user_password.php', { method: 'POST', body: form, credentials: 'same-origin' })
                        .then(function(res){ return res.json(); })
                        .then(function(json){
                            if (json.success) {
                                popup.remove(); 
                                openPopup = null; 
                                toasts('Password reset successfully');
                            } else { 
                                toasts(json.error || 'Password reset failed', true); 
                            }
                        }).catch(function(e){ 
                            console.error(e); 
                            toasts('Password reset failed', true); 
                        });
                });
            });

        });
    })();
    if (window.UnsavedGuard) {
        window.UnsavedGuard.forceAllowNextNavigation();
        // Override to make it a no-op
        window.UnsavedGuard = {
            init: function(){},
            hasChanges: function(){ return false; },
            markClean: function(){},
            forceAllowNextNavigation: function(){},
            registerElement: function(){},
            syncSnapshot: function(){}
        };
    }
