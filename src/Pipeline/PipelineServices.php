<?php
/**
 * Shared services available to every pipeline stage.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Pipeline;

use Cerneo\Cost\CostRecorder;
use Cerneo\Cost\PriceProvider;
use Cerneo\Data\JobStore;
use Cerneo\Data\PayloadStore;
use Cerneo\Provider\ProviderClient;
use Cerneo\Settings\Settings;
use Cerneo\Support\Logger;

/**
 * An immutable bundle of the services stages share, so PipelineContext stays a
 * thin per-job wrapper and the whole set is easy to assemble from fakes in tests.
 */
final class PipelineServices {

	public function __construct(
		public readonly ProviderClient $provider,
		public readonly Settings $settings,
		public readonly PromptBuilder $prompts,
		public readonly PriceProvider $prices,
		public readonly CostRecorder $cost,
		public readonly JobStore $jobs,
		public readonly PayloadStore $payloads,
		public readonly Logger $logger,
	) {}
}
