<?php
/**
 * Block email.
 *
 * @package NakedCatPlugins\Staging_Scrambler
 */

use NakedCatPlugins\Staging_Scrambler\Tools\Block_Email;

/**
 * Block email tests.
 */
class BlockEmailTest extends Staging_Scrambler_TestCase {

	/**
	 * Messages are not sent, and are logged.
	 */
	public function test_wp_mail_blocked_and_logged() {
		$tool = $this->tool( 'block-email' );
		$tool->guard();
		$sent = false;
		$this->add_test_filter(
			'phpmailer_init',
			function () use ( &$sent ) {
				$sent = true;
			},
			1
		);
		$this->assertTrue( wp_mail( 'someone@example.com', 'Order received', 'Body' ) );
		$this->assertFalse( $sent, 'PHPMailer was never reached' );
		$log = Block_Email::get_log();
		$this->assertSame( 'someone@example.com', $log[0]['to'] );
		$this->assertSame( 'Order received', $log[0]['subject'] );
	}

	/**
	 * Another filter that lets the message through in between does not win.
	 */
	public function test_last_answer_wins() {
		$this->tool( 'block-email' )->guard();
		$this->add_test_filter(
			'pre_wp_mail',
			function () {
				return null;
			}
		);
		$this->assertTrue( apply_filters( 'pre_wp_mail', null, array( 'to' => 'a@example.com' ) ) );
	}

	/**
	 * The PHPMailer safety net leaves no recipient.
	 */
	public function test_phpmailer_safety_net() {
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		$mailer = new PHPMailer\PHPMailer\PHPMailer( true );
		$mailer->addAddress( 'a@example.com' );
		$mailer->addCC( 'b@example.com' );
		$mailer->addBCC( 'c@example.com' );
		$mailer->Subject = 'Hello'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		( new Block_Email() )->stop_phpmailer( $mailer );
		$this->assertSame( array(), $mailer->getAllRecipientAddresses() );
		$this->assertSame( 'phpmailer', Block_Email::get_log()[0]['layer'] );
	}

	/**
	 * The log keeps the last 100 messages.
	 */
	public function test_log_size() {
		$this->tool( 'block-email' )->guard();
		for ( $i = 0; $i < Block_Email::LOG_SIZE + 5; $i++ ) {
			wp_mail( 'a@example.com', 'Message ' . $i, 'Body' );
		}
		$log = Block_Email::get_log();
		$this->assertCount( Block_Email::LOG_SIZE, $log );
		$this->assertSame( 'Message ' . ( Block_Email::LOG_SIZE + 4 ), $log[0]['subject'] );
	}

	/**
	 * Core's wp_mail() is not reported as replaced.
	 */
	public function test_wp_mail_not_replaced() {
		$this->assertSame( '', Block_Email::wp_mail_replaced_by() );
	}
}
