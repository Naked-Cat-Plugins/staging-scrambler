<?php
/**
 * Clear the page cache of the most common caching plugins.
 *
 * A page cache answers before WordPress runs, so a page cached before the login wall was switched
 * on would still be served to visitors. The Cloudflare plugin is left out on purpose: on a copy
 * its credentials are usually the production zone's, and clearing it would clear production.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page cache helper.
 */
class Page_Cache {

	/**
	 * Clear every page cache found.
	 *
	 * @return string[] The caches cleared.
	 */
	public static function purge_all() {
		$purged = array();
		// Plugins that clear their cache on an action of their own: only when something listens to it.
		$actions = array(
			'nginx-helper'     => array( 'rt_nginx_helper_purge_all' ),
			'litespeed'        => array( 'litespeed_purge_all', 'Staging Scrambler' ),
			'breeze'           => array( 'breeze_clear_all_cache' ),
			'hummingbird'      => array( 'wphb_clear_page_cache' ),
			'cache-enabler'    => array( 'cache_enabler_clear_complete_cache' ),
			'wp-fastest-cache' => array( 'wpfc_clear_all_cache' ),
		);
		foreach ( $actions as $cache => $action ) {
			if ( has_action( $action[0] ) ) {
				do_action( ...$action ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
				$purged[] = $cache;
			}
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$purged[] = 'wp-rocket';
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$purged[] = 'w3-total-cache';
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
			$purged[] = 'wp-super-cache';
		}
		if ( function_exists( 'WP_Optimize' ) && method_exists( WP_Optimize(), 'get_page_cache' ) ) {
			WP_Optimize()->get_page_cache()->purge();
			$purged[] = 'wp-optimize';
		}
		if ( function_exists( 'sg_cachepress_purge_everything' ) ) {
			sg_cachepress_purge_everything();
			$purged[] = 'siteground';
		}
		if ( class_exists( 'comet_cache' ) ) {
			\comet_cache::clear();
			$purged[] = 'comet-cache';
		}
		/**
		 * Fires after the page caches were cleared, so other caches can be cleared too.
		 *
		 * @param string[] $purged The caches cleared.
		 */
		do_action( 'nakedcat_staging_scrambler_purge_page_caches', $purged );
		return $purged;
	}
}
