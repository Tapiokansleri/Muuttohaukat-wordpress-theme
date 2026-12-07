/**
 * Shared background control for Muuttohaukat landing section blocks.
 */
( function ( wp ) {
	if ( ! wp || ! wp.element || ! wp.blockEditor || ! wp.components || ! wp.data ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var RadioControl = wp.components.RadioControl;
	var __ = wp.i18n.__;

	var OPTIONS = [
		{ label: __( 'Valkoinen', 'muuttohaukat' ), value: 'white' },
		{ label: __( 'Keltainen', 'muuttohaukat' ), value: 'yellow' },
		{ label: __( 'Musta', 'muuttohaukat' ), value: 'black' }
	];

	function className( background ) {
		var bg = background || 'white';
		return 'mh-landing-section--bg-' + bg;
	}

	function Inspector( props ) {
		return el(
			InspectorControls,
			{},
			el(
				PanelBody,
				{ title: __( 'Tausta', 'muuttohaukat' ), initialOpen: false },
				el( RadioControl, {
					selected: props.attributes.background || 'white',
					options: OPTIONS,
					onChange: function ( value ) {
						props.setAttributes( { background: value } );
					}
				} )
			)
		);
	}

	function wrapSection( props, baseClass, children ) {
		var blockProps = useBlockProps( {
			className: baseClass + ' ' + className( props.attributes.background )
		} );

		return el(
			Fragment,
			{},
			el( Inspector, props ),
			el( 'section', blockProps, children )
		);
	}

	/**
	 * Does the block list have the shape of the template (same block names, same nesting)? A template entry without a child
	 * list matches any children. Used to tell a section holding its stock content from one holding other content.
	 */
	function sameShape( blocks, template ) {
		if ( blocks.length !== template.length ) {
			return false;
		}
		for ( var i = 0; i < template.length; i++ ) {
			if ( blocks[ i ].name !== template[ i ][ 0 ] ) {
				return false;
			}
			if ( template[ i ][ 2 ] && ! sameShape( blocks[ i ].innerBlocks, template[ i ][ 2 ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * InnerBlocks options for a section whose editor view has a locked starter template. The lock and the template apply to an
	 * empty section and to one that holds exactly the stock shape. A section that holds other content (for example a shortcode
	 * or an HTML block, as the box, city and company pages have) is left alone: with the lock the editor would swap the saved
	 * content for the template, and the next save would write the template over the page.
	 */
	function innerOptions( clientId, template ) {
		var blocks = wp.data.useSelect( function ( select ) {
			return select( 'core/block-editor' ).getBlocks( clientId );
		}, [ clientId ] );
		var stock = blocks.length === 0 || sameShape( blocks, template );

		return stock ? { template: template, templateLock: 'all' } : { templateLock: false };
	}

	window.mhLandingBackground = {
		className: className,
		inspector: Inspector,
		wrapSection: wrapSection,
		innerOptions: innerOptions
	};
} )( window.wp );
