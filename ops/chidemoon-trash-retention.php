<?php
/**
 * Plugin Name: Chidemoon Trash Retention
 * Description: Keep WordPress Trash entries until manually deleted.
 */
defined( 'ABSPATH' ) || exit;
remove_action( 'wp_scheduled_delete', 'wp_scheduled_delete' );