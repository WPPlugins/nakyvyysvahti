<?php
/**
 * Removes the plugin's settings when the plugin is deleted.
 *
 * @package Nakyvyysvahti
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'nakyvyysvahti_asetukset' );

// The robots.txt file on the server gets back the content it had before the plugin changed it.
$nakyvyysvahti_korjaukset = get_option( 'nakyvyysvahti_korjaukset', array() );
if ( is_array( $nakyvyysvahti_korjaukset ) && isset( $nakyvyysvahti_korjaukset['robots_varmuus'] ) && is_string( $nakyvyysvahti_korjaukset['robots_varmuus'] ) && wp_is_writable( ABSPATH . 'robots.txt' ) ) {
	file_put_contents( ABSPATH . 'robots.txt', $nakyvyysvahti_korjaukset['robots_varmuus'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- restores the owner's own file.
}
delete_option( 'nakyvyysvahti_korjaukset' );
