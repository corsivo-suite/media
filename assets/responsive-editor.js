( function ( wp, config ) {
	'use strict';

	if ( ! wp || ! config || ! config.breakpoints || ! config.breakpoints.length ) {
		return;
	}

	const el = wp.element.createElement;
	const { useEffect, useState } = wp.element;
	const { useDispatch, useSelect } = wp.data;
	const { Button, Spinner } = wp.components;
	const { __, sprintf } = wp.i18n;

	function selectImage( attachmentId, onSelect ) {
		const frame = wp.media( {
			title: __( 'Scegli immagine per breakpoint', 'corsivo-media' ),
			button: { text: __( 'Usa immagine', 'corsivo-media' ) },
			library: { type: 'image' },
			multiple: false,
		} );
		frame.on( 'open', function () {
			if ( attachmentId ) {
				frame.state().get( 'selection' ).add( wp.media.attachment( attachmentId ) );
			}
		} );
		frame.on( 'select', function () {
			const image = frame.state().get( 'selection' ).first();
			if ( image ) {
				onSelect( Number( image.id ) );
			}
		} );
		frame.open();
	}

	function ImagePreview( { attachmentId, inherited } ) {
		const { media, finished } = useSelect( function ( select ) {
			if ( ! attachmentId ) {
				return { media: null, finished: true };
			}
			const core = select( 'core' );
			const query = [ 'postType', 'attachment', attachmentId ];
			return {
				media: core.getEntityRecord( ...query ),
				finished: core.hasFinishedResolution( 'getEntityRecord', query ),
			};
		}, [ attachmentId ] );

		if ( ! finished ) {
			return el( Spinner );
		}
		if ( ! media ) {
			return attachmentId ? el( 'p', { className: 'description' }, __( 'Anteprima non disponibile.', 'corsivo-media' ) ) : null;
		}
		const sizes = media.media_details?.sizes || {};
		const url = sizes.medium?.source_url || media.source_url;
		return url ? el( 'img', {
			className: 'corsivo-media-responsive__preview' + ( inherited ? ' is-inherited' : '' ),
			src: url,
			alt: media.alt_text || '',
		} ) : null;
	}

	function Variants( { images, featuredId, onChange } ) {
		const breakpoints = config.breakpoints;
		let defaultId = Number( featuredId ) || 0;
		let defaultLabel = __( 'immagine principale', 'corsivo-media' );
		if ( ! defaultId ) {
			for ( let index = breakpoints.length - 1; index >= 0; index-- ) {
				const id = Number( images[ breakpoints[ index ].id ] ) || 0;
				if ( id ) {
					defaultId = id;
					defaultLabel = breakpoints[ index ].label;
					break;
				}
			}
		}
		return el( 'div', { className: 'corsivo-media-responsive' },
			el( 'p', { className: 'description' }, __( 'L’immagine in evidenza principale è la versione per le finestre più grandi. Ogni fascia vuota eredita la prima immagine disponibile in una fascia più grande. Senza immagine principale viene usata la variante della fascia più grande impostata.', 'corsivo-media' ) ),
			breakpoints.map( function ( breakpoint, index ) {
				const attachmentId = Number( images[ breakpoint.id ] ) || 0;
				let fallbackId = defaultId;
				let fallbackLabel = defaultLabel;
				for ( let next = index + 1; next < breakpoints.length; next++ ) {
					const nextId = Number( images[ breakpoints[ next ].id ] ) || 0;
					if ( nextId ) {
						fallbackId = nextId;
						fallbackLabel = breakpoints[ next ].label;
						break;
					}
				}
				const minimum = index ? Number( breakpoints[ index - 1 ].max_width ) + 1 : 0;
				const range = minimum ? sprintf( __( '%1$d–%2$d px', 'corsivo-media' ), minimum, breakpoint.max_width ) : sprintf( __( 'Fino a %d px', 'corsivo-media' ), breakpoint.max_width );
				return el( 'section', { className: 'corsivo-media-responsive__variant', key: breakpoint.id },
					el( 'h3', { className: 'corsivo-media-responsive__heading' }, breakpoint.label ),
					el( 'p', { className: 'description' }, range ),
					el( ImagePreview, { attachmentId: attachmentId || fallbackId, inherited: ! attachmentId } ),
					! attachmentId && el( 'p', { className: 'description' }, fallbackId ? sprintf( __( 'Fallback: %s.', 'corsivo-media' ), fallbackLabel ) : __( 'Nessuna immagine disponibile.', 'corsivo-media' ) ),
					el( 'div', { className: 'corsivo-media-responsive__actions' },
						el( Button, {
							variant: 'secondary',
							onClick: function () { selectImage( attachmentId, function ( id ) { onChange( breakpoint.id, id ); } ); },
						}, attachmentId ? __( 'Sostituisci', 'corsivo-media' ) : __( 'Scegli immagine', 'corsivo-media' ) ),
						attachmentId > 0 && el( Button, {
							variant: 'tertiary',
							isDestructive: true,
							onClick: function () { onChange( breakpoint.id, 0 ); },
						}, __( 'Rimuovi', 'corsivo-media' ) )
					)
				);
			} )
		);
	}

	function updateImages( images, id, attachmentId ) {
		const next = { ...images };
		if ( attachmentId ) {
			next[ id ] = attachmentId;
		} else {
			delete next[ id ];
		}
		return next;
	}

	function BlockPanel() {
		const { images, featuredId } = useSelect( function ( select ) {
			const editor = select( 'core/editor' );
			return {
				images: editor.getEditedPostAttribute( 'meta' )?.[ config.metaKey ] || {},
				featuredId: Number( editor.getEditedPostAttribute( 'featured_media' ) ) || 0,
			};
		}, [] );
		const { editPost } = useDispatch( 'core/editor' );
		return el( wp.editor.PluginDocumentSettingPanel, {
			name: 'corsivo-media-responsive',
			title: __( 'Immagini per breakpoint', 'corsivo-media' ),
			icon: 'format-image',
		}, el( Variants, {
			images,
			featuredId,
			onChange: function ( id, attachmentId ) {
				editPost( { meta: { [ config.metaKey ]: updateImages( images, id, attachmentId ) } } );
			},
		} ) );
	}

	function ClassicPanel() {
		const [ images, setImages ] = useState( config.images || {} );
		const [ featuredId, setFeaturedId ] = useState( config.featuredId || 0 );
		useEffect( function () {
			const thumbnailBox = document.getElementById( 'postimagediv' );
			const readFeaturedId = function () {
				const input = document.getElementById( '_thumbnail_id' );
				setFeaturedId( Math.max( 0, Number( input?.value ) || 0 ) );
			};
			const observer = new MutationObserver( readFeaturedId );
			if ( thumbnailBox ) {
				observer.observe( thumbnailBox, { childList: true, subtree: true, attributes: true } );
			}
			document.addEventListener( 'change', readFeaturedId );
			return function () {
				observer.disconnect();
				document.removeEventListener( 'change', readFeaturedId );
			};
		}, [] );
		return el( Variants, {
			images,
			featuredId,
			onChange: function ( id, attachmentId ) {
				const next = updateImages( images, id, attachmentId );
				setImages( next );
				document.getElementById( 'corsivo-media-responsive-value' ).value = JSON.stringify( next );
			},
		} );
	}

	if ( config.mode === 'block' ) {
		wp.plugins.registerPlugin( 'corsivo-media-responsive', { render: BlockPanel, icon: 'format-image' } );
	} else {
		const root = document.getElementById( 'corsivo-media-responsive-classic' );
		if ( root ) {
			if ( wp.element.createRoot ) {
				wp.element.createRoot( root ).render( el( ClassicPanel ) );
			} else {
				wp.element.render( el( ClassicPanel ), root );
			}
		}
	}
} )( window.wp, window.corsivoMediaResponsiveEditor );
