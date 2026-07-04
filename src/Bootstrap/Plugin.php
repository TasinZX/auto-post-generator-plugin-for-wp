<?php
/**
 * Plugin orchestrator: owns the container and wires runtime hooks.
 *
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Bootstrap;

use Cerneo\Admin\AdminBootstrap;
use Cerneo\Admin\Ajax\AjaxController;
use Cerneo\Admin\Assets;
use Cerneo\Admin\FormController;
use Cerneo\Admin\Menu;
use Cerneo\Admin\Pages\AutomationPage;
use Cerneo\Admin\Pages\CalendarPage;
use Cerneo\Admin\Pages\HomePage;
use Cerneo\Admin\Pages\SettingsPage;
use Cerneo\Automation\AutomationScheduler;
use Cerneo\Content\BlockBuilder;
use Cerneo\Content\MarkdownParser;
use Cerneo\Cost\BudgetGuard;
use Cerneo\Cost\CostEstimator;
use Cerneo\Cost\CostLedger;
use Cerneo\Cost\PriceTable;
use Cerneo\Data\DatabaseLogWriter;
use Cerneo\Data\JobPayloadRepository;
use Cerneo\Data\JobRepository;
use Cerneo\Data\JobStepRepository;
use Cerneo\Data\Schema;
use Cerneo\Data\TopicRepository;
use Cerneo\Images\ImageService;
use Cerneo\Images\WpMediaImporter;
use Cerneo\Linking\InternalLinker;
use Cerneo\Linking\LinkIndex;
use Cerneo\Pipeline\DefaultContextFactory;
use Cerneo\Pipeline\PipelineRunner;
use Cerneo\Pipeline\PipelineServices;
use Cerneo\Pipeline\PromptBuilder;
use Cerneo\Pipeline\Stages\AssembleStage;
use Cerneo\Pipeline\Stages\DraftStage;
use Cerneo\Pipeline\Stages\ImagesStage;
use Cerneo\Pipeline\Stages\PlanStage;
use Cerneo\Pipeline\Stages\PublishStage;
use Cerneo\Provider\ModelRegistry;
use Cerneo\Provider\OpenAIClient;
use Cerneo\Provider\ProviderClient;
use Cerneo\Publishing\PrePublishValidator;
use Cerneo\Publishing\SeoMeta;
use Cerneo\Publishing\WpPostPublisher;
use Cerneo\Seo\SeoScorer;
use Cerneo\Queue\ActionSchedulerAdapter;
use Cerneo\Queue\CircuitBreaker;
use Cerneo\Queue\JobService;
use Cerneo\Queue\QueueManager;
use Cerneo\Queue\TransientMutex;
use Cerneo\Settings\Settings;
use Cerneo\Support\Cache;
use Cerneo\Support\Encryptor;
use Cerneo\Support\ErrorLogWriter;
use Cerneo\Support\Http\HttpClient;
use Cerneo\Support\Http\WpHttpTransport;
use Cerneo\Support\Logger;
use Cerneo\Support\Redactor;
use Cerneo\Topic\IdeaGenerator;
use Cerneo\Topic\TopicPlanner;

/**
 * Single entry point after the requirements gate passes. Builds the service
 * container and registers WordPress hooks — but contains no business logic
 * itself; hooks delegate to services.
 */
final class Plugin {

	private static ?self $instance = null;

	private readonly Container $container;

	private bool $booted = false;

	private function __construct() {
		$this->container = new Container();
		$this->register_services();
	}

	/**
	 * Access the shared plugin instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * The service container, exposed for extensions and tests.
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Register hooks. Idempotent: repeated calls are no-ops.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Keep the schema current after plugin updates without a manual reactivate.
		add_action( 'admin_init', array( $this, 'maybe_migrate' ) );

		// The background stage runner. Resolved lazily so a normal request never
		// builds the full pipeline graph — only a fired queue action does.
		$container = $this->container;
		add_action(
			QueueManager::HOOK,
			static function ( $job_id ) use ( $container ): void {
				$container->get( 'queue_manager' )->handle( $job_id );
			},
			10,
			1
		);

		/** @var SeoMeta $seo_meta */
		$seo_meta = $this->container->get( 'seo_meta' );
		$seo_meta->register_head_hooks();

