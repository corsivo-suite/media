<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function corsivo_media_responsive_get_post_types() {
	$settings = corsivo_focal_point_get_settings();
	if ( empty( $settings['responsive_enabled'] ) ) {
		return array();
	}

	return array_values(
		array_filter(
			corsivo_focal_point_sanitize_post_types( $settings['responsive_post_types'] ),
			function ( $post_type ) {
				return post_type_exists( $post_type ) && post_type_supports( $post_type, 'thumbnail' );
			}
		)
	);
}

function corsivo_media_responsive_valid_image( $value ) {
	if ( ! is_int( $value ) && ! ( is_string( $value ) && preg_match( '/^[1-9][0-9]*$/D', $value ) ) ) {
		return 0;
	}
	$id = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	if ( false === $id ) {
		return 0;
	}
	return wp_attachment_is_image( $id ) && 'trash' !== get_post_status( $id ) ? $id : 0;
}

function corsivo_media_responsive_sanitize_images( $value ) {
	if ( ! is_array( $value ) && ! $value instanceof stdClass ) {
		return array();
	}

	$images = array();
	foreach ( (array) $value as $key => $attachment_id ) {
		if ( ! is_string( $key ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $key ) ) {
			continue;
		}
		$id = corsivo_media_responsive_valid_image( $attachment_id );
		if ( $id ) {
			$images[ $key ] = $id;
		}
	}

	ksort( $images );
	return $images;
}

function corsivo_media_responsive_get_images( $post_id ) {
	return corsivo_media_responsive_sanitize_images( get_post_meta( absint( $post_id ), CORSIVO_MEDIA_RESPONSIVE_META, true ) );
}

function corsivo_media_responsive_authorize_meta( $allowed, $meta_key, $post_id ) {
	return current_user_can( 'edit_post', $post_id );
}

function corsivo_media_responsive_register_meta() {
	foreach ( corsivo_media_responsive_get_post_types() as $post_type ) {
		add_post_type_support( $post_type, 'custom-fields' );
		register_post_meta(
			$post_type,
			CORSIVO_MEDIA_RESPONSIVE_META,
			array(
				'type'              => 'object',
				'single'            => true,
				'default'           => array(),
				'sanitize_callback' => 'corsivo_media_responsive_sanitize_images',
				'auth_callback'     => 'corsivo_media_responsive_authorize_meta',
				'revisions_enabled' => post_type_supports( $post_type, 'revisions' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'                 => 'object',
						'additionalProperties' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
					),
				),
			)
		);
	}
}
add_action( 'init', 'corsivo_media_responsive_register_meta', 20 );

function corsivo_media_responsive_has_thumbnail( $has_thumbnail, $post = null ) {
	if ( $has_thumbnail ) {
		return true;
	}
	if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return false;
	}
	$post = get_post( $post );
	if ( ! $post || ! in_array( get_post_type( $post->ID ), corsivo_media_responsive_get_post_types(), true ) ) {
		return false;
	}
	$images = corsivo_media_responsive_get_images( $post->ID );
	foreach ( corsivo_focal_point_get_settings()['responsive_breakpoints'] as $breakpoint ) {
		if ( ! empty( $images[ $breakpoint['id'] ] ) ) {
			return true;
		}
	}
	return false;
}
add_filter( 'has_post_thumbnail', 'corsivo_media_responsive_has_thumbnail', 20, 2 );

function corsivo_media_responsive_filter_thumbnail_html( $html, $post_id, $thumbnail_id, $size = 'post-thumbnail', $attr = array() ) {
	if ( ! is_string( $html ) || ! in_array( get_post_type( $post_id ), corsivo_media_responsive_get_post_types(), true ) ) {
		return $html;
	}

	$images = corsivo_media_responsive_get_images( $post_id );
	if ( ! $images ) {
		return $html;
	}

	$breakpoints = corsivo_focal_point_get_settings()['responsive_breakpoints'];
	$base_id     = corsivo_media_responsive_valid_image( $thumbnail_id );
	if ( '' === $html && ! $base_id ) {
		foreach ( array_reverse( $breakpoints ) as $breakpoint ) {
			$candidate_id = $images[ $breakpoint['id'] ] ?? 0;
			if ( ! $candidate_id ) {
				continue;
			}
			$html = wp_get_attachment_image( $candidate_id, $size, false, $attr );
			if ( '' !== $html ) {
				$base_id = $candidate_id;
				break;
			}
		}
	}
	if ( '' === $html ) {
		return $html;
	}

	$processor = new WP_HTML_Tag_Processor( $html );
	while ( $processor->next_tag() ) {
		if ( 'PICTURE' === $processor->get_tag() ) {
			return $html;
		}
		if ( 'IMG' === $processor->get_tag() ) {
			break;
		}
	}
	if ( 'IMG' !== $processor->get_tag() ) {
		return $html;
	}

	$sizes   = $processor->get_attribute( 'sizes' );
	$sources = '';
	foreach ( $breakpoints as $breakpoint ) {
		$id = $images[ $breakpoint['id'] ] ?? 0;
		if ( ! $id ) {
			continue;
		}
		$source = wp_get_attachment_image_src( $id, $size );
		if ( ! $source ) {
			continue;
		}
		$srcset   = wp_get_attachment_image_srcset( $id, $size );
		$sources .= sprintf(
			'<source media="(max-width: %1$dpx)" srcset="%2$s" width="%3$d" height="%4$d"%5$s>',
			$breakpoint['max_width'],
			esc_attr( $srcset ? $srcset : $source[0] ),
			$source[1],
			$source[2],
			is_string( $sizes ) && '' !== $sizes ? ' sizes="' . esc_attr( $sizes ) . '"' : ''
		);
	}
	if ( '' === $sources ) {
		return $html;
	}

	$marker = 'corsivo-media-' . hash( 'sha256', $html );
	$processor->set_attribute( 'data-corsivo-media-marker', $marker );
	$marked_html = $processor->get_updated_html();

	return preg_replace_callback(
		'/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i',
		function ( $match ) use ( $marker, $sources ) {
			if ( ! str_contains( $match[0], 'data-corsivo-media-marker="' . $marker . '"' ) ) {
				return $match[0];
			}
			$image = new WP_HTML_Tag_Processor( $match[0] );
			$image->next_tag();
			$image->remove_attribute( 'data-corsivo-media-marker' );
			return '<picture class="corsivo-media-picture" style="display:contents">' . $sources . $image->get_updated_html() . '</picture>';
		},
		$marked_html
	);
}
add_filter( 'post_thumbnail_html', 'corsivo_media_responsive_filter_thumbnail_html', 20, 5 );
