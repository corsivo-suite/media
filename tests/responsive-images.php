<?php

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

define( 'ABSPATH', str_replace( '\\', '/', dirname( __DIR__, 4 ) ) . '/' );
define( 'CORSIVO_MEDIA_RESPONSIVE_META', '_corsivo_media_featured_images' );

require ABSPATH . 'wp-includes/class-wp-error.php';
require ABSPATH . 'wp-includes/rest-api.php';
require ABSPATH . 'wp-includes/html-api/class-wp-html-attribute-token.php';
require ABSPATH . 'wp-includes/html-api/class-wp-html-span.php';
require ABSPATH . 'wp-includes/html-api/class-wp-html-text-replacement.php';
require ABSPATH . 'wp-includes/html-api/class-wp-html-token.php';
require ABSPATH . 'wp-includes/html-api/class-wp-html-doctype-info.php';
require ABSPATH . 'wp-includes/html-api/class-wp-html-decoder.php';
require ABSPATH . 'wp-includes/html-api/class-wp-html-tag-processor.php';

$settings = array(
	'responsive_enabled' => true,
	'responsive_post_types' => array( 'post' ),
	'responsive_breakpoints' => array(
		array( 'id' => 'mobile', 'label' => 'Mobile', 'max_width' => 767 ),
		array( 'id' => 'tablet', 'label' => 'Tablet', 'max_width' => 1023 ),
	),
);
$images = array();
$registered = array();
$assertions = 0;