		// The autonomous posting orchestrator: registers its hourly tick and the
		// recurring Action Scheduler action that drives automated mode.
		$this->container->get( 'automation_scheduler' )->register();

		if ( is_admin() ) {
			( new AdminBootstrap( $this->container ) )->register();
		}

		/**
		 * Fires after the container is built and core hooks are registered.
		 *
		 * @param Container $container The plugin service container.
		 */
		do_action( 'cerneo_booted', $this->container );
	}

	/**
	 * Load the plugin text domain for translations.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain(
			'cerneo-ai-publisher',
			false,
			dirname( CERNEO_PLUGIN_BASENAME ) . '/languages'
		);
	}

	/**
	 * Run pending schema migrations (guarded by a cheap version comparison).
	 */
	public function maybe_migrate(): void {
		global $wpdb;
		$migrator = new Migrator( $wpdb );
		if ( $migrator->needs_migration() ) {
			$migrator->migrate();
		}
	}

	/**
	 * Wire every service into the container.
	 */
	private function register_services(): void {
		$container = $this->container;

		/* ------------------------------------------------------------------
		 * Support
		 * --------------------------------------------------------------- */

		$container->singleton( 'redactor', static fn (): Redactor => new Redactor() );

		$container->singleton( 'encryptor', static fn (): Encryptor => Encryptor::from_wordpress_salts() );

		$container->singleton( 'cache', static fn (): Cache => new Cache() );

		$container->singleton(
			'settings',
			static fn ( Container $c ): Settings => new Settings( $c->get( 'encryptor' ) )
		);

		$container->singleton(
			'logger',
			static function ( Container $c ): Logger {
				global $wpdb;
				/** @var Settings $settings */
				$settings = $c->get( 'settings' );

				// Prefer the durable DB writer; fall back to error_log if the
				// table is not present yet (e.g. very first boot before migrate).
				$writer = Schema::table_exists( $wpdb, 'cerneo_logs' )
					? new DatabaseLogWriter( $wpdb, Schema::table( $wpdb, 'cerneo_logs' ) )
					: new ErrorLogWriter();

				return new Logger( $writer, $c->get( 'redactor' ), $settings->log_level() );
			}
		);

		/* ------------------------------------------------------------------
		 * OpenAI provider
		 * --------------------------------------------------------------- */

		$container->singleton( 'http.transport', static fn (): WpHttpTransport => new WpHttpTransport() );

		$container->singleton(
			'http',
			static fn ( Container $c ): HttpClient => new HttpClient( $c->get( 'http.transport' ) )
		);

		$container->singleton(
			'provider',
			static function ( Container $c ): ProviderClient {
				/** @var Settings $settings */
				$settings = $c->get( 'settings' );
				return new OpenAIClient( $c->get( 'http' ), $settings->api_key() );
			}
		);

		$container->singleton(
			'model_registry',
			static fn ( Container $c ): ModelRegistry => new ModelRegistry( $c->get( 'provider' ), $c->get( 'cache' ) )
		);

		/* ------------------------------------------------------------------
		 * Cost tracking
		 * --------------------------------------------------------------- */

		$container->singleton( 'price_table', static fn (): PriceTable => new PriceTable() );

		$container->singleton(
			'cost_ledger',
			static function (): CostLedger {
				global $wpdb;
				return new CostLedger( $wpdb );
			}
		);

		$container->singleton(
			'budget_guard',
			static fn ( Container $c ): BudgetGuard => new BudgetGuard( $c->get( 'cost_ledger' ), $c->get( 'settings' ) )
		);

		$container->singleton(
			'cost_estimator',
			static fn ( Container $c ): CostEstimator => new CostEstimator( $c->get( 'price_table' ) )
		);

		/* ------------------------------------------------------------------
		 * Data repositories
		 * --------------------------------------------------------------- */

		$container->singleton(
			'job_repository',
			static function (): JobRepository {
				global $wpdb;
				return new JobRepository( $wpdb );
			}
		);

		$container->singleton(
			'step_repository',
			static function (): JobStepRepository {
				global $wpdb;
				return new JobStepRepository( $wpdb );
			}
		);

		$container->singleton(
			'payload_repository',
			static function (): JobPayloadRepository {
				global $wpdb;
				return new JobPayloadRepository( $wpdb );
			}
		);

		/* ------------------------------------------------------------------
		 * Pipeline
		 * --------------------------------------------------------------- */

		$container->singleton( 'prompt_builder', static fn (): PromptBuilder => new PromptBuilder() );

		$container->singleton( 'markdown_parser', static fn (): MarkdownParser => new MarkdownParser() );

		$container->singleton(
			'block_builder',
			static fn ( Container $c ): BlockBuilder => new BlockBuilder( $c->get( 'markdown_parser' ) )
		);

		$container->singleton( 'seo_scorer', static fn (): SeoScorer => new SeoScorer() );

		$container->singleton( 'internal_linker', static fn (): InternalLinker => new InternalLinker() );

		$container->singleton(
			'link_index',
			static function (): LinkIndex {
				global $wpdb;
				return new LinkIndex( $wpdb );
			}
		);

		$container->singleton( 'post_publisher', static fn (): WpPostPublisher => new WpPostPublisher() );

		$container->singleton( 'seo_meta', static fn (): SeoMeta => new SeoMeta() );

		$container->singleton(
			'pre_publish_validator',
			static fn ( Container $c ): PrePublishValidator => new PrePublishValidator( $c->get( 'settings' ) )
		);

		$container->singleton( 'media_importer', static fn (): WpMediaImporter => new WpMediaImporter() );

		$container->singleton(
			'image_service',
			static fn ( Container $c ): ImageService => new ImageService(
				$c->get( 'provider' ),
				$c->get( 'media_importer' ),
				$c->get( 'price_table' ),
				$c->get( 'cost_ledger' ),
				$c->get( 'settings' ),
				$c->get( 'logger' ),
			)
		);

		$container->singleton(
			'pipeline_services',
			static fn ( Container $c ): PipelineServices => new PipelineServices(
				$c->get( 'provider' ),
				$c->get( 'settings' ),
				$c->get( 'prompt_builder' ),
				$c->get( 'price_table' ),
				$c->get( 'cost_ledger' ),
				$c->get( 'job_repository' ),
				$c->get( 'payload_repository' ),
				$c->get( 'logger' ),
			)
		);

		$container->singleton(
			'context_factory',
			static fn ( Container $c ): DefaultContextFactory => new DefaultContextFactory(
				$c->get( 'pipeline_services' ),
				$c->get( 'settings' ),
			)
		);

		$container->singleton(
			'pipeline_runner',
			static fn ( Container $c ): PipelineRunner => new PipelineRunner(
				$c->get( 'job_repository' ),
				$c->get( 'step_repository' ),
				$c->get( 'context_factory' ),
				$c->get( 'logger' ),
				array(
					new PlanStage(),
					new DraftStage(),
					new AssembleStage(
						$c->get( 'block_builder' ),
						$c->get( 'link_index' ),
						$c->get( 'internal_linker' ),
					),
					new ImagesStage( $c->get( 'image_service' ) ),
					new PublishStage(
						$c->get( 'post_publisher' ),
						$c->get( 'seo_meta' ),
						$c->get( 'pre_publish_validator' ),
						$c->get( 'seo_scorer' ),
					),
				)
			)
		);

		/* ------------------------------------------------------------------
		 * Background queue
		 * --------------------------------------------------------------- */

		$container->singleton( 'async_scheduler', static fn (): ActionSchedulerAdapter => new ActionSchedulerAdapter() );

		$container->singleton( 'mutex', static fn (): TransientMutex => new TransientMutex() );

		$container->singleton(
			'circuit_breaker',
			static fn ( Container $c ): CircuitBreaker => new CircuitBreaker( $c->get( 'logger' ) )
		);

		$container->singleton(
			'queue_manager',
			static fn ( Container $c ): QueueManager => new QueueManager(
				$c->get( 'async_scheduler' ),
				$c->get( 'pipeline_runner' ),
				$c->get( 'circuit_breaker' ),
				$c->get( 'mutex' ),
				$c->get( 'logger' ),
			)
		);

		$container->singleton(
			'job_service',
			static fn ( Container $c ): JobService => new JobService(
				$c->get( 'job_repository' ),
				$c->get( 'queue_manager' ),
				$c->get( 'cost_estimator' ),
				$c->get( 'budget_guard' ),
				$c->get( 'settings' ),
				$c->get( 'logger' ),
			)
		);

		/* ------------------------------------------------------------------
		 * Automation: topic planning + autonomous scheduling
		 * --------------------------------------------------------------- */

		$container->singleton(
			'topic_repository',
			static function (): TopicRepository {
				global $wpdb;
				return new TopicRepository( $wpdb );
			}
		);

		$container->singleton(
			'idea_generator',
			static fn ( Container $c ): IdeaGenerator => new IdeaGenerator(
				$c->get( 'provider' ),
				$c->get( 'settings' ),
				$c->get( 'price_table' ),
				$c->get( 'cost_ledger' ),
				$c->get( 'logger' ),
			)
		);

		$container->singleton(
			'topic_planner',
			static function ( Container $c ): TopicPlanner {
				global $wpdb;
				return new TopicPlanner(
					$c->get( 'idea_generator' ),
					$c->get( 'topic_repository' ),
					$c->get( 'settings' ),
					$wpdb,
					$c->get( 'logger' ),
				);
			}
		);

		$container->singleton(
			'automation_scheduler',
			static fn ( Container $c ): AutomationScheduler => new AutomationScheduler(
				$c->get( 'topic_repository' ),
				$c->get( 'topic_planner' ),
				$c->get( 'job_service' ),
				$c->get( 'job_repository' ),
				$c->get( 'async_scheduler' ),
				$c->get( 'settings' ),
				$c->get( 'logger' ),
			)
		);

		/* ------------------------------------------------------------------
		 * Admin
		 * --------------------------------------------------------------- */

		$container->singleton( 'admin.assets', static fn (): Assets => new Assets() );

		$container->singleton(
			'admin.menu',
			static fn ( Container $c ): Menu => new Menu(
				array(
					new HomePage(
						$c->get( 'job_repository' ),
						$c->get( 'cost_ledger' ),
						$c->get( 'settings' ),
						$c->get( 'job_service' ),
					),
					new AutomationPage( $c->get( 'settings' ) ),
					new CalendarPage( $c->get( 'topic_repository' ) ),
					new SettingsPage( $c->get( 'settings' ), $c->get( 'model_registry' ) ),
				)
			)
		);

		$container->singleton(
			'admin.forms',
			static fn ( Container $c ): FormController => new FormController(
				$c->get( 'settings' ),
				$c->get( 'job_service' ),
				$c->get( 'job_repository' ),
				$c->get( 'queue_manager' ),
				$c->get( 'circuit_breaker' ),
				$c->get( 'topic_repository' ),
				$c->get( 'topic_planner' ),
				$c->get( 'pipeline_runner' ),
			)
		);

		$container->singleton(
			'admin.ajax',
			static fn ( Container $c ): AjaxController => new AjaxController(
				$c->get( 'settings' ),
				static function () use ( $c ): ProviderClient {
					/** @var Settings $settings */
					$settings = $c->get( 'settings' );
					return new OpenAIClient( $c->get( 'http' ), $settings->api_key() );
				},
				$c->get( 'model_registry' ),
				$c->get( 'job_repository' ),
				$c->get( 'job_service' ),
				$c->get( 'pipeline_runner' ),
				$c->get( 'step_repository' ),
			)
		);
	}
}
