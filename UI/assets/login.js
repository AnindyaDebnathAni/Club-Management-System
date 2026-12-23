(function () {
  const landingStep = document.querySelector('.step-landing');
  const passwordStep = document.querySelector('.step-password');
  const emailStepForm = document.getElementById('emailStepForm');
  const emailInput = document.getElementById('emailInput');
  const emailInlineErr = document.getElementById('emailInlineError');
  const hiddenEmail = document.getElementById('hiddenEmailInput');
  const chosenEmailText = document.getElementById('chosenEmailText');
  const changeEmailBtn = document.getElementById('changeEmailBtn');
  const passwordForm = document.getElementById('passwordLoginForm');
  const passwordInput = document.getElementById('passwordInput');
  const togglePwdBtn = document.getElementById('togglePasswordBtn');
  const googleBtn = document.getElementById('googleSignInBtn');

  const loadingModal = document.getElementById('loadingModal');
  const loadingText = document.getElementById('loadingModalText');
  const errorModal = document.getElementById('errorModal');
  const errorModalText = document.getElementById('errorModalText');
  const errorModalClose = document.getElementById('errorModalClose');

  let lastFocusBeforeModal = null;

  function showLoading(message) {
    if (!loadingModal) return;
    loadingText.textContent = message || 'Signing you in...';
    loadingModal.style.display = 'flex';
    loadingModal.setAttribute('aria-hidden', 'false');
  }

  function hideLoading() {
    if (!loadingModal) return;
    loadingModal.style.display = 'none';
    loadingModal.setAttribute('aria-hidden', 'true');
  }

  function showError(message) {
    hideLoading();
    if (!errorModal) return;
    lastFocusBeforeModal = document.activeElement;
    errorModalText.textContent = message || 'Unable to sign in. Please try again.';
    errorModal.style.display = 'flex';
    if (errorModalClose) errorModalClose.focus();
  }

  function hideError() {
    if (!errorModal) return;
    errorModal.style.display = 'none';
    if (lastFocusBeforeModal && typeof lastFocusBeforeModal.focus === 'function') {
      lastFocusBeforeModal.focus();
    }
  }

  function transitionSteps(fromEl, toEl, focusEl) {
    fromEl.classList.add('is-leaving');
    window.setTimeout(() => {
      fromEl.classList.remove('is-active', 'is-leaving');
      fromEl.classList.add('is-hidden');
      toEl.classList.remove('is-hidden');
      void toEl.offsetWidth;
      toEl.classList.add('is-active');
      if (focusEl) focusEl.focus();
    }, 180);
  }

  function isValidEmail(val) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val);
  }

  if (emailStepForm) {
    emailStepForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const email = (emailInput.value || '').trim();
      if (!isValidEmail(email)) {
        emailInlineErr.textContent = 'Please enter a valid email address.';
        emailInlineErr.style.display = 'block';
        emailInput.focus();
        return;
      }
      emailInlineErr.style.display = 'none';
      hiddenEmail.value = email;
      chosenEmailText.textContent = email;
      transitionSteps(landingStep, passwordStep, passwordInput);
    });
  }

  if (changeEmailBtn) {
    changeEmailBtn.addEventListener('click', () => {
      passwordInput.value = '';
      transitionSteps(passwordStep, landingStep, emailInput);
    });
  }

  if (togglePwdBtn && passwordInput) {
    const eyeOpen = togglePwdBtn.querySelector('.eye-open');
    const eyeClosed = togglePwdBtn.querySelector('.eye-closed');
    togglePwdBtn.addEventListener('click', () => {
      const showing = passwordInput.type === 'text';
      passwordInput.type = showing ? 'password' : 'text';
      togglePwdBtn.setAttribute('aria-pressed', showing ? 'false' : 'true');
      togglePwdBtn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
      if (eyeOpen && eyeClosed) {
        eyeOpen.style.display = showing ? 'block' : 'none';
        eyeClosed.style.display = showing ? 'none' : 'block';
      }
    });
  }

  if (passwordForm) {
    passwordForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const email = (hiddenEmail.value || '').trim();
      const password = passwordInput.value || '';

      if (!isValidEmail(email)) {
        showError('Please enter a valid email address.');
        return;
      }
      if (!password) {
        showError('Please enter your password.');
        passwordInput.focus();
        return;
      }

      showLoading('Verifying your credentials...');
      try {
        const formData = new FormData(passwordForm);
        const res = await fetch('login.php', {
          method: 'POST',
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json',
          },
          body: formData,
          credentials: 'same-origin',
        });
        const data = await res.json().catch(() => null);
        if (!res.ok || !data || !data.ok) {
          showError((data && data.error) ? data.error : 'Invalid email address or password.');
          return;
        }
        window.location.href = data.redirect || '../index.php';
      } catch (_err) {
        showError('Network error while contacting the portal. Please try again.');
      }
    });
  }

  if (googleBtn) {
    googleBtn.addEventListener('click', (e) => {
      if (googleBtn.dataset.configured !== '1') {
        e.preventDefault();
        showError('Google sign-in is not yet configured. Add your Google OAuth credentials in UI/config/google_oauth.php (see UI/GOOGLE_OAUTH_SETUP.md).');
        return;
      }
      showLoading('Redirecting to Google...');
    });
  }

  if (errorModalClose) {
    errorModalClose.addEventListener('click', hideError);
  }
  if (errorModal) {
    errorModal.addEventListener('click', (e) => {
      if (e.target === errorModal) hideError();
    });
    if (errorModal.dataset.initialError) {
      errorModalClose?.focus();
    }
  }
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && errorModal && errorModal.style.display === 'flex') {
      hideError();
    }
  });
})();
