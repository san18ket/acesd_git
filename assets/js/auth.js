/**
 * Shared Authentication UI Interactions
 * - Reusable accessible password visibility toggle for any [data-password-toggle] button
 * - Non-blocking confirm-password match status hint on setup_admin.php
 */
(function () {
  'use strict';

  function initPasswordToggles() {
    var buttons = document.querySelectorAll('[data-password-toggle]');
    buttons.forEach(function (btn) {
      var targetId = btn.getAttribute('data-password-toggle');
      var input = targetId ? document.getElementById(targetId) : null;
      if (!input) {
        var wrapper = btn.closest('.input-wrapper');
        input = wrapper ? wrapper.querySelector('input') : null;
      }
      if (!input) {
        return;
      }

      var icon = btn.querySelector('i');
      var labelShow = btn.getAttribute('data-label-show') || 'Show password';
      var labelHide = btn.getAttribute('data-label-hide') || 'Hide password';

      function syncToggleState(visible) {
        btn.setAttribute('aria-pressed', visible ? 'true' : 'false');
        btn.setAttribute('aria-label', visible ? labelHide : labelShow);
        btn.setAttribute('title', visible ? labelHide : labelShow);
        if (icon) {
          icon.classList.toggle('fa-eye', !visible);
          icon.classList.toggle('fa-eye-slash', visible);
        }
      }

      syncToggleState(input.type === 'text');

      btn.addEventListener('click', function () {
        var showPlainText = input.type === 'password';
        input.type = showPlainText ? 'text' : 'password';
        syncToggleState(showPlainText);
      });
    });
  }

  function initPasswordMatchHint() {
    var form = document.querySelector('[data-password-match-form]');
    if (!form) {
      return;
    }

    var passwordInput = form.querySelector('input[name="password"]');
    var confirmInput = form.querySelector('input[name="password_confirm"]');
    var feedback = form.querySelector('[data-match-feedback]');
    if (!passwordInput || !confirmInput || !feedback) {
      return;
    }

    var defaultText = feedback.getAttribute('data-default-text') || feedback.textContent;

    function updateFeedback() {
      var pwd = passwordInput.value;
      var conf = confirmInput.value;

      feedback.classList.remove('is-match', 'is-mismatch');
      if (conf === '') {
        feedback.textContent = defaultText;
        return;
      }

      if (pwd === conf) {
        feedback.textContent = 'Passwords match.';
        feedback.classList.add('is-match');
      } else {
        feedback.textContent = 'Passwords do not match yet.';
        feedback.classList.add('is-mismatch');
      }
    }

    passwordInput.addEventListener('input', updateFeedback);
    confirmInput.addEventListener('input', updateFeedback);
  }

  function initAuthSubmitState() {
    var forms = document.querySelectorAll('form[data-auth-form]');
    forms.forEach(function (form) {
      form.addEventListener('submit', function () {
        if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
          return;
        }
        var btn = form.querySelector('button[type="submit"]');
        if (!btn || btn.disabled) return;
        btn.disabled = true;
        var span = btn.querySelector('span');
        if (span) {
          span.textContent = 'Signing in...';
        }
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      initPasswordToggles();
      initPasswordMatchHint();
      initAuthSubmitState();
    });
  } else {
    initPasswordToggles();
    initPasswordMatchHint();
    initAuthSubmitState();
  }
})();
