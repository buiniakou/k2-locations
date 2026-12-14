<?php
/**
 * Removes the plugin's single option when the plugin is deleted (not on deactivation).
 *
 * @package K2Locations
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'k2loc_settings' );
