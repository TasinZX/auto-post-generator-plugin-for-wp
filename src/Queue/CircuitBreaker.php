<?php
/**
 * Queue circuit breaker.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Queue;

use Cerneo\Support\ErrorType;
use Cerneo\Support\Logger;

/**
 * Pauses the queue automatically on budget exhaustion, auth failure, or sustained
 * provider errors (§22, §24). Per-job errors (validation/data) route to review
 * and do not trip the breaker. State is stored in an option; the operator (or the
 * next billing period, for budget) resets it explicitly.
 */
final class CircuitBreaker {

	public const OPTION = 'cerneo_circuit_breaker';

	private const MAX_CONSECUTIVE = 5;

	public function __construct(
		private readonly Logger $logger,
	) {}

	/**
	 * Whether the queue is currently paused by the breaker.
	 */
	public function is_tripped(): bool {
		return (bool) ( $this->state()['tripped'] ?? false );
	}

	/**
	 * Why the breaker tripped (empty when not tripped).
	 */
	public function reason(): string {
		$reason = $this->state()['reason'] ?? '';
		return is_string( $reason ) ? $reason : '';
	}

	/**
	 * Record a successful stage: clears the consecutive-error counter.
	 */
	public function record_success(): void {
		$state = $this->state();
		if ( 0 !== ( $state['consecutive'] ?? 0 ) ) {
			$state['consecutive'] = 0;
			$this->save( $state );
		}
	}

	/**
	 * Record a failed stage and trip the breaker if the error is systemic.
	 */
	public function record_failure( ErrorType $type ): void {
		$state = $this->state();

		switch ( $type ) {
			case ErrorType::Budget:
				$this->trip( 'budget' );
				return;
			case ErrorType::Auth:
				$this->trip( 'auth' );
				return;
			case ErrorType::Transient:
				$consecutive          = (int) ( $state['consecutive'] ?? 0 ) + 1;
				$state['consecutive'] = $consecutive;
				$this->save( $state );
				if ( $consecutive >= self::MAX_CONSECUTIVE ) {
					$this->trip( 'provider_errors' );
				}
				return;
			default:
				// Validation/Data/Fatal are per-job; they do not pause the queue.
				return;
		}
	}

	/**
	 * Trip the breaker with a reason and notify via the log.
	 */
	public function trip( string $reason ): void {
		$this->save(
			array(
				'tripped'     => true,
				'reason'      => $reason,
				'consecutive' => 0,
				'tripped_at'  => time(),
			)
		);
		$this->logger->error(
			'Queue circuit breaker tripped; processing paused.',
			array( 'reason' => $reason )
		);
	}

	/**
	 * Reset the breaker (operator action or new billing period).
	 */
	public function reset(): void {
		delete_option( self::OPTION );
		$this->logger->info( 'Queue circuit breaker reset.' );
	}

	/**
	 * Current breaker state.
	 *
	 * @return array<string, mixed>
	 */
	public function state(): array {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * @param array<string, mixed> $state State to persist.
	 */
	private function save( array $state ): void {
		update_option( self::OPTION, $state, false );
	}
}
