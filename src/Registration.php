<?php
/**
 * One visitor's registration for a concert.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

final class Registration {

	public const CONFIRMED = 'confirmed';
	public const OVERFLOW  = 'overflow';
	public const CANCELLED = 'cancelled';

	public int $id;
	public int $concert_id;
	public string $name;
	/** Null for social media visitors, who have a contact instead. */
	public ?string $email;
	public ?string $contact;
	public int $seats;
	public string $status;
	public int $queue_pos;
	/** Secret for the personal cancellation link. */
	public ?string $cancel_token;
	/** When the visitor registered, in UTC as Y-m-d H:i:s. */
	public string $created_at;

	/**
	 * For finding people quickly at the door.
	 *
	 * @param self[] $registrations Registrations.
	 * @return self[]
	 */
	public static function sort_by_name( array $registrations ): array {
		usort( $registrations, static fn( self $a, self $b ): int => strnatcasecmp( remove_accents( $a->name ), remove_accents( $b->name ) ) ?: $a->queue_pos <=> $b->queue_pos );

		return $registrations;
	}

	public static function from_row( object $row ): self {
		$registration               = new self();
		$registration->id           = (int) $row->id;
		$registration->concert_id   = (int) $row->concert_id;
		$registration->name         = $row->name;
		$registration->email        = $row->email;
		$registration->contact      = $row->contact;
		$registration->seats        = (int) $row->seats;
		$registration->status       = $row->status;
		$registration->queue_pos    = (int) $row->queue_pos;
		$registration->cancel_token = $row->cancel_token;
		$registration->created_at   = $row->created_at;

		return $registration;
	}
}
