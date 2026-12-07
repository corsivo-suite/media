<?php
/**
 * Plugin Name: Corsivo Media
 * Description: Immagini in evidenza per breakpoint, punto focale e ottimizzazione dei nuovi caricamenti: qualità, dimensioni e WebP.
 * Version: 1.5.1
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * Author: Salvatore Corsi
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: corsivo-media
 * Update URI: https://www.corsivo.dev/plugins/corsivo-media
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'CORSIVO_MEDIA_VERSION' ) || defined( 'CORSIVO_FOCAL_POINT_VERSION' ) ) {
	return;
}

define( 'CORSIVO_MEDIA_VERSION', '1.5.1' );
define( 'CORSIVO_MEDIA_FILE', __FILE__ );
define( 'CORSIVO_MEDIA_PATH', plugin_dir_path( __FILE__ ) );
define( 'CORSIVO_MEDIA_URL', plugin_dir_url( __FILE__ ) );

define( 'CORSIVO_FOCAL_POINT_VERSION', CORSIVO_MEDIA_VERSION );
define( 'CORSIVO_FOCAL_POINT_FILE', CORSIVO_MEDIA_FILE );
define( 'CORSIVO_FOCAL_POINT_PATH', CORSIVO_MEDIA_PATH );
define( 'CORSIVO_FOCAL_POINT_URL', CORSIVO_MEDIA_URL );
define( 'CORSIVO_MEDIA_RESPONSIVE_META', '_corsivo_media_featured_images' );

define( 'CORSIVO_FOCAL_POINT_META_X', '_corsivo_focal_point_x' );
define( 'CORSIVO_FOCAL_POINT_META_Y', '_corsivo_focal_point_y' );
define( 'CORSIVO_FOCAL_POINT_META_ATTACHMENT', '_corsivo_focal_point_attachment_id' );
define( 'CORSIVO_FOCAL_POINT_SETTINGS_OPTION', 'corsivo_focal_point_settings' );
define( 'CORSIVO_FOCAL_POINT_REVISION_MARKER', '_corsivo_focal_point_revision_version' );
define( 'CORSIVO_FOCAL_POINT_REVISION_SCHEMA_VERSION', '1' );

require_once CORSIVO_MEDIA_PATH . 'includes/settings.php';
require_once CORSIVO_MEDIA_PATH . 'includes/media-processing.php';
require_once CORSIVO_MEDIA_PATH . 'includes/data.php';
require_once CORSIVO_MEDIA_PATH . 'includes/editor.php';
require_once CORSIVO_MEDIA_PATH . 'includes/frontend.php';
require_once CORSIVO_MEDIA_PATH . 'includes/responsive-images.php';
require_once CORSIVO_MEDIA_PATH . 'includes/responsive-editor.php';
require_once CORSIVO_MEDIA_PATH . 'includes/integrations.php';

register_activation_hook( CORSIVO_MEDIA_FILE, 'corsivo_focal_point_activate' );