function add_action() {}
function do_action() {}
function is_admin() { return ! empty( $GLOBALS['test_admin'] ); }
function add_filter() {}
function corsivo_focal_point_get_settings() { return $GLOBALS['settings']; }
function corsivo_focal_point_sanitize_post_types( $value ) { return (array) $value; }
function post_type_exists( $type ) { return in_array( $type, array( 'post', 'page', 'attachment' ), true ); }
function post_type_supports( $type, $support ) { return in_array( $type, array( 'post', 'page' ), true ); }
function add_post_type_support() {}
function register_post_meta( $type, $key, $args ) { $GLOBALS['registered'][ $type ][ $key ] = $args; }
function wp_attachment_is_image( $id ) { return in_array( $id, array( 11, 22, 33, 44 ), true ); }
function get_post_status( $id ) { return 44 === $id ? 'trash' : 'inherit'; }
function get_post_meta() { return $GLOBALS['images']; }
function absint( $value ) { return abs( (int) $value ); }
function get_post( $id ) { return (object) array( 'ID' => is_object( $id ) ? $id->ID : ( $id ?? 1 ) ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_post_type( $id ) { return 2 === $id ? 'page' : 'post'; }
function current_user_can( $capability, $id ) { return 1 === $id; }
function esc_attr( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function wp_kses_uri_attributes() { return array( 'src', 'href', 'srcset' ); }
function wp_kses_bad_protocol( $value, $protocols ) { return $value; }
function wp_has_noncharacters( $value ) { return false; }
function wp_is_valid_utf8( $value ) { return true; }
function wp_allowed_protocols() { return array( 'https', 'http' ); }
function _doing_it_wrong( $function, $message, $version ) { throw new RuntimeException( $function . ': ' . $message ); }
function __( $text ) { return $text; }
function wp_get_attachment_image_src( $id, $size ) { if ( in_array( $id, $GLOBALS['unavailable_images'] ?? array(), true ) ) { return false; } return array( 'https://example.test/' . $id . '.jpg', 800, 600, false ); }
function wp_get_attachment_image_srcset( $id, $size ) { return 'https://example.test/' . $id . '-400.jpg 400w, https://example.test/' . $id . '.jpg 800w'; }
function wp_get_attachment_image( $id, $size, $icon = false, $attr = array() ) { if ( in_array( $id, $GLOBALS['unavailable_images'] ?? array(), true ) ) { return ''; } return '<img src="https://example.test/' . $id . '.jpg" class="attachment-large" alt="fallback">'; }

require dirname( __DIR__ ) . '/includes/responsive-images.php';

function responsive_assert( $value, $message ) {
	++$GLOBALS['assertions'];
	if ( ! $value ) {
		throw new RuntimeException( $message );
	}
}

responsive_assert( array( 'post' ) === corsivo_media_responsive_get_post_types(), 'Responsive post types must be independent of focal point.' );
$settings['responsive_enabled'] = false;
responsive_assert( array() === corsivo_media_responsive_get_post_types(), 'Disabled module must not register post types.' );
$settings['responsive_enabled'] = true;

foreach ( array( 0, -11, 11.0, 11.5, true, false, null, array( 11 ), new stdClass(), '11.0', '1e1', '011', '11foo', '99999999999999999999', 44, 55 ) as $invalid ) {
	responsive_assert( 0 === corsivo_media_responsive_valid_image( $invalid ), 'Invalid attachment must be rejected: ' . get_debug_type( $invalid ) );
}
responsive_assert( 11 === corsivo_media_responsive_valid_image( '11' ), 'Decimal string IDs must be accepted.' );
responsive_assert( array( 'mobile' => 11, 'retired' => 22 ) === corsivo_media_responsive_sanitize_images( array( 'mobile' => '11', 'retired' => 22, 'tablet' => -22, 'bad key' => 11, '123' => 11, 'trash' => 44, 'object' => new stdClass() ) ), 'Sanitizer must preserve retired keys and reject invalid assignments.' );
responsive_assert( array( 'mobile' => 11 ) === corsivo_media_responsive_sanitize_images( (object) array( 'mobile' => 11 ) ), 'REST objects must be accepted.' );
responsive_assert( array() === corsivo_media_responsive_sanitize_images( 'invalid' ), 'Malformed meta must be empty.' );
responsive_assert( true === corsivo_media_responsive_authorize_meta( false, CORSIVO_MEDIA_RESPONSIVE_META, 1 ), 'Editor capability must permit writing.' );
responsive_assert( false === corsivo_media_responsive_authorize_meta( true, CORSIVO_MEDIA_RESPONSIVE_META, 2 ), 'Other posts must remain protected.' );
corsivo_media_responsive_register_meta();
$meta = $registered['post'][ CORSIVO_MEDIA_RESPONSIVE_META ];
responsive_assert( 'object' === $meta['type'] && true === $meta['single'] && true === $meta['revisions_enabled'], 'Meta must use one revisioned object.' );
responsive_assert( 'integer' === $meta['show_in_rest']['schema']['additionalProperties']['type'], 'REST map must accept integer image IDs.' );

responsive_assert( true === rest_validate_value_from_schema( array(), $meta['show_in_rest']['schema'] ), 'WordPress must accept an empty map as the object meta default.' );
responsive_assert( true === rest_validate_value_from_schema( array( 'mobile' => 11 ), $meta['show_in_rest']['schema'] ), 'WordPress must accept an integer image map.' );
responsive_assert( is_wp_error( rest_validate_value_from_schema( array( 'mobile' => array( 11 ) ), $meta['show_in_rest']['schema'] ) ), 'WordPress must reject nested image IDs.' );
responsive_assert( is_wp_error( rest_validate_value_from_schema( array( 'mobile' => -11 ), $meta['show_in_rest']['schema'] ) ), 'WordPress must reject negative IDs.' );
responsive_assert( true === corsivo_media_responsive_has_thumbnail( true, 1 ), 'An existing native thumbnail must keep reporting true.' );
$images = array( 'retired' => 11 );
responsive_assert( false === corsivo_media_responsive_has_thumbnail( false, 1 ), 'Retired assignments must not make a post report a thumbnail.' );
$images = array( 'mobile' => 11 );
responsive_assert( true === corsivo_media_responsive_has_thumbnail( false, 1 ), 'A configured responsive assignment must make a post report a thumbnail.' );
responsive_assert( false === corsivo_media_responsive_has_thumbnail( false, 2 ), 'Unsupported post types must keep reporting no thumbnail.' );
$images = array();
$html = '<a href="/article" style="color:red"><img src="desktop.jpg" class="attachment-large custom" sizes="(max-width: 800px) 100vw, 800px" style="object-fit:cover;object-position:10% 20%;height:auto" alt="x > y" loading="lazy" fetchpriority="high"></a><img src="second.jpg">';
responsive_assert( $html === corsivo_media_responsive_filter_thumbnail_html( $html, 1, 33 ), 'Empty image map must leave HTML untouched.' );
$images = array( 'mobile' => 11, 'tablet' => 22 );
$result = corsivo_media_responsive_filter_thumbnail_html( $html, 1, 33, 'large' );
responsive_assert( 1 === substr_count( $result, '<picture ' ) && 2 === substr_count( $result, '<source ' ), 'Each configured image must generate one source inside one picture.' );
responsive_assert( str_contains( $result, 'media="(max-width: 767px)"' ) && str_contains( $result, 'media="(max-width: 1023px)"' ), 'Viewport maxima must appear in ascending order.' );
responsive_assert( strpos( $result, '11-400.jpg' ) < strpos( $result, '22-400.jpg' ), 'Small viewport source must precede the larger source.' );
responsive_assert( str_contains( $result, '<a href="/article" style="color:red"><picture ' ) && str_contains( $result, '</picture></a><img src="second.jpg">' ), 'Links and secondary images must remain in place.' );
responsive_assert( str_contains( $result, 'alt="x > y"' ) && str_contains( $result, 'class="attachment-large custom"' ) && str_contains( $result, 'object-position:10% 20%' ) && str_contains( $result, 'loading="lazy" fetchpriority="high"' ), 'Existing image attributes and focal point must remain intact.' );
responsive_assert( ! str_contains( $result, 'data-corsivo-media-marker' ), 'Temporary marker must never leak to output.' );
responsive_assert( $result === corsivo_media_responsive_filter_thumbnail_html( $result, 1, 33 ), 'Filtering twice must be idempotent.' );
responsive_assert( $html === corsivo_media_responsive_filter_thumbnail_html( $html, 2, 33 ), 'Disabled post types must remain untouched.' );
responsive_assert( '<span>No image</span>' === corsivo_media_responsive_filter_thumbnail_html( '<span>No image</span>', 1, 33 ), 'Non-image HTML must remain untouched.' );
$external_picture = '<picture><source srcset="other.jpg"><img src="desktop.jpg"></picture>';
responsive_assert( $external_picture === corsivo_media_responsive_filter_thumbnail_html( $external_picture, 1, 33 ), 'An existing picture must remain untouched.' );
$images = array( 'tablet' => 22 );
$result = corsivo_media_responsive_filter_thumbnail_html( $html, 1, 33 );
responsive_assert( 1 === substr_count( $result, '<source ' ) && str_contains( $result, '(max-width: 1023px)' ), 'Missing mobile must naturally inherit tablet until its viewport maximum.' );
$images = array( 'mobile' => 33, 'tablet' => 22 );
$result = corsivo_media_responsive_filter_thumbnail_html( $html, 1, 33 );
responsive_assert( 2 === substr_count( $result, '<source ' ) && strpos( $result, '33-400.jpg' ) < strpos( $result, '22-400.jpg' ), 'Explicit mobile equal to desktop must override a different tablet image.' );
$images = array( 'mobile' => 11, 'tablet' => 22 );
$result = corsivo_media_responsive_filter_thumbnail_html( '', 1, 0 );
$fallback_image = new WP_HTML_Tag_Processor( $result );
$fallback_image->next_tag( 'IMG' );
responsive_assert( 'https://example.test/22.jpg' === $fallback_image->get_attribute( 'src' ), 'Missing native image must use the largest configured image as the default.' );
$images = array( 'retired' => 11 );
responsive_assert( '' === corsivo_media_responsive_filter_thumbnail_html( '', 1, 0 ), 'Retired breakpoints must never produce a frontend fallback.' );
$images = array( 'mobile' => 11 );
$raw_text = '<script>var sample = "<img src=pretend.jpg>";</script><img src="desktop.jpg">';
$result = corsivo_media_responsive_filter_thumbnail_html( $raw_text, 1, 33 );
responsive_assert( str_starts_with( $result, '<script>var sample = "<img src=pretend.jpg>";</script><picture ' ), 'Text resembling an IMG inside SCRIPT must remain untouched.' );
$GLOBALS['test_admin'] = true;
responsive_assert( false === corsivo_media_responsive_has_thumbnail( false, 1 ), 'Admin native thumbnail state must remain unchanged.' );
responsive_assert( true === corsivo_media_responsive_has_thumbnail( true, 1 ), 'Admin native thumbnails must remain visible.' );
$GLOBALS['test_admin'] = false;
$images = array( 'mobile' => 11, 'tablet' => 22 );
$GLOBALS['unavailable_images'] = array( 22 );
$unavailable_fallback = new WP_HTML_Tag_Processor( corsivo_media_responsive_filter_thumbnail_html( '', 1, 0 ) );
$unavailable_fallback->next_tag( 'IMG' );
responsive_assert( 'https://example.test/11.jpg' === $unavailable_fallback->get_attribute( 'src' ), 'Missing image files must fall back to the next usable configured image.' );
$GLOBALS['unavailable_images'] = array();
define( 'REST_REQUEST', true );
responsive_assert( false === corsivo_media_responsive_has_thumbnail( false, 1 ), 'REST native thumbnail state must remain unchanged.' );
$settings['responsive_enabled'] = false;
responsive_assert( $html === corsivo_media_responsive_filter_thumbnail_html( $html, 1, 33 ), 'Disabled module must leave native output untouched.' );

if ( in_array( '--fixture-json', $argv, true ) ) {
	$settings['responsive_enabled'] = true;
	$fixtures = array();
	foreach ( array(
		'both' => array( 'mobile' => 11, 'tablet' => 22 ),
		'tablet-only' => array( 'tablet' => 22 ),
		'mobile-only' => array( 'mobile' => 11 ),
		'native-only' => array(),
		'no-native' => array( 'mobile' => 11, 'tablet' => 22 ),
	) as $name => $map ) {
		$images = $map;
		$fixtures[ $name ] = corsivo_media_responsive_filter_thumbnail_html( 'no-native' === $name ? '' : '<img src="https://example.test/33.jpg" width="800" height="600" alt="fixture">', 1, 'no-native' === $name ? 0 : 33, 'large' );
	}
	echo json_encode( $fixtures, JSON_THROW_ON_ERROR );
} else {
	echo 'Corsivo responsive images: ' . $assertions . " assertions passed.\n";
}
