/* The Shortcode block in the editor shows what the shortcode draws on the site (inc/ShortcodePreview.php). The block's saved
   markup and attributes are the core block's own: only its editor view is replaced, so the front end does not change. */
(function (hooks, element, blockEditor, apiFetch, data) {
  'use strict';
  var el = element.createElement;
  var useState = element.useState;
  var useEffect = element.useEffect;
  var useRef = element.useRef;
  var cache = {};

  /* The stylesheets a shortcode enqueues go into the canvas (the document the block is drawn in), once each. */
  function addStyles(doc, html) {
    if (!doc || !html) { return; }
    var box = doc.createElement('div');
    box.innerHTML = html;
    Array.prototype.forEach.call(box.children, function (node) {
      if (node.tagName === 'LINK') {
        var href = node.getAttribute('href');
        var known = Array.prototype.some.call(doc.querySelectorAll('link[rel="stylesheet"]'), function (l) { return l.getAttribute('href') === href; });
        if (href && !known) { doc.head.appendChild(node.cloneNode(true)); }
      } else if (node.tagName === 'STYLE') {
        if (!node.id || !doc.getElementById(node.id)) { doc.head.appendChild(node.cloneNode(true)); }
      }
    });
  }

  var barStyle = { display: 'flex', alignItems: 'center', gap: '8px', padding: '6px 8px', margin: '0 0 6px', background: '#f0f0f0', border: '1px solid #ccc', borderRadius: '2px', font: '13px/1.4 monospace', color: '#1e1e1e', pointerEvents: 'auto' };
  var noteStyle = { padding: '14px 16px', border: '1px dashed #999', background: '#fafafa', color: '#555', font: '13px/1.5 sans-serif', margin: '0' };

  /* The editor view of the Shortcode block: the server runs the shortcode (the block's text) as the site would and the result is
     drawn in the canvas. */
  function Edit(props) {
    var text = props.attributes.text || '';
    var postId = data.select('core/editor') && data.select('core/editor').getCurrentPostId ? data.select('core/editor').getCurrentPostId() : 0;
    var holder = useRef(null);
    var state = useState({ status: 'loading', html: '', styles: '' });
    var current = state[0];
    var setCurrent = state[1];

    useEffect(function () {
      var code = text.trim();
      if (!code) { setCurrent({ status: 'empty', html: '', styles: '' }); return undefined; }
      var key = postId + '|' + code;
      if (cache[key]) { setCurrent(cache[key]); return undefined; }
      var cancelled = false;
      setCurrent({ status: 'loading', html: '', styles: '' });
      var timer = window.setTimeout(function () {
        apiFetch({ path: '/muuttohaukat/v1/shortcode-preview', method: 'POST', data: { code: code, post_id: postId } }).then(function (result) {
          var html = (result && result.html) || '';
          var next = { status: (result && result.skipped) ? 'skipped' : (html.trim() === '' ? 'blank' : 'ok'), html: html, styles: (result && result.styles) || '' };
          cache[key] = next;
          if (!cancelled) { setCurrent(next); }
        }).catch(function () {
          if (!cancelled) { setCurrent({ status: 'error', html: '', styles: '' }); }
        });
      }, 250);
      return function () { cancelled = true; window.clearTimeout(timer); };
    }, [text, postId]);

    useEffect(function () {
      if (holder.current && current.styles) { addStyles(holder.current.ownerDocument, current.styles); }
    }, [current]);

    var blockProps = blockEditor.useBlockProps();
    var children = [];
    if (props.isSelected) {
      children.push(el('div', { key: 'bar', style: barStyle },
        el('span', { style: { fontWeight: 600, flex: 'none' } }, 'Shortcode'),
        el(blockEditor.PlainText, {
          value: text,
          onChange: function (value) { props.setAttributes({ text: value }); },
          'aria-label': 'Shortcode',
          placeholder: '[shortcode]',
          style: { flex: 1, minHeight: 0, padding: 0, border: 0, background: 'transparent', font: 'inherit', resize: 'none' }
        })
      ));
    }
    if (current.status === 'ok') {
      children.push(el('div', { key: 'out', ref: holder, className: 'mh-sc-preview', style: { pointerEvents: 'none' }, dangerouslySetInnerHTML: { __html: current.html } }));
    } else {
      var label = current.status === 'loading' ? 'Ladataan esikatselua…'
        : current.status === 'error' ? 'Esikatselua ei voitu ladata.'
        : current.status === 'blank' ? 'Tämä shortcode ei tulosta mitään tälle sivulle.'
        : current.status === 'skipped' ? 'Lomake näkyy sivulla. Esikatselu ei lataa lomaketta, jotta sen näyttökerrat eivät kasva.'
        : 'Kirjoita shortcode.';
      children.push(el('p', { key: 'note', ref: holder, style: noteStyle }, el('code', null, text.trim().slice(0, 120) || '[ ]'), ' ' + label));
    }

    return el('div', blockProps, children);
  }

  hooks.addFilter('blocks.registerBlockType', 'muuttohaukat/shortcode-preview', function (settings, name) {
    if (name !== 'core/shortcode') { return settings; }

    return Object.assign({}, settings, { edit: Edit });
  });
}(window.wp.hooks, window.wp.element, window.wp.blockEditor, window.wp.apiFetch, window.wp.data));
