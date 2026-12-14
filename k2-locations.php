<?php
/**
 * Plugin Name:       K2 Locations
 * Description:       One ordered list of office locations per site, shown as a Leaflet map with cards, a list or a compact footer via the [k2_locations] shortcode.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Yahor Buiniakou / K2 Analytics
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       k2-locations
 *
 * @package K2Locations
 */

defined( 'ABSPATH' ) || exit;

define( 'K2LOC_VERSION', '1.0.0' );
define( 'K2LOC_FILE', __FILE__ );
define( 'K2LOC_DIR', plugin_dir_path( __FILE__ ) );
define( 'K2LOC_URL', plugin_dir_url( __FILE__ ) );

require_once K2LOC_DIR . 'includes/class-k2loc-data.php';
require_once K2LOC_DIR . 'includes/class-k2loc-frontend.php';

if ( is_admin() ) {
	require_once K2LOC_DIR . 'includes/class-k2loc-admin.php';
	K2loc_Admin::init();
}

K2loc_Frontend::init();

/*
 * Activation deliberately stores nothing: client data is never auto-populated.
 * Settings are created on first save or import.
 */
