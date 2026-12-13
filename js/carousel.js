/**
 * Ordering-Management-System — Interactive Shoe Carousel Controller
 * File: js/carousel.js
 */

(function () {
  'use strict';

  const DRAG_THRESHOLD_PX = 6;
  const CLICK_SUPPRESS_MS = 180;
  const FRICTION = 0.93;
  const MIN_VELOCITY = 0.08;

  function prefersReducedMotion() {
    return window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  class ShoeCarousel {
    constructor(root) {
      this.root = root;
      this.track = root.querySelector('[data-carousel-track]');
      this.prevBtn = root.querySelector('[data-carousel-prev]');
      this.nextBtn = root.querySelector('[data-carousel-next]');

      if (!this.track) {
        return;
      }

      this.items = Array.from(this.track.querySelectorAll('[data-carousel-item]'));
      if (this.items.length === 0) {
        return;
      }

      this.isPointerDown = false;
      this.hasDragged = false;
      this.pointerId = null;
      this.startX = 0;
      this.startScrollLeft = 0;
      this.lastX = 0;
      this.lastTime = 0;
      this.velocity = 0; // px per ms
      this.momentumRafId = null;
      this.suppressClickUntil = 0;

      this.bindEvents();
      this.updateControlsState();
    }

    getStepSize() {
      const firstItem = this.items[0];
      if (!firstItem) {
        return Math.max(260, Math.round(this.track.clientWidth * 0.8));
      }

      const itemRect = firstItem.getBoundingClientRect();
      const styles = window.getComputedStyle(this.track);
      const gapRaw = styles.columnGap || styles.gap || '0px';
      const gap = parseFloat(gapRaw) || 0;

      return Math.max(120, Math.round(itemRect.width + gap));
    }

    getMaxScrollLeft() {
      return Math.max(0, this.track.scrollWidth - this.track.clientWidth);
    }

    setSnapEnabled(enabled) {
      if (enabled) {
        this.track.style.scrollSnapType = '';
        this.track.style.scrollBehavior = '';
      } else {
        this.track.style.scrollSnapType = 'none';
        this.track.style.scrollBehavior = 'auto';
      }
    }

    stopMomentum() {
      if (this.momentumRafId !== null) {
        window.cancelAnimationFrame(this.momentumRafId);
        this.momentumRafId = null;
      }
      this.velocity = 0;
      if (!this.isPointerDown) {
        this.setSnapEnabled(true);
      }
    }

    stepBy(direction) {
      this.stopMomentum();

      const maxScroll = this.getMaxScrollLeft();
      if (maxScroll <= 0) {
        return;
      }

      const step = this.getStepSize() * direction;
      let target = this.track.scrollLeft + step;

      // Seamless wrap at boundaries without visible jumps or duplicate DOM nodes
      if (target > maxScroll + 2) {
        target = 0;
      } else if (target < -2) {
        target = maxScroll;
      } else {
        target = Math.max(0, Math.min(maxScroll, target));
      }

      this.track.scrollTo({
        left: target,
        behavior: prefersReducedMotion() ? 'auto' : 'smooth',
      });
    }

    startMomentum() {
      if (prefersReducedMotion()) {
        this.setSnapEnabled(true);
        return;
      }

      let pxPerFrame = this.velocity * 16;
      if (Math.abs(pxPerFrame) < 0.6) {
        this.setSnapEnabled(true);
        return;
      }

      this.setSnapEnabled(false);

      const tick = () => {
        if (this.isPointerDown) {
          this.momentumRafId = null;
          return;
        }

        const maxScroll = this.getMaxScrollLeft();
        const nextLeft = this.track.scrollLeft + pxPerFrame;

        if (nextLeft <= 0 || nextLeft >= maxScroll) {
          this.track.scrollLeft = Math.max(0, Math.min(maxScroll, nextLeft));
          this.momentumRafId = null;
          this.setSnapEnabled(true);
          this.updateControlsState();
          return;
        }

        this.track.scrollLeft = nextLeft;
        pxPerFrame *= FRICTION;

        if (Math.abs(pxPerFrame) < MIN_VELOCITY) {
          this.momentumRafId = null;
          this.setSnapEnabled(true);
          this.updateControlsState();
          return;
        }

        this.momentumRafId = window.requestAnimationFrame(tick);
      };

      this.momentumRafId = window.requestAnimationFrame(tick);
    }

    handlePointerDown(event) {
      if (event.pointerType === 'mouse' && event.button !== 0) {
        return;
      }

      // Allow buttons/controls to work normally
      if (event.target.closest('button, [data-carousel-prev], [data-carousel-next]')) {
        return;
      }

      this.stopMomentum();
      this.isPointerDown = true;
      this.hasDragged = false;
      this.pointerId = event.pointerId;
      this.startX = event.clientX;
      this.lastX = event.clientX;
      this.lastTime = window.performance.now();
      this.startScrollLeft = this.track.scrollLeft;
      this.velocity = 0;

      this.setSnapEnabled(false);
      this.root.classList.add('is-dragging');
    }

    handlePointerMove(event) {
      if (!this.isPointerDown || event.pointerId !== this.pointerId) {
        return;
      }

      const deltaFromStart = event.clientX - this.startX;
      if (!this.hasDragged && Math.abs(deltaFromStart) >= DRAG_THRESHOLD_PX) {
        this.hasDragged = true;
        if (typeof this.track.setPointerCapture === 'function') {
          try {
            this.track.setPointerCapture(this.pointerId);
          } catch (_) {
            // Ignore capture errors on synthetic or touch events
          }
        }
      }

      if (!this.hasDragged) {
        return;
      }

      const now = window.performance.now();
      const dt = Math.max(1, now - this.lastTime);
      const dxMove = event.clientX - this.lastX;
      this.velocity = (-dxMove) / dt;
      this.lastX = event.clientX;
      this.lastTime = now;

      const maxScroll = this.getMaxScrollLeft();
      const targetScroll = Math.max(0, Math.min(maxScroll, this.startScrollLeft - deltaFromStart));
      this.track.scrollLeft = targetScroll;
    }

    finishPointerInteraction(event) {
      if (!this.isPointerDown) {
        return;
      }
      if (event && this.pointerId !== null && event.pointerId !== this.pointerId) {
        return;
      }

      if (this.hasDragged) {
        this.suppressClickUntil = window.performance.now() + CLICK_SUPPRESS_MS;
        this.startMomentum();
      } else {
        this.setSnapEnabled(true);
      }

      if (this.pointerId !== null && typeof this.track.releasePointerCapture === 'function') {
        try {
          if (this.track.hasPointerCapture(this.pointerId)) {
            this.track.releasePointerCapture(this.pointerId);
          }
        } catch (_) {
          // Ignore release errors
        }
      }

      this.isPointerDown = false;
      this.hasDragged = false;
      this.pointerId = null;
      this.root.classList.remove('is-dragging');
      this.updateControlsState();
    }

    updateControlsState() {
      const maxScrollLeft = this.getMaxScrollLeft();
      const hasOverflow = maxScrollLeft > 2;
      const atStart = this.track.scrollLeft <= 8;
      const atEnd = this.track.scrollLeft >= maxScrollLeft - 8;

      if (this.prevBtn) {
        this.prevBtn.disabled = !hasOverflow || atStart;
        this.prevBtn.setAttribute('aria-disabled', this.prevBtn.disabled ? 'true' : 'false');
      }
      if (this.nextBtn) {
        this.nextBtn.disabled = !hasOverflow || atEnd;
        this.nextBtn.setAttribute('aria-disabled', this.nextBtn.disabled ? 'true' : 'false');
      }
    }

    bindEvents() {
      // Manual user scroll or wheel immediately yields any active momentum
      this.track.addEventListener('wheel', () => {
        if (this.momentumRafId !== null) {
          this.stopMomentum();
        }
      }, { passive: true });

      this.track.addEventListener('scroll', () => {
        this.updateControlsState();
      }, { passive: true });

      this.track.addEventListener('pointerdown', (e) => this.handlePointerDown(e));
      window.addEventListener('pointermove', (e) => this.handlePointerMove(e));
      window.addEventListener('pointerup', (e) => this.finishPointerInteraction(e));
      window.addEventListener('pointercancel', (e) => this.finishPointerInteraction(e));

      // Prevent accidental link navigation right after a drag gesture
      this.track.addEventListener('click', (e) => {
        if (window.performance.now() < this.suppressClickUntil) {
          e.preventDefault();
          e.stopPropagation();
        }
      }, true);

      // Keyboard navigation when focused inside carousel
      this.root.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowLeft') {
          e.preventDefault();
          this.stepBy(-1);
        } else if (e.key === 'ArrowRight') {
          e.preventDefault();
          this.stepBy(1);
        }
      });

      if (this.prevBtn) {
        this.prevBtn.addEventListener('click', () => this.stepBy(-1));
      }
      if (this.nextBtn) {
        this.nextBtn.addEventListener('click', () => this.stepBy(1));
      }

      window.addEventListener('resize', () => {
        this.updateControlsState();
      }, { passive: true });
    }
  }

  function initCarousels() {
    const carousels = document.querySelectorAll('[data-shoe-carousel]');
    carousels.forEach((el) => new ShoeCarousel(el));
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initCarousels);
  } else {
    initCarousels();
  }
})();