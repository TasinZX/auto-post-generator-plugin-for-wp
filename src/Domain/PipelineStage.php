<?php
/**
 * Ordered pipeline stages.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Domain;

/**
 * The five stages an article moves through. Each stage is resumable: the runner
 * skips completed stages on retry, so a crash mid-pipeline never repeats a paid
 * call or duplicates a post.
 */
enum PipelineStage: string {
	case Plan     = 'plan';
	case Draft    = 'draft';
	case Assemble = 'assemble';
	case Images   = 'images';
	case Publish  = 'publish';

	/**
	 * Human-readable label for admin surfaces.
	 */
	public function label(): string {
		return match ( $this ) {
			self::Plan     => __( 'Planning', 'cerneo-ai-publisher' ),
			self::Draft    => __( 'Writing', 'cerneo-ai-publisher' ),
			self::Assemble => __( 'Formatting', 'cerneo-ai-publisher' ),
			self::Images   => __( 'Creating images', 'cerneo-ai-publisher' ),
			self::Publish  => __( 'Publishing', 'cerneo-ai-publisher' ),
		};
	}

	/**
	 * All stages in execution order.
	 *
	 * @return array<int, self>
	 */
	public static function ordered(): array {
		return array( self::Plan, self::Draft, self::Assemble, self::Images, self::Publish );
	}

	/**
	 * Zero-based position in the pipeline (for progress bars).
	 */
	public function position(): int {
		$index = array_search( $this, self::ordered(), true );
		return false === $index ? 0 : (int) $index;
	}
}
