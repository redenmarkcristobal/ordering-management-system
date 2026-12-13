/**
 * ANY STEP ANY STYLE — Editorial Motion & Scroll-Reveal Controller
 * File: js/motion.js
 */
(function () {
  'use strict';

  var header = document.querySelector('.site-header');
  if (header) {
    var onScroll = function () {
      header.classList.toggle('is-scrolled', window.scrollY > 12);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var autoTargets = document.querySelectorAll('.reveal-up, .product-card, .shoe-carousel__item, .cart-item-card, .order-card');

  if (autoTargets.length === 0) {
    return;
  }

  autoTargets.forEach(function (el) {
    if (!el.classList.contains('reveal-up')) {
      el.classList.add('reveal-up');
      el.style.setProperty('--reveal-delay', Math.min((idxOf(el) % 6) * 55, 275) + 'ms');
    }
  });

  function idxOf(el) {
    return Array.prototype.indexOf.call(el.parentNode ? el.parentNode.children : [], el);
  }

  function reveal(el) {
    el.classList.add('is-visible');
    // Once the staggered entrance has settled, clear the delay so hover
    // micro-interactions respond instantly instead of inheriting it.
    var delay = parseInt(el.style.getPropertyValue('--reveal-delay'), 10) || 0;
    window.setTimeout(function () {
      el.style.setProperty('--reveal-delay', '0ms');
    }, delay + 700);
  }

  if (reducedMotion || typeof IntersectionObserver === 'undefined') {
    autoTargets.forEach(function (el) {
      reveal(el);
    });
    return;
  }

  var observer = new IntersectionObserver(
    function (entries, obs) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          reveal(entry.target);
          obs.unobserve(entry.target);
        }
      });
    },
    { threshold: 0.08, rootMargin: '0px 0px -24px 0px' }
  );

  autoTargets.forEach(function (el) {
    observer.observe(el);
  });
})();
