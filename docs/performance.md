# Performance & Compilation

[← Back to index](../README.md#documentation)

## Warm up

Pre-resolve dependencies so the reflection work happens once, up front:

```php
// During application bootstrap
$container->warmUp([
    UserService::class,
    OrderService::class,
    PaymentProcessor::class,
]);

// Later calls reuse the warmed reflection caches
$service = $container->get(UserService::class);
```

`warmUp()` only lives for the current process — a new request warms up again.

## One plan cache for several containers

A container caches its constructor plans per instance, and a
[scope](scopes.md#compiled-plans-are-shared) shares its parent's. Sibling
containers — one per module, which is where a modular application ends up —
had no such axis, so every one of them re-planned whatever the modules had in
common. Hand them the same `PlanCache` and the first to touch a class plans it
for the rest:

```php
use Gacela\Container\PlanCache;

$plans = new PlanCache();

$users  = new Container($userBindings,  [], [], $plans);
$orders = new Container($orderBindings, [], [], $plans);
```

Ten containers each resolving the same four-level chain (PHP 8.4, no JIT,
`phpbench`, mode of 5×1000 revolutions):

| | mode | peak memory |
|---|---|---|
| A cache each | 55.315μs | 82.61mb |
| One shared cache | **37.067μs** | **45.79mb** |

**Reflection output is all that is shared.** A plan records what a constructor
asks for, never how a container satisfied it, so bindings, contextual bindings,
aliases, tags, singletons, stored instances, `lazy()` registrations and compiled
factories all stay private to the container they were registered on. Two
containers sharing a cache still resolve the same class differently if their
bindings differ — that is the whole point of the line.

Seed it from a compiled cache file to pay for reading it once instead of once
per container:

```php
$plans = new PlanCache(Container::loadCompiledCache(__DIR__ . '/cache/container.php'));
```

A plan already in the cache wins over a compiled one for the same class: the
first was built by reflection in this process, the second came off disk and may
be describing a constructor that has since changed.

`classes()` says what the cache holds, which is how a build asserts the sharing
is happening at all. `count()` leaves out what `writeTo()` cannot save: a class
whose defaults hold an object, one without a source file and, in a cache from
`fromFile()` without a build stamp, every user class. The plans the cache was created with always count.

### Carry it to the next process

`writeTo()` carries plans between processes when both calls use the identifier of the loaded release:

```php
$file = __DIR__ . '/cache/plans.php';
$buildStamp = Release::ID;
$plans = PlanCache::fromFile($file, $buildStamp);
$countAtStart = $plans->count();

// ... build containers with $plans and handle the request ...

if ($plans->count() > $countAtStart) {
    $plans->writeTo($file, $buildStamp);
}
```

The stamp must identify the code loaded by the worker, such as a release constant loaded at startup. Keep each release's source files immutable and restart workers for a new release. Do not read the stamp from a mutable deployment pointer after the worker has started.

PHP cannot prove that an already-loaded class matches a file replaced on disk. Without a non-empty build stamp, `writeTo()` therefore omits user-class plans and persists only native internal-class plans. All plans remain available for in-memory sharing, and runtime resolution still works.

User-class entries written by `writeTo()` require the same stamp on read. A different stamp or a reader without one drops those entries, even if the files on disk appear unchanged. This prevents an old worker from publishing old plans with new file metadata. Build-time `writeCompiledCache()` retains its per-file source checks; generate it in a fresh process for the release being deployed.

Nothing is resolved to write the cache. The file is replaced with one rename, so readers never see a partial write. `fromFile()` returns an empty cache after any read failure, including missing files, an unsupported format or corrupt PHP. Regenerate older cache files after upgrading.

## Process-global caches

Some reflection output is cached in `static` properties, shared by every
container in the process and untouched by dropping one. That is normally free —
a class definition cannot change while the process runs — and it is exactly
wrong when the set of loadable classes *does* change: code generation, a
`cache:warm` command, a worker that re-bootstraps between jobs, a test suite
that declares classes as it goes.

```php
Container::resetStaticCaches();
```

| Cache | Lifetime |
|---|---|
| property plans (the `#[Inject]` scan) | class shape — cleared |
| `#[Lazy]` on a class | class shape — cleared |
| `#[Singleton]`/`#[Factory]` on a class | class shape — cleared |
| proven-instantiable classes | class shape — cleared |
| has-`#[Inject]`-properties | class shape — cleared |
| declares `__invoke` | class shape — cleared |
| native lazy objects available | the PHP binary — recomputed, never differs |

The distinction is the point: a cache keyed on a class's *shape* needs clearing
when the classes change, and one keyed on the *runtime* never does.

Only positives are cached, so a class that was not loadable when it was first
asked about is never remembered as missing — `has('App\Generated\Handler')`
answering `false` before the file exists does not stop it answering `true`
after. Nothing here is a correctness crutch — calling this costs only the
reflection it throws away, and never touches what a container was asked to
keep: singletons, instances and bindings belong to the container and go away
with it.

Parameter and property plans classify builtin types from PHP's reflection metadata. An unavailable class or interface is not recorded as a scalar. Later declarations and registrations can therefore be used by the same container and shared plan cache without discarding their constructor plans.

`has()` on an unregistered class shares the proven-instantiable entry above
rather than reflecting for itself, so the probe leaves behind the constructor
plan the following `get()` needs. Two consequences worth knowing: `has()` warms
the cache it reads, and containers sharing a
[plan cache](#one-plan-cache-for-several-containers) share that answer too.

Call it from your framework's own reset, so that reset can be honest about what
it clears.

## Compiled container cache

To skip reflection **across requests**, compile the constructor plans once
(for example in a build/deploy step) and load them on boot:

```php
// Build step: write the compiled plans to an opcache-friendly PHP file
$container = new Container($bindings);
$container->writeCompiledCache([
    UserService::class,
    OrderService::class,
], __DIR__ . '/cache/container.php');

// Runtime: feed the plans back through the constructor — no reflection
$plans = Container::loadCompiledCache(__DIR__ . '/cache/container.php');
$container = new Container($bindings, [], $plans);

$service = $container->get(UserService::class);
```

Both `writeCompiledCache()` and `PlanCache::writeTo()` skip a class when its constructor or `#[Inject]` method defaults contain a non-enum object, including inside nested arrays. This includes objects with `__set_state()` and closures. The next container reflects that class normally. Enum cases, scalars and arrays containing only exportable values remain cached. Stale caches also fall back to reflection; see [staleness](#staleness).

Use `compile()` when you want the plans array directly, without writing a file:

```php
$plans = $container->compile([UserService::class, OrderService::class]);
```

## How it works

- Per-parameter reflection is extracted into plain-data **constructor plans**.
- The resolver consumes those plans instead of reflecting each time.
- A plan also records the class's `#[Inject]` properties and methods and its
  `#[Lazy]`, `#[Singleton]` and `#[Factory]` attributes.
- A compiled cache seeds the plans on construction, so warmed classes resolve
  with no `ReflectionClass` calls at runtime. A cache written before a plan
  recorded the attributes still loads; those classes read the attributes once.

## What this actually buys you

The container memoizes reflection per instance. Once a class has been resolved
on a given container, later resolutions of that class are already cache hits —
so **a compiled cache does nothing for a long-lived, already-warm container.**

Where it pays off is a *cold* container: the typical PHP request, which builds a
container, resolves a handful of services, and exits.

Resolving a four-level dependency chain on a freshly constructed container
(PHP 8.4, no JIT, `phpbench`, mode of 5×1000 revolutions):

| | mode | peak memory |
|---|---|---|
| Cold container, reflection | 4.687μs | 9.56mb |
| Cold container, compiled plans | **2.716μs** | **5.54mb** |

Roughly **1.7× faster and 40% less memory** per request.

For comparison, the same chain on an already-warm container resolves in ~1.6μs
whether or not plans were supplied — the caches have already absorbed the cost.

So: reach for the compiled cache when you are optimising per-request bootstrap.
It is not a hot-loop optimisation, and it will not show up in a benchmark that
reuses one container.

## Generated constructor code

The compiled cache above still walks the resolver, just with the reflection
already done. `writeCompiledFactories()` goes further and emits plain `new`
expressions, taking the resolver off the path entirely:

```php
// build step
$container = new Container($bindings);
$compiled = $container->writeCompiledFactories(
    [UserService::class, OrderService::class],
    __DIR__ . '/cache/factories.php',
);

// runtime
$container = new Container($bindings);
$container->useCompiledFactories(
    Container::loadCompiledFactories(__DIR__ . '/cache/factories.php'),
);
```

Load the file with `loadCompiledFactories()` rather than `require`-ing it: the
same [staleness](#staleness) check that protects compiled plans protects
generated expressions, and a raw `require` skips it.

The generator computes each constructor expression once. Small expressions stay inline; large subexpressions use shared generated helpers so repeated dependency branches do not duplicate their full source. Each helper call constructs a fresh object. Receiving-container overrides and source stamps still account for every transitive dependency.

Resolving the same four-level chain on a fresh container:

| | mode | peak memory |
|---|---|---|
| Reflection | 4.530μs | 11.44mb |
| Compiled plans | 2.655μs | 7.41mb |
| **Generated code** | **0.806μs** | **5.51mb** |

About **5.6x faster than reflection** and 3x faster than plans.

### What it will not compile

The generator is deliberately conservative and simply leaves out anything it
cannot decide statically:

- classes behind a **binding** — the binding could change after compilation
- constructor parameters with an applicable contextual type or named binding in the compiling container (`ContextualBinding` in the report), and classes that depend on them
- **scalar** or untyped parameters — the value may come from a contextual binding
- class-typed parameters with a declared default, such as `?Logger $logger = null`, so the runtime keeps selecting that default
- `#[Inject]`, `#[Singleton]`, `#[Factory]`, `#[Lazy]` — lifetime and
  construction belong to the runtime
- classes registered with `lazy()` — same reason, without the attribute to see
- abstract classes and interfaces, and anything in a dependency cycle

Named contextual checks use the actual consumer first, then the constructor's declaring class, including explicit `null` values. Type checks use the actual consumer. Unrelated contextual bindings do not prevent compilation. Configure the compiling container with the contextual bindings its consumers need.

A container with `afterResolving()` hooks uses the runtime resolver instead of generated factories or composed argument builders, so hooks can configure nested dependencies. Registering hooks after either optimization has been used takes effect on the next resolution.

Everything omitted resolves normally, so the file is only ever an optimisation.
`writeCompiledFactories()` returns the list of classes it actually compiled, so
you can assert on it in your build.

### Registration still wins

Those rules describe the container the file was written *from*. They cannot
speak for the one it is installed into, so registration on the receiving
container outranks a generated expression:

```php
$container->useCompiledFactories(Container::loadCompiledFactories($file));

$container->bind(Mailer::class, LoggingMailer::class);
$container->get(Mailer::class);   // LoggingMailer, not the generated `new Mailer`
```

A `bind()`, a `singleton()`, a `set()`, a `lazy()` registration or a contextual constructor binding for the same class sends it back down
the normal path, whichever side of `useCompiledFactories()` the call happens on.
Order does not matter, and neither does whether the build container had the same
bindings — the generated file cannot quietly out-vote the container you
configured.

Generated factories also record every dependency they inline. If the receiving
container provides one through a binding, singleton, stored instance, alias, or
parent scope, the consumer uses normal resolution instead. This applies to
registrations made before or after installing the factories. Stored instances
and aliases on the compiling container also prevent inlining.

### Asking why

Reports and factory files contain only requested classes. A missing requested class is refused explicitly; previously warmed unrelated classes are excluded. Dependencies may appear inside a requested factory or a generated helper without becoming separate entries. Include a dependency in the input list when you want its own factory entry. `wasCompiled()` returns false for any class outside the compiled set.

`compileReport()` answers the same question programmatically, and adds the part
the returned list cannot tell you — *why* a class dropped out:

```php
$report = $container->compileReport([UserService::class, OrderService::class]);

foreach ($report->explanations() as $class => $why) {
    echo "skipped {$class}: {$why}\n";
}

// skipped App\OrderService: parameter $dsn is scalar or untyped, so its value
// may come from a contextual binding
```

Nothing is written, and its `compiled()` set is exactly what
`writeCompiledFactories()` returns for the same input — the report is the
generator's own verdict, not a second opinion.

`reasonFor()` gives the machine-readable half, a `CompilationSkipReason` case
per branch that can refuse a class:

| Case | Why |
|---|---|
| `Bound` | the class is bound, and the binding could change after compilation |
| `LazyRegistration` | registered with [`lazy()`](bindings.md#deferred-registration) |
| `NotInstantiable` | an interface, an abstract class, or a non-public constructor |
| `LifetimeAttribute` | `#[Singleton]`, `#[Factory]` or `#[Lazy]` |
| `InjectedProperty` | a `new` expression cannot assign `#[Inject]` properties |
| `InjectedMethod` | a `new` expression cannot make the `#[Inject]` method calls |
| `InjectedParameter` | an `#[Inject]` parameter is resolved at runtime |
| `ScalarParameter` | a scalar or untyped constructor parameter |
| `DefaultParameter` | a class-typed constructor parameter with a declared default |
| `VariadicParameter` | a variadic constructor parameter whose explicit arguments are selected at runtime |
| `DependencyCycle` | the class takes part in a cycle |
| `NoPlan` | the planner never described it |
| `Dependency` | one of its constructor dependencies could not be compiled |

Which makes "these classes must compile, fail the build otherwise" a few lines:

```php
$report = $container->compileReport($mustCompile);

if ($report->skipped() !== []) {
    foreach ($report->explanations() as $class => $why) {
        fwrite(STDERR, "{$class}: {$why}\n");
    }
    exit(1);
}
```

### Finding the classes to compile

Compilation inputs and `ClassSource::classNames()` remove leading namespace separators and deduplicate equivalent names. `\App\Service` and `App\Service` therefore produce one factory entry with the same normalized key.

Everything above takes a `list<class-string>`, and nothing produces that list.
Written by hand it costs maintenance proportional to the size of the
application, and it fails quietly: a class you add and forget to list keeps
resolving through reflection, no slower than before it existed and no faster
than it needs to be. Nothing reports it.

`ClassSource` is where the list comes from instead:

```php
use Gacela\Container\ClassSource;

// Composer's own map — authoritative, no parsing, and already present in the
// deployment where compiling is worth doing.
$container->writeCompiledFactories(
    ClassSource::fromComposerClassmap(),
    'var/container-factories.php',
    $commitSha,
);

// For a dev setup with no optimized autoloader.
$report = $container->compileReport(ClassSource::fromDirectory('src/'));
```

`fromComposerClassmap()` reads `vendor/composer/autoload_classmap.php`, which
Composer writes for `--optimize-autoloader`; pass a path to point at another
one. `fromDirectory()` tokenises the tree rather than loading it, so a file that
declares nothing is never included for whatever it does at the top level.
`fromList()` wraps a list you already have, so one parameter covers every case.

Interfaces, traits and enums are left out of a directory scan: none can ever be
compiled, and listing them would pad every report with refusals you can do
nothing about. Abstract classes are kept — `NotInstantiable` naming one is
useful.

#### Discovery describes; it never resolves

`warmUp()` does **not** accept a `ClassSource`, and the asymmetry is deliberate
rather than an oversight — the signatures are otherwise identical enough to
invite the assumption.

Warming resolves: it runs constructors, which is the point when you are warming
a handful of services you were about to build anyway. Over a discovered set it
is the wrong operation twice over. It would construct the whole application at
build time, opening every connection those constructors open, and it would throw
on the first class whose scalar nothing supplies — and a classmap is full of
those. So a `ClassSource` goes through a describe-only path: reflection only, no
constructor runs, and a class that cannot be planned is skipped rather than
fatal, leaving the compiler as the one place that decides what is compilable.

Passing a list is unchanged, warming included. The two paths differ only in
which classes end up planned: resolving follows bindings, so a bound interface
is planned through to its implementation, while describing follows declared
types.

### Proving it resolves, before it runs

An autowiring container tells you a dependency is missing when a request
reaches it. `validate()` answers the same question at build time, so a deploy
fails instead:

```php
$report = $container->validate([HomeController::class, ApiController::class]);

if (!$report->isValid()) {
    fwrite(STDERR, $report->render());
    exit(1);
}
```

```
14 class(es) checked, 1 problem(s):

[missing-class] App\Contract\Clock: it is an interface and nothing is bound to it
    via App\HomeController -> App\ReportBuilder
```

Or from the command line, where it exits non-zero on any problem:

```
vendor/bin/gacela-container validate
```

**Nothing is constructed.** The container identifies aliases, stored values, factories and scope ownership without invoking them. Validation follows the class-string targets that runtime constructs, instead of rejecting an original abstract or walking a constructor replaced by a stored value or factory. This applies to entry points and nested dependencies, including inherited registrations and scope overrides.

Parameter validation follows runtime selection: named values, including `null`, use the actual consumer with the declaring class as fallback. Type contextual bindings use the actual consumer only. Unregistered class types with defaults keep those defaults; explicit registrations and contextual targets are still checked. These rules cover constructors and injected setters, and type contexts also apply to injected properties. No binding factories run.

Class-string targets still have their constructors and injected members checked. Registering a singleton does not hide an invalid constructor before that singleton has been created. Factory return values remain outside what validation can prove without running application code.

Validation follows constructor parameters, injected properties and injected method parameters, including their transitive dependencies. It also rejects readonly injected properties and non-public or static injected methods. No constructors, setters or binding closures run.

It reports what is decidable ahead of time:

| Problem | Meaning |
|---|---|
| `MissingClass` | the class does not exist, or is an interface with nothing bound to it |
| `NotInstantiable` | abstract, or a non-public constructor, with nothing bound |
| `UnresolvableParameter` | untyped, or a scalar with no default and no contextual binding |
| `DependencyCycle` | the class takes part in a constructor or member injection cycle |
| `InvalidInjection` | an injected property or method cannot be used at runtime |

Each issue carries the `chain` that reached it, because "which of my entry
points does this break" is the question a build is actually asking. A cycle is
reported rather than thrown — the point is to list every problem, not stop at
the first.

It does not predict what a closure binding returns. Only running that can
settle it, and guessing would make this a second resolver, which is the thing
[the compiled file is careful not to be](#generated-constructor-code).

### Compiling from the command line

Everything above needs a bootstrap script that builds a container, points it at
some classes and calls the write methods with a stamp. That script is the same
in every application, so it ships as one:

```
vendor/bin/gacela-container compile \
    --plans=var/container-plans.php \
    --factories=var/container-factories.php \
    --stamp=$(git rev-parse HEAD)

vendor/bin/gacela-container report --strict
```

`compile` writes either file or both and says what it wrote — how many classes
were discovered, how many factories were generated, how many were refused.
`report` prints the same verdict `compileReport()` returns, one line per refusal
with its `CompilationSkipReason`, and `--strict` exits non-zero if anything was
refused, so a build can assert that a class it expects to be compiled actually
is. `--strict` takes no value: forms such as `--strict=true`, `--strict=1` and `--strict=false` are rejected. Omit the flag to disable strict reporting.

#### It has to build *your* container

```php
<?php // gacela-container.php

use Gacela\Container\ClassSource;

return [
    'container' => static fn () => require __DIR__ . '/config/container.php',
    'source'    => ClassSource::fromDirectory(__DIR__ . '/src'),
    'plans'     => 'var/container-plans.php',
    'factories' => 'var/container-factories.php',
];
```

The `container` key is the part that cannot be inferred, and it is not a
convenience. The generator [refuses a bound class](#what-it-will-not-compile)
precisely because a binding can change after compilation — so a container built
without your `bind()` calls does not refuse them. It generates a `new` for a
class your application binds, writes it out, and that file is then installed into
a container that *does* bind it. Naming a callable that returns the configured
container is what stops that.

Everything in the file is a default the command line can override, so CI and a
developer's shell run the same thing without repeating the flags.

Array configurations accept only `container`, `source`, `plans`, `factories` and `stamp`. Unknown keys are errors, including misspellings such as `factorys` and `stmap`. The optional `plans`, `factories` and `stamp` values must be strings or `null`; `null` leaves a value unset. Invalid configuration fails before the container factory runs or any output files are written.

#### It does not guess

The command reports mistakes that could otherwise silently change its output:

- **An unknown option is an error.** `--factorys=…` does not quietly write no
  factories and exit 0; it names the option and fails.
- **Value options require `=VALUE`.** `--plans`, `--factories`, `--stamp`, `--source` and `--config` reject bare options and empty values such as `--factories=` before reading configuration or writing files. Omit an option to use its configured default.
- **Classes that could not be autoloaded are reported.** Discovery reads
  declarations off disk, planning needs them loaded, and a `report` that finds
  200 classes and can load none of them otherwise prints a cheerful zero having
  done nothing. It says so instead.

Omitting `--stamp` is legal and mentioned in the output, since the per-entry
source check that replaces it is the slower of the two — see
[staleness](#staleness).

No console framework: the argv parsing is thirty lines, and `psr/container`
stays the only runtime dependency. The CLI is `@internal` — a build tool, not
part of the API surface.

`vendor/bin/gacela-container --version` (or `-V`) prints the installed Composer version, including development versions such as `dev-main`, without loading application configuration. If Composer has no version metadata for the package, it prints `unknown`.

### Skipping work entirely

The compiled cache makes construction cheaper. `#[Lazy]` avoids it altogether
for services a request never reaches — usually the bigger win:

| | mode | peak memory |
|---|---|---|
| Untouched expensive branch, eager | 6.317μs | 12.30mb |
| Untouched expensive branch, `#[Lazy]` | **1.513μs** | **6.45mb** |

Roughly **4x faster and half the memory**, because neither the service nor its
subtree is ever built. The same applies to a class you cannot annotate: register
it with [`lazy()`](bindings.md#deferred-registration). See
[attributes](attributes.md#lazy).

Reproduce any of this with `composer bench`.

## Cache file permissions

Plan and factory caches contain PHP that executes when loaded. Both loaders
check the file before including it. When PHP can read the effective user id,
the cache must belong to that user, and directories in the resolved POSIX path
must be owned by that user or root. On POSIX, files must not be writable by
the group or other users. A directory writable by others must have the sticky
bit set, as a system temporary directory normally does.

Use a private cache directory and generate caches as the account that loads
them. The writers create staging files with mode `0600` before writing code,
then publish the complete file with one rename. Immediately before publication, replacements inherit existing POSIX permission bits when they do not allow group or world writes, including `0600`, `0640` and `0644`. New files and replacements of unsafe writable files keep `0600`, independent of the umask. Writing into an unsafe directory is refused too.

`loadCompiledCache()` and `loadCompiledFactories()` throw a `ContainerException`
for an untrusted file. `PlanCache::fromFile()` treats it as an empty cache and
falls back to reflection. Windows uses its directory access controls; POSIX
permission-bit checks are skipped there. The ownership check is skipped only
when PHP does not provide `posix_geteuid()`.

## Staleness

Shared plans persisted through `PlanCache::writeTo()` use [loaded-release checks](#carry-it-to-the-next-process). The source checks below apply to build-time compiled caches.

Regenerate plan and factory caches when code changes. Each entry records source-file signatures (path, modification time, size and SHA-256 content hash).

A plan records its class, parent classes, interfaces and traits, including nested traits and interface ancestors. Changes to an inherited constructor, an injected property or method, or an inherited injection marker therefore invalidate the plan even when the class's own file is unchanged. A generated factory also records every class inlined into its expression, with each class's source hierarchy.

`loadCompiledCache()` and `loadCompiledFactories()` compare every recorded file without loading those classes. A changed or deleted file drops only the affected entries; unrelated entries remain available. A dropped entry uses normal runtime resolution when requested. Internal classes have no editable source file and retain their entries.

Writers omit a user class when any required source cannot be verified, including classes defined through `eval()` or removed deployment files. Per-entry checks reject null or missing source stamps. Native internal classes remain cacheable.

The content hash also detects same-size edits with preserved timestamps, including reproducible builds and edits within one second. Each source file is checked once per cache read or write. Regenerate existing cache files after upgrading: the source groups use a new format, and older cache formats are rejected. `PlanCache::fromFile()` starts empty for an unsupported format.

### Trading the per-entry check for a build stamp

The check reads metadata and hashes each distinct source file once. For large maps this can cost more than the reflection it saves, so pass a **build stamp** instead —
a deploy id, a commit sha, anything that changes when the code does:

```php
// build step
$container->writeCompiledCache([UserService::class], $file, getenv('DEPLOY_SHA'));

// runtime
$plans = Container::loadCompiledCache($file, getenv('DEPLOY_SHA'));
```

| At write | At load | Result |
|---|---|---|
| no stamp | no stamp | every entry checked individually |
| stamp | same stamp | file taken whole, no per-entry `stat` |
| stamp | different stamp | file discarded whole, everything reflects |
| stamp | no stamp | every entry checked individually |
| no stamp | stamp | every entry checked individually |

So the stamp is a promise: *this file belongs to this build*. It is the cheaper
trade when the deploy id is trustworthy, and one comparison per process instead
of one per class. Both `writeCompiledFactories()` and `loadCompiledFactories()`
take it the same way.

A file written by a different version of this package is refused with a
`ContainerException` rather than half-read — it is a build artifact tied to the
version that produced it.

## Releasing a container

Dropping the last reference to a container frees it and everything it owns
immediately, by reference counting. Nothing waits for the cycle collector, so a
long-running worker that creates a container or a [scope](scopes.md) per request
does not accumulate them, and may run with `gc_disable()`.

This was not always true: three collaborators used to hold a strong reference back
to the container, making every container a cycle of nine objects. Cold containers
built and dropped in a loop retained about 1.6kb each until the collector ran —
1.51mb per thousand — and an explicit `gc_collect_cycles()` did not return all of
it, leaving around 120kb per thousand behind. The same loop retains nothing now, at
any count (PHP 8.5, `gc_disable()`, `memory_get_usage()` against a warmed baseline).

None of the benchmarks on this page can see that difference — `phpbench` calls
`gc_disable()` in its executor template, so a cycle simply accumulates for the
length of the run. It is covered by tests asserting on `WeakReference::get()`
instead, which is the only thing that distinguishes "released" from "unreachable
but still allocated".

The one deliberate hold is an **uninitialized lazy instance**: first touch is what
resolves its dependencies, so it keeps its container alive until then. Touching it
ends the hold.

## Reproducing the figures above

```bash
composer bench
```

Every figure on this page is a mode of iterations, never a mean, and the suite
re-runs any iteration deviating 5% or more from the mean of its set.

**Discard the first run of a session.** With a cold opcache and page cache it
measures several times noisier than the second — up to ±40% relative standard
deviation against ±8% on the same subject moments later — which is enough to
swamp the differences this page reports. Run it twice and read the second.

### The warm path builds straight to `new`

Once a class has been proven buildable from its constructor alone, the container
memoizes a closure that constructs it and its whole subtree directly, and the
resolution path comes off the graph:

| | |
|---|---|
| warm four-level chain, before | 1.475μs |
| warm four-level chain, now | **0.656μs** |

That is **−54%**, and past what generated factories achieve with the same
reflection already cached — which confirms the remaining cost was dispatch
rather than work.

**A builder is composed on the second construction, not the first.** Composing
one walks the whole graph below a class and allocates a closure per node, which
costs more than the single construction it would replace — so a container that
builds a class once never earns it back, and a fresh container per request is a
shape this has to be free for. The first construction records that it happened
and takes the ordinary path; the second composes; the third onwards is the
figure above.

That was not so in 2.0.0, where composition happened on the first construction
and cold resolution paid **+9–19%** for a builder it used once
([#181](https://github.com/gacela-project/container/issues/181)). Cold
resolution is now within **+2–5%** of 1.5.0, and a class that *refuses* a
builder within **+2–3%**. Nothing on the settled path calls into the resolver to
ask: a composed builder and a refusal are both read inline.

A builder is only installed when nothing about the graph can be influenced by
configuration. It is refused for a class that is bound, `lazy()`-registered or
`#[Lazy]`, abstract, has `#[Inject]` parameters, properties or methods, or takes
a scalar, untyped, or defaulted class parameter. Refusal propagates, so one unbuildable class
disqualifies everything above it. A scope never uses one, and any contextual
binding disables the mechanism outright.

Registering anything drops every builder. And every wrong answer falls back to
the ordinary resolution path rather than producing a wrong object, which is what
makes a second construction path defensible at all.

### What 1.5.0 cost the warm path

Warm resolution of a four-level chain is **~4.4% slower in 1.5.0 than in 1.4.0**
(1.615μs → 1.692μs; 20 paired samples, 19 of 20 pairs slower, t = 7.15). Figures
on this page were taken before that and are otherwise unchanged.

There is no single change to point at. Call-count tracing shows both versions
making the *same* calls per warm resolve — 48 against 49, the one difference
being a memoized `isInstantiable()` guard. Two candidate causes were built and
measured neutral.

What did change is how much compiled code those identical calls live in. Code
actually loaded to perform one warm resolve, with comments stripped, grew
**14%** — and `DependencyResolver`, the hot class, grew 30%, which is 62% of the
total. Almost all of that is surface a plain `get()` never executes: the
describe-only planner behind `validate()` and discovery, the callable-plan memo,
and method injection's scanning.

That is correlation rather than proof, and it is recorded here rather than
chased: splitting the cold surface out of `DependencyResolver` is worth about 1%
by the same ratio, which is at the edge of what the harness below can resolve,
in exchange for restructuring the most safety-critical class in the library.

4.4% is what this release cost, and it bought `validate()`, the CLI,
`ClassSource`, method injection, `FullContainerInterface`, the decorator seams,
two memory-retention fixes and YAML definitions.

### Where 2.x stands against 1.5.0

Measured on the current release against 1.5.0, 20 paired samples per subject:

| warm subject | | builder |
|---|---|---|
| four-level chain | **−57.2%** | composed |
| no dependencies | **−16.7%** | composed |
| bound dependency | +3.2% | refused |
| `#[Inject]` parameter | +2.1% | refused |

The split is the whole story: a class the builder composes for is between a
sixth and a half faster than it was, and a class it refuses is 2-3% slower.
Cold resolution is within ±5% either way.

That remainder is **not** the builder. With `argBuilderFor()` taken off the
construction path outright, 2.x still measures +0.2% to +2.3% against 1.5.0 on
the same subjects — about half the pairs each way, so at the edge of what this
harness resolves. It is the same shape #163 records for 1.4.0 → 1.5.0: identical
work, more compiled code around it, no single hot spot to remove.

It is documented rather than chased, for the reason given above — the candidate
fix is worth about 1% and costs a restructuring of `DependencyResolver`. If you
resolve mostly bound interfaces and nothing else, 2.x is a few percent slower
than 1.5.0 and [generated factories](#generated-constructor-code) are the answer
rather than a version pin.

### Comparing a change against main

```bash
composer bench:compare              # against main
composer bench:compare -- origin/main
BENCH_FILTER=benchResolve composer bench:compare
```

Measures the merge base, then the working tree, and prints both columns — with
the warm-up discard already in place, which is the step that matters. Comparing
a cold run against a warm one reports a regression that is not there and hides
one that is; every performance change here has hand-rolled this comparison, and
the ones that skipped the warm-up read as much as 7% out.

For an effect under about 5%, run it several times and compare **pairs** rather
than blocks: measure the base and the candidate back to back, repeatedly, and
read the mean of the per-pair differences. A machine drifts over minutes, so
comparing a block of base runs against a block of candidate runs lets the drift
land on one side — which is how a 4.4% regression was first reported as 7%.

Uncommitted work is measured, not lost: the script stashes it, checks the ref
out, and puts it back.

### What is gated, and at what

The benchmark job is **required**. It was advisory pending a measurement of the
false-positive rate, which #132 supplied, and in the meantime a 12% regression
landed with the job green.

Every subject carries two assertions, declared on the class so that a new
benchmark is gated by existing — a contributor has to argue their way *out* of a
gate rather than into one:

| Gate | Threshold | What it is for |
|---|---|---|
| `time.avg` | ±20% | The cliff: a collapse like the +17–41% in #45. It cannot catch drift, and does not pretend to. |
| `mem.peak` | ±5% | Deterministic — no scheduler, no cache state, no neighbours — so it is held far tighter than any timing can be, and it is what half the recent performance work was actually about. |

**Timing on a shared runner cannot be gated tighter than that**, and the number
comes from the runner rather than a laptop. A tighter per-subject budget of ±7%
was tried and removed: a push to `main` compared a commit against *itself* —
byte-identical code — and still reported **+7.6% to +12.7%** on four subjects.
Any time gate under roughly ±20% here fires on the machine, not on the change.

So a 12%-scale drift like #150's is **not** caught by CI. The honest ways to
catch that are the memory gate above, which is deterministic, and measuring it
deliberately with `composer bench:compare` — paired and interleaved, which is
what makes a small effect legible at all.

The baseline comes from the merge base's `src` and `benchmarks`, not from a
stored file — so it is always taken *after* whatever already landed, and a
regression that was reviewed and accepted does not re-fire on the next PR.

The comparison table is posted on the pull request itself, pass or fail. A
regression is exactly when the numbers are worth reading, and a job log is not
where anyone reads them.

## Related

- [Resolving services](resolution.md)
- [Managing services & introspection](services.md)
