<?php
/**
 * Per-stage checkpoint status.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Domain;

/**
 * The status of a single stage's checkpoint (§13 job_steps). Completed stages
 * are skipped on resume so no paid work is repeated (NFR-REL-01).
 */
enum StepStatus: string {
	case Pending   = 'pending';
	case Running   = 'running';
	case Completed = 'completed';
	case Failed    = 'failed';
}
