<?php
/**
 * Payments: test mode, hidden gateways, Subscriptions and webhooks.
 *
 * Uses a made-up known gateway with an option of its own, so no real gateway setting is touched.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Settings;
use NakedCatPlugins\Staging_Scrambler\Tools\Payments;

/**
 * Payments tests.
 */
class PaymentsTest extends Staging_Scrambler_TestCase {

	/**
	 * Option of the made-up gateway.
	 */
	const OPTION = 'nakedcat_staging_scrambler_test_gateway_settings';

	/**
	 * Option of a made-up gateway that keeps its mode in an option of its own.
	 */
	const FLAG_OPTION = 'nakedcat_staging_scrambler_test_flag';

	/**
	 * Add the made-up known gateways.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->add_test_filter(
			'nakedcat_staging_scrambler_known_gateways',
			function ( $known ) {
				$known['nss_test'] = array(
					'label'   => 'Test gateway',
					'ids'     => array( 'nss_test', 'nss_test_*' ),
					'options' => array( self::OPTION => array( 'testmode' => 'yes' ) ),
				);
				$known['nss_flag'] = array(
					'label'   => 'Flag gateway',
					'ids'     => array( 'nss_flag' ),
					'options' => array( self::FLAG_OPTION => array( '' => 'yes' ) ),
				);
				return $known;
			}
		);
	}

	/**
	 * Gateway IDs match exactly or by a trailing *.
	 */
	public function test_id_matches() {
		$this->assertTrue( Payments::id_matches( 'nss_test', array( 'nss_test' ) ) );
		$this->assertTrue( Payments::id_matches( 'nss_test_card', array( 'nss_test_*' ) ) );
		$this->assertFalse( Payments::id_matches( 'nss_testing', array( 'nss_test' ) ) );
		$this->assertSame( 'nss_test', Payments::known_key( 'nss_test_card' ) );
		$this->assertSame( '', Payments::known_key( 'unknown_gateway' ) );
	}

	/**
	 * Known gateways default to test mode, others to hidden; test mode cannot be chosen for an
	 * unknown one.
	 */
	public function test_choices() {
		$this->assertSame( 'test', Payments::choice( 'nss_test', array() ) );
		$this->assertSame( 'hide', Payments::choice( 'unknown_gateway', array() ) );
		$this->assertSame( 'on', Payments::choice( 'unknown_gateway', array( 'unknown_gateway' => 'on' ) ) );
		$this->assertSame( 'hide', Payments::choice( 'unknown_gateway', array( 'unknown_gateway' => 'test' ) ) );
		$this->assertSame( 'hide', Payments::choice( 'nss_test', array( 'nss_test' => 'hide' ) ) );
	}

	/**
	 * Test mode is forced when read, and never saved.
	 */
	public function test_test_mode_forced_not_saved() {
		$this->set_option(
			self::OPTION,
			array(
				'testmode' => 'no',
				'title'    => 'Card',
			)
		);
		$this->tool( 'payments' )->guard();
		$this->assertSame( 'yes', get_option( self::OPTION )['testmode'] );

		// The shop owner saves the gateway's settings on the copy.
		update_option(
			self::OPTION,
			array(
				'testmode' => 'yes',
				'title'    => 'Card payment',
			)
		);
		$stored = Payments::stored_option( self::OPTION );
		$this->assertSame( 'no', $stored['value']['testmode'], 'The stored value is kept' );
		$this->assertSame( 'Card payment', $stored['value']['title'], 'Other settings are saved' );
	}

	/**
	 * An option that is itself the flag is forced too, also when it was never saved, and saving it
	 * writes nothing.
	 */
	public function test_flag_option_forced() {
		delete_option( self::FLAG_OPTION );
		$this->on_teardown(
			function () {
				delete_option( self::FLAG_OPTION );
			}
		);
		$this->tool( 'payments' )->guard();
		$this->assertSame( 'yes', get_option( self::FLAG_OPTION ) );
		update_option( self::FLAG_OPTION, 'no' );
		$this->assertFalse( Payments::stored_option( self::FLAG_OPTION )['exists'] );
	}

	/**
	 * A known gateway set to hide or leave on is not forced into test mode.
	 */
	public function test_not_forced_when_not_chosen() {
		$this->set_option( self::OPTION, array( 'testmode' => 'no' ) );
		Settings::set_tool( 'payments', array( 'gateways' => array( 'nss_test' => 'on' ) ) );
		$this->tool( 'payments' )->guard();
		$this->assertSame( 'no', get_option( self::OPTION )['testmode'] );
	}

	/**
	 * Hidden gateways are removed from checkout; offline ones and those left on stay.
	 */
	public function test_available_gateways() {
		Settings::set_tool( 'payments', array( 'gateways' => array( 'kept_gateway' => 'on' ) ) );
		$tool     = $this->tool( 'payments' );
		$gateways = array(
			'bacs'            => 1,
			'cheque'          => 1,
			'cod'             => 1,
			'nss_test'        => 1,
			'unknown_gateway' => 1,
			'kept_gateway'    => 1,
		);
		$this->assertSame( array( 'bacs', 'cheque', 'cod', 'nss_test', 'kept_gateway' ), array_keys( $tool->filter_available_gateways( $gateways ) ) );
	}

	/**
	 * Subscriptions renewals and webhooks are stopped.
	 */
	public function test_subscriptions_and_webhooks() {
		$this->tool( 'payments' )->guard();
		$this->assertTrue( apply_filters( 'woocommerce_subscriptions_is_duplicate_site', false ) );
		$this->assertFalse( apply_filters( 'woocommerce_webhook_should_deliver', true, null, array() ) );
	}

	/**
	 * WP-CLI choices are checked.
	 */
	public function test_cli_options() {
		$tool = $this->tool( 'payments' );
		$this->assertSame( array( 'gateways' => array( 'my_gateway' => 'hide' ) ), $tool->options_from_cli( array( 'gateways' => 'my_gateway:hide' ) ) );
		$this->assertInstanceOf( WP_Error::class, $tool->options_from_cli( array( 'gateways' => 'my_gateway' ) ) );
		$this->assertInstanceOf( WP_Error::class, $tool->options_from_cli( array( 'gateways' => 'my_gateway:off' ) ) );
		$this->assertInstanceOf( WP_Error::class, $tool->options_from_cli( array( 'gateways' => 'my_gateway:test' ) ), 'No test mode for an unknown gateway' );
		$this->assertSame( array( 'gateways' => array( 'nss_test_card' => 'test' ) ), $tool->options_from_cli( array( 'gateways' => 'nss_test_card:test' ) ) );
	}

	/**
	 * Form choices are sanitized.
	 */
	public function test_form_options() {
		$options = $this->tool( 'payments' )->options_from_form(
			array(
				'gateways' => array(
					'stripe'  => 'test',
					'other'   => 'hide',
					'invalid' => 'whatever',
				),
			)
		);
		$this->assertSame(
			array(
				'stripe' => 'test',
				'other'  => 'hide',
			),
			$options['gateways']
		);
	}
}
