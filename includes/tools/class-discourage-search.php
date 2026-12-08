<?php
/**
 * Discourage search engines: the "Search engine visibility" setting reads as on while the tool is
 * on, without being saved, so WordPress adds noindex and a robots.txt that disallows everything.
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Discourage search engines tool.
 */
class Discourage_Search extends Tool {

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'discourage-search';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Discourage search engines', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Asks search engines not to index the copy (noindex on every page, and robots.txt disallows everything), without changing the saved setting.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function guard() {
		add_filter( 'pre_option_blog_public', array( $this, 'not_public' ), PHP_INT_MAX );
		add_filter( 'wp_robots', 'wp_robots_no_robots', PHP_INT_MAX );
		add_action( 'send_headers', array( $this, 'header' ) );
	}

	/**
	 * The site is not public.
	 *
	 * @return string
	 */
	public function not_public() {
		return '0';
	}

	/**
	 * X-Robots-Tag on every response WordPress sends, files and feeds included.
	 */
	public function header() {
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $options The options.
	 */
	public function dry_run( $options ) {
		return array( __( 'Search engines are asked not to index the copy.', 'nakedcat-staging-scrambler' ) );
	}
}
