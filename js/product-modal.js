/**
 * ANY STEP ANY STYLE — Interactive Product Detail & Reveal Modal Controller
 * File: js/product-modal.js
 *
 * Binds galleries and purchase forms on both the product page and the
 * large animated reveal modal, then manages open/close, focus trapping
 * and background scroll locking.
 */
(function () {
  'use strict';

  var FOCUSABLE_SELECTOR = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
  ].join(',');

  function prefersReducedMotion() {
    return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  /* ------------------------------------------------------------------ *
   * Gallery: main image + thumbnail buttons, scoped to a container
   * ------------------------------------------------------------------ */
  function bindGallery(mainImg, scope) {
    if (!mainImg || !scope) {
      return null;
    }

    var thumbs = Array.from(scope.querySelectorAll('[data-gallery-thumb]'));

    thumbs.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var nextSrc = btn.getAttribute('data-gallery-thumb');
        if (!nextSrc) {
          return;
        }

        mainImg.src = nextSrc;

        var detailRoot = document.querySelector('[data-product-detail]');
        if (detailRoot) {
          detailRoot.dataset.productImage = nextSrc;
        }

        thumbs.forEach(function (otherBtn) {
          otherBtn.classList.toggle('is-active', otherBtn === btn);
        });
      });
    });

    return {
      main: mainImg,
      thumbs: thumbs,
      setActiveBySrc: function (src) {
        if (!src) {
          return;
        }
        thumbs.forEach(function (btn) {
          btn.classList.toggle('is-active', btn.getAttribute('data-gallery-thumb') === src);
        });
      },
    };
  }

  /* ------------------------------------------------------------------ *
   * Purchase forms: size / color / intent chips scoped per form
   * ------------------------------------------------------------------ */
  function bindOrderForm(form) {
    if (!form || form.dataset.bound === 'true') {
      return;
    }
    form.dataset.bound = 'true';

    var sizeInput = form.querySelector('[data-selected-size]');
    var colorInput = form.querySelector('[data-selected-color]');
    var intentInput = form.querySelector('[data-form-intent]');
    var qtyInput = form.querySelector('input[name="quantity"]');
    var sizeButtons = Array.from(form.querySelectorAll('[data-select-size]'));
    var colorButtons = Array.from(form.querySelectorAll('[data-select-color]'));
    var intentButtons = Array.from(form.querySelectorAll('[data-submit-intent]'));

    function markSelected(buttons, activeBtn) {
      buttons.forEach(function (other) {
        other.classList.toggle('is-selected', other === activeBtn);
        other.setAttribute('aria-pressed', other === activeBtn ? 'true' : 'false');
      });
    }

    sizeButtons.forEach(function (btn) {
      btn.setAttribute('aria-pressed', btn.classList.contains('is-selected') ? 'true' : 'false');
      btn.addEventListener('click', function () {
        var chosenSize = btn.getAttribute('data-select-size') || '';
        if (sizeInput) {
          sizeInput.value = chosenSize;
        }
        markSelected(sizeButtons, btn);
        updateSelectionNote(form);
      });
    });

    colorButtons.forEach(function (btn) {
      btn.setAttribute('aria-pressed', btn.classList.contains('is-selected') ? 'true' : 'false');
      btn.addEventListener('click', function () {
        var chosenColor = btn.getAttribute('data-select-color') || '';
        if (colorInput) {
          colorInput.value = chosenColor;
        }
        markSelected(colorButtons, btn);
        updateSelectionNote(form);
      });
    });

    intentButtons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var intentValue = btn.getAttribute('data-submit-intent');
        if (intentInput && intentValue) {
          intentInput.value = intentValue;
        }
      });
    });

    function updateSelectionNote(targetForm) {
      var note = targetForm.querySelector('[data-selection-note]');
      if (!note) {
        return;
      }
      var parts = [];
      var sz = targetForm.querySelector('[data-selected-size]');
      var cl = targetForm.querySelector('[data-selected-color]');
      if (sz && sz.value) {
        parts.push('Size: ' + sz.value);
      }
      if (cl && cl.value) {
        parts.push('Colorway: ' + cl.value);
      }
      note.textContent = parts.join('  ·  ');
    }

    updateSelectionNote(form);
  }

  function syncForms(sourceForm, targetForm) {
    if (!sourceForm || !targetForm) {
      return;
    }

    ['[data-selected-size]', '[data-selected-color]', 'input[name="quantity"]'].forEach(function (sel) {
      var src = sourceForm.querySelector(sel);
      var tgt = targetForm.querySelector(sel);
      if (src && tgt && 'value' in src && 'value' in tgt) {
        tgt.value = src.value;
      }
    });

    // Reflect copied values onto the target form's chips
    var sizeVal = (targetForm.querySelector('[data-selected-size]') || {}).value || '';
    var colorVal = (targetForm.querySelector('[data-selected-color]') || {}).value || '';

    Array.prototype.forEach.call(targetForm.querySelectorAll('[data-select-size]'), function (btn) {
      btn.classList.toggle('is-selected', (btn.getAttribute('data-select-size') || '') === sizeVal);
    });
    Array.prototype.forEach.call(targetForm.querySelectorAll('[data-select-color]'), function (btn) {
      btn.classList.toggle('is-selected', (btn.getAttribute('data-select-color') || '') === colorVal);
    });

    var note = targetForm.querySelector('[data-selection-note]');
    if (note) {
      var parts = [];
      if (sizeVal) parts.push('Size: ' + sizeVal);
      if (colorVal) parts.push('Colorway: ' + colorVal);
      note.textContent = parts.join('  ·  ');
    }
  }

  /* ------------------------------------------------------------------ *
   * Reveal modal: open / close / focus trap / scroll lock
   * ------------------------------------------------------------------ */
  function initProductModal(detailRoot) {
    var modal = document.querySelector('[data-product-modal]');
    var openButtons = Array.from(document.querySelectorAll('[data-open-product-modal]'));

    if (!modal || openButtons.length === 0) {
      return;
    }

    var panel = modal.querySelector('.product-modal__panel');
    var closeButtons = Array.from(modal.querySelectorAll('[data-close-product-modal]'));
    var pageForm = detailRoot.querySelector('[data-product-order-form]');
    var modalForm = modal.querySelector('[data-product-order-form]');
    var pageMainImg = detailRoot.querySelector('#product-main-image');
    var modalStageImg = modal.querySelector('.product-modal__stage img');

    var lastFocusedElement = null;
    var savedScrollY = 0;

    // Modal gallery only (the page gallery is bound before init)
    var modalGallery = bindGallery(modalStageImg, modal);

    function lockBackgroundScroll() {
      savedScrollY = window.scrollY || window.pageYOffset || 0;
      document.body.dataset.modalScrollY = String(savedScrollY);
      document.body.style.position = 'fixed';
      document.body.style.top = '-' + savedScrollY + 'px';
      document.body.style.left = '0';
      document.body.style.right = '0';
      document.body.style.width = '100%';
      document.body.classList.add('is-modal-open');
    }

    function unlockBackgroundScroll() {
      var topOffset = parseInt(document.body.dataset.modalScrollY || String(savedScrollY), 10) || 0;
      document.body.classList.remove('is-modal-open');
      document.body.style.position = '';
      document.body.style.top = '';
      document.body.style.left = '';
      document.body.style.right = '';
      document.body.style.width = '';
      delete document.body.dataset.modalScrollY;
      window.scrollTo(0, topOffset);
    }

    function openModal(trigger) {
      if (modal.classList.contains('is-open')) {
        return;
      }

      lastFocusedElement = trigger instanceof HTMLElement ? trigger : document.activeElement;

      // Carry the current gallery image and selections into the reveal
      if (pageMainImg && modalStageImg && pageMainImg.src) {
        modalStageImg.src = pageMainImg.currentSrc || pageMainImg.src;
        if (modalGallery) {
          modalGallery.setActiveBySrc(pageMainImg.getAttribute('src'));
        }
      }
      syncForms(pageForm, modalForm);

      modal.classList.add('is-open');
      modal.setAttribute('aria-hidden', 'false');
      lockBackgroundScroll();

      window.requestAnimationFrame(function () {
        if (panel instanceof HTMLElement) {
          panel.focus();
        }
      });
    }

    function closeModal() {
      if (!modal.classList.contains('is-open')) {
        return;
      }

      modal.classList.remove('is-open');
      modal.setAttribute('aria-hidden', 'true');
      unlockBackgroundScroll();

      if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
        lastFocusedElement.focus();
      }
      lastFocusedElement = null;
    }

    function trapFocus(event) {
      if (event.key !== 'Tab' || !modal.classList.contains('is-open')) {
        return;
      }

      var focusables = Array.prototype.filter.call(modal.querySelectorAll(FOCUSABLE_SELECTOR), function (el) {
        return el instanceof HTMLElement && el.offsetParent !== null;
      });

      if (focusables.length === 0) {
        return;
      }

      var first = focusables[0];
      var last = focusables[focusables.length - 1];

      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    }

    openButtons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        openModal(btn);
      });
    });

    closeButtons.forEach(function (btn) {
      btn.addEventListener('click', closeModal);
    });

    modal.addEventListener('click', function (event) {
      if (event.target === modal) {
        closeModal();
      }
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && modal.classList.contains('is-open')) {
        event.preventDefault();
        closeModal();
        return;
      }
      trapFocus(event);
    });

    // Silence unused reference in reduced-motion environments
    void prefersReducedMotion;
  }

  document.addEventListener('DOMContentLoaded', function () {
    var detailRoot = document.querySelector('[data-product-detail]');
    if (!detailRoot) {
      return;
    }

    // Page gallery + every purchase form (page and reveal modal)
    bindGallery(detailRoot.querySelector('#product-main-image'), detailRoot);
    Array.prototype.forEach.call(document.querySelectorAll('[data-product-order-form]'), bindOrderForm);

    initProductModal(detailRoot);
  });
})();
