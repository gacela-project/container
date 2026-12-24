<?php

declare(strict_types=1);

namespace GacelaTest\Unit;

use Gacela\Container\Container;
use GacelaTest\Fake\ClassWithoutDependencies;
use GacelaTest\Fake\InvokableHandler;
use GacelaTest\Fake\Person;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ContainerStatsTest extends TestCase
{
    #[TestWith([true])]
    #[TestWith([false])]
    public function test_request_handlers_share_one_tracking_entry(bool $invokable): void
    {
        $container = new Container();
        $handlers = [];
        for ($i = 0; $i < 200; ++$i) {
            $handler = new InvokableHandler();
            $handlers[] = $handler;
            self::assertSame($invokable ? 'invoked' : 'handled', $container->resolve($invokable ? $handler : [$handler, 'handle']));
        }

        self::assertSame(1, $container->stats()->cachedDependencies);
    }

    public function test_closures_add_no_tracking_entries(): void
    {
        $container = new Container();
        $container->get(ClassWithoutDependencies::class);
        $before = $container->stats()->cachedDependencies;
        $closures = [];
        for ($i = 0; $i < 200; ++$i) {
            $callable = static fn (ClassWithoutDependencies $dependency): ClassWithoutDependencies => $dependency;
            $closures[] = $callable;
            self::assertInstanceOf(ClassWithoutDependencies::class, $container->resolve($callable));
        }

        self::assertSame($before, $container->stats()->cachedDependencies);
    }

    public function test_get_stats_returns_correct_structure(): void
    {
        $container = new Container();

        $stats = $container->getStats();

        self::assertArrayHasKey('registered_services', $stats);
        self::assertArrayHasKey('frozen_services', $stats);
        self::assertArrayHasKey('factory_services', $stats);
        self::assertArrayHasKey('bindings', $stats);
        self::assertArrayHasKey('cached_dependencies', $stats);
        self::assertArrayHasKey('memory_usage', $stats);
    }

    public function test_stats_counts_registered_services(): void
    {
        $container = new Container();
        $container->set('service1', new ClassWithoutDependencies());
        $container->set('service2', new Person());

        $stats = $container->getStats();

        self::assertSame(2, $stats['registered_services']);
    }

    public function test_stats_counts_frozen_services(): void
    {
        $container = new Container();
        $container->set('service1', static fn () => new ClassWithoutDependencies());
        $container->set('service2', static fn () => new Person());

        // Access service1 to freeze it
        $container->get('service1');

        $stats = $container->getStats();

        self::assertSame(1, $stats['frozen_services']);
    }

    public function test_stats_counts_factory_services(): void
    {
        $container = new Container();
        $container->set('factory1', $container->factory(static fn () => new ClassWithoutDependencies()));
        $container->set('regular', static fn () => new Person());

        $stats = $container->getStats();

        self::assertSame(1, $stats['factory_services']);
    }

    public function test_stats_counts_bindings(): void
    {
        $container = new Container([
            'InterfaceA' => 'ConcreteA',
            'InterfaceB' => 'ConcreteB',
        ]);

        $stats = $container->getStats();

        self::assertSame(2, $stats['bindings']);
    }

    public function test_stats_includes_memory_usage(): void
    {
        $container = new Container();

        $stats = $container->getStats();

        self::assertIsString($stats['memory_usage']);
        self::assertMatchesRegularExpression('/^\d+(\.\d+)?\s+(B|KB|MB|GB)$/', $stats['memory_usage']);
    }

    public function test_stats_reflects_cached_dependencies_after_warmup(): void
    {
        $container = new Container();

        $statsBefore = $container->getStats();
        self::assertSame(0, $statsBefore['cached_dependencies']);

        $container->warmUp([ClassWithoutDependencies::class, Person::class]);
        $statsAfter = $container->getStats();

        self::assertSame(2, $statsAfter['cached_dependencies']);
    }

    public function test_stats_updates_after_container_operations(): void
    {
        $container = new Container();

        $stats1 = $container->getStats();
        self::assertSame(0, $stats1['registered_services']);

        $container->set('service', new Person());

        $stats2 = $container->getStats();
        self::assertSame(1, $stats2['registered_services']);

        $container->remove('service');

        $stats3 = $container->getStats();
        self::assertSame(0, $stats3['registered_services']);
    }

    /**
     * PHP keeps such an id as an integer key.
     */
    public function test_a_numeric_string_is_an_id_like_any_other(): void
    {
        $container = new Container();
        $container->set('404', static fn (): string => 'page');
        $container->get('404');
        $scope = $container->createScope();
        $scope->set('500', 'error');

        self::assertSame(['404'], $container->getRegisteredServices());
        self::assertSame(['404', '500'], $scope->getRegisteredServices());
        self::assertSame(1, $container->stats()->frozenServices);
        self::assertSame(2, $scope->getStats()['registered_services']);
    }
}
