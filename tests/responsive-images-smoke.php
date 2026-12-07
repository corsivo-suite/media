<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

$assertions = 0;
$assert = static function ( $condition, $message ) use ( &$assertions ) {
	++$assertions;
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
};
$previous_option = get_option( CORSIVO_FOCAL_POINT_SETTINGS_OPTION, false );
$previous_user = get_current_user_id();
$post_ids = array();
$attachment_ids = array();

try {
	$settings = corsivo_focal_point_get_settings();
	$settings['responsive_enabled'] = true;
	$settings['responsive_post_types'] = array( 'post' );
	$settings['responsive_breakpoints'] = array(
		array( 'id' => 'mobile', 'label' => 'Mobile', 'max_width' => 767 ),
		array( 'id' => 'tablet', 'label' => 'Tablet', 'max_width' => 1023 ),
	);
	update_option( CORSIVO_FOCAL_POINT_SETTINGS_OPTION, $settings );
	corsivo_media_responsive_register_meta();

	$administrator = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$assert( ! empty( $administrator ), 'An administrator is required for the responsive smoke test.' );
	wp_set_current_user( (int) reset( $administrator ) );
	$marker = 'corsivo-responsive-' . wp_generate_uuid4();
	foreach ( array( 'desktop', 'tablet', 'mobile' ) as $name ) {
		$upload = wp_upload_bits( $marker . '-' . $name . '.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jCj0AAAAASUVORK5CYII=' ) );
		$assert( empty( $upload['error'] ), 'Unable to create a temporary PNG fixture.' );
		$id = wp_insert_attachment( array( 'post_title' => $marker . '-' . $name, 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $upload['file'], 0, true );
		$assert( ! is_wp_error( $id ), 'Unable to insert a temporary attachment.' );
		$attachment_ids[ $name ] = $id;
		wp_update_attachment_metadata( $id, array( 'width' => 1, 'height' => 1, 'file' => _wp_relative_upload_path( $upload['file'] ), 'sizes' => array() ) );
	}

	$post_id = wp_insert_post( array( 'post_title' => $marker, 'post_content' => 'Responsive image smoke test.', 'post_status' => 'publish' ), true );
	$assert( ! is_wp_error( $post_id ), 'Unable to create a temporary post.' );
	$post_ids[] = $post_id;
	set_post_thumbnail( $post_id, $attachment_ids['desktop'] );
	$rest = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
	$rest->set_param( 'meta', array( CORSIVO_MEDIA_RESPONSIVE_META => array( 'mobile' => $attachment_ids['mobile'], 'tablet' => $attachment_ids['tablet'] ) ) );
	$response = rest_get_server()->dispatch( $rest );
	$assert( 200 === $response->get_status(), 'REST must save the breakpoint image object: ' . wp_json_encode( $response->get_data() ) );
	$assert( array( 'mobile' => $attachment_ids['mobile'], 'tablet' => $attachment_ids['tablet'] ) === corsivo_media_responsive_get_images( $post_id ), 'REST must persist selected images.' );

	$html = get_the_post_thumbnail( $post_id, 'full', array( 'class' => 'responsive-smoke', 'style' => 'object-fit:cover', 'alt' => 'Smoke image' ) );
	$assert( 1 === substr_count( $html, '<picture ' ) && 2 === substr_count( $html, '<source ' ), 'Native thumbnail markup must include the configured viewport sources.' );
	$processor = new WP_HTML_Tag_Processor( $html );
	$processor->next_tag( 'IMG' );
	$assert( $processor->has_class( 'responsive-smoke' ) && 'Smoke image' === $processor->get_attribute( 'alt' ), 'Native thumbnail attributes must be preserved.' );
	$assert( str_contains( $html, wp_get_attachment_url( $attachment_ids['mobile'] ) ), 'Mobile image URL is missing from the picture.' );
	$assert( str_contains( $html, wp_get_attachment_url( $attachment_ids['tablet'] ) ), 'Tablet image URL is missing from the picture.' );

	$block = new WP_Block( array( 'blockName' => 'core/post-featured-image', 'attrs' => array( 'sizeSlug' => 'full', 'isLink' => true ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ), array( 'postId' => $post_id, 'postType' => 'post' ) );
	$block_html = $block->render();
	$assert( str_contains( $block_html, '<figure ' ) && str_contains( $block_html, '<a ' ) && 1 === substr_count( $block_html, '<picture ' ), 'Featured Image block must preserve its figure and link around one picture.' );

	$revision_id = wp_save_post_revision( $post_id );
	if ( ! $revision_id ) {
		$revisions = wp_get_post_revisions( $post_id );
		$revision_id = $revisions ? (int) key( $revisions ) : 0;
	}
	$assert( 0 < $revision_id && ! is_wp_error( $revision_id ), 'A revision containing image assignments is required.' );
	$revision_images = get_post_meta( $revision_id, CORSIVO_MEDIA_RESPONSIVE_META, true );
	$assert( corsivo_media_responsive_get_images( $post_id ) === $revision_images, 'Core revisions must preserve all responsive assignments together.' );
	update_post_meta( $post_id, CORSIVO_MEDIA_RESPONSIVE_META, array( 'mobile' => $attachment_ids['tablet'] ) );
	wp_restore_post_revision( $revision_id );
	$assert( $revision_images === corsivo_media_responsive_get_images( $post_id ), 'Core revision restore must restore image assignments.' );

	wp_set_current_user( 0 );
	$denied = rest_get_server()->dispatch( $rest );
	$assert( 401 === $denied->get_status(), 'Anonymous REST writes must be denied.' );
	wp_set_current_user( (int) reset( $administrator ) );
	$invalid = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
	$invalid->set_param( 'meta', array( CORSIVO_MEDIA_RESPONSIVE_META => array( 'mobile' => array( $attachment_ids['mobile'] ) ) ) );
	$assert( 400 === rest_get_server()->dispatch( $invalid )->get_status(), 'REST schema must reject nested image IDs.' );

	delete_post_thumbnail( $post_id );
	$fallback = get_the_post_thumbnail( $post_id, 'full' );
	$fallback_processor = new WP_HTML_Tag_Processor( $fallback );
	$fallback_processor->next_tag( 'IMG' );
	$assert( wp_get_attachment_url( $attachment_ids['tablet'] ) === $fallback_processor->get_attribute( 'src' ), 'Largest assigned viewport must be the default when native image is absent.' );
	$assert( str_contains( $block->render(), '<picture ' ), 'Featured Image block must still render when the native image is absent.' );

	$clear = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
	$clear->set_param( 'meta', array( CORSIVO_MEDIA_RESPONSIVE_META => new stdClass() ) );
	$assert( 200 === rest_get_server()->dispatch( $clear )->get_status(), 'REST must allow clearing every responsive assignment.' );
	$assert( array() === corsivo_media_responsive_get_images( $post_id ), 'An empty REST object must clear responsive assignments.' );
	echo 'Corsivo responsive WordPress smoke: ' . $assertions . " assertions passed.\n";
} finally {
	foreach ( $post_ids as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	foreach ( $attachment_ids as $attachment_id ) {
		wp_delete_attachment( $attachment_id, true );
	}
	wp_set_current_user( $previous_user );
	if ( false === $previous_option ) {
		delete_option( CORSIVO_FOCAL_POINT_SETTINGS_OPTION );
	} else {
		update_option( CORSIVO_FOCAL_POINT_SETTINGS_OPTION, $previous_option );
	}
}
