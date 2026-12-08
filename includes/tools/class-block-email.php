<?php
/**
 * Block email: wp_mail() sends nothing and logs what it would have sent.
 *
 * Three layers, because other code can change the answer of a filter or replace wp_mail():
 * pre_wp_mail at the lowest and highest priority, and phpmailer_init, which empties the recipients
 * and stops the send if a message still got that far. Plugins that send through their own system
 * (newsletters) are handled by the deactivate-plugins tool.
 */

namespace NakedCatPlugins\Staging_Scrambler\Tools;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block email tool.
 */
class Block_Email extends Tool {

	/**
	 * Option with the log of blocked messages, not autoloaded.
	 */
	const LOG_OPTION = 'nakedcat_staging_scrambler_mail_log';

	/**
	 * How many messages the log keeps.
	 */
	const LOG_SIZE = 100;

	/**
	 * {@inheritDoc}
	 */
	public function id() {
		return 'block-email';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label() {
		return __( 'Block email', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'WordPress sends no email: every message is logged instead, with its recipients and subject.', 'nakedcat-staging-scrambler' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function guard() {
		add_filter( 'pre_wp_mail', array( $this, 'short_circuit' ), PHP_INT_MIN, 2 );
		add_filter( 'pre_wp_mail', array( $this, 'short_circuit_and_log' ), PHP_INT_MAX, 2 );
		add_action( 'phpmailer_init', array( $this, 'stop_phpmailer' ), PHP_INT_MAX );
	}

	/**
	 * First answer to pre_wp_mail: the message is not sent.
	 *
	 * @param null|bool $pre  The answer so far.
	 * @param array     $atts The message.
	 * @return bool
	 */
	public function short_circuit( $pre, $atts ) {
		unset( $pre, $atts );
		return true;
	}

	/**
	 * Last answer to pre_wp_mail: whatever ran in between, the message is not sent, and it is logged.
	 *
	 * @param null|bool $pre  The answer so far.
	 * @param array     $atts The message.
	 * @return bool
	 */
	public function short_circuit_and_log( $pre, $atts ) {
		unset( $pre );
		$this->log( $atts, 'wp_mail' );
		return true;
	}

	/**
	 * Safety net, for a wp_mail() replaced by another plugin that still uses PHPMailer: empty the
	 * recipients, so PHPMailer refuses to send ("at least one recipient") inside wp_mail()'s own
	 * try block. Throwing here would be a fatal error: this action runs outside that block.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer The mailer.
	 */
	public function stop_phpmailer( $phpmailer ) {
		$this->log(
			array(
				'to'      => array_keys( (array) $phpmailer->getAllRecipientAddresses() ),
				'subject' => $phpmailer->Subject, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			),
			'phpmailer'
		);
		$phpmailer->clearAllRecipients();
		$phpmailer->clearReplyTos();
	}

	/**
	 * Add a message to the log.
	 *
	 * @param array  $atts  The message: to, subject.
	 * @param string $layer Which layer stopped it.
	 */
	protected function log( $atts, $layer ) {
		$to = isset( $atts['to'] ) ? $atts['to'] : array();
		if ( is_string( $to ) ) {
			$to = explode( ',', $to );
		}
		$log = self::get_log();
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'to'      => implode( ', ', array_map( 'trim', array_map( 'strval', (array) $to ) ) ),
				'subject' => isset( $atts['subject'] ) ? wp_strip_all_tags( (string) $atts['subject'] ) : '',
				'layer'   => $layer,
			)
		);
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::LOG_SIZE ), false );
	}

	/**
	 * The log, newest first.
	 *
	 * @return array
	 */
	public static function get_log() {
		$log = get_option( self::LOG_OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * The file that defines wp_mail(), when another plugin replaced it.
	 *
	 * @return string The file, relative to the content folder, or an empty string.
	 */
	public static function wp_mail_replaced_by() {
		if ( ! function_exists( 'wp_mail' ) ) {
			return '';
		}
		try {
			$file = wp_normalize_path( (string) ( new \ReflectionFunction( 'wp_mail' ) )->getFileName() );
		} catch ( \ReflectionException $e ) {
			return '';
		}
		if ( wp_normalize_path( ABSPATH . WPINC . '/pluggable.php' ) === $file ) {
			return '';
		}
		return str_replace( wp_normalize_path( WP_CONTENT_DIR ) . '/', '', $file );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $options The options.
	 */
	public function dry_run( $options ) {
		$lines    = array( __( 'wp_mail() will send nothing and log every message.', 'nakedcat-staging-scrambler' ) );
		$replaced = self::wp_mail_replaced_by();
		if ( '' !== $replaced ) {
			/* translators: %s: file */
			$lines[] = sprintf( __( 'Warning: wp_mail() is replaced by %s. Messages it sends through PHPMailer are stopped, but anything it sends another way is not.', 'nakedcat-staging-scrambler' ), $replaced );
		}
		return $lines;
	}

	/**
	 * {@inheritDoc}
	 */
	public function status() {
		if ( ! $this->is_enabled() ) {
			return parent::status();
		}
		/* translators: %d: number of messages */
		return sprintf( _n( 'on, %d message logged', 'on, %d messages logged', count( self::get_log() ), 'nakedcat-staging-scrambler' ), count( self::get_log() ) );
	}
}
