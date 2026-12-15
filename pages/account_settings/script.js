/**
 * Account Settings — avatar upload/remove and the password-change panel.
 *
 * Reads { initials } from the page-data JSON island (set by portal_start()'s
 * page_data option).
 */
var PAGE_DATA = (function(){
    var el = document.getElementById('page-data');
    return el ? JSON.parse(el.textContent || '{}') : {};
})();

(function () {
    'use strict';

    const photoInput = document.getElementById('accPhotoInput');
    const avatarWrap = document.getElementById('accAvatarWrap');
    const uploadBtn = document.getElementById('leftUploadBtn');
    const statusEl = document.getElementById('accStatus');
    const saveBtn = document.getElementById('accSaveBtn');

    const existingRemoveBtn = document.getElementById('accRemoveBtn');
    if (existingRemoveBtn) {
        existingRemoveBtn.addEventListener('click', accRemovePhoto);
    }

    window.accTriggerPicker = function () {
        if (photoInput) {
            photoInput.click();
        }
    };

    // Also used by the Dashboard view switch below.
    window.accShowStatus = (type, msg) => showStatus(type, msg);

    function showStatus(type, msg) {
        statusEl.classList.remove('ac-status--success', 'ac-status--error', 'ac-status--visible');

        if (type === 'success') {
            statusEl.classList.add('ac-status--success');
        }
        if (type === 'error') {
            statusEl.classList.add('ac-status--error');
        }

        statusEl.classList.add('ac-status--visible');
        statusEl.textContent = (type === 'success' ? '✓ ' : '✗ ') + msg;

        clearTimeout(statusEl._timer);
        statusEl._timer = setTimeout(() => {
            statusEl.classList.remove('ac-status--visible', 'ac-status--success', 'ac-status--error');
            statusEl.textContent = '';
        }, 4200);
    }

    if (photoInput) {
        photoInput.addEventListener('change', function () {
            const file = photoInput.files[0];
            if (!file) {
                return;
            }

            const reader = new FileReader();
            reader.onload = function (ev) {
                const initials = document.getElementById('accAvatarInitials');
                if (initials) {
                    initials.remove();
                }

                const existingFrame = avatarWrap.querySelector('.left-avatar-frame');
                if (existingFrame) {
                    existingFrame.remove();
                }

                let img = document.getElementById('accAvatarImg');
                if (!img) {
                    img = document.createElement('img');
                    img.id = 'accAvatarImg';
                    img.className = 'left-avatar-img left-avatar-plain';
                    img.alt = 'Profile photo';
                    avatarWrap.insertBefore(img, avatarWrap.firstChild);
                }
                img.src = ev.target.result;

                let rem = document.getElementById('accRemoveBtn');
                if (!rem) {
                    rem = document.createElement('button');
                    rem.id = 'accRemoveBtn';
                    rem.type = 'button';
                    rem.className = 'left-avatar-remove';
                    rem.title = 'Remove photo';
                    rem.textContent = '✕';
                    avatarWrap.appendChild(rem);
                }

                rem.removeEventListener('click', accRemovePhoto);
                rem.addEventListener('click', accRemovePhoto);

                if (uploadBtn) {
                    uploadBtn.textContent = 'Change Photo';
                }
            };
            reader.readAsDataURL(file);
        });
    }

    window.accSubmit = function (e) {
        e.preventDefault();

        saveBtn.disabled = true;
        const spinner = saveBtn.querySelector('.ac-spinner');
        if (spinner) {
            spinner.style.opacity = 1;
        }

        const fd = new FormData(document.getElementById('accDetailsForm'));
        if (photoInput.files && photoInput.files[0]) {
            fd.set('profile_picture', photoInput.files[0]);
        }

        fetch('api/save_user_details.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
        .then(r => r.text())
        .then(text => {
            let data = null;
            try {
                data = JSON.parse(text);
            } catch (err) {
                console.error('save_user_details: invalid JSON response', text);
                showStatus('error', 'Network error. Please try again.');
                return;
            }

            if (data && data.success) {
                if (data.url) {
                    const img = document.getElementById('accAvatarImg');
                    if (img) {
                        img.src = data.url;
                    }
                }
                // Already stored; don't upload it again on the next save.
                photoInput.value = '';
                showStatus('success', 'Details saved successfully.');
            } else {
                console.error('save_user_details error payload', data);
                showStatus('error', (data && data.error) || 'Could not save. Please try again.');
            }
        })
        .catch((err) => {
            console.error('save_user_details network/fetch error', err);
            showStatus('error', 'Network error. Please try again.');
        })
        .finally(() => {
            saveBtn.disabled = false;
            if (spinner) {
                spinner.style.opacity = 0;
            }
        });

        return false;
    };

    function accRemovePhoto(ev) {
        if (ev) {
            ev.preventDefault();
        }

        if (!confirm('Remove profile photo?')) {
            return;
        }

        const fd = new FormData();
        fd.append('remove_picture', '1');

        fetch('api/save_user_details.php', {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
        .then(r => r.text())
        .then(text => {
            let data = null;
            try {
                data = JSON.parse(text);
            } catch (err) {
                console.error('remove: invalid json', text);
                showStatus('error', 'Network error');
                return;
            }

            if (data && data.success) {
                // Forget a photo that was picked but not saved yet.
                photoInput.value = '';

                const img = document.getElementById('accAvatarImg');
                if (img) {
                    img.remove();
                }

                const rem = document.getElementById('accRemoveBtn');
                if (rem) {
                    rem.remove();
                }

                const initials = document.createElement('div');
                initials.id = 'accAvatarInitials';
                initials.className = 'left-avatar-frame left-avatar-empty';
                initials.textContent = PAGE_DATA.initials || '?';
                avatarWrap.insertBefore(initials, avatarWrap.firstChild);

                if (uploadBtn) {
                    uploadBtn.textContent = 'Upload Photo';
                }
                showStatus('success', 'Photo removed');
            } else {
                showStatus('error', (data && data.error) ? data.error : 'Could not remove photo');
            }
        })
        .catch(err => {
            console.error('remove error', err);
            showStatus('error', 'Network error');
        });
    }

    window.accTogglePw = function (id, btn) {
        const el = document.getElementById(id);
        if (!el) {
            return;
        }

        const isPassword = el.type === 'password';
        el.type = isPassword ? 'text' : 'password';
        btn.textContent = isPassword ? 'Hide' : 'Show';
    };

    const changeToggle = document.getElementById('leftChangeToggle');
    const changePanel = document.getElementById('leftChangePanel');

    if (changeToggle && changePanel) {
        changeToggle.addEventListener('click', function () {
            const expanded = this.getAttribute('aria-expanded') === 'true';
            this.setAttribute('aria-expanded', expanded ? 'false' : 'true');

            if (expanded) {
                changePanel.classList.remove('open');
                setTimeout(() => {
                    changePanel.hidden = true;
                }, 260);
            } else {
                changePanel.hidden = false;
                requestAnimationFrame(() => changePanel.classList.add('open'));

                const first = changePanel.querySelector('input');
                if (first) {
                    setTimeout(() => first.focus(), 260);
                }
            }
        });
    }

    (function () {
        const pwForm = document.querySelector('.left-pw-form');
        if (!pwForm) {
            return;
        }

        function clientValidate(current, nw, confirmPw) {
            if (!current || !nw || !confirmPw) {
                return 'All fields are required';
            }
            if (nw !== confirmPw) {
                return 'New passwords do not match';
            }
            if (nw.length < 8) {
                return 'Password must be at least 8 characters';
            }
            if (!/[0-9]/.test(nw)) {
                return 'Password must contain at least one number';
            }
            if (!/[A-Z]/.test(nw)) {
                return 'Password must contain at least one uppercase letter';
            }
            if (!/[!@#$%^&*()_+\-=\[\]{};:'"\\|,.<>\/?]/.test(nw)) {
                return 'Password must contain at least one special character';
            }
            return null;
        }

        pwForm.addEventListener('submit', function (ev) {
            ev.preventDefault();

            const cur = pwForm.current_password.value.trim();
            const nw = pwForm.new_password.value;
            const conf = pwForm.confirm_password.value;

            const vErr = clientValidate(cur, nw, conf);
            if (vErr) {
                showStatus('error', vErr);
                return;
            }

            const fd = new FormData(pwForm);

            fetch('api/change_own_password.php', {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
            .then(r => r.text())
            .then(text => {
                let data = null;
                try {
                    data = JSON.parse(text);
                } catch (err) {
                    console.error('change_password: invalid JSON response', text);
                    showStatus('error', 'Network error while changing password');
                    return;
                }

                if (data && data.success) {
                    showStatus('success', data.message || 'Password updated');
                    setTimeout(() => {
                        window.location.href = '../../auth/logout/view.php';
                    }, 2200);
                } else {
                    showStatus('error', data.error || 'Could not change password');
                }
            })
            .catch(err => {
                console.error('change_password ajax error', err);
                showStatus('error', 'Network error while changing password');
            });
        });
    })();

    if (avatarWrap) {
        // Clicking the photo opens the picker too (but not the × remove button)
        avatarWrap.addEventListener('click', function (e) {
            if (e.target.closest('.left-avatar-remove')) return;
            window.accTriggerPicker();
        });
        avatarWrap.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                window.accTriggerPicker();
            }
        });
    }

    function showReadonlyPopup(el, msg) {
        const popup = document.createElement('div');
        popup.className = 'readonly-popup';
        popup.textContent = msg || 'This field is not editable';

        document.body.appendChild(popup);

        const rect = el.getBoundingClientRect();
        const x = rect.left + rect.width / 2 + window.scrollX;
        const y = rect.top + window.scrollY;

        popup.style.left = x + 'px';
        popup.style.top = y + 'px';

        requestAnimationFrame(() => popup.classList.add('show'));

        clearTimeout(popup._timer);
        popup._timer = setTimeout(() => {
            popup.classList.remove('show');
            setTimeout(() => {
                if (popup.parentNode) {
                    popup.parentNode.removeChild(popup);
                }
            }, 200);
        }, 1600);
    }

    ['first_name', 'last_name', 'email'].forEach(function (id) {
        const f = document.getElementById(id);
        if (!f) {
            return;
        }

        f.addEventListener('keydown', function (ev) {
            const allowKeys = ['Tab', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'];
            if (allowKeys.indexOf(ev.key) !== -1) {
                return;
            }

            ev.preventDefault();
            showReadonlyPopup(f, 'This field cannot be edited here');
        });

        f.addEventListener('paste', function (ev) {
            ev.preventDefault();
            showReadonlyPopup(f, 'This field cannot be edited here');
        });
    });
})();

/**
 * Preferences → Dashboard view: saved as soon as a choice is picked.
 */
(function () {
    const radios = document.querySelectorAll('input[name="dashboard_view"]');
    if (!radios.length) return;
    let saved = document.querySelector('input[name="dashboard_view"]:checked')?.value || '';
    const say = (type, msg) => { if (window.accShowStatus) window.accShowStatus(type, msg); };

    // The box under the choices: an invitation while on Original, a note once on Laminar
    const tryBox = document.getElementById('acTry');
    function showTry(view) {
        if (!tryBox) return;
        tryBox.querySelector('.ac-try-invite').hidden = view === 'laminar';
        tryBox.querySelector('.ac-try-done').hidden = view !== 'laminar';
    }
    const tryBtn = document.getElementById('acTryLaminar');
    if (tryBtn) tryBtn.addEventListener('click', () => {
        const laminar = document.querySelector('input[name="dashboard_view"][value="laminar"]');
        if (!laminar || laminar.checked) return;
        laminar.checked = true;
        laminar.dispatchEvent(new Event('change'));
    });

    radios.forEach(radio => radio.addEventListener('change', () => {
        if (!radio.checked) return;
        const fd = new FormData();
        fd.set('dashboard_view', radio.value);
        radios.forEach(r => { r.disabled = true; });
        fetch('api/save_dashboard_view.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(r => r.json().catch(() => null))
            .then(data => {
                if (data && data.success) {
                    saved = radio.value;
                    showTry(saved);
                    say('success', 'Dashboard view set to ' + (radio.dataset.label || radio.value) + '.');
                } else {
                    throw new Error(data && data.error ? data.error : 'Could not save. Please try again.');
                }
            })
            .catch(err => {
                // Put the switch back to what is actually saved
                radios.forEach(r => { r.checked = r.value === saved; });
                say('error', err.message || 'Could not save. Please try again.');
            })
            .finally(() => radios.forEach(r => { r.disabled = false; }));
    }));
})();
