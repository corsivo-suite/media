<?php

define( 'ABSPATH', __DIR__ . '/' );

$identity_hooks = array();
$identity_activations = array();
$identity_assertions = 0;

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['identity_hooks'][] = array( 'action', $hook, $callback, $priority, $accepted_args );
}

function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['identity_hooks'][] = array( 'filter', $hook, $callback, $priority, $accepted_args );
}

function plugin_dir_path( $file ) {
	return str_replace( '\\', '/', dirname( $file ) ) . '/';
}

function plugin_dir_url( $file ) {
	return 'https://example.test/wp-content/plugins/' . basename( dirname( $file ) ) . '/';
}

function plugin_basename( $file ) {
	return basename( dirname( $file ) ) . '/' . basename( $file );
}

function register_activation_hook( $file, $callback ) {
	$GLOBALS['identity_activations'][] = array( plugin_basename( $file ), $callback );
}

function absint( $value ) {
	return abs( (int) $value );
}

function identity_assert( $condition, $message ) {
	++$GLOBALS['identity_assertions'];
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$plugin_file = dirname( __DIR__ ) . '/corsivo-media.php';
$source = file_get_contents( $plugin_file );

foreach ( array(
	'Plugin Name' => 'Corsivo Media',
	'Version' => '1.5.1',
	'Text Domain' => 'corsivo-media',
	'Update URI' => 'https://www.corsivo.dev/plugins/corsivo-media',
) as $header => $expected ) {
	preg_match( '/^\s*\*\s*' . preg_quote( $header, '/' ) . ':\s*(.+)$/m', $source, $match );
	identity_assert( trim( $match[1] ?? '' ) === $expected, 'The published plugin header is incorrect: ' . $header );
}

set_error_handler( static function ( $severity, $message, $file, $line ) {
	throw new ErrorException( $message, 0, $severity, $file, $line );
} );

try {
	require $plugin_file;

	identity_assert( CORSIVO_MEDIA_VERSION === '1.5.1', 'The bootstrap version differs from the release header.' );
	identity_assert( realpath( CORSIVO_MEDIA_FILE ) === realpath( $plugin_file ), 'The bootstrap identifies another main file.' );
	identity_assert( CORSIVO_MEDIA_PATH === plugin_dir_path( $plugin_file ), 'Plugin resources resolve outside Corsivo Media.' );
	identity_assert( CORSIVO_MEDIA_URL === 'https://example.test/wp-content/plugins/corsivo-media/', 'Plugin URLs retain the previous directory.' );
	identity_assert( plugin_basename( CORSIVO_MEDIA_FILE ) === 'corsivo-media/corsivo-media.php', 'The plugin basename is not canonical.' );

	foreach ( array( 'VERSION', 'FILE', 'PATH', 'URL' ) as $suffix ) {
		$legacy = 'CORSIVO_FOCAL_POINT_' . $suffix;
		identity_assert( defined( $legacy ) && constant( $legacy ) === constant( 'CORSIVO_MEDIA_' . $suffix ), 'A legacy bootstrap alias no longer resolves: ' . $legacy );
	}

	foreach ( array(
		'CORSIVO_FOCAL_POINT_META_X' => '_corsivo_focal_point_x',
		'CORSIVO_FOCAL_POINT_META_Y' => '_corsivo_focal_point_y',
		'CORSIVO_FOCAL_POINT_META_ATTACHMENT' => '_corsivo_focal_point_attachment_id',
		'CORSIVO_FOCAL_POINT_SETTINGS_OPTION' => 'corsivo_focal_point_settings',
		'CORSIVO_FOCAL_POINT_REVISION_MARKER' => '_corsivo_focal_point_revision_version',
		'CORSIVO_FOCAL_POINT_REVISION_SCHEMA_VERSION' => '1',
	) as $constant => $expected ) {
		identity_assert( defined( $constant ) && constant( $constant ) === $expected, 'Renaming the plugin changed its persisted data contract: ' . $constant );
	}

	$config = corsivo_focal_point_editor_config();
	identity_assert( array( $config['metaX'], $config['metaY'], $config['metaAttachment'] ) === array( '_corsivo_focal_point_x', '_corsivo_focal_point_y', '_corsivo_focal_point_attachment_id' ), 'The editor no longer reads previously saved focal points.' );
	identity_assert( count( $identity_activations ) === 1 && $identity_activations[0][0] === 'corsivo-media/corsivo-media.php' && is_callable( $identity_activations[0][1] ), 'Activation is not registered on the canonical main file.' );

	$hooks_after_boot = $identity_hooks;
	$activations_after_boot = $identity_activations;
	require $plugin_file;
	identity_assert( $identity_hooks === $hooks_after_boot && $identity_activations === $activations_after_boot, 'Loading the bootstrap twice registers duplicate plugin callbacks.' );
} finally {
	restore_error_handler();
}

echo 'Corsivo Media identity: ' . $identity_assertions . " assertions passed.\n";
