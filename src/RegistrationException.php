<?php
/**
 * A registration change that could not be made.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

/**
 * Messages are for logs. User interfaces show their own text based on the reason.
 */
final class RegistrationException extends \RuntimeException {

	public const INVALID_INPUT      = 'invalid_input';
	public const NOT_FOUND          = 'not_found';
	public const CLOSED             = 'closed';
	public const ALREADY_REGISTERED = 'already_registered';
	/** More seats than a visitor may book at once. */
	public const OVER_SEAT_LIMIT    = 'over_seat_limit';
	/** More seats than the venue has in total. */
	public const TOO_MANY_SEATS     = 'too_many_seats';
	/** Someone else changed the data in the meantime. */
	public const CHANGED            = 'changed';
	public const DATABASE_FAILED    = 'database_failed';

	private string $reason;

	public function __construct( string $reason, string $message ) {
		parent::__construct( $message );
		$this->reason = $reason;
	}

	public function reason(): string {
		return $this->reason;
	}
}
