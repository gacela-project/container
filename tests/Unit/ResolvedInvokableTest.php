<?php

declare(strict_types=1);

namespace GacelaTest\Unit;

use Closure;
use Gacela\Container\Container;
use Gacela\Container\ContainerInterface;
use GacelaTest\Fake\ConsumerOfInvokableHandler;
use GacelaTest\Fake\InvokableHandler;
use PHPUnit\Framework\TestCase;

/**
 * A stored closure or invokable is a definition and is called once. What it returned
 * is the service, and is never called.
 */
final class ResolvedInvokableTest extends TestCase
{
    public function test_a_service_with_invoke_is_the_same_on_every_read(): void
    {
        $container = new Container();
        $container->set('handler', static fn (): InvokableHandler => new InvokableHandler());

        $first = $container->get('handler');

        self::assertInstanceOf(InvokableHandler::class, $first);
        self::assertSame($first, $container->get('handler'));
        self::assertSame($first, $container->get('handler'));
    }

    public function test_a_closure_that_a_definition_returned_is_not_called(): void
    {
        $service = static fn (): int => 42;
        $container = new Container();
        $container->set('callback', static fn (): Closure => $service);

        self::assertSame($service, $container->get('callback'));
        self::assertSame($service, $container->get('callback'));
    }

    public function test_a_scope_reads_the_same_service_from_its_parent(): void
    {
        $container = new Container();
        $container->set('handler', static fn (): InvokableHandler => new InvokableHandler());
        $scope = $container->createScope();

        $first = $scope->get('handler');

        self::assertInstanceOf(InvokableHandler::class, $first);
        self::assertSame($first, $scope->get('handler'));
        self::assertSame($first, $container->get('handler'));
    }

    public function test_an_extended_service_with_invoke_is_the_same_on_every_read(): void
    {
        $container = new Container();
        $container->set('handler', static fn (): InvokableHandler => new InvokableHandler());
        $container->extend('handler', static fn (InvokableHandler $handler): InvokableHandler => $handler);

        $first = $container->get('handler');

        self::assertInstanceOf(InvokableHandler::class, $first);
        self::assertSame($first, $container->get('handler'));
    }

    public function test_an_invokable_stored_with_set_is_still_a_definition(): void
    {
        $container = new Container();
        $container->set('value', new InvokableHandler());

        self::assertSame('invoked', $container->get('value'));
        self::assertSame('invoked', $container->get('value'));
    }

    public function test_a_factory_still_builds_a_new_service_with_invoke_each_time(): void
    {
        $container = new Container();
        $container->set('handler', $container->factory(static fn (): InvokableHandler => new InvokableHandler()));

        $first = $container->get('handler');

        self::assertInstanceOf(InvokableHandler::class, $first);
        self::assertInstanceOf(InvokableHandler::class, $container->get('handler'));
        self::assertNotSame($first, $container->get('handler'));
    }

    public function test_a_hook_can_resolve_another_consumer_of_the_service(): void
    {
        $container = new Container();
        $container->set(InvokableHandler::class, static fn (): InvokableHandler => new InvokableHandler());
        $fromHook = null;
        $container->afterResolving(
            InvokableHandler::class,
            static function (InvokableHandler $handler, ContainerInterface $current) use (&$fromHook): void {
                $fromHook ??= $current->get(ConsumerOfInvokableHandler::class);
            },
        );

        $consumer = $container->get(ConsumerOfInvokableHandler::class);

        self::assertInstanceOf(ConsumerOfInvokableHandler::class, $fromHook);
        self::assertSame($consumer->handler, $fromHook->handler);
    }
}
