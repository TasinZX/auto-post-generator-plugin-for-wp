<?php
/**
 * @package Cerneo
 */

declare(strict_types=1);

namespace Cerneo\Tests\Unit;

use Cerneo\Bootstrap\Container;
use PHPUnit\Framework\TestCase;

final class ContainerTest extends TestCase {

	public function test_singleton_returns_same_instance(): void {
		$container = new Container();
		$container->singleton( 'svc', static fn (): object => new \stdClass() );

		$this->assertSame( $container->get( 'svc' ), $container->get( 'svc' ) );
	}

	public function test_factory_returns_fresh_instances(): void {
		$container = new Container();
		$container->factory( 'svc', static fn (): object => new \stdClass() );

		$this->assertNotSame( $container->get( 'svc' ), $container->get( 'svc' ) );
	}

	public function test_instance_registers_existing_object(): void {
		$container = new Container();
		$object    = new \stdClass();
		$container->instance( 'svc', $object );

		$this->assertSame( $object, $container->get( 'svc' ) );
	}

	public function test_has_reports_registration(): void {
		$container = new Container();
		$this->assertFalse( $container->has( 'svc' ) );

		$container->singleton( 'svc', static fn (): object => new \stdClass() );
		$this->assertTrue( $container->has( 'svc' ) );
	}

	public function test_unknown_service_throws(): void {
		$this->expectException( \RuntimeException::class );
		( new Container() )->get( 'missing' );
	}

	public function test_factories_receive_the_container(): void {
		$container = new Container();
		$container->singleton( 'dep', static fn (): string => 'value' );
		$container->singleton( 'svc', static fn ( Container $c ): string => 'got:' . $c->get( 'dep' ) );

		$this->assertSame( 'got:value', $container->get( 'svc' ) );
	}

	public function test_circular_dependency_is_detected(): void {
		$container = new Container();
		$container->singleton( 'a', static fn ( Container $c ): mixed => $c->get( 'b' ) );
		$container->singleton( 'b', static fn ( Container $c ): mixed => $c->get( 'a' ) );

		$this->expectException( \RuntimeException::class );
		$container->get( 'a' );
	}
}
