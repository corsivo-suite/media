<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function corsivo_media_responsive_editor_config( $post, $mode ) {
	$settings = corsivo_focal_point_get_settings();
	return array(
		'mode'        => $mode,
		'metaKey'     => CORSIVO_MEDIA_RESPONSIVE_META,
		'breakpoints' => $settings['responsive_breakpoints'],
		'images'      => (object) corsivo_media_responsive_get_images( $post->ID ),
		'featuredId'  => (int) get_post_thumbnail_id( $post ),
	);
}

function corsivo_media_responsive_enqueue_editor( $mode, $post ) {
	wp_enqueue_media( array( 'post' => $post->ID ) );
	wp_enqueue_style( 'corsivo-media-responsive-editor', CORSIVO_MEDIA_URL . 'assets/responsive-editor.css', array( 'wp-components' ), CORSIVO_MEDIA_VERSION );
	wp_enqueue_script(
		'corsivo-media-responsive-editor',
		CORSIVO_MEDIA_URL . 'assets/responsive-editor.js',
		array( 'wp-components', 'wp-core-data', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins' ),
		CORSIVO_MEDIA_VERSION,
		true
	);
	wp_localize_script( 'corsivo-media-responsive-editor', 'corsivoMediaResponsiveEditor', corsivo_media_responsive_editor_config( $post, $mode ) );
	wp_set_script_translations( 'corsivo-media-responsive-editor', 'corsivo-media' );
}

function corsivo_media_responsive_enqueue_block_editor() {
	$screen = get_current_screen();
	$post   = get_post();
	if ( ! $screen || ! $post || 'post' !== $screen->base
		|| ! current_user_can( 'edit_post', $post->ID )
		|| ! in_array( $post->post_type, corsivo_media_responsive_get_post_types(), true )
	) {
		return;
	}
	corsivo_media_responsive_enqueue_editor( 'block', $post );
}
add_action( 'enqueue_block_editor_assets', 'corsivo_media_responsive_enqueue_block_editor' );

function corsivo_media_responsive_add_classic_meta_box( $post_type, $post ) {
	if ( ! $post || use_block_editor_for_post( $post )
		|| ! current_user_can( 'edit_post', $post->ID )
		|| ! in_array( $post_type, corsivo_media_responsive_get_post_types(), true )
	) {
		return;
	}
	add_meta_box( 'corsivo-media-responsive', __( 'Immagini per breakpoint', 'corsivo-media' ), 'corsivo_media_responsive_render_classic_meta_box', $post_type, 'side', 'default' );
}
add_action( 'add_meta_boxes', 'corsivo_media_responsive_add_classic_meta_box', 10, 2 );

function corsivo_media_responsive_render_classic_meta_box( $post ) {
	wp_nonce_field( 'corsivo_media_responsive_save', 'corsivo_media_responsive_nonce' );
	printf(
		'<input type="hidden" id="corsivo-media-responsive-value" name="corsivo_media_responsive_images" value="%s">',
		esc_attr( wp_json_encode( (object) corsivo_media_responsive_get_images( $post->ID ) ) )
	);
	echo '<div id="corsivo-media-responsive-classic"></div><noscript>';
	esc_html_e( 'Abilita JavaScript per scegliere le immagini per breakpoint.', 'corsivo-media' );
	echo '</noscript>';
}

function corsivo_media_responsive_enqueue_classic_editor( $hook ) {
	if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
		return;
	}
	$post = get_post();
	if ( ! $post || use_block_editor_for_post( $post )
		|| ! current_user_can( 'edit_post', $post->ID )
		|| ! in_array( $post->post_type, corsivo_media_responsive_get_post_types(), true )
	) {
		return;
	}
	corsivo_media_responsive_enqueue_editor( 'classic', $post );
}
add_action( 'admin_enqueue_scripts', 'corsivo_media_responsive_enqueue_classic_editor' );

function corsivo_media_responsive_save_classic_meta_box( $post_id ) {
	$nonce  = $_POST['corsivo_media_responsive_nonce'] ?? null;
	$images = $_POST['corsivo_media_responsive_images'] ?? null;
	if ( ! is_string( $nonce ) || ! is_string( $images ) || strlen( $images ) > 65536
		|| ! wp_verify_nonce( wp_unslash( $nonce ), 'corsivo_media_responsive_save' )
		|| wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id )
		|| ! current_user_can( 'edit_post', $post_id )
		|| ! in_array( get_post_type( $post_id ), corsivo_media_responsive_get_post_types(), true )
	) {
		return;
	}
	$images = json_decode( wp_unslash( $images ), true );
	if ( ! is_array( $images ) ) {
		return;
	}
	update_post_meta( $post_id, CORSIVO_MEDIA_RESPONSIVE_META, corsivo_media_responsive_sanitize_images( $images ) );
}
add_action( 'save_post', 'corsivo_media_responsive_save_classic_meta_box', 20 );
