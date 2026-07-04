<?php
/**
 * Error taxonomy for the typed Result model.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Support;

/**
 * Classifies failures so callers and the retry/circuit-breaker logic can react
 * without string-matching messages. Mirrors the error taxonomy in the spec
 * (§24): each class carries a default retry policy expressed by is_retryable().
 */
enum ErrorType: string {
	/** 429/5xx/timeout/transient network — safe to retry with backoff. */
	case Transient = 'transient';

	/** 401/403, invalid key, model not permitted — never retry blindly. */
	case Auth = 'auth';

	/** Content-policy refusal or invalid request — retry once with a safer prompt, else review. */
	case Validation = 'validation';

	/** Budget cap reached — trip the circuit breaker, do not retry. */
	case Budget = 'budget';

	/** Invalid block markup / schema validation failure — auto-fix or fall back. */
	case Data = 'data';

	/** Uncaught/unexpected — log full context, fail the job, keep the site stable. */
	case Fatal = 'fatal';

	/**
	 * Whether a failure of this class is worth retrying automatically.
	 */
	public function is_retryable(): bool {
		return self::Transient === $this;
	}

	/**
	 * Human-readable label for admin surfaces.
	 */
	public function label(): string {
		return match ( $this ) {
			self::Transient  => __( 'Temporary error', 'cerneo-ai-publisher' ),
			self::Auth       => __( 'Authentication error', 'cerneo-ai-publisher' ),
			self::Validation => __( 'Validation or policy error', 'cerneo-ai-publisher' ),
			self::Budget     => __( 'Budget limit reached', 'cerneo-ai-publisher' ),
			self::Data       => __( 'Data integrity error', 'cerneo-ai-publisher' ),
			self::Fatal      => __( 'Unexpected error', 'cerneo-ai-publisher' ),
		};
	}
}
