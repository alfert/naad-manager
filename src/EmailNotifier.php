<?php
/**
 * Sends notifications by email.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

/**
 * Visitors get their own emails. For visitors without an email address, the
 * site admin is told instead and passes the news on.
 */
final class EmailNotifier implements Notifier {

	/** Seconds before the cancellation link is sent again to the same visitor. */
	private const RESEND_PAUSE = 10 * MINUTE_IN_SECONDS;

	public function registered( Registration $registration ): void {
		$waiting = Registration::OVERFLOW === $registration->status;
		$this->send(
			$registration,
			static fn(): array => $waiting
				/* translators: %s: concert name */
				? array( __( 'You are on the waiting list: %s', 'naad-manager' ), __( 'there are not enough free seats for you at the moment. You are on the waiting list, and we will email you as soon as seats become free for you.', 'naad-manager' ) )
				/* translators: %s: concert name */
				: array( __( 'Your registration: %s', 'naad-manager' ), __( 'your seats are reserved. We look forward to seeing you!', 'naad-manager' ) )
		);
	}

	public function already_registered( Registration $registration ): void {
		// Otherwise anyone could flood a visitor's inbox by submitting the form repeatedly.
		$key = 'naad_resent_' . $registration->id;
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, self::RESEND_PAUSE );

		$waiting = Registration::OVERFLOW === $registration->status;
		try {
			$this->send(
				$registration,
				static fn(): array => array(
					/* translators: %s: concert name */
					__( 'You are already registered: %s', 'naad-manager' ),
					$waiting
						? __( 'you are already on the waiting list for this concert. Nothing has changed.', 'naad-manager' )
						: __( 'you are already registered for this concert and your seats are reserved. Nothing has changed.', 'naad-manager' ),
				)
			);
		} catch ( \Throwable $error ) {
			delete_transient( $key ); // Nothing was sent, so the next attempt may try again.
			throw $error;
		}
	}

	public function promoted( Registration $registration ): void {
		$this->send(
			$registration,
			/* translators: %s: concert name */
			static fn(): array => array( __( 'You have seats: %s', 'naad-manager' ), __( 'good news: seats have become free and are now reserved for you. We look forward to seeing you!', 'naad-manager' ) )
		);
	}

	public function cancelled( Registration $registration ): void {
		$this->send(
			$registration,
			/* translators: %s: concert name */
			static fn(): array => array( __( 'Your registration is cancelled: %s', 'naad-manager' ), __( 'your registration has been cancelled. Maybe we will see you at another concert!', 'naad-manager' ) )
		);
	}

	/**
	 * Sends a message written by an admin to one visitor who has an email address.
	 */
	public function send_message( Registration $registration, string $subject, string $message ): bool {
		$concert = Concerts::find( $registration->concert_id );
		if ( ! $concert || null === $registration->email ) {
			return false;
		}

		$switched = switch_to_locale( get_locale() );
		try {
			if ( Registration::OVERFLOW === $registration->status ) {
				$message .= "\n\n" . __( 'You are still on the waiting list and have no reserved seats yet.', 'naad-manager' );
			}

			return wp_mail( $registration->email, $subject, $this->visitor_message( $registration, $concert, $message ) );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * @param callable $texts Returns the subject and the main sentence. Called after switching the language.
	 */
	private function send( Registration $registration, callable $texts ): void {
		$concert = Concerts::find( $registration->concert_id );
		if ( ! $concert ) {
			throw new \RuntimeException( "Concert {$registration->concert_id} does not exist." );
		}

		// The site's language, not that of the admin who may have triggered this.
		$switched = switch_to_locale( get_locale() );
		try {
			list( $subject, $sentence ) = $texts();

			$sent = null === $registration->email
				? $this->send_to_admin( $registration, $concert, sprintf( $subject, $concert->name ) )
				: wp_mail( $registration->email, sprintf( $subject, $concert->name ), $this->visitor_message( $registration, $concert, $sentence ) );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}

		if ( ! $sent ) {
			throw new \RuntimeException( 'The email could not be sent.' );
		}
	}

	private function visitor_message( Registration $registration, object $concert, string $sentence ): string {
		$parts = array(
			/* translators: %s: visitor's name */
			sprintf( __( 'Hello %s,', 'naad-manager' ), $registration->name ),
			$sentence,
			$this->details( $registration, $concert ),
		);

		if ( Registration::CANCELLED !== $registration->status ) {
			$page = PageSettings::url( PageSettings::CANCELLATION );
			$parts[] = $page && $registration->cancel_token
				/* translators: %s: link */
				? sprintf( __( "If you cannot come, please cancel here so that others can have your seats:\n%s", 'naad-manager' ), add_query_arg( PublicPages::TOKEN, $registration->cancel_token, $page ) )
				: __( 'If you cannot come, please reply to this email so that others can have your seats.', 'naad-manager' );
		}

		$parts[] = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );

		return implode( "\n\n", $parts );
	}

	private function send_to_admin( Registration $registration, object $concert, string $subject ): bool {
		$message = implode(
			"\n\n",
			array(
				/* translators: 1: visitor's name, 2: social media contact */
				sprintf( __( '%1$s has no email address. Please pass this message on via %2$s:', 'naad-manager' ), $registration->name, $registration->contact ),
				$subject,
				$this->details( $registration, $concert ),
			)
		);

		/* translators: %s: visitor's name */
		return wp_mail( get_option( 'admin_email' ), sprintf( __( 'Please inform %s', 'naad-manager' ), $registration->name ), $message );
	}

	private function details( Registration $registration, object $concert ): string {
		return implode(
			"\n",
			array(
				$concert->name,
				Concerts::date( $concert ),
				$concert->venue_name . ', ' . preg_replace( '/\s*\R\s*/', ', ', $concert->venue_address ),
				/* translators: %d: number of seats */
				sprintf( _n( '%d seat', '%d seats', $registration->seats, 'naad-manager' ), $registration->seats ),
			)
		);
	}
}
