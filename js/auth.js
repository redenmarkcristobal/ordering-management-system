/**
 * Ordering-Management-System — Client-Side Auth UX & Validation
 * File: js/auth.js
 */

(function () {
  'use strict';

  const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  const PHONE_PATTERN = /^[0-9+\-\s()]{7,30}$/;

  function getOrCreateInlineError(input) {
    const group = input.closest('.form-group');
    if (!group) {
      return null;
    }

    let errorEl = group.querySelector('.form-error[data-client-error="true"]');
    if (!errorEl) {
      errorEl = document.createElement('p');
      errorEl.className = 'form-error';
      errorEl.dataset.clientError = 'true';
      group.appendChild(errorEl);
    }
    return errorEl;
  }

  function clearFieldError(input) {
    input.classList.remove('is-invalid');
    input.removeAttribute('aria-invalid');

    const group = input.closest('.form-group');
    if (!group) {
      return;
    }

    const clientError = group.querySelector('.form-error[data-client-error="true"]');
    if (clientError) {
      clientError.remove();
    }
  }

  function setFieldError(input, message) {
    input.classList.add('is-invalid');
    input.setAttribute('aria-invalid', 'true');

    const errorEl = getOrCreateInlineError(input);
    if (errorEl) {
      errorEl.textContent = message;
    }
  }

  function initPasswordToggles() {
    const buttons = document.querySelectorAll('[data-toggle-password]');

    buttons.forEach((button) => {
      const targetId = button.getAttribute('data-toggle-password');
      const input = targetId ? document.getElementById(targetId) : null;
      if (!input) {
        return;
      }

      button.addEventListener('click', () => {
        const isHidden = input.type === 'password';
        input.type = isHidden ? 'text' : 'password';
        button.textContent = isHidden ? 'Hide' : 'Show';
        button.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
      });
    });
  }

  function validateLoginForm(form) {
    let valid = true;

    const emailInput = form.querySelector('input[name="email"]');
    const passwordInput = form.querySelector('input[name="password"]');

    if (emailInput) {
      clearFieldError(emailInput);
      const emailVal = emailInput.value.trim();
      if (!emailVal) {
        setFieldError(emailInput, 'Email address is required.');
        valid = false;
      } else if (!EMAIL_PATTERN.test(emailVal)) {
        setFieldError(emailInput, 'Please enter a valid email address.');
        valid = false;
      }
    }

    if (passwordInput) {
      clearFieldError(passwordInput);
      if (!passwordInput.value) {
        setFieldError(passwordInput, 'Password is required.');
        valid = false;
      }
    }

    return valid;
  }

  function validateRegisterForm(form) {
    let valid = true;

    const nameInput = form.querySelector('input[name="full_name"]');
    const emailInput = form.querySelector('input[name="email"]');
    const phoneInput = form.querySelector('input[name="phone"]');
    const passwordInput = form.querySelector('input[name="password"]');
    const confirmInput = form.querySelector('input[name="confirm_password"]');

    if (nameInput) {
      clearFieldError(nameInput);
      const nameVal = nameInput.value.trim();
      if (!nameVal) {
        setFieldError(nameInput, 'Full name is required.');
        valid = false;
      } else if (nameVal.length < 2 || nameVal.length > 120) {
        setFieldError(nameInput, 'Full name must be between 2 and 120 characters.');
        valid = false;
      }
    }

    if (emailInput) {
      clearFieldError(emailInput);
      const emailVal = emailInput.value.trim();
      if (!emailVal) {
        setFieldError(emailInput, 'Email address is required.');
        valid = false;
      } else if (!EMAIL_PATTERN.test(emailVal)) {
        setFieldError(emailInput, 'Please enter a valid email address.');
        valid = false;
      }
    }

    if (phoneInput) {
      clearFieldError(phoneInput);
      const phoneVal = phoneInput.value.trim();
      if (!phoneVal) {
        setFieldError(phoneInput, 'Phone number is required.');
        valid = false;
      } else if (!PHONE_PATTERN.test(phoneVal)) {
        setFieldError(phoneInput, 'Please enter a valid phone number (7–30 characters).');
        valid = false;
      }
    }

    if (passwordInput) {
      clearFieldError(passwordInput);
      if (!passwordInput.value) {
        setFieldError(passwordInput, 'Password is required.');
        valid = false;
      } else if (passwordInput.value.length < 8) {
        setFieldError(passwordInput, 'Password must be at least 8 characters long.');
        valid = false;
      }
    }

    if (confirmInput && passwordInput) {
      clearFieldError(confirmInput);
      if (!confirmInput.value) {
        setFieldError(confirmInput, 'Please confirm your password.');
        valid = false;
      } else if (confirmInput.value !== passwordInput.value) {
        setFieldError(confirmInput, 'Passwords do not match.');
        valid = false;
      }
    }

    return valid;
  }

  function initAuthForms() {
    const forms = document.querySelectorAll('[data-auth-form]');

    forms.forEach((form) => {
      const mode = form.getAttribute('data-auth-form');

      form.addEventListener('input', (event) => {
        const target = event.target;
        if (target instanceof HTMLInputElement) {
          clearFieldError(target);
        }
      });

      form.addEventListener('submit', (event) => {
        const isValid = mode === 'register'
          ? validateRegisterForm(form)
          : validateLoginForm(form);

        if (!isValid) {
          event.preventDefault();
          const firstInvalid = form.querySelector('.is-invalid');
          if (firstInvalid instanceof HTMLElement) {
            firstInvalid.focus();
          }
        }
      });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initPasswordToggles();
    initAuthForms();
  });
})();