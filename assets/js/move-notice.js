/* Muuttoilmoitus: the earliest and the latest day for a move date (kotikuntalaki 201/1994, 7 §: at the earliest one month before
   the move, at the latest one week after it). Markup: inc/GuideBlocks.php, block muuttohaukat/move-notice-calculator. */
(function () {
  'use strict';

  function fi(d) { return d.getDate() + '.' + (d.getMonth() + 1) + '.' + d.getFullYear(); }
  function days(a, b) { return Math.round((b - a) / 86400000); }

  function init(tool) {
    if (!tool || tool.getAttribute('data-ready')) { return; }
    var input = tool.querySelector('#mi-paiva');
    if (!input) { return; }
    tool.setAttribute('data-ready', '1');
    var start = tool.querySelector('#mi-alku'), end = tool.querySelector('#mi-loppu'), state = tool.querySelector('#mi-tila');

    function update() {
      var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(input.value);
      if (!m || +m[1] < 2000) {
        start.textContent = '–'; end.textContent = '–'; state.textContent = 'Valitse muuttopäivä, niin näet päivät.';
        return;
      }
      var y = +m[1], mo = +m[2] - 1, d = +m[3];
      var first = new Date(y, mo - 1, Math.min(d, new Date(y, mo, 0).getDate()));
      var last = new Date(y, mo, d + 7);
      var now = new Date(), today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
      start.textContent = fi(first); end.textContent = fi(last);
      if (today < first) {
        var n = days(today, first);
        state.textContent = 'Et voi tehdä ilmoitusta vielä. Se onnistuu ' + (n === 1 ? 'huomenna.' : n + ' päivän päästä.');
      } else if (today <= last) {
        var left = days(today, last);
        state.textContent = 'Voit tehdä ilmoituksen nyt. ' + (left === 0 ? 'Tänään on viimeinen päivä.' : 'Määräaikaan on ' + left + (left === 1 ? ' päivä.' : ' päivää.'));
      } else {
        state.textContent = 'Määräaika on mennyt. Tee muuttoilmoitus heti.';
      }
    }
    input.addEventListener('input', update);
    input.addEventListener('change', update);
    update();
  }

  init(document.getElementById('mi-laskuri'));
  // The block editor draws the block after the script has run: set it up when it appears.
  if (window.mhEditorPreview) {
    new MutationObserver(function () { init(document.getElementById('mi-laskuri')); }).observe(document.documentElement, { childList: true, subtree: true });
  }
}());
