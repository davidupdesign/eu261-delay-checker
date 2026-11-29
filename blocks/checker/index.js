/**
 * Editor side of the EU261 Delay Checker block.
 *
 * A dynamic block: nothing is saved into the post except the block comment
 * and its attributes; PHP renders the HTML on every page view (render.php).
 * The editor shows a server-rendered preview. No build step: plain
 * createElement calls instead of JSX.
 */
( function ( blocks, element, blockEditor, components, ServerSideRender, i18n ) {
	'use strict';

	const el = element.createElement;
	const __ = i18n.__;

	blocks.registerBlockType( 'eu261dc/checker', {
		edit( { attributes, setAttributes } ) {
			const blockProps = blockEditor.useBlockProps();

			return el(
				element.Fragment,
				null,
				el(
					blockEditor.InspectorControls,
					null,
					el(
						components.PanelBody,
						{ title: __( 'Checker', 'eu261-delay-checker' ) },
						el( components.TextControl, {
							label: __( 'Title', 'eu261-delay-checker' ),
							help: __( 'Leave empty to use the default title.', 'eu261-delay-checker' ),
							value: attributes.title,
							onChange: ( title ) => setAttributes( { title } ),
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} )
					)
				),
				el(
					'div',
					blockProps,
					// The preview is for looks only, so its fields can't be clicked in the editor.
					el( components.Disabled, null, el( ServerSideRender, { block: 'eu261dc/checker', attributes } ) )
				)
			);
		},

		// Dynamic block: PHP renders the output.
		save: () => null,
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.serverSideRender, window.wp.i18n );
