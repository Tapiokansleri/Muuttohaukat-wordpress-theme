/* The guide article's code-made blocks in the editor: a live preview drawn by the server (inc/GuideBlocks.php). */
(function (blocks, element, blockEditor, ServerSideRender) {
  'use strict';
  var el = element.createElement;

  ['muuttohaukat/guide-facts', 'muuttohaukat/box-estimator', 'muuttohaukat/move-notice-calculator'].forEach(function (name) {
    blocks.registerBlockType(name, {
      edit: function (props) {
        var postId = props.context && props.context.postId;
        return el('div', blockEditor.useBlockProps(), el(ServerSideRender, {
          block: name,
          urlQueryArgs: postId ? { post_id: postId } : {},
          skipBlockSupportAttributes: true
        }));
      },
      save: function () { return null; }
    });
  });
}(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.serverSideRender));
