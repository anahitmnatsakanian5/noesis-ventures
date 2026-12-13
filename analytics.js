// analytics.js: privacy-friendly page-view beacon.
// Sends one page view per page load, only after cookie consent is "accepted"
// (localStorage "noesis_consent") and when Do Not Track is not enabled.
(function () {
  'use strict';
  try {
    if (navigator.doNotTrack === '1') return;
    if (location.pathname.indexOf('/admin/') !== -1) return;

    var sent = false;

    function hasConsent() {
      try {
        return window.localStorage.getItem('noesis_consent') === 'accepted';
      } catch (e) {
        return false;
      }
    }

    function send() {
      if (sent) return;
      sent = true;
      try {
        var fd = new FormData();
        fd.append('path', location.pathname);
        fd.append('lang', document.documentElement.lang || '');
        fd.append('referrer', document.referrer || '');
        var ok = false;
        if (navigator.sendBeacon) {
          ok = navigator.sendBeacon('track.php', fd);
        }
        if (!ok && window.fetch) {
          fetch('track.php', { method: 'POST', body: fd, keepalive: true, credentials: 'omit' }).catch(function () {});
        }
      } catch (e) { /* never throw */ }
    }

    if (hasConsent()) send();

    window.addEventListener('consentchange', function (ev) {
      try {
        if (ev && ev.detail === 'accepted') send();
      } catch (e) { /* never throw */ }
    }, true); // capture: also catches events dispatched on document
  } catch (e) { /* never throw */ }
})();
