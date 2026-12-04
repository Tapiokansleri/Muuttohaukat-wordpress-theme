/* Adds the article's wrapper classes to the block editor's canvas (inc/EditorCanvas.php). The editor redraws the canvas, for
   example when the preview size changes, so the classes are checked a few times a second. */
(function () {
  'use strict';
  var config = window.mhCanvas;
  if (!config) { return; }

  function add(element, classes) {
    (classes || []).forEach(function (name) {
      if (element && !element.classList.contains(name)) { element.classList.add(name); }
    });
  }

  window.setInterval(function () {
    var frame = document.querySelector('iframe[name="editor-canvas"]');
    var doc = frame ? frame.contentDocument : document;
    if (!doc) { return; }
    var canvas = doc.querySelector('.editor-styles-wrapper');
    if (!canvas) { return; }
    add(canvas, config.body);
    add(canvas.querySelector('.is-root-container'), config.root);
  }, 300);
}());
