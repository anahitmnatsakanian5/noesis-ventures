// main.js
(function () {
  // NAVBAR SCROLL EFFECT
  function initNavbar() {
    const nav = document.querySelector('.navbar');
    if (!nav) return;

    const toggleScrolled = () => {
      if (window.scrollY > 10) {
        nav.classList.add('scrolled');
      } else {
        nav.classList.remove('scrolled');
      }
    };

    toggleScrolled();
    window.addEventListener('scroll', toggleScrolled, { passive: true });
  }

  // MOBILE NAV TOGGLE
  function initMobileNav() {
    const navToggle = document.querySelector('.nav-toggle');
    const navLinks = document.querySelector('.nav-links');
    if (!navToggle || !navLinks) return;

    navToggle.addEventListener('click', () => {
      const expanded = navToggle.getAttribute('aria-expanded') === 'true';
      const nextExpanded = !expanded;

      navToggle.setAttribute('aria-expanded', String(nextExpanded));
      navLinks.classList.toggle('nav-open', nextExpanded);
      document.body.classList.toggle('no-scroll', nextExpanded);
    });

    window.addEventListener('resize', () => {
      if (window.innerWidth > 900) {
        navLinks.classList.remove('nav-open');
        navToggle.setAttribute('aria-expanded', 'false');
        document.body.classList.remove('no-scroll');
      }
    });
  }

  // SCROLL REVEAL
  function initScrollReveal() {
    const revealEls = document.querySelectorAll('.reveal');
    if (!revealEls.length) return;

    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver(
        (entries) => {
          entries.forEach((entry) => {
            if (entry.isIntersecting) {
              entry.target.classList.add('is-visible');
              observer.unobserve(entry.target);
            }
          });
        },
        { threshold: 0.18 }
      );

      revealEls.forEach((el) => observer.observe(el));
    } else {
      // Fallback for very old browsers
      revealEls.forEach((el) => el.classList.add('is-visible'));
    }
  }

  // BACK TO TOP
  function initBackToTop() {
    const btn = document.createElement('button');
    btn.className = 'back-to-top';
    btn.setAttribute('aria-label', 'Back to top');
    btn.innerHTML = '&#8679;';
    document.body.appendChild(btn);

    window.addEventListener('scroll', () => {
      btn.classList.toggle('visible', window.scrollY > 400);
    }, { passive: true });

    btn.addEventListener('click', () => {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initNavbar();
    initMobileNav();
    initScrollReveal();
    initBackToTop();
  });
})();

// MODALS (Portfolio "Learn more")
function initModals() {
  const openBtns = document.querySelectorAll('[data-open-modal]');
  const modalBackdrops = document.querySelectorAll('.modal-backdrop[data-modal-id]');
  if (!openBtns.length || !modalBackdrops.length) return;

  let activeBackdrop = null;

  const getBackdrop = (id) =>
    document.querySelector(`.modal-backdrop[data-modal-id="${id}"]`);

  const lockScroll = () => document.body.classList.add('no-scroll');
  const unlockScroll = () => {
    const navLinks = document.querySelector('.nav-links');
    const navOpen = !!(navLinks && navLinks.classList.contains('nav-open'));
    if (!navOpen) document.body.classList.remove('no-scroll');
  };

  const openModal = (id) => {
    const backdrop = getBackdrop(id);
    if (!backdrop) return;

    if (activeBackdrop && activeBackdrop !== backdrop) {
      activeBackdrop.classList.remove('is-open');
    }

    backdrop.classList.add('is-open');
    activeBackdrop = backdrop;
    lockScroll();

    const closeBtn = backdrop.querySelector('[data-close-modal]');
    if (closeBtn) closeBtn.focus();
  };

  const closeModal = () => {
    if (!activeBackdrop) return;
    activeBackdrop.classList.remove('is-open');
    activeBackdrop = null;
    unlockScroll();
  };

  openBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      const id = btn.getAttribute('data-open-modal');
      if (id) openModal(id);
    });
  });

  document.addEventListener('click', (e) => {
    const target = e.target;
    if (!(target instanceof Element)) return;

    if (target.matches('[data-close-modal]')) return closeModal();
    if (activeBackdrop && target === activeBackdrop) return closeModal();
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeModal();
  });
}

// Make sure this is called:
document.addEventListener('DOMContentLoaded', () => {
  initModals();
});
