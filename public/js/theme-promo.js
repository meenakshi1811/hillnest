/**
 * Copy-coupon buttons on the seasonal offer banner (partials/theme-promo).
 * Only copies the code: the discount is checked and applied by the server
 * when the customer applies the coupon in the cart or at checkout.
 */
(function () {
  function fallbackCopy(text) {
    var field = document.createElement('textarea');
    field.value = text;
    field.setAttribute('readonly', '');
    field.style.position = 'fixed';
    field.style.opacity = '0';
    document.body.appendChild(field);
    field.select();
    var ok = false;
    try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
    document.body.removeChild(field);
    return ok ? Promise.resolve() : Promise.reject();
  }

  function copy(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text).catch(function () { return fallbackCopy(text); });
    }
    return fallbackCopy(text);
  }

  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-copy-coupon]');
    if (!button) return;

    var code = button.getAttribute('data-copy-coupon');
    var scope = button.closest('.theme-promo') || document;
    var label = button.querySelector('[data-copy-label]');
    var status = scope.querySelector('[data-copy-status]');

    copy(code).then(function () {
      button.classList.add('is-copied');
      if (label) label.textContent = 'Copied!';
      if (status) status.textContent = code + ' copied. Paste it in your cart or at checkout.';
      clearTimeout(button._copyTimer);
      button._copyTimer = setTimeout(function () {
        button.classList.remove('is-copied');
        if (label) label.textContent = 'Copy Code';
      }, 2400);
    }, function () {
      // Clipboard blocked: select the code so it can be copied by hand.
      var codeEl = scope.querySelector('[data-promo-code]');
      if (codeEl && window.getSelection) {
        var range = document.createRange();
        range.selectNodeContents(codeEl);
        var selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
      }
      if (status) status.textContent = 'Press Ctrl+C (or long-press) to copy ' + code + '.';
    });
  });
})();
