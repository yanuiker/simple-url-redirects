<?php
/**
 * Remove stored redirects when the plugin is deleted.
 *
 * @package Simple_URL_Redirects
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'sur_redirects' );
