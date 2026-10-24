/* ===========================================================================
   Registration hero animation — behaviour only.

   The markup is a Gutenberg block pattern (real heading/paragraph/list/image
   blocks), so this file never reads text from data attributes: it derives
   everything from the visible blocks. Editing a text in the editor or through
   wi_reg_page_edit therefore never breaks the behaviour.

   Chrome (progress bars, arrows, pause) is created here, so the page content
   stays free of non-block HTML and the editor only shows editable blocks.

   Idempotent + re-callable: `window.wiRegHeroInit(root)`. Boots every
   `.wi-reg-hero` on the page.

   Pausing on hover/focus is a hard requirement (Tobias 2026-09-17): the host
   marks text and quotes it into the chat, so the slide must not change while
   the pointer is inside the block.
   ======================================================================== */
(function () {
  'use strict';

  var L10N = (window.wiRegHeroL10n && typeof window.wiRegHeroL10n === 'object') ? window.wiRegHeroL10n : {};
  function t(key, fallback) {
    return (typeof L10N[key] === 'string' && L10N[key] !== '') ? L10N[key] : fallback;
  }

  function initialsFrom(name) {
    var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    var out = '';
    for (var i = 0; i < parts.length && out.length < 2; i++) {
      out += parts[i].charAt(0).toUpperCase();
    }
    return out;
  }

  /* First email field that belongs to the same block context, so a page with two
     registration forms never focuses the wrong one. */
  function findEmailField(root) {
    var scope = root.closest('.wp-block-columns') || root.closest('.wi-sc-hosted') || root.parentNode;
    var field = scope && scope.querySelector ? scope.querySelector('#optEmail, input[type="email"]') : null;
    if (!field) {
      field = document.querySelector('#optEmail, input[type="email"]');
    }
    return field;
  }

  /* Which way does the registration form lie from the button? Right/left/up/down on the
     dominant axis, so the hand on the button always points at the real form (the button's
     href is #optEmail). Falls back to '' when the field is unknown. */
  function handDirection(button, field) {
    if (!button || !field || !button.getBoundingClientRect || !field.getBoundingClientRect) return '';
    var b = button.getBoundingClientRect();
    var f = field.getBoundingClientRect();
    if (!b.width && !b.height) return '';
    var dx = (f.left + f.width / 2) - (b.left + b.width / 2);
    var dy = (f.top + f.height / 2) - (b.top + b.height / 2);
    if (Math.abs(dx) >= Math.abs(dy)) return dx >= 0 ? 'right' : 'left';
    return dy >= 0 ? 'down' : 'up';
  }

  function init(root) {
    if (!root || root.dataset.wiRhInit === '1') return;
    root.dataset.wiRhInit = '1';

    var slides = Array.prototype.slice.call(root.querySelectorAll('.wi-reg-hero__slide'));
    if (!slides.length) return;

    /* ---- chrome (created here, not in the page content) -------------------- */
    var barsWrap = root.querySelector('.wi-reg-hero__bars');
    if (!barsWrap) {
      barsWrap = document.createElement('div');
      barsWrap.className = 'wi-reg-hero__bars';
      barsWrap.setAttribute('role', 'tablist');
      barsWrap.setAttribute('aria-label', t('slides', 'Slides'));
      root.appendChild(barsWrap);
    }
    var prevBtn = root.querySelector('.wi-rh-nav--prev');
    if (!prevBtn) {
      prevBtn = document.createElement('button');
      prevBtn.type = 'button';
      prevBtn.className = 'wi-rh-nav wi-rh-nav--prev';
      prevBtn.setAttribute('aria-label', t('prev', 'Previous slide'));
      prevBtn.innerHTML = '&#8249;';
      root.appendChild(prevBtn);
    }
    var nextBtn = root.querySelector('.wi-rh-nav--next');
    if (!nextBtn) {
      nextBtn = document.createElement('button');
      nextBtn.type = 'button';
      nextBtn.className = 'wi-rh-nav wi-rh-nav--next';
      nextBtn.setAttribute('aria-label', t('next', 'Next slide'));
      nextBtn.innerHTML = '&#8250;';
      root.appendChild(nextBtn);
    }
    var pauseBtn = root.querySelector('.wi-rh-pause');
    if (!pauseBtn) {
      pauseBtn = document.createElement('button');
      pauseBtn.type = 'button';
      pauseBtn.className = 'wi-rh-pause';
      pauseBtn.setAttribute('aria-label', t('pause', 'Pause animation'));
      root.appendChild(pauseBtn);
    }

    var cta = root.querySelector('.wi-rh-cta a, .wi-rh-cta button, [data-wi-hero-cta]');
    var ctaWrap = cta ? (cta.closest('.wi-rh-cta') || cta) : null;
    var ctaField = findEmailField(root);
    var handRaf = 0;

    /* Point the hand on the button at the real registration form, whatever the layout:
       beside it on desktop, below it on mobile, or (rarely) above/left. Recomputed on
       slide change, resize, scroll and once after layout settles. */
    function updateHand() {
      if (!ctaWrap) return;
      var d = handDirection(cta, ctaField);
      if (d) ctaWrap.setAttribute('data-wi-hand', d);
      else ctaWrap.removeAttribute('data-wi-hand');
    }
    function scheduleHand() {
      if (handRaf) return;
      handRaf = window.requestAnimationFrame(function () {
        handRaf = 0;
        updateHand();
      });
    }
    window.addEventListener('resize', scheduleHand, { passive: true });
    window.addEventListener('scroll', scheduleHand, { passive: true });
    updateHand();
    window.setTimeout(updateHand, 400);

    var durations = (root.dataset.durations || '').split(',').map(function (n) {
      return parseInt(n, 10) || 0;
    });
    var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var autoplay = root.dataset.autoplay !== '0';
    var total = slides.length;
    var current = 0;
    var timer = null;
    var startedAt = 0;
    var remaining = 0;
    var visible = true;
    var paused = false;

    function durationOf(i) {
      return durations[i] || (i === 0 ? 9000 : (i === 1 ? 10000 : 11000));
    }

    /* ---- progress bars ---------------------------------------------------- */
    var bars = slides.map(function (_, i) {
      var bar = document.createElement('button');
      bar.type = 'button';
      bar.className = 'wi-rh-bar';
      bar.setAttribute('role', 'tab');
      bar.setAttribute('aria-label', t('slide', 'Slide') + ' ' + (i + 1));
      bar.innerHTML = '<span></span>';
      bar.addEventListener('click', function () {
        go(i, i < current ? -1 : 1);
      });
      barsWrap.appendChild(bar);
      return bar;
    });

    function paintBars() {
      bars.forEach(function (bar, i) {
        bar.classList.toggle('is-done', i < current);
        bar.setAttribute('aria-selected', i === current ? 'true' : 'false');
        var fill = bar.firstChild;
        if (i < current) fill.style.width = '100%';
        else if (i > current) fill.style.width = '0%';
      });
    }

    /* ---- slide switching -------------------------------------------------- */
    function go(index, dir) {
      index = (index + total) % total;
      if (index === current) { restart(); return; }

      var outgoing = slides[current];
      current = index;

      slides.forEach(function (slide, i) {
        var active = i === current;
        slide.classList.toggle('is-active', active);
        slide.classList.toggle('is-leaving-back', !active && i < current);
        slide.setAttribute('aria-hidden', active ? 'false' : 'true');
      });
      outgoing.classList.remove('is-active');
      void root.offsetWidth; /* flush so the exit transition runs */

      paintBars();
      runCounters(slides[current]);
      scheduleHand();
      restart();
    }

    function next() { go(current + 1, 1); }
    function prev() { go(current - 1, -1); }

    /* ---- counters ---------------------------------------------------------
       The number is read from the block's own text, so an edited text ("200+"
       -> "300+") counts up correctly and the original wording is restored
       exactly when the animation ends. No data attributes to drift out of sync. */
    function runCounters(slide) {
      slide.querySelectorAll('.wi-rh-stat__num').forEach(function (el) {
        var original = el.getAttribute('data-wi-rh-text') || el.textContent;
        el.setAttribute('data-wi-rh-text', original);
        var match = String(original).match(/-?\d[\d.,]*/);
        if (!match) return;
        var to = parseInt(match[0].replace(/[^\d]/g, ''), 10);
        if (!to) { el.textContent = original; return; }
        if (reduced) { el.textContent = original; return; }
        var prefix = original.slice(0, match.index);
        var suffix = original.slice(match.index + match[0].length);
        var dur = 900;
        var t0 = performance.now();
        function step(now) {
          var p = Math.min(1, (now - t0) / dur);
          var eased = 1 - Math.pow(1 - p, 3);
          el.textContent = prefix + Math.round(to * eased) + suffix;
          if (p < 1 && slide.classList.contains('is-active')) requestAnimationFrame(step);
          else if (p >= 1) el.textContent = original;
        }
        el.textContent = prefix + '0' + suffix;
        requestAnimationFrame(step);
      });
    }

    /* ---- timing ----------------------------------------------------------- */
    function clearTimers() {
      if (timer) { clearTimeout(timer); timer = null; }
    }

    function fillBar() {
      var fill = bars[current].firstChild;
      fill.style.transition = 'none';
      fill.style.width = '0%';
      if (reduced || paused || !visible) return;
      void fill.offsetWidth;
      fill.style.transition = 'width ' + (remaining / 1000) + 's linear';
      fill.style.width = '100%';
    }

    function restart() {
      clearTimers();
      remaining = durationOf(current);
      startedAt = performance.now();
      fillBar();
      if (!autoplay || paused || !visible) return;
      timer = setTimeout(next, remaining);
    }

    function pause() {
      if (paused) return;
      paused = true;
      root.classList.add('is-paused');
      if (timer) {
        clearTimeout(timer);
        timer = null;
        remaining = Math.max(400, remaining - (performance.now() - startedAt));
      }
      var fill = bars[current].firstChild;
      var w = fill.getBoundingClientRect().width;
      var full = bars[current].getBoundingClientRect().width;
      fill.style.transition = 'none';
      fill.style.width = (full ? (w / full) * 100 : 0) + '%';
      pauseBtn.setAttribute('aria-label', t('play', 'Play animation'));
    }

    function resume() {
      if (!paused) return;
      paused = false;
      root.classList.remove('is-paused');
      pauseBtn.setAttribute('aria-label', t('pause', 'Pause animation'));
      startedAt = performance.now();
      fillBar();
      if (autoplay && visible) timer = setTimeout(next, remaining);
    }

    /* ---- wiring ----------------------------------------------------------- */
    pauseBtn.addEventListener('click', function () { paused ? resume() : pause(); });
    nextBtn.addEventListener('click', function () { go(current + 1, 1); });
    prevBtn.addEventListener('click', function () { go(current - 1, -1); });

    /* Keyboard only while the block itself has focus — never hijack page scroll. */
    root.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight') { go(current + 1, 1); e.preventDefault(); }
      else if (e.key === 'ArrowLeft') { go(current - 1, -1); e.preventDefault(); }
    });

    /* Hard requirement: hold while the pointer is inside, so text stays selectable
       for quote-into-chat. Same for focus (frontend edit agent). */
    root.addEventListener('mouseenter', pause);
    root.addEventListener('mouseleave', resume);
    root.addEventListener('focusin', pause);
    root.addEventListener('focusout', function (e) {
      if (!root.contains(e.relatedTarget)) resume();
    });

    document.addEventListener('visibilitychange', function () {
      document.hidden ? pause() : resume();
    });

    /* Only run while on screen — no CPU burn below the fold. */
    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (entries) {
        visible = entries[0].isIntersecting;
        visible ? resume() : pause();
      }, { threshold: 0.25 }).observe(root);
    }

    /* Slide 3 → the real form. Focus the email field of THIS block's context,
       never submit for the visitor. */
    if (cta) {
      cta.addEventListener('click', function (e) {
        var field = findEmailField(root);
        if (!field) return;
        e.preventDefault();
        field.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'center' });
        setTimeout(function () { try { field.focus({ preventScroll: true }); } catch (err) { field.focus(); } }, reduced ? 0 : 420);
      });
    }

    /* ---- host photo --------------------------------------------------------
       A real URL (not the transparent placeholder) counts as a photo. Without one
       the monogram stands in, so the slide never shows an empty frame. The photo
       is a core/image block, so the host (or wi_reg_page_edit) can swap it. */
    var avatar = root.querySelector('.wi-rh-host__avatar');
    if (avatar) {
      var photoImg = avatar.querySelector('img');
      var nameEl = root.querySelector('.wi-rh-host__name');
      var initials = initialsFrom(nameEl ? nameEl.textContent : '');

      function showMonogram() {
        avatar.classList.remove('has-photo');
        var existing = avatar.querySelector('.wi-rh-host__initials');
        if (!existing) {
          existing = document.createElement('span');
          existing.className = 'wi-rh-host__initials';
          existing.setAttribute('aria-hidden', 'true');
          avatar.appendChild(existing);
        }
        existing.textContent = initials;
      }

      if (photoImg) {
        var src = photoImg.getAttribute('src') || '';
        var isPlaceholder = !src || src.indexOf('data:') === 0;
        if (isPlaceholder) {
          showMonogram();
        } else {
          photoImg.addEventListener('load', function () { avatar.classList.add('has-photo'); });
          photoImg.addEventListener('error', showMonogram);
          if (photoImg.complete && photoImg.naturalWidth > 0) avatar.classList.add('has-photo');
        }
      } else {
        showMonogram();
      }
    }

    /* ---- start ------------------------------------------------------------ */
    slides.forEach(function (slide, i) {
      slide.setAttribute('aria-hidden', i === 0 ? 'false' : 'true');
    });
    slides[0].classList.add('is-active');
    root.classList.add('wi-rh-ready');
    paintBars();
    runCounters(slides[0]);
    restart();
    window.setTimeout(function () { runCounters(slides[current]); }, 300);
  }

  window.wiRegHeroInit = init;

  function boot() {
    var roots = document.querySelectorAll('.wi-reg-hero');
    for (var i = 0; i < roots.length; i++) init(roots[i]);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
