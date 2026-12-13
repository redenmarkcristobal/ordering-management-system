/**
 * Ordering-Management-System — Interactive Shopping Cart Client Controller
 * File: js/cart.js
 */

(function () {
  'use strict';

  function renderFeedback(feedbackEl, type, message) {
    if (!feedbackEl || !message) {
      return;
    }

    const alertClass = type === 'error' ? 'alert--error' : type === 'warning' ? 'alert--warning' : 'alert--success';
    feedbackEl.innerHTML = '';

    const box = document.createElement('div');
    box.className = `alert ${alertClass}`;
    box.setAttribute('role', type === 'error' ? 'alert' : 'status');
    box.textContent = message;
    feedbackEl.appendChild(box);
  }

  function updateCartDom(summary, feedbackEl, message, isError) {
    if (!summary) {
      return;
    }

    if (isError && message) {
      renderFeedback(feedbackEl, 'error', message);
    } else if (feedbackEl) {
      feedbackEl.innerHTML = '';
    }

    const countEl = document.querySelector('[data-cart-item-count]');
    const subtotalEl = document.querySelector('[data-cart-subtotal]');
    const shippingEl = document.querySelector('[data-cart-shipping]');
    const grandTotalEl = document.querySelector('[data-cart-grand-total]');

    if (countEl) countEl.textContent = String(summary.item_count ?? 0);
    if (subtotalEl) subtotalEl.textContent = String(summary.subtotal_fmt ?? '');
    if (shippingEl) shippingEl.textContent = String(summary.shipping_fmt ?? '');
    if (grandTotalEl) grandTotalEl.textContent = String(summary.grand_total_fmt ?? '');

    const itemsList = document.querySelector('[data-cart-items-list]');
    const summaryBox = document.querySelector('.cart-summary');
    const items = Array.isArray(summary.items) ? summary.items : [];

    if (items.length === 0) {
      if (itemsList) {
        itemsList.innerHTML = `
          <div class="alert alert--warning" role="status">
            <p style="margin-top: 0;">Your shopping cart is currently empty.</p>
            <a href="shop.php" class="btn btn--primary">Browse Sneakers</a>
          </div>
        `;
      }
      if (summaryBox) {
        summaryBox.style.display = 'none';
      }
      return;
    }

    if (summaryBox) {
      summaryBox.style.display = '';
    }

    const activeKeys = new Set(items.map((item) => String(item.key)));
    if (itemsList) {
      Array.from(itemsList.querySelectorAll('[data-cart-item-key]')).forEach((card) => {
        const key = card.getAttribute('data-cart-item-key') || '';
        if (!activeKeys.has(key)) {
          card.remove();
        }
      });
    }

    items.forEach((item) => {
      const card = document.querySelector(`[data-cart-item-key="${CSS.escape(String(item.key))}"]`);
      if (!card) {
        return;
      }

      const unitPriceEl = card.querySelector('[data-item-unit-price]');
      const lineTotalEl = card.querySelector('[data-item-line-total]');
      const qtyInput = card.querySelector('input[name="quantity"]');
      const incBtn = card.querySelector('button[aria-label="Increase quantity"]');

      if (unitPriceEl) unitPriceEl.textContent = String(item.unit_price_fmt ?? '');
      if (lineTotalEl) lineTotalEl.textContent = String(item.line_total_fmt ?? '');

      if (qtyInput instanceof HTMLInputElement) {
        qtyInput.value = String(item.quantity ?? 1);
        if (item.max_stock) {
          qtyInput.max = String(item.max_stock);
        }
      }

      if (incBtn instanceof HTMLButtonElement && typeof item.max_stock === 'number') {
        incBtn.disabled = Number(item.quantity) >= Number(item.max_stock);
      }
    });
  }

  function initCartForms() {
    const feedbackEl = document.querySelector('[data-cart-feedback]');
    const forms = Array.from(document.querySelectorAll('[data-cart-form]'));

    if (forms.length === 0) {
      return;
    }

    forms.forEach((form) => {
      form.addEventListener('submit', async (event) => {
        const actionField = form.querySelector('input[name="action"]');
        const actionName = actionField instanceof HTMLInputElement ? actionField.value : '';

        if (actionName === 'update_qty') {
          const qtyInput = form.querySelector('input[name="quantity"]');
          if (qtyInput instanceof HTMLInputElement) {
            const parsed = parseInt(qtyInput.value, 10);
            if (Number.isNaN(parsed) || parsed < 1) {
              event.preventDefault();
              renderFeedback(feedbackEl, 'error', 'Quantity must be at least 1. Use Remove to delete an item.');
              qtyInput.focus();
              return;
            }
            const maxAllowed = parseInt(qtyInput.max || '99', 10);
            if (parsed > maxAllowed) {
              event.preventDefault();
              renderFeedback(feedbackEl, 'error', `Only ${maxAllowed} pair(s) available in stock.`);
              qtyInput.focus();
              return;
            }
          }
        }

        if (typeof window.fetch !== 'function') {
          return;
        }

        event.preventDefault();

        const submitButtons = Array.from(form.querySelectorAll('button[type="submit"]'));
        submitButtons.forEach((btn) => {
          btn.disabled = true;
        });

        try {
          const formData = new FormData(form);
          const response = await fetch(form.action, {
            method: 'POST',
            body: formData,
            headers: {
              Accept: 'application/json',
              'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
          });

          const data = await response.json();
          updateCartDom(
            data.cart,
            feedbackEl,
            data.message || (data.ok ? 'Cart updated.' : 'Could not update cart.'),
            !data.ok
          );
        } catch (_) {
          form.submit();
        } finally {
          submitButtons.forEach((btn) => {
            btn.disabled = false;
          });
        }
      });
    });
  }

  document.addEventListener('DOMContentLoaded', initCartForms);
})();