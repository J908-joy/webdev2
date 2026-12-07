document.addEventListener('DOMContentLoaded', async () => {
    let csrfToken = '';

    async function request(action, method, data) {
        const options = { method, headers: { Accept: 'application/json' } };
        if (method === 'POST') {
            options.headers['Content-Type'] = 'application/json';
            options.headers['X-CSRF-Token'] = csrfToken;
            options.body = JSON.stringify(data || {});
        }

        const response = await fetch(`api.php?resource=auth&action=${action}`, options);
        let result;
        try {
            result = await response.json();
        } catch {
            throw new Error('The authentication service did not return a valid response.');
        }
        if (!response.ok) {
            throw new Error(result.error || 'The request could not be completed.');
        }
        if (result.data && result.data.csrfToken) {
            csrfToken = result.data.csrfToken;
        }
        return result.data;
    }

    function showError(element, error) {
        element.textContent = error.message || 'The request could not be completed.';
        element.style.display = 'block';
    }

    function setBusy(form, busy) {
        form.querySelector('button[type="submit"]').disabled = busy;
    }

    const authPage = document.body.dataset.authPage === 'true';
    try {
        const state = await request('me', 'GET');
        csrfToken = state.csrfToken;

        if (authPage) {
            if (state.user) {
                window.location.replace('index.html');
                return;
            }
        } else {
            if (!state.user) {
                window.location.replace('login.html');
                return;
            }

            if (document.body.dataset.requiredRole === 'admin' && state.user.role !== 'admin') {
                window.location.replace('appointments.html');
                return;
            }

            const userLabel = document.getElementById('currentUser');
            if (userLabel) userLabel.textContent = `${state.user.fullName} (${state.user.role})`;

            const nameInput = document.getElementById('patientName');
            const emailInput = document.getElementById('patientEmail');
            if (state.user.role === 'patient') {
                if (nameInput) {
                    nameInput.value = state.user.fullName;
                    nameInput.readOnly = true;
                }
                if (emailInput) {
                    emailInput.value = state.user.email;
                    emailInput.readOnly = true;
                }
            }

            const logoutButton = document.getElementById('logoutButton');
            if (logoutButton) {
                logoutButton.addEventListener('click', async () => {
                    logoutButton.disabled = true;
                    try {
                        await request('logout', 'POST');
                        window.location.replace('login.html');
                    } catch (error) {
                        logoutButton.disabled = false;
                        const message = document.getElementById('pageAuthError');
                        if (message) showError(message, error);
                    }
                });
            }
            document.body.classList.remove('auth-pending');
        }
    } catch (error) {
        if (authPage) {
            const message = document.getElementById('authPageError');
            if (message) showError(message, error);
            return;
        } else {
            document.body.classList.remove('auth-pending');
            const main = document.querySelector('main');
            if (main) {
                const message = document.createElement('p');
                message.className = 'auth-error';
                message.setAttribute('role', 'alert');
                message.textContent = 'Could not verify your sign-in. Refresh the page or contact the administrator.';
                main.prepend(message);
            }
        }
    }

    if (!authPage) return;

    const loginForm = document.getElementById('loginForm');
    const registerForm = document.getElementById('registerForm');
    const loginError = document.getElementById('loginError');
    const registerError = document.getElementById('registerError');

    loginForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        loginError.textContent = '';
        loginError.style.display = 'none';
        setBusy(loginForm, true);
        try {
            await request('login', 'POST', {
                email: document.getElementById('loginEmail').value.trim(),
                password: document.getElementById('loginPassword').value,
            });
            window.location.replace('index.html');
        } catch (error) {
            showError(loginError, error);
        } finally {
            setBusy(loginForm, false);
        }
    });

    registerForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        registerError.textContent = '';
        registerError.style.display = 'none';
        if (document.getElementById('registerPassword').value.length < 12) {
            showError(registerError, new Error('Use a password of at least 12 characters.'));
            return;
        }

        setBusy(registerForm, true);
        try {
            await request('register', 'POST', {
                fullName: document.getElementById('registerName').value.trim(),
                email: document.getElementById('registerEmail').value.trim(),
                password: document.getElementById('registerPassword').value,
            });
            window.location.replace('index.html');
        } catch (error) {
            showError(registerError, error);
        } finally {
            setBusy(registerForm, false);
        }
    });
});
