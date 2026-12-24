<?php

declare(strict_types=1);

namespace Gacela\Container;

use Gacela\Container\Exception\ContainerException;
use ReflectionClass;
use Throwable;

use function array_keys;
use function array_slice;
use function count;
use function is_file;

/**
 * One constructor-plan cache, shared by containers that are not related.
 *
 * A container caches its plans per instance, and `createScope()` shares them
 * down the parent axis. Sibling roots had no such axis: an application that
 * builds one container per module — a common enough shape that a modular
 * framework can end up with dozens of them — re-planned every class the modules
 * had in common, once per container. Hand them all the same PlanCache and the
 * first one to touch a class plans it for the rest.
 *
 * ```php
 * $plans = new PlanCache();
 *
 * $users = new Container($userBindings, [], [], $plans);
 * $orders = new Container($orderBindings, [], [], $plans);
 * ```
 *
 * **What is shared is reflection output and nothing else**: the constructor
 * parameters of a class, whether it is instantiable, and its `#[Inject]`
 * properties. Those are functions of the class, identical whichever container
 * asks. Everything a container was *configured* with stays private to it —
 * bindings, contextual bindings, aliases, tags, singletons, stored instances,
 * `lazy()` registrations and compiled factories. Sharing a plan cache
 * therefore cannot make one container resolve like another; a plan resolved
 * while container A's contextual bindings were in force is not a thing that
 * exists, because a plan does not record how a parameter was satisfied, only
 * what it asks for.
 *
 * One consequence to know, inherited from plans in general: a plan captures
 * each parameter's default *value*, so a `new` in a default is created once
 * and reused. Within a container that was already true; sharing the cache
 * widens it to every container holding this one. Do not use a mutable object
 * as a constructor default if you expect per-instance state — fragile with or
 * without a shared cache.
 *
 * @psalm-import-type CompiledPlans from PlanRegistry
 *
 * @api
 */
final class PlanCache
{
    private readonly PlanRegistry $registry;

    private readonly int $seeded;

    private bool $savesUserClasses = true;

    /**
     * @param CompiledPlans $compiledPlans seeds the cache from a compiled cache
     *   file, so several containers share one read of it instead of one each
     */
    public function __construct(array $compiledPlans = [])
    {
        $this->registry = new PlanRegistry($compiledPlans);
        $this->seeded = count($compiledPlans);
    }

    /**
     * A cache seeded from a file writeTo() wrote, so a new process starts
     * with what an earlier one planned instead of reflecting it again.
     *
     * Entries whose class changed since are dropped, as loadCompiledCache()
     * drops them; pass the $buildStamp used at write time to trust the whole
     * file on one comparison instead. A plan cache only saves reflection, so a
     * file that cannot be read, including corrupt PHP or an old object export,
     * gives an empty cache rather than an error: the first request of a deploy
     * or one after an upgrade plans by reflection and can write the file again.
     */
    public static function fromFile(string $file, ?string $buildStamp = null): self
    {
        try {
            $cache = new self(CompiledCacheWriter::read($file, $buildStamp));
        } catch (Throwable) {
            $cache = new self();
        }

        $cache->savesUserClasses = $buildStamp !== null && $buildStamp !== '';

        return $cache;
    }

    /**
     * Persist exportable plans using the release identifier of the loaded code.
     * User-class plans require a non-empty $buildStamp and the same stamp on
     * read. Without one, only native internal-class plans are written; all
     * plans remain available in memory. The file is replaced in one rename.
     *
     * @throws ContainerException when the file cannot be written
     */
    public function writeTo(string $file, ?string $buildStamp = null): void
    {
        CompiledCacheWriter::write($this->registry->plans, $file, $buildStamp, releaseBound: true);
    }

    /**
     * How many classes have been planned so far, without the ones writeTo()
     * never saves: a class with an object default, one without a source file, and
     * any user class in a cache that came from fromFile() without a build stamp.
     * Every process plans those
     * again, so counting them would make a caller that writes when this grows
     * write on every request. Plans the cache was created with always count.
     */
    public function count(): int
    {
        $count = $this->seeded;

        // Plans are only ever appended, so the seeded ones need no second look.
        foreach (array_slice($this->registry->plans, $this->seeded) as $class => $plan) {
            if ($this->saves($class) && CompiledCacheWriter::isExportable($plan)) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * The classes this cache holds a plan for.
     *
     * @return list<class-string>
     */
    public function classes(): array
    {
        return array_keys($this->registry->plans);
    }

    /**
     * @internal the registry is an implementation detail; this exists so a
     * container can take the handle apart, and is not covered by backward
     * compatibility
     */
    public function registry(): PlanRegistry
    {
        return $this->registry;
    }

    /**
     * @param class-string $class
     */
    private function saves(string $class): bool
    {
        $reflection = new ReflectionClass($class);

        return $reflection->isInternal() || ($this->savesUserClasses && is_file((string) $reflection->getFileName()));
    }
}
