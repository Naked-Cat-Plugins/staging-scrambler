<?php
/**
 * What a scramble step needs from the job it runs in.
 */

namespace NakedCatPlugins\Staging_Scrambler;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Context.
 */
class Context {

	/**
	 * The hasher, with the run key.
	 *
	 * @var Hasher
	 */
	public $hasher;

	/**
	 * Options of the tool that runs the step.
	 *
	 * @var array
	 */
	public $options = array();

	/**
	 * The tool IDs of the job.
	 *
	 * @var string[]
	 */
	public $tools = array();

	/**
	 * Staff user IDs, as keys.
	 *
	 * @var array
	 */
	public $staff_ids = array();

	/**
	 * Staff emails, normalized, as keys.
	 *
	 * @var array
	 */
	public $staff_emails = array();

	/**
	 * The one password hash every scrambled account gets: nobody knows its password.
	 *
	 * @var string
	 */
	public $password_hash = '';

	/**
	 * Rows per batch.
	 *
	 * @var int
	 */
	public $batch_size = 100;

	/**
	 * Original email hashes collected in this batch, written by the job.
	 *
	 * @var string[]
	 */
	public $originals = array();

	/**
	 * Constructor.
	 *
	 * @param Hasher $hasher The hasher.
	 * @param array  $staff  Staff::snapshot().
	 */
	public function __construct( Hasher $hasher, $staff ) {
		$this->hasher       = $hasher;
		$this->staff_ids    = array_fill_keys( array_map( 'intval', $staff['ids'] ), true );
		$this->staff_emails = array_fill_keys( $staff['emails'], true );
	}

	/**
	 * Whether a user ID is staff.
	 *
	 * @param int $user_id The user ID.
	 * @return bool
	 */
	public function is_staff_id( $user_id ) {
		return (int) $user_id > 0 && isset( $this->staff_ids[ (int) $user_id ] );
	}

	/**
	 * Whether an email belongs to staff.
	 *
	 * @param string $email The email.
	 * @return bool
	 */
	public function is_staff_email( $email ) {
		$email = Hasher::normalize_email( $email );
		return '' !== $email && isset( $this->staff_emails[ $email ] );
	}

	/**
	 * Fake email for an original one, remembering the original's hash for the report.
	 *
	 * @param string $email The original.
	 * @return string
	 */
	public function email( $email ) {
		$email = (string) $email;
		if ( '' !== trim( $email ) && ! Hasher::is_fake_email( $email ) && ! $this->is_staff_email( $email ) ) {
			$this->originals[] = $this->hasher->original_email_hash( $email );
			return $this->hasher->email( $email );
		}
		return $email;
	}
}
