<?php
/**
 * Payments: every online payment gateway is put in test mode, hidden, or left on, one choice per
 * gateway. Offline gateways (bank transfer, cheque, cash on delivery) are left alone.
 *
 * Test mode is only possible for the gateways in data/known-gateways.php: their settings are
 * forced when read and kept when saved, so nothing is written. Any other online gateway is hidden
 * by default.
 *
 * Also stops WooCommerce Subscriptions from charging renewals (its duplicate site mode) and
 * WooCommerce webhooks from being delivered.
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payments tool.
 */
class Payments extends Tool {

	/**
	 * Choices for a gateway.
	 */
	const CHOICES = array( 'test', 'hide', 'on' );

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'payments';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Payments in test mode', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'Puts each online payment gateway in test mode, or hides it when it has no test mode we know of. Bank transfer, cheque and cash on delivery stay available. WooCommerce Subscriptions does not charge renewals and WooCommerce webhooks are not delivered.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function unavailable_reason() {
		return class_exists( 'WooCommerce' ) ? '' : __( 'WooCommerce is not active.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * Gateways that never take money online.
	 *
	 * @return string[]
	 */
	public static function offline_gateways() {
		/**
		 * Filters the IDs of gateways left alone because they take no money online.
		 *
		 * @param string[] $ids Gateway IDs.
		 */
		return (array) apply_filters( 'nakedcat_staging_scrambler_offline_gateways', array( 'bacs', 'cheque', 'cod' ) );
	}

	/**
	 * The gateways that can be put in test mode.
	 *
	 * @return array
	 */
	public static function known_gateways() {
		/**
		 * Filters the gateways that can be put in test mode. See data/known-gateways.php for the format.
		 *
		 * @param array $gateways Known gateways.
		 */
		return (array) apply_filters( 'nakedcat_staging_scrambler_known_gateways', require NAKEDCAT_STAGING_SCRAMBLER_DIR . '/data/known-gateways.php' );
	}

	/**
	 * Whether a gateway ID matches a list of IDs, where a trailing * matches any ending.
	 *
	 * @param string   $gateway_id The gateway ID.
	 * @param string[] $patterns   IDs or patterns.
	 * @return bool
	 */
	public static function id_matches( $gateway_id, $patterns ) {
		foreach ( $patterns as $pattern ) {
			if ( '*' === substr( $pattern, -1 ) ? 0 === strpos( $gateway_id, substr( $pattern, 0, -1 ) ) : $gateway_id === $pattern ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The known gateway entry for a gateway ID.
	 *
	 * @param string $gateway_id The gateway ID.
	 * @return string The key in known_gateways(), or an empty string.
	 */
	public static function known_key( $gateway_id ) {
		foreach ( self::known_gateways() as $key => $known ) {
			if ( self::id_matches( $gateway_id, isset( $known['ids'] ) ? (array) $known['ids'] : array() ) ) {
				return $key;
			}
		}
		return '';
	}

	/**
	 * The enabled online gateways, ID => title.
	 *
	 * @return array
	 */
	public static function online_gateways() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return array();
		}
		$gateways = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
			if ( 'yes' !== $gateway->enabled || in_array( $gateway->id, self::offline_gateways(), true ) ) {
				continue;
			}
			$title                    = $gateway->get_method_title() ? $gateway->get_method_title() : $gateway->get_title();
			$gateways[ $gateway->id ] = wp_strip_all_tags( (string) $title );
		}
		return $gateways;
	}

	/**
	 * The default choice for a gateway.
	 *
	 * @param string $gateway_id The gateway ID.
	 * @return string
	 */
	public static function default_choice( $gateway_id ) {
		return '' !== self::known_key( $gateway_id ) ? 'test' : 'hide';
	}

	/**
	 * The choice for a gateway: saved, or the default.
	 *
	 * @param string $gateway_id The gateway ID.
	 * @param array  $choices    Saved choices.
	 * @return string
	 */
	public static function choice( $gateway_id, $choices ) {
		$choice = isset( $choices[ $gateway_id ] ) ? $choices[ $gateway_id ] : self::default_choice( $gateway_id );
		if ( 'test' === $choice && '' === self::known_key( $gateway_id ) ) {
			$choice = 'hide';
		}
		return in_array( $choice, self::CHOICES, true ) ? $choice : self::default_choice( $gateway_id );
	}

	/**
	 * {@inheritDoc}
	 */
	public function guard() {
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filter_available_gateways' ), PHP_INT_MAX );
		add_filter( 'woocommerce_subscriptions_is_duplicate_site', '__return_true', PHP_INT_MAX );
		add_filter( 'woocommerce_webhook_should_deliver', '__return_false', PHP_INT_MAX );
		$this->force_test_mode();
	}

	/**
	 * Remove hidden gateways from checkout, classic and blocks.
	 *
	 * @param array $gateways Available gateways.
	 * @return array
	 */
	public function filter_available_gateways( $gateways ) {
		if ( ! is_array( $gateways ) ) {
			return $gateways;
		}
		$choices = $this->saved_choices();
		foreach ( array_keys( $gateways ) as $gateway_id ) {
			if ( in_array( $gateway_id, self::offline_gateways(), true ) ) {
				continue;
			}
			if ( 'hide' === self::choice( $gateway_id, $choices ) ) {
				unset( $gateways[ $gateway_id ] );
			}
		}
		return $gateways;
	}

	/**
	 * The saved choices.
	 *
	 * @return array
	 */
	protected function saved_choices() {
		$settings = $this->settings();
		return isset( $settings['gateways'] ) && is_array( $settings['gateways'] ) ? $settings['gateways'] : array();
	}

	/**
	 * Force the test mode settings of the known gateways that are set to test.
	 *
	 * Gateways are not loaded yet when this runs, so the choice is checked against each entry's IDs:
	 * an entry is forced unless every gateway it covers that has a saved choice is set to something
	 * else.
	 */
	protected function force_test_mode() {
		$choices = $this->saved_choices();
		foreach ( self::known_gateways() as $known ) {
			$ids      = isset( $known['ids'] ) ? (array) $known['ids'] : array();
			$matching = array_filter(
				$choices,
				function ( $gateway_id ) use ( $ids ) {
					return self::id_matches( $gateway_id, $ids );
				},
				ARRAY_FILTER_USE_KEY
			);
			if ( $matching && ! in_array( 'test', $matching, true ) ) {
				continue;
			}
			foreach ( (array) $known['options'] as $option => $forced ) {
				add_filter(
					'option_' . $option,
					function ( $value ) use ( $forced ) {
						return self::apply_forced( $value, $forced );
					},
					PHP_INT_MAX
				);
				add_filter(
					'default_option_' . $option,
					function ( $value ) use ( $forced ) {
						return self::apply_forced( $value, $forced );
					},
					PHP_INT_MAX
				);
				add_filter(
					'pre_update_option_' . $option,
					function ( $value, $old_value ) use ( $forced ) {
						return self::keep_stored( $value, $old_value, $forced );
					},
					PHP_INT_MAX,
					2
				);
			}
		}
	}

	/**
	 * Apply forced values to an option as read.
	 *
	 * @param mixed $value  The option.
	 * @param array $forced Setting key => value; an empty key replaces the whole option.
	 * @return mixed
	 */
	public static function apply_forced( $value, $forced ) {
		foreach ( $forced as $key => $forced_value ) {
			if ( '' === $key ) {
				return $forced_value;
			}
			if ( ! is_array( $value ) ) {
				$value = array();
			}
			$value[ $key ] = $forced_value;
		}
		return $value;
	}

	/**
	 * When an option is saved, keep the stored values of the forced settings, so the forced ones
	 * never reach the database. pre_update_option receives the old value as read, with the forced
	 * values in it, so the stored one is read from the database.
	 *
	 * @param mixed $value     The new value.
	 * @param mixed $old_value The old value, as read.
	 * @param array $forced    Setting key => value.
	 * @return mixed
	 */
	public static function keep_stored( $value, $old_value, $forced ) {
		$option = substr( current_filter(), strlen( 'pre_update_option_' ) );
		$stored = self::stored_option( $option );
		foreach ( array_keys( $forced ) as $key ) {
			if ( '' === $key ) {
				// Not stored: answering with the old value, as read, makes update_option() write nothing.
				return $stored['exists'] ? $stored['value'] : $old_value;
			}
			if ( ! is_array( $value ) ) {
				continue;
			}
			if ( is_array( $stored['value'] ) && array_key_exists( $key, $stored['value'] ) ) {
				$value[ $key ] = $stored['value'][ $key ];
			} else {
				unset( $value[ $key ] );
			}
		}
		return $value;
	}

	/**
	 * An option as stored in the database, without filters.
	 *
	 * @param string $option The option name.
	 * @return array{exists:bool,value:mixed}
	 */
	public static function stored_option( $option ) {
		global $wpdb;
		$row = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array(
			'exists' => null !== $row,
			'value'  => null === $row ? false : maybe_unserialize( $row ),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $input The tool's part of the posted form.
	 */
	public function options_from_form( $input ) {
		$choices = array();
		if ( isset( $input['gateways'] ) && is_array( $input['gateways'] ) ) {
			foreach ( $input['gateways'] as $gateway_id => $choice ) {
				$gateway_id = sanitize_key( $gateway_id );
				$choice     = sanitize_key( $choice );
				if ( in_array( $choice, self::CHOICES, true ) ) {
					$choices[ $gateway_id ] = $choice;
				}
			}
		}
		return array( 'gateways' => $choices );
	}

	/**
	 * {@inheritDoc}
	 *
	 * --gateways=<id or known key>:<test|hide|on>,... Gateways not named keep their saved choice or
	 * the default.
	 *
	 * @param array $assoc_args The associative arguments.
	 */
	public function options_from_cli( $assoc_args ) {
		$choices = $this->saved_choices();
		if ( empty( $assoc_args['gateways'] ) ) {
			return array( 'gateways' => $choices );
		}
		$known = self::known_gateways();
		foreach ( explode( ',', (string) $assoc_args['gateways'] ) as $pair ) {
			$parts = array_map( 'trim', explode( ':', $pair ) );
			if ( count( $parts ) !== 2 || ! in_array( $parts[1], self::CHOICES, true ) ) {
				/* translators: %s: the value given */
				return new \WP_Error( 'invalid_gateways', sprintf( __( 'Invalid --gateways value "%s": use <gateway ID>:<test|hide|on>.', 'nakedcat-staging-scrambler' ), $pair ) );
			}
			list( $id, $choice ) = $parts;
			if ( 'test' === $choice && '' === self::known_key( $id ) && ! isset( $known[ $id ] ) ) {
				/* translators: %s: gateway ID */
				return new \WP_Error( 'no_test_mode', sprintf( __( 'Gateway "%s" has no test mode this plugin knows of: use hide or on.', 'nakedcat-staging-scrambler' ), $id ) );
			}
			if ( isset( $known[ $id ] ) ) {
				// A known key: every enabled gateway it covers.
				foreach ( array_keys( self::online_gateways() ) as $gateway_id ) {
					if ( self::id_matches( $gateway_id, (array) $known[ $id ]['ids'] ) ) {
						$choices[ $gateway_id ] = $choice;
					}
				}
			} else {
				$choices[ sanitize_key( $id ) ] = $choice;
			}
		}
		return array( 'gateways' => $choices );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_options() {
		$gateways = self::online_gateways();
		if ( ! $gateways ) {
			echo '<p>' . esc_html__( 'No online payment gateway is enabled.', 'nakedcat-staging-scrambler' ) . '</p>';
			return;
		}
		$choices = $this->saved_choices();
		$labels  = array(
			'test' => __( 'Test mode', 'nakedcat-staging-scrambler' ),
			'hide' => __( 'Hide', 'nakedcat-staging-scrambler' ),
			'on'   => __( 'Leave on', 'nakedcat-staging-scrambler' ),
		);
		echo '<table class="widefat striped nakedcat-staging-scrambler-gateways"><tbody>';
		foreach ( $gateways as $gateway_id => $title ) {
			$current = self::choice( $gateway_id, $choices );
			echo '<tr><td>' . esc_html( $title ) . ' <code>' . esc_html( $gateway_id ) . '</code></td><td>';
			foreach ( $labels as $choice => $label ) {
				if ( 'test' === $choice && '' === self::known_key( $gateway_id ) ) {
					continue;
				}
				printf(
					'<label style="margin-right:1em"><input type="radio" name="%1$s[%2$s]" value="%3$s" %4$s> %5$s</label>',
					esc_attr( $this->field_name( 'gateways' ) ),
					esc_attr( $gateway_id ),
					esc_attr( $choice ),
					checked( $current, $choice, false ),
					esc_html( $label )
				);
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $options The options.
	 */
	public function dry_run( $options ) {
		$choices = isset( $options['gateways'] ) ? (array) $options['gateways'] : array();
		$lines   = array();
		$words   = array(
			'test' => __( 'test mode', 'nakedcat-staging-scrambler' ),
			'hide' => __( 'hidden', 'nakedcat-staging-scrambler' ),
			'on'   => __( 'left on', 'nakedcat-staging-scrambler' ),
		);
		foreach ( self::online_gateways() as $gateway_id => $title ) {
			/* translators: 1: gateway name, 2: gateway ID, 3: what happens to it */
			$lines[] = sprintf( __( '%1$s (%2$s): %3$s', 'nakedcat-staging-scrambler' ), $title, $gateway_id, $words[ self::choice( $gateway_id, $choices ) ] );
		}
		if ( ! $lines ) {
			$lines[] = __( 'No online payment gateway is enabled.', 'nakedcat-staging-scrambler' );
		}
		$lines[] = __( 'WooCommerce Subscriptions renewals are not charged and WooCommerce webhooks are not delivered.', 'nakedcat-staging-scrambler' );
		return $lines;
	}
}
