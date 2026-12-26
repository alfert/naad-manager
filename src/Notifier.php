<?php
/**
 * Tells people about changes to a registration.
 *
 * @package NaadManager
 */

namespace NaadManager;

defined( 'ABSPATH' ) || exit;

/**
 * Only called after the change has been committed.
 */
interface Notifier {

	/** New registration; its status says whether it is confirmed or waiting. */
	public function registered( Registration $registration ): void;

	/** Tried to register again with the same email address. */
	public function already_registered( Registration $registration ): void;

	/** Moved up from the overflow list. */
	public function promoted( Registration $registration ): void;

	public function cancelled( Registration $registration ): void;
}
