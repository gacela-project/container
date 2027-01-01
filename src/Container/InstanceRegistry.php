<?php

declare(strict_types=1);

namespace Gacela\Container;

use Gacela\Container\Exception\ContainerException;

use function array_key_exists;
use function is_object;
use function method_exists;

/**
 * Manages service instance storage and frozen state.
 *
 * @internal
 * Not covered by backward compatibility: this class is an implementation
 * detail of Container and may change or disappear in any release
 */
final class InstanceRegistry
{
    /** @var array<string,mixed> */
    private array $instances = [];

    /** @var array<string,bool> */
    private array $frozenInstances = [];

    /**
     * The closure a shared service was registered with, kept once get() has
     * replaced it with what it built, so the built instance can be dropped
     * without dropping the registration.
     *
     * @var array<string,object>
     */
    private array $definitions = [];

    /**
     * Whether a class declares __invoke, keyed by class name.
     *
     * get() asked method_exists() on every read of a stored instance, to answer
     * a question the class settles once. Shared across containers, and keyed on
     * a class's shape like the resolver's memos are, so it is cleared by
     * Container::resetStaticCaches() for the same reason they are.
     *
     * @var array<class-string, bool>
     */
    private static array $invokable = [];

    /**
     * Drop the memo that outlives every container.
     *
     * See Container::resetStaticCaches(), the supported way in.
     */
    public static function resetCache(): void
    {
        self::$invokable = [];
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->instances);
    }

    /**
     * @throws ContainerException if instance is frozen
     */
    public function set(string $id, mixed $instance): void
    {
        if (isset($this->frozenInstances[$id])) {
            throw ContainerException::frozenInstanceOverride($id);
        }

        unset($this->definitions[$id]);
        $this->instances[$id] = $instance;
    }

    /**
     * Resolve and return the instance; freezes it as a side effect.
     * Factory closures are re-invoked each call; protected closures are returned as-is.
     */
    public function get(string $id, FactoryManager $factoryManager, ContainerInterface $container): mixed
    {
        $this->frozenInstances[$id] = true;

        /** @var mixed $instance */
        $instance = $this->instances[$id];

        // The memo carries exactly what method_exists() proves, so it is proved
        // once rather than on every read of the instance. Both analysers narrow
        // an object to a callable from the call itself and cannot follow that
        // through the cache, hence the declaration below; the class
        // declaring __invoke is what makes the invocation safe, and a class
        // cannot stop declaring it within a process.
        //
        // A definition is kept once it has run, so what is stored then is the
        // service itself, and an __invoke on it belongs to whoever asked for it.
        if (!is_object($instance)
            || isset($this->definitions[$id])
            || $factoryManager->isProtected($instance)
            || !(self::$invokable[$instance::class] ??= method_exists($instance, '__invoke'))
        ) {
            return $instance;
        }

        // What the memo proved, stated as a type rather than silenced as four
        // diagnostics. The parameter describes what the container passes, not
        // what the service is obliged to accept: an __invoke declaring nothing
        // is called exactly the same way and ignores it.
        /** @var object&callable(ContainerInterface): mixed $invokable */
        $invokable = $instance;

        if ($factoryManager->isFactory($instance)) {
            return $invokable($container);
        }

        /** @var mixed $resolvedService */
        $resolvedService = $invokable($container);

        $this->definitions[$id] = $instance;
        $this->instances[$id] = $resolvedService;

        return $resolvedService;
    }

    /**
     * Remove a service instance and its frozen state.
     */
    public function remove(string $id): void
    {
        unset(
            $this->instances[$id],
            $this->frozenInstances[$id],
            $this->definitions[$id],
        );
    }

    /**
     * Put back the closure a shared service was registered with, so the next
     * get() builds it again. False when no built instance replaced one.
     */
    public function restoreDefinition(string $id): bool
    {
        if (!isset($this->definitions[$id])) {
            return false;
        }

        $this->instances[$id] = $this->definitions[$id];
        unset($this->definitions[$id]);

        return true;
    }

    /**
     * Whether what is stored is what a definition returned, and not the definition.
     */
    public function isResolved(string $id): bool
    {
        return isset($this->definitions[$id]);
    }

    public function isFrozen(string $id): bool
    {
        return isset($this->frozenInstances[$id]);
    }

    /**
     * @return list<string>
     */
    public function getAll(): array
    {
        // PHP turns a key such as '404' into an integer.
        return array_map(strval(...), array_keys($this->instances));
    }

    /**
     * Get the stored value without invoking closures or freezing the service.
     */
    public function getRaw(string $id): mixed
    {
        return $this->instances[$id] ?? null;
    }
}
