'use strict';

const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const vm = require( 'node:vm' );

const config = {
	mode: 'block',
	metaKey: '_corsivo_media_featured_images',
	breakpoints: [
		{ id: 'mobile', label: 'Mobile', max_width: 767 },
		{ id: 'tablet', label: 'Tablet', max_width: 1023 },
	],
};
let images = { tablet: 44, retired: 88 };
let featuredId = 99;
let panel;
let edited;
let mediaFrame;
const editor = {
	getEditedPostAttribute( key ) {
		return key === 'meta' ? { [ config.metaKey ]: images } : featuredId;
	},
};
const wp = {
	element: { createElement: ( type, props, ...children ) => ( { type, props: props || {}, children } ) },
	data: {
		useSelect: ( callback ) => callback( () => editor ),
		useDispatch: () => ( { editPost: ( post ) => { edited = post; } } ),
	},
	components: { Button: 'button', Spinner: 'spinner' },
	i18n: { __: ( text ) => text, sprintf: ( text, ...args ) => text.replace( /%(?:(\d+)\$)?[ds]/g, ( match, index ) => args[ index ? Number( index ) - 1 : 0 ] ) },
	editor: { PluginDocumentSettingPanel: 'panel' },
	plugins: { registerPlugin: ( name, plugin ) => { panel = plugin.render; } },
	media: Object.assign( () => {
		const callbacks = {};
		mediaFrame = {
			on: ( event, callback ) => { callbacks[ event ] = callback; },
			open: () => {},
			state: () => ( { get: () => ( { first: () => ( { id: 123 } ) } ) } ),
			select: () => callbacks.select(),
		};
		return mediaFrame;
	}, { attachment: ( id ) => ( { id } ) } ),
};
vm.runInNewContext( fs.readFileSync( require.resolve( '../assets/responsive-editor.js' ), 'utf8' ), {
	window: { wp, corsivoMediaResponsiveEditor: config },
} );

function renderVariants() {
	const block = panel();
	const variants = block.children[ 0 ];
	return variants.type( variants.props ).children[ 1 ];
}

let rows = renderVariants();
assert.equal( rows[ 0 ].children[ 2 ].props.attachmentId, 44, 'Mobile eredita Tablet.' );
assert.equal( rows[ 0 ].children[ 2 ].props.inherited, true );
assert.equal( rows[ 1 ].children[ 2 ].props.attachmentId, 44 );
rows[ 0 ].children[ 4 ].children[ 0 ].props.onClick();
mediaFrame.select();
assert.equal( edited.meta[ config.metaKey ].mobile, 123 );
assert.equal( edited.meta[ config.metaKey ].retired, 88, 'La selezione conserva breakpoint rimossi.' );
rows[ 1 ].children[ 4 ].children[ 1 ].props.onClick();
assert.equal( edited.meta[ config.metaKey ].tablet, undefined );
assert.equal( edited.meta[ config.metaKey ].retired, 88, 'La rimozione conserva altre immagini.' );

images = {};
rows = renderVariants();
assert.equal( rows[ 0 ].children[ 2 ].props.attachmentId, 99, 'Fasce vuote usano la principale.' );
assert.equal( rows[ 1 ].children[ 2 ].props.attachmentId, 99 );

images = { mobile: 31 };
featuredId = 0;
rows = renderVariants();
assert.equal( rows[ 1 ].children[ 2 ].props.attachmentId, 31, 'Senza principale usa la variante più grande disponibile.' );

console.log( 'Responsive editor: 10 assertions passed.' );
