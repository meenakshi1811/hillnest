/* Email + one-time-code sign up / sign in (resources/views/auth/register.blade.php). */
(function () {
  var emailStep = document.querySelector('[data-otp-step="email"]');
  var codeStep = document.querySelector('[data-otp-step="code"]');
  if (!emailStep || !codeStep) return;

  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var emailForm = emailStep.querySelector('[data-otp-email-form]');
  var emailInput = emailForm.querySelector('input[name="email"]');
  var emailError = emailForm.querySelector('[data-field-error="email"]');
  var codeForm = codeStep.querySelector('[data-otp-code-form]');
  var boxesWrap = codeStep.querySelector('[data-otp-boxes]');
  var boxes = Array.prototype.slice.call(codeStep.querySelectorAll('[data-otp-digit]'));
  var codeInput = codeStep.querySelector('[data-otp-code]');
  var codeError = codeStep.querySelector('[data-field-error="code"]');
  var emailLabel = codeStep.querySelector('[data-otp-email]');
  var resendForm = codeStep.querySelector('[data-otp-resend-form]');
  var waitEl = codeStep.querySelector('[data-otp-wait]');
  var readyEl = codeStep.querySelector('[data-otp-ready]');
  var countdownEl = codeStep.querySelector('[data-otp-countdown]');
  var changeForm = codeStep.querySelector('[data-otp-change-form]');
  var timer = null;
  var verifying = false;

  function toast(type, message) {
    if (window.toastr && message) window.toastr[type](message);
  }

  function post(url, data) {
    var body = new FormData();
    Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
    return fetch(url, {
      method: 'POST',
      body: body,
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
    }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (json) {
        if (res.status === 419) json.message = 'Your session expired. Please refresh the page and try again.';
        if (res.status === 429 && !json.message) json.message = 'Too many attempts. Please wait a minute and try again.';
        return { ok: res.ok, status: res.status, data: json };
      });
    }).catch(function () {
      return { ok: false, status: 0, data: { message: 'No internet connection. Please check and try again.' } };
    });
  }

  function firstError(data, field) {
    if (data.errors && data.errors[field]) return data.errors[field][0];
    return data.message || 'Something went wrong. Please try again.';
  }

  function setLoading(button, loading) {
    button.disabled = loading;
    button.classList.toggle('is-loading', loading);
    var loader = button.querySelector('.auth-submit__loader');
    var text = button.querySelector('.auth-submit__text');
    var icon = button.querySelector('.auth-submit__icon');
    if (loader) loader.hidden = !loading;
    if (text) text.style.display = loading ? 'none' : '';
    if (icon) icon.style.display = loading ? 'none' : '';
  }

  function showEmailError(message) {
    emailError.textContent = message || '';
    emailError.hidden = !message;
    emailInput.closest('.auth-input-wrap').classList.toggle('is-invalid', !!message);
  }

  function showCodeError(message) {
    codeError.textContent = message || '';
    codeError.hidden = !message;
    boxesWrap.classList.toggle('is-invalid', !!message);
    if (message) {
      boxesWrap.classList.remove('is-shaking');
      void boxesWrap.offsetWidth; // restart the animation
      boxesWrap.classList.add('is-shaking');
    }
  }

  /* ── Resend countdown ── */
  function startCountdown(seconds) {
    clearInterval(timer);
    var endsAt = Date.now() + seconds * 1000;
    function tick() {
      var left = Math.max(0, Math.ceil((endsAt - Date.now()) / 1000));
      countdownEl.textContent = Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
      waitEl.hidden = left <= 0;
      readyEl.hidden = left > 0;
      if (left <= 0) clearInterval(timer);
    }
    tick();
    if (seconds > 0) timer = setInterval(tick, 500);
  }

  /* ── Steps ── */
  function showCodeStep(email, resendIn) {
    emailLabel.textContent = email;
    emailStep.hidden = true;
    codeStep.hidden = false;
    clearBoxes();
    showCodeError('');
    startCountdown(resendIn || 0);
    boxes[0].focus();
  }

  function showEmailStep() {
    clearInterval(timer);
    codeStep.hidden = true;
    emailStep.hidden = false;
    showEmailError('');
    emailInput.focus();
    emailInput.select();
  }

  /* ── Step 1: send code ── */
  emailForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var email = emailInput.value.trim();
    if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      showEmailError(email ? 'Please enter a valid email address.' : 'Please enter your email address.');
      emailInput.focus();
      return;
    }
    showEmailError('');
    var button = emailForm.querySelector('[data-otp-email-submit]');
    setLoading(button, true);
    post(emailForm.action, { email: email }).then(function (r) {
      setLoading(button, false);
      if (r.ok) {
        showCodeStep(r.data.email || email, r.data.resend_in);
        toast('success', r.data.message);
        return;
      }
      // A code was sent very recently: go straight to the code step.
      if (r.status === 429 && r.data.resend_in && r.data.resend_in <= 60) {
        showCodeStep(r.data.email || email, r.data.resend_in);
        return;
      }
      showEmailError(firstError(r.data, 'email'));
    });
  });

  emailInput.addEventListener('input', function () { showEmailError(''); });

  /* ── Step 2: the six boxes ── */
  function clearBoxes() {
    boxes.forEach(function (b) { b.value = ''; b.classList.remove('is-filled'); });
    codeInput.value = '';
  }

  function code() {
    return boxes.map(function (b) { return b.value; }).join('');
  }

  function fill(from, digits) {
    for (var i = 0; i < digits.length && from + i < boxes.length; i++) {
      boxes[from + i].value = digits[i];
    }
    boxes.forEach(function (b) { b.classList.toggle('is-filled', b.value !== ''); });
    var next = Math.min(from + digits.length, boxes.length - 1);
    boxes[next].focus();
    if (code().length === boxes.length) submitCode();
  }

  boxes.forEach(function (box, i) {
    box.addEventListener('input', function () {
      var digits = box.value.replace(/\D/g, '');
      box.value = '';
      if (codeError.textContent) showCodeError('');
      if (digits) fill(i, digits.split(''));
      else box.classList.remove('is-filled');
    });

    box.addEventListener('keydown', function (e) {
      if (e.key === 'Backspace' && !box.value && i > 0) {
        e.preventDefault();
        boxes[i - 1].value = '';
        boxes[i - 1].classList.remove('is-filled');
        boxes[i - 1].focus();
      } else if (e.key === 'ArrowLeft' && i > 0) {
        e.preventDefault();
        boxes[i - 1].focus();
      } else if (e.key === 'ArrowRight' && i < boxes.length - 1) {
        e.preventDefault();
        boxes[i + 1].focus();
      } else if (e.key === 'Enter') {
        e.preventDefault();
        submitCode();
      }
    });

    box.addEventListener('paste', function (e) {
      var text = (e.clipboardData || window.clipboardData).getData('text') || '';
      var digits = text.replace(/\D/g, '').slice(0, boxes.length);
      if (!digits) return;
      e.preventDefault();
      if (codeError.textContent) showCodeError('');
      fill(digits.length === boxes.length ? 0 : i, digits.split(''));
    });

    box.addEventListener('focus', function () { box.select(); });
  });

  function submitCode() {
    if (verifying) return;
    var value = code();
    if (value.length !== boxes.length) {
      showCodeError('Please enter all 6 digits.');
      var empty = boxes.filter(function (b) { return !b.value; })[0];
      (empty || boxes[0]).focus();
      return;
    }
    verifying = true;
    codeInput.value = value;
    var button = codeForm.querySelector('[data-otp-code-submit]');
    setLoading(button, true);
    boxes.forEach(function (b) { b.readOnly = true; });
    post(codeForm.action, { code: value }).then(function (r) {
      if (r.ok && r.data.success) {
        boxesWrap.classList.add('is-success');
        toast('success', r.data.message);
        window.location.href = r.data.redirect || '/account/orders';
        return;
      }
      verifying = false;
      setLoading(button, false);
      boxes.forEach(function (b) { b.readOnly = false; });
      showCodeError(firstError(r.data, 'code'));
      clearBoxes();
      if (r.data.expired) startCountdown(0);
      boxes[0].focus();
    });
  }

  codeForm.addEventListener('submit', function (e) {
    e.preventDefault();
    submitCode();
  });

  /* ── Resend ── */
  resendForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var button = resendForm.querySelector('[data-otp-resend]');
    button.disabled = true;
    button.textContent = 'Sending…';
    post(resendForm.action, {}).then(function (r) {
      button.disabled = false;
      button.textContent = 'Resend code';
      if (r.ok) {
        clearBoxes();
        showCodeError('');
        startCountdown(r.data.resend_in || 60);
        toast('success', 'A new code is on its way.');
        boxes[0].focus();
        return;
      }
      if (r.status === 422) {
        // Nothing pending any more (e.g. the session ended): start again from the email.
        showEmailStep();
        showEmailError(firstError(r.data, 'email'));
        return;
      }
      if (r.data.resend_in) startCountdown(r.data.resend_in);
      showCodeError(firstError(r.data, 'email'));
    });
  });

  /* ── Change email ── */
  changeForm.addEventListener('submit', function (e) {
    e.preventDefault();
    post(changeForm.action, {});
    showEmailStep();
  });

  // Page loaded on the code step (after a refresh, or without JS earlier).
  if (!codeStep.hidden) {
    startCountdown((window.hillnestOtp && window.hillnestOtp.resendIn) || 0);
    boxes[0].focus();
  }
})();
