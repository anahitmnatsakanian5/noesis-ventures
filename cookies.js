// cookies.js — consent banner. Stores the visitor's choice in localStorage
// ("noesis_consent" = "accepted" | "declined"). analytics.js only runs after "accepted".
(function () {
  var KEY = 'noesis_consent';

  function get() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }
  function set(v) { try { localStorage.setItem(KEY, v); } catch (e) {} }

  var banner;
  function build() {
    banner = document.createElement('div');
    banner.className = 'cookie-banner';
    banner.setAttribute('role', 'dialog');
    banner.setAttribute('aria-label', 'Cookie and privacy notice');
    banner.hidden = true;
    banner.innerHTML =
      '<p>We use privacy-friendly, anonymous page-view statistics to improve this site. ' +
      'No advertising cookies are used. <a href="privacy.html">Read our privacy policy</a>.</p>' +
      '<div class="cookie-actions">' +
      '<button type="button" data-consent="declined">Decline</button>' +
      '<button type="button" class="primary" data-consent="accepted">Accept</button>' +
      '</div>';
    banner.addEventListener('click', function (e) {
      var v = e.target && e.target.getAttribute && e.target.getAttribute('data-consent');
      if (!v) return;
      set(v);
      banner.hidden = true;
      document.dispatchEvent(new CustomEvent('consentchange', { detail: v }));
    });
    document.body.appendChild(banner);
  }

  function show() { if (!banner) build(); banner.hidden = false; }

  function init() {
    if (!get()) show();
    document.addEventListener('click', function (e) {
      var t = e.target.closest && e.target.closest('[data-cookie-settings]');
      if (t) { e.preventDefault(); show(); }
    });
  }

  window.NoesisConsent = { get: get };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
