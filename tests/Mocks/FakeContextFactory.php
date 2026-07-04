<?php
/**
 * Context factory backed by in-memory fakes.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Mocks;

use Cerneo\Data\JobStore;
use Cerneo\Domain\SiteProfile;
use Cerneo\Pipeline\ContextFactory;
use Cerneo\Pipeline\PipelineContext;
use Cerneo\Pipeline\PipelineServices;
use Cerneo\Support\ErrorType;
use Cerneo\Support\Result;

/**
 * Builds a PipelineContext from in-memory fakes so the runner and stages can be
 * tested without a database or a real Site Profile.
 */
final class FakeContextFactory implements ContextFactory {

	public function __construct(
		private readonly JobStore $jobs,
		private readonly SiteProfile $profile,
		private readonly PipelineServices $services,
	) {}

	/**
	 * @return Result<PipelineContext>
	 */
	public function create( int $job_id ): Result {
		$job = $this->jobs->find( $job_id );
		if ( null === $job ) {
			return Result::fail( ErrorType::Data, 'Job not found.', 'job_not_found' );
		}
		return Result::success( new PipelineContext( $job, $this->profile, $this->services ) );
	}
}
