# Changelog

Notable changes to `gacela-project/container`.

Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).
Versioning: [Semantic Versioning](https://semver.org/) from 1.0.0 — see the
[BC policy](docs/backward-compatibility.md).

**Breaking changes are marked ⚠.**

## Unreleased

### Changed

- ⚠ **Bindings and factory values:** invokable objects in `bind()`, `singleton()` and typed `give()` stay shared; use closures for invokable factories. Callable arrays remain factories, and registered strings remain class names. Factory results, including scalars, arrays, `null` and class-name strings, pass through unchanged; singletons memoize them. See [factory results](docs/bindings.md#factory-results) and migrations for [invokable objects](UPGRADE.md#invokable-object-bindings) and [factory results](UPGRADE.md#binding-factory-results).
- ⚠ **Optional dependencies:** registrations override class parameter defaults; unregistered types keep their defaults through repeated and generated resolution (`DefaultParameter`). Use a named contextual value when the default must win. See [resolution precedence](docs/resolution.md#a-registration-answers-a-constructor-parameter-too), [compiler limits](docs/performance.md#what-it-will-not-compile) and the [migration](UPGRADE.md#optional-class-dependencies).
- ⚠ **Extension registration:** `extend()` rejects `bind()` and `singleton()` registrations with `ContainerException`. Use `set()` for services that need decoration. See the [migration](UPGRADE.md#extending-bindings).
- ⚠ **Service keys:** use explicit string/integer IDs for array reads, writes, `isset()` and `unset()`; empty-string IDs remain valid. Append syntax and other key types throw `TypeError`. `taggedByKey()` requires names from `taggedKeys()`; numeric positions throw `ContainerException`, while names such as `'01'` remain valid. Definition maps accept decimal-integer IDs such as `'404'` and return them as strings; non-empty lists remain invalid. See [array access](docs/resolution.md#array-access), [keyed tags](docs/bindings.md#keyed-tags) and the [migration](UPGRADE.md#named-tag-lookups).
- ⚠ **Shared plan persistence:** pass the same non-empty loaded-release stamp to `PlanCache::writeTo()` and `PlanCache::fromFile()` to persist user-class plans. Readers without the matching stamp discard user-class plans. Unstamped writes retain native internal-class plans; in-memory sharing is unchanged. See the [migration](UPGRADE.md#persisted-shared-plans-require-a-release-stamp).

### Fixed

- A service with `__invoke()`, or a closure, that a definition passed to `set()` returned is the same on every `get()`. From the second read on, the container called it and returned the result instead
- `PlanCache::count()` leaves out user classes in a cache that `fromFile()` read without a build stamp, since `writeTo()` does not save them. Code that writes the file when the count grows wrote it again on every request
- **Numeric ids:** `stats()` and `getStats()` work when an id is a numeric string, such as `'404'`. They stopped with a `TypeError`, and `getRegisteredServices()` returned that id as an integer.
- **Compilation inputs and reports:** normalize leading namespace separators, deduplicate equivalent names, refuse missing requested classes and exclude unrelated warmed plans. `wasCompiled()` checks the compiled set. See [class sources](docs/performance.md#finding-the-classes-to-compile) and [reports](docs/performance.md#asking-why).
- **Generated factories:** shared dependency graphs no longer produce exponential source growth; objects remain transient. Consumers with contextual constructor bindings stay runtime-resolved (`ContextualBinding`). See [generated code](docs/performance.md#generated-constructor-code).
- **Release version errors:** missing tags or a latest tag without an `X.Y.Z` version report why the release cannot continue instead of exiting silently.
- **Plan caches:** omit unverifiable user sources. Stamps cover inherited declarations, traits, interface markers and inlined factory dependencies; SHA-256 detects same-size edits with preserved timestamps. Missing stamps discard affected entries. Each source file is checked once per operation. Regenerate older formats. See [compiled plans](docs/performance.md#compiled-container-cache), [shared caches](docs/performance.md#one-plan-cache-for-several-containers), [staleness](docs/performance.md#staleness) and [regeneration](UPGRADE.md#cache-source-stamps).
- **CLI option values:** reject bare or empty `--plans`, `--factories`, `--stamp`, `--source` and `--config` before loading configuration or writing output. Omit an option to use its configured default.
- **Dependency resolution:** nested and generated resolution honor receiving registrations, aliases, singletons, contextual bindings, `lazy()` mappings and scope overrides, including concrete-to-subclass bindings. Lifetimes match `get()`. Interface chains preserve terminal lifetimes and scope ownership across direct reads, injection, constructor overrides and dependency graphs. See [interface chains](docs/bindings.md#interface-binding-chains) and [registration precedence](docs/performance.md#registration-still-wins).
- **Contexts and arguments:** contextual types follow the actual consumer through nested constructors, inherited properties and setters. Named bindings use the actual consumer with the declaring class as fallback; child values, including `null`, stay isolated. Named callables remain literal; only closures run. Absent variadics receive no arguments; explicit overrides and contexts still supply one value. Untyped arguments retain positions and named/default values; missing required arguments throw `DependencyInvalidArgumentException`. See [contexts](docs/bindings.md#contextual-bindings), [named values](docs/bindings.md#named-scalar-contextual-bindings), [variadics](docs/resolution.md#variadic-parameters) and their [migration](UPGRADE.md#variadic-dependencies).
- **Method injection:** inherit `#[Inject]` from interfaces and non-private parent methods, using implementation parameters once, including cached plans and lazy initialization. See [method injection](docs/attributes.md#on-methods).
- **Release prechecks:** pending or failing CI stops the release before backups, release notes or changelog changes, so a retry starts with a clean working tree.
- **Validation:** honor registrations, aliases, scope ownership, defaults and contextual selections, including named `null`, at roots and nested dependencies. Check effective class-string targets, injected properties, setter parameters, transitive dependencies and cycles without constructing services or invoking factories. Invalid injected members report `InvalidInjection`. See [validation](docs/performance.md#proving-it-resolves-before-it-runs).
- **Aliases and stored values:** chains honor scope overrides and late parent changes; cycles throw `ContainerException`. `set()` and array writes use canonical IDs, preserving freezing and extensions. `bound()` recognizes aliases while unregistered autowirable classes stay unbound. Stored `null` counts as registered, freezes on read and shadows autowiring and parent values, including through `load()` and shared definitions. See [aliases](docs/bindings.md#service-aliasing), [presence checks](docs/bindings.md#conditional-registration) and [definitions](docs/definitions.md#entry-forms).
- **Hooks and shared services:** `afterResolving()` runs once per object, including nested and parent-provided services, with shared-object re-entry. `forget()` and `remove()` evict class/callable singleton values while keeping registrations. Failed hooks allow retries; failed `make()` overrides preserve shared services. See [resolution hooks](docs/services.md#resolution-hooks).
- **CLI configuration:** reject unknown config-file keys and non-string path or stamp values before building the container or writing output. Optional `null` values still use command defaults.
- **Scopes and facades:** scopes inherit `factory()`/`protect()` marks, including late marks, while child marks stay isolated. Locally stored factories receive their storing scope. Callable singletons release owners without cycle collection. `withSelfReference()` uses live or replacement facades, then falls back to the owner for closure bindings and callable singletons. See [closure marks](docs/scopes.md#closure-marks) and [scope disposal](docs/scopes.md#disposal-is-dropping-the-reference).
- **Extension values:** keep callable arrays literal, reject callable strings and preserve factory behavior for other IDs and descendants. Object factories still supply their results. Failed scheduled extensions restore registrations, clear pending callbacks and permit retry. See [extensions](docs/services.md#extending-services).
- **Lazy services:** `#[Lazy]` and `lazy()` preserve defaults and injection without `__construct()`. Combined `#[Singleton] #[Lazy]` shares one instance across direct/nested reads, initializes once and preserves contextual targets and caches across scopes. Unsupported internal ancestors use eager construction and injection, preserving factory results; supported `stdClass` descendants stay lazy. PHP 8.3 retains eager sharing. Incompatible callable proxy results raise `ContainerException` on first use. See [lazy objects](docs/attributes.md#lazy) and [combined attributes](docs/attributes.md#combining-with-other-attributes).
- **Cycles and invalid targets:** interface-to-class binding cycles and recursive constructor factories raise `CircularDependencyException` with usable retries. Finite overrides, published/replaced registrations and contextual decorators remain valid. `make()` reports missing classes with `DependencyNotFoundException` and unusable classes with `ContainerException`; user constructor exceptions propagate. Invalid nested targets use container exceptions. Missing parameter/property types raise `DependencyNotFoundException` and recover after declaration with existing/shared plans; `self`/`parent` keep their declaring-class meaning. See [errors](docs/error-handling.md), [cycles](docs/error-handling.md#circulardependencyexception) and [plan caches](docs/performance.md#process-global-caches).
- **CLI version:** `--version` and `-V` include the installed Composer version, with `unknown` when version metadata is unavailable.
- **Callable tracking:** repeated handlers share stable signature entries; anonymous closures add none. See [statistics](docs/services.md#introspection).
- **Definition files:** JSON and YAML reject factory and singleton callable arrays; PHP files and direct `load()` retain support. Unsupported YAML PHP tags raise `ContainerException` instead of becoming `null`. Null tags, including an empty YAML `tags:`, raise `ContainerException` before registering the entry. See [formats](docs/definitions.md#from-a-file).
- **CLI reporting:** reject values on `--strict`; use the bare flag to enable it. See [CLI compilation](docs/performance.md#compiling-from-the-command-line).

### Security

- Cache loaders reject foreign-owned or group/world-writable PHP files and untrusted paths before execution. Writers stage privately, publish atomically and preserve safe existing POSIX modes; new or unsafe files use `0600`, independent of the umask. See [cache permissions](docs/performance.md#cache-file-permissions) and the [migration](UPGRADE.md#cache-ownership-and-permissions).

### Internal

- Shared Claude/Codex instructions and skills live in `.agnostic-ai/`, using global agnostic-ai **0.90.0** and ignored generated output. See [contributor setup](.github/CONTRIBUTING.md#claude-and-codex-setup).
- Mutation testing runs manually outside pull-request and push CI. Development constraints also accept Infection **0.35**. See [mutation testing](.github/CONTRIBUTING.md#mutation-testing).

## [2.3.1](https://github.com/gacela-project/container/compare/2.3.0...2.3.1) - 2026-12-23

### Fixed

- A class whose constructor or `#[Inject]` method has an object as a default, such as `Money $price = new Money(5)`, is left out of a plan cache. It was written as `Money::__set_state(...)`, so every process that read the file stopped with `Call to undefined method Money::__set_state()`. Gacela 2.8 and 2.9 write this file when their file cache is on: the first request worked and every later one failed, `cache:clear` included. Every process now reads such a class by reflection, also when the default has a `__set_state()` method. Enum, scalar and array defaults are still cached
- `PlanCache::fromFile()` gives an empty cache after any read failure, such as a damaged file or one that 2.3.0 wrote with an object default. An application that already fails works again after the update, with no file to delete by hand. A file that `writeCompiledCache()` or the command line wrote with an object default still has to be generated again
- `PlanCache::count()` leaves out the classes that `writeTo()` cannot save, so code that writes the file when the count grows does not write it on every request

## [2.3.0](https://github.com/gacela-project/container/compare/2.2.0...2.3.0) - 2026-10-04

### Added

- `PlanCache::writeTo()` and `PlanCache::fromFile()` carry a plan cache from one process to the next. Under PHP-FPM every request started by reflecting the same classes again; a request can now write what it planned and the next one start from it, with nothing resolved to produce the file. It is the `writeCompiledCache()` format, so an entry whose class changed is dropped on read. `fromFile()` gives an empty cache for a missing, unreadable or foreign file instead of throwing. `writeTo()` leaves out a class whose file changed after the cache was created, since a process that lived across a deploy holds a plan of the constructor it loaded, not of the file on disk

### Documentation

- `docs/bindings.md` described `has()` and `bound()` wrongly: `has()` is true for anything `get()` can return, an autowirable class included, and `bound()` only for a registration. Its alias example promised the same instance, which holds only for a shared target
- `ContainerInterface::set()` said an instance cannot be overridden; it can until it is first read
- `forget()` is listed in the API reference, which also says why it is on `Container` and not on `ContainerInterface` until 3.0
- The README links Gacela's container wrapper instead of a line number in a file that has since changed

### Changed

- `compileReport()` says an interface with nothing bound to it is one, instead of calling it "not a loadable class"
- PHPStan keeps its result cache in `.cache/phpstan`, so several checkouts analysing at once no longer share one in the system temp directory, and `composer phpstan` runs with a 1GB memory limit: a cold run ran its worker out of the default 128MB, which `composer test` reported as an internal error

### Fixed

- A compiled cache file is written beside its target and renamed over it. It was written in place, so a request that included it during a write could read half a file and fail with a parse error
- A constructor parameter with a union or intersection type throws a `DependencyInvalidArgumentException` naming the class and the parameter, instead of a PHP `TypeError` from inside the resolver
- The error for a scalar parameter nothing supplies names the parameter, and suggests `when()->needs()->give()`, `make()` with the value, or a default value. It suggested `= 'default'` for any type, which does not compile for an `int` or an `array`
- The error for an interface nothing is bound to names the parameter and class that needed it, prints the resolution chain, and links the container's own docs instead of Gacela's. `getOrFail()` on such an interface says to bind it
- Every resolution chain in an error starts at the class that was asked for. The first class was missing
- A `#[Lazy]` or `lazy()` class with no instance properties is constructed. PHP treats a lazy object with no properties as initialized the moment it is created, so the constructor never ran, and a `lazy()` factory was never called: the caller got an unconstructed object. Such a class is now built straight away
- `make()` with parameters resolves the id the way `make()` without them does: through an alias, then a class-string binding, here or in a parent scope. It built the id as given, so `bind(Cache::class, Redis::class)` followed by `make(Cache::class, ['host' => 'b'])` failed with `Cannot instantiate interface Cache`, and an alias failed with a reflection error. A caller that relied on getting the unbound class back now gets the bound one
- ⚠ `make()` throws `DependencyInvalidArgumentException` when a parameter key matches no constructor parameter, naming the class, the unknown keys and the parameters it has, with a suggestion when one is close. A misspelled key such as `['hots' => 'z']` was ignored, and the parameter was autowired or given its default. A caller that passed extra keys on purpose now has to drop them
- A constructor parameter typed as a shared service gets the instance `get()` returns. In a root container, a `#[Singleton]` class, a class registered with `singleton(Foo::class)`, and both names of `singleton(Cache::class, Redis::class)` were built fresh for every parameter, so a consumer and `get()` held different copies. A scope already shared them. A caller that relied on each consumer getting its own copy has to stop registering the class as shared

### Performance

- A container built from compiled plans no longer reflects at all. A plan already carried a class's `#[Inject]` properties and methods, but the code that asks whether a class has any read its own memo instead, and `#[Lazy]`, `#[Singleton]` and `#[Factory]` were not in the plan, so every class was reflected again on the request that loaded the cache. Plans now record the three attributes, and every reflection memo reads the plan first. Measured on a Gacela application under PHP's built-in server with opcache and preloading: a request with the cache loaded went from about 2.5% to about 7% faster than one without
- `loadFile()` and `loadCompiledCache()` no longer call `is_readable()` before reading. Unlike `is_file()`, it is not answered from PHP's stat cache: it was a system call on every load, about 6μs on macOS, more than reading an opcached file. An unreadable file is still reported as unreadable, found by the read instead
- `get()` and `make()` no longer call into the `afterResolving()` machinery when no hook is registered, which most containers never do: `get()` of a stored instance is about 12% faster. Measured interleaved against `main` with phpbench, PHP 8.5, no opcache

## [2.2.0](https://github.com/gacela-project/container/compare/2.1.0...2.2.0) - 2026-10-04

### Added

- `Container::forget($id)` drops what was built for an id and keeps how to build it: a closure-registered service is built again on the next `get()`, a `factory()` is left as it is

### Fixed

- A constructor parameter typed with a class or interface that does not exist is reported as missing, with a pointer to the import and the autoloader. It was reported as a scalar, with advice to give it a default value, which no class-typed parameter accepts
- An `afterResolving()` hook that throws no longer deletes the registration of a service registered with a closure or a `factory()`. The closure had been replaced by the instance it built, so removing the instance removed the service, and every later `get()` found nothing

## [2.1.0](https://github.com/gacela-project/container/compare/2.0.2...2.1.0) - 2026-08-17


### Fixed

- A service registered under an id is now what a **constructor parameter** naming that id gets, not only what a direct `get()` returns. Nested resolution consulted the bindings alone, so a stored instance, a `factory()`, a `protect()`ed closure, an `extend()`ed service, a `['value' => …]` definition and every `alias()` were invisible to it: the container autowired a second copy of the class instead, and where the class could not be autowired the first resolution of an unrelated *consumer* died naming a scalar parameter of a class nobody asked it to build. **Affects callers**, with no code change on their side: see [UPGRADE.md](UPGRADE.md#a-registration-now-answers-a-constructor-parameter-too) ([gacela#885](https://github.com/gacela-project/gacela/issues/885))
- A **scope** answered most of these already, by delegating an id it does not own to its parent — but not `alias()` whose target is an autowirable class, which the delegation test reports no ownership of. `alias(RepositoryInterface::class, InMemoryRepository::class)` resolved directly on the scope and threw as a parameter
- A facade dropped after `withSelfReference()` falls back to the container for everything the resolver invokes, as it already did for `get()` — a nested closure binding used to be handed `null` instead
- `gacela-container --help` lists `validate` under USAGE, which had it in COMMANDS only, so the two halves of the help disagreed
- `Container::loadFile()`'s docblock no longer calls YAML "a userland concern — there is no parser here". It has read `.yaml`/`.yml` since 1.5

### Internal

- The argument-builder optimisation refuses a class the container holds an id for, alongside the bound ones it already refused: flattening it to a plain `new` would make a consumer's second construction disagree with its first
- CI's matrix tests the dependency floor rather than resolving `highest` twice: `composer.lock` is gitignored — correctly, for a library — so three of six jobs were duplicates ([#187](https://github.com/gacela-project/container/issues/187))
- Dropped `psalm/plugin-phpunit`, which types test code that `psalm.xml` never analyses ([#188](https://github.com/gacela-project/container/issues/188))
- The mutation gate has margin again — 89% covered MSI, from tests rather than a lowered bar, after Infection 0.34 scored stricter than 0.31 ([#186](https://github.com/gacela-project/container/issues/186))
- `ArgBuilderTest`'s registration cases resolved before registering, so they asserted against a container that never had a builder, and one ended with a `bind()` that drops the memo whatever the method under test does. They read the memo directly now ([#181](https://github.com/gacela-project/container/issues/181))
- `ValidationReport::render()` and `ValidationIssue::describe()` are asserted exactly; `assertStringContainsString()` held none of the counts, pluralisation or separators in place
- Removed `AliasRegistry::has()` and `DependencyResolver::exportPlans()`, both `@internal` and unreferenced — the first never consulted its parent, so it would have told a scope an inherited alias did not exist
- Dropped two unreachable `??` fallbacks whose only output was a wrong explanation in a compilation report, and a `catch (CliException)` identical to the `catch (Throwable)` below it
- Tag merging, `#[Inject]` reads and "did you mean" rendering had two implementations each; the CLI printed its discovery line in three places
- 22 hand-respelled array shapes now reference the alias they duplicate, and `FactoriesMap`, `ResolvedHook`, `LifetimeFlags` and `CliOptions` name shapes written out up to seven times
- The six constructor-plan type aliases moved to `PlanRegistry`, which holds them, from `DependencyResolver`, which builds them; `src/`'s runtime class graph is acyclic as a result

### Documentation

- Where 2.x stands against 1.5.0, measured rather than asserted: a class the argument builder composes for is 16.7% to 57.2% faster, one it refuses 2-3% slower, and the residual is not the builder but the diffuse cost [#163](https://github.com/gacela-project/container/issues/163) already records for 1.4.0 → 1.5.0. Documented rather than chased — the candidate fix is worth about 1% and costs a restructuring of `DependencyResolver` ([#189](https://github.com/gacela-project/container/issues/189)). See [performance](docs/performance.md#where-2x-stands-against-150)

## [2.0.1](https://github.com/gacela-project/container/compare/2.0.0...2.0.1) - 2026-08-01

### Performance

- Cold resolution is no longer 9-19% slower than 1.5.0. 2.0.0 composed a constructor closure on a class's *first* construction, so a container built per request paid for a builder it used once; it is composed on the second now, and nothing on the settled path calls into the resolver to ask. Cold is within +2-5% of 1.5.0, warm resolution of a four-level chain stays ~57% faster, and a class with no dependencies is 17% faster ([#181](https://github.com/gacela-project/container/issues/181), [docs](docs/performance.md#the-warm-path-builds-straight-to-new))

## [2.0.0](https://github.com/gacela-project/container/compare/1.5.0...2.0.0) - 2026-08-01

Upgrading from 1.x? See [UPGRADE.md](UPGRADE.md). **This is a major release** —
`release.sh` auto-bumps the minor, so pass the version explicitly.

### Changed

- ⚠ `ContainerInterface` gained `createScope()`, `provides()`, `stats()`, `lazy()`, `load()`, `loadFile()`, `taggedByKey()`, `taggedKeys()`, `dependencyGraph()`, `compileReport()`, `writeCompiledFactories()`, `useCompiledFactories()`, `validate()` and `withSelfReference()`. Affects implementers only. `FullContainerInterface` is now a deprecated empty alias of it, removed at 3.0
- ⚠ `load()` and `loadFile()` return the ids they registered, `void` before — reading them back off the container misses aliases. Affects implementers only
- ⚠ `ContainerStats::memoryUsageBytes` is renamed `processMemoryBytes`, and `memoryUsageFormatted()` to `processMemoryFormatted()` — 1.5 documented the rename for this release. The value is unchanged: it always was `memory_get_usage(true)` for the whole process, and the old name invited reading it as this container's footprint. `getStats()` keeps its `memory_usage` key, that array shape being excluded from semver
- ⚠ `afterResolving()` on a class or interface id fires for every resolved instance, not only an exact `get()` of that id. **Affects callers**, with no code change on their side. `make()` with overridden arguments now fires hooks too, and a throwing callback removes the instance. See [services](docs/services.md#resolution-hooks)
- A subclass of `#[Inject]`, `#[Singleton]`, `#[Factory]` or `#[Lazy]` is honoured, so a consumer can re-present them under its own namespace: the four are no longer `final` and reads match on instance rather than exact name. See [attributes](docs/attributes.md#re-presenting-these-under-your-own-namespace)

### Added

- `Container::validate()` proves classes resolve without resolving them, so broken wiring fails a deploy instead of a request — a missing class, an unbound abstract, an unsuppliable parameter or a cycle, each with the chain that reached it. `gacela-container validate` exits non-zero. See [performance](docs/performance.md#proving-it-resolves-before-it-runs)
- `Container::withSelfReference()` hands a decorator's facade to service closures instead of the inner container, replacing the re-wrapping that silently dropped `factory()` and `protect()` marks. Held weakly, so no cycle
- `loadFile()` reads `.yaml` and `.yml` when `symfony/yaml` is installed — a `suggest`, never a dependency, so `psr/container` stays the only runtime requirement. See [definitions](docs/definitions.md#yaml-if-you-already-have-a-parser)

### Performance

- Warm resolution memoizes a per-class constructor: a four-level chain **1.475μs → 0.656μs (−54%)**, `make()` −53%. Cold paths pay **+7 to +11%**, so a long-lived container wins and a per-request one does not. Anything configuration can influence keeps the normal path. See [performance](docs/performance.md#the-warm-path-builds-straight-to-new)
- Recorded, not fixed: 1.5.0 was ~4.4% slower than 1.4.0 on the warm path with no single cause — same call counts, 14% more compiled code. Measured against a different baseline than the entry above, so the two do not net. See [performance](docs/performance.md#what-150-cost-the-warm-path)

### Fixed

- `factory()` and `protect()` held closure marks strongly and never released one, so a container retained every closure it was handed and everything each closed over — 5000 unregistered ones held 2.3mb. Both are `WeakMap`s now
- `give(null)` threw instead of injecting `null`: the lookup used `isset()`, which reports a bound `null` as absent. For a type need it is refused with a message saying why. See [bindings](docs/bindings.md#named-scalar-contextual-bindings)

### Internal

- The benchmark job compared `main` against itself on pushes — byte-identical code reported **+7.6% to +12.7%**, which is the shared-runner noise floor. It runs on pull requests only now, and the ±7% per-subject budget is gone; the ±20% cliff and ±5% memory gate remain

## [1.5.0](https://github.com/gacela-project/container/compare/1.4.0...1.5.0) - 2026-08-01

### Added

- `FullContainerInterface` — the whole of what a `Container` does, as a contract. Eleven methods were reachable only through the concrete `final class Container`, so following the library's own advice and depending on the interface cost you scopes, definitions-as-data, lazy registration, keyed tags, typed stats and everything about compiled factories. **`ContainerInterface` is untouched**, so the 1.x promise that nothing is added to it holds literally and no existing implementor is affected. `createScope()` is typed `static`, so a decorator's scope is a decorator. These move onto `ContainerInterface` at 2.0 and this name stays as a deprecated alias, so code written against it now does not migrate twice. See [api reference](docs/api-reference.md#what-the-interface-guarantees)
- `#[Inject]` works on a public method, so the container can call a setter: `#[Inject] public function setClock(Clock $clock): void`. Arguments resolve through the same path a constructor's do — contextual bindings, a nested `#[Inject]` naming an implementation, defaults — and the calls run after the constructor and after property injection, in declaration order. A **static or non-public** annotated method is refused by name rather than skipped, since a silently ignored annotation is a dependency that never arrived with nothing to say so. `#[Lazy]` still defers the calls; `ContainerCompiler` refuses the class under a new `CompilationSkipReason::InjectedMethod`. An escape hatch for constructors that are not yours, not an equal alternative — see [best practices](docs/best-practices.md#when-to-reach-for-setter-injection)
- `ClassSource` gives the compile calls somewhere to get their classes from, instead of a `list<class-string>` that nothing produced and every application maintained by hand: `fromComposerClassmap()`, `fromDirectory('src/')`, `fromList()`. Accepted by `compile()`, `compileReport()`, `writeCompiledCache()` and `writeCompiledFactories()` — and deliberately **not** by `warmUp()`, which *resolves*: a discovered set is described instead, so nothing is constructed and an unplannable class is skipped rather than fatal, where warming a classmap would build the application and throw on the first unsatisfiable scalar. Passing a list behaves exactly as before. See [performance](docs/performance.md#finding-the-classes-to-compile)
- `vendor/bin/gacela-container compile|report` ships the bootstrap script every application was otherwise writing by hand. `report` prints a `CompilationSkipReason` per refusal and `--strict` exits non-zero, so a build can assert that a class it expects to be compiled actually is. Configuration is a `gacela-container.php` returning *your* container, which is load-bearing rather than convenient: the generator refuses a *bound* class, so a container built without your bindings would emit a `new` for something the application binds. No new dependency, and `@internal` — a build tool, not a BC surface. See [performance](docs/performance.md#compiling-from-the-command-line)
- `dependencyGraph()` returns the dependency graph as a tree, where `getDependencyTree()` returns a flat deduplicated list — and flattening removes exactly what a dependency inspector is opened for. A `DependencyNode` carries how deep something sits, which constructor parameter asked for it, that several parents pull in the same class, and where a cycle closes; `render()` prints an indented tree you can `echo` from a breakpoint. A cycle is marked and cut rather than thrown, since inspecting a broken graph is precisely when this is reached for. `getDependencyTree()` is unchanged and now derived from the graph, so the two cannot disagree. See [cookbook](docs/cookbook.md#work-out-why-something-resolves-to-the-wrong-thing)

### Performance

- Whether a class carries `#[Singleton]` or `#[Factory]` was cached per container, so every container reflected every class it resolved to re-derive an answer that belongs to the class definition and cannot change while the process runs. The verdict is shared across containers now, and cleared by `resetStaticCaches()` like the other class-shape memos: cold resolution of a four-level chain is 6.0% faster, and ten sibling containers hold 9.4% less peak memory — 16.9% when they also share a plan cache
- `resolve()` re-reflected its callable on every call, so invoking one cost more in `ReflectionFunction` than in the resolution it was feeding. Parameter plans are memoized now — by `Class::method` where the callable has a name, so two instances share one plan, and by the closure itself through a `WeakMap` where it does not. Invoking a one-argument method through the container is 27% faster
- A container built a `TagRegistry` and a `DependencyTreeAnalyzer` whether or not it ever grouped a service under a tag or was asked for a dependency tree, and `createScope()` paid for both per scope — the operation whose whole point is being cheap enough to run per request. Both are built on first use: creating a scope is 10.5% faster and a cold four-level resolve 3.4% faster, for 1% less peak memory
- Reading a stored instance ran `method_exists($instance, '__invoke')` every time, to answer a question its class settles once. Memoized per class now and cleared by `resetStaticCaches()`: reading a `set()` instance is 6.4% faster

### Documentation

- `ContainerStats::memoryUsageBytes` is documented as what it is: `memory_get_usage(true)`, the whole PHP process, not the container. Sat among five container-scoped counters it read as "what this container costs", which is not the question it answers — it moves when anything anywhere allocates, and two containers in the same process report the same number. The value is unchanged, and the field is renamed `processMemoryBytes` at 2.0. See [introspection](docs/services.md#introspection)

### Fixed

- A binding was tested with `is_callable()` before `is_string()` in all three places one is read, including the lookup that runs once per constructor parameter of every node of every graph. On a class-string that a defined function happens to share a name with, `is_callable()` answers *true* and the binding was invoked instead of instantiated — the wrong object, silently, with nothing raised anywhere. Strings are settled as class names now and never reach the function table
- `has()` remembered a negative: an id that was not loadable the first time it was asked about kept answering `false` for the rest of that container's life, contradicting the "only positives are cached" guarantee [`resetStaticCaches()`](docs/performance.md#process-global-caches) documents. A class declared after the first probe — generated code, a `class_alias()`, a suite that declares as it goes — is now seen. The three caches that answered "can this be instantiated?" are also one, answered off the class plan `get()` needs anyway, so a `has()` miss no longer builds a throwaway `ReflectionClass`. The cost is that `has()` on an id that is not a class re-runs `class_exists()` rather than answering from a stale memo, 0.124μs → 0.139μs; `has()` on an autowirable class is unchanged
- Dropping a container released it only when the cycle collector next ran, because three of its collaborators held a strong reference back to it and made every container a cycle of nine objects. `createScope()` documents the opposite, and a worker creating a scope per request accumulated every scope and everything it resolved — forever under `gc_disable()`. A thousand cold containers held 1.51mb that way, ~120kb of it surviving an explicit `gc_collect_cycles()`; the same loop retains nothing now. The back-pointer is one `WeakReference`, so refcounting alone frees a dropped container. An *uninitialized* lazy object is the deliberate exception: it resolves after `get()` returned, so it keeps its container alive until first touch. See [scopes](docs/scopes.md#disposal-is-dropping-the-reference)
- A `bind()` or `singleton()` for a class with a generated factory was silently ignored: `useCompiledFactories()` was consulted before the bindings, so `bind(Mailer::class, LoggingMailer::class)` kept handing back the generated `new Mailer`, and `singleton(Mailer::class)` built a fresh instance per `get()` while the application believed the service was shared. The generator refuses to emit anything for a bound class, so the file always agreed with the container it was written *from* — it just could not speak for the one it was installed into. Registration on the receiving container now outranks a generated expression. See [performance](docs/performance.md#registration-still-wins)

### Internal

- The benchmark job is required rather than advisory, and every subject is gated rather than five of twenty-three: ±20% on time as a cliff detector, ±5% on peak memory, and a tighter ±7% on the five subjects `docs/performance.md` quotes figures for. Both thresholds are declared on the class, so a new benchmark is gated by existing. Verified in both directions — a deliberate 10% slowdown fails and an unchanged tree passes. What makes the gates able to fire at all: iterations deviating 5% from the mean are re-run and CI warms the caches with a discarded run first, so the suite reports under ±3.2% against the ±40% the first `phpbench` invocation of a session used to measure — and one assertion #83 added sat on a *setup* method, asserting nothing. The comparison table is posted on the pull request, and `composer bench:compare` runs the same A/B locally. See [performance](docs/performance.md#what-is-gated-and-at-what)

## [1.4.0](https://github.com/gacela-project/container/compare/1.3.0...1.4.0) - 2026-07-28

### Added

- Keyed tags: `tag(['email' => EmailHandler::class], 'handlers')` and `taggedByKey('handlers', 'email')` resolve *the* handler for a key rather than all of them. Only the entry asked for is built and it comes from the container's own cache, so a keyed tag is a lookup table of ids and not a second place instances live. An unknown key throws naming the keys that exist; `taggedKeys()` lists them. See [tags](docs/bindings.md#keyed-tags)
- `PlanCache` shares one constructor-plan cache between containers that are not related, so sibling roots — one per module — stop re-planning what they have in common: ten containers resolving the same four-level chain go from 55.315μs / 82.61mb to 37.067μs / 45.79mb. Only reflection output travels; bindings, contextual bindings, instances and singletons stay private to each container. See [performance](docs/performance.md#one-plan-cache-for-several-containers)
- `Container::resetStaticCaches()` clears the four reflection caches that outlive every container, for the processes where the set of loadable classes changes: code generation, a cache-warm command, a worker that re-bootstraps. Each cache is documented by lifetime — keyed on a class's shape, so cleared; or on the PHP binary, so recomputed identically. See [performance](docs/performance.md#process-global-caches)
- Compiled entries are stamped with the file their class was declared in, and `loadCompiledCache()` and the new `loadCompiledFactories()` drop the ones whose file has changed: a stale entry behaves exactly like a missing one, so the class falls back to reflection instead of being built with a constructor signature it no longer has. Both sides also take an optional build stamp — a deploy id, a commit sha — validating the whole file in one comparison instead of one `stat` per class. See [performance](docs/performance.md#staleness)
- `Container::compileReport()` says which classes `writeCompiledFactories()` will compile and why it refuses the rest: a `CompilationSkipReason` per refusing branch, and an explanation naming the parameter or dependency. Nothing is written, and `compiled()` is exactly what `writeCompiledFactories()` returns for the same input
- `Container::load()` and `Container::loadFile()` register services from data instead of code — a class-string, or an array with one of `singleton`, `value`, `factory` or `alias` plus an optional `tags` list; `loadFile()` reads `.php` or `.json`. Each entry performs the registration call it stands for, so nothing new happens at resolution time, and later keys override earlier ones. Still no YAML or XML parser and `psr/container` is still the only runtime dependency: parse it yourself and `load()` the array. See [definitions](docs/definitions.md)
- `Container::lazy()` defers construction without `#[Lazy]` on the class: `lazy(Vendor::class)` for a class you do not own, `lazy(Ifc::class, Impl::class)` for an abstract, and `lazy(Impl::class, fn (Container $c) => …)` for a *closure* binding, which `bind()`/`singleton()` always ran the moment the id resolved. Real instances either way, via native lazy objects — no proxy subclass, no new dependency
- The new methods above live on `Container` rather than `ContainerInterface`, which 1.x promises not to extend; they move onto the interface in 2.0

### Fixed

- A `when()` call made after `createScope()` was silently invisible to that scope, which kept resolving the *unbound* implementation — a wrong object injected in production with a green test suite. Late registrations are now handed down to the scopes that already exist, and to theirs, with a scope's own registration still shadowing the parent's; same for `useCompiledFactories()` and `lazy()`, which are copied the same way. Scope handles are weak and the resolution path is untouched, so a dropped scope is still collected and `createScope()` stays constant-time (1.006μs → 1.291μs). See [scopes](docs/scopes.md#what-does-not-fall-through)
- Laziness stopped at the top of a resolution: `#[Lazy]` was only consulted when the class was the id being resolved, so a lazy service injected into another class's constructor was built eagerly along with its whole subtree — the case the attribute exists for. Nested resolution now honours it, for `#[Lazy]` and `lazy()` alike

## [1.3.0](https://github.com/gacela-project/container/compare/1.2.1...1.3.0) - 2026-07-27

### Added

- `Container::createScope()`, returning a child container that resolves everything its parent resolves plus whatever is registered on it directly. Registration is not copied — the scope starts empty and looks upward on a miss, so creating one costs the same whether the parent holds three bindings or three thousand. Anything registered on a scope shadows the parent for that scope alone and never mutates it. Lifetime follows ownership: an id an ancestor owns is resolved by that ancestor, so every scope shares what it produces, while a singleton a scope resolves first belongs to that scope and is released with it. Since a parent keeps no reference back, dropping a scope drops everything it owned, which is what makes it usable as a request lifetime under Swoole, RoadRunner or FrankenPHP. `remove()` and `extend()` deliberately stay local; see [scopes](docs/scopes.md) for the full semantics
- `Container::provides()`, true when a container or one of its ancestors already owns an id — a binding, a stored instance, or a singleton it has resolved. It is the predicate a scope uses to decide whether to delegate upwards, and it fills the gap between `bound()`, which only knows registrations, and `has()`, which is true of anything merely autowirable. Like `stats()` in 1.2.0, both new methods live on `Container` rather than `ContainerInterface`, which 1.x promises not to extend; they move onto the interface in 2.0

### Fixed

- The resolver received the bindings map by value, snapshotting it the first time anything resolved. A `bind()` call made after that point was invisible to nested constructor resolution, so `$c->get(Anything::class); $c->bind(Ifc::class, Impl::class); $c->get(NeedsIfc::class);` threw `DependencyNotFoundException` instead of injecting `Impl` — the same three calls in the other order worked. The map is now held by reference, so late registration is seen

## [1.2.1](https://github.com/gacela-project/container/compare/1.2.0...1.2.1) - 2026-07-27

### Performance

- The instantiability guard added in 1.1.1 built a `ReflectionClass` of its own, duplicating the one the resolver builds a moment later for the same class, and memoized the verdict per container. On a cold container — one built per request, or per resolution — every `get()` therefore reflected twice. The guard now reads the answer off the class plan the resolver already produces, and the verdict is shared across containers. Cold resolution of a class with no dependencies is back to within noise of 1.1.0, from ~20% slower

## [1.2.0](https://github.com/gacela-project/container/compare/1.1.1...1.2.0) - 2026-07-27

### Added

- `#[Inject]` now targets properties as well as constructor parameters, for classes whose constructor is not yours to change. Private, protected and inherited properties are supported; static properties are ignored, and a promoted parameter is still injected only by the constructor. Constructor injection remains the default — see [attributes](docs/attributes.md#on-properties)
- A cycle reached through an injected property still raises `CircularDependencyException`. Property injection runs inside the same resolution stack, so it is deliberately not an escape hatch for the diagnostic
- `readonly`, untyped and scalar-typed `#[Inject]` properties fail with a `DependencyInvalidArgumentException` naming the property and what to do instead, rather than a raw PHP error
- `stats(): ContainerStats` returns the container's counters as a `final readonly` object instead of a shapeless array. Its properties **are** covered by backward compatibility, unlike the array from `getStats()`, and memory comes back as `memoryUsageBytes` (an int, so it can be compared and summed) with `memoryUsageFormatted()` for display. Lives on `Container` only — 1.x promises nothing will be added to `ContainerInterface` — and moves onto the interface in 2.0, replacing `getStats()`. `getStats()` is unchanged and keeps working for the whole of 1.x

### Performance

- Pass the whole class plan into instantiation instead of re-reading it per node, removing an array copy from every step of an object graph. Resolution is 5-8% faster on the chain benchmarks
- Classes without `#[Inject]` properties never enter the injection path: the check is a memoized lookup, not a call, and the property scan is cached per class for the process rather than per container

## [1.1.1](https://github.com/gacela-project/container/compare/1.1.0...1.1.1) - 2026-07-26

### Fixed

- `writeCompiledCache()` and `writeCompiledFactories()` reported success while writing nothing when the target was unwritable. Both now throw `ContainerException`, and check writability before writing rather than relying on `@`-suppression, which an application's own error handler defeats
- `loadCompiledCache()` emitted a raw PHP fatal for a missing or unreadable file, and a `TypeError` when the file returned something other than an array. Both are now `ContainerException` naming the file and how to regenerate it
- `get()`/`make()` on an abstract class, interface or otherwise non-instantiable class threw a raw PHP `Error` from inside the container. Now a `ContainerException`, consistent with `has()`, which already reported them as unresolvable

## [1.1.0](https://github.com/gacela-project/container/compare/1.0.0...1.1.0) - 2026-07-26

Upgrading from 1.0.0? Nothing to do — this release is additive plus one bug fix.

### Added

- `#[Lazy]` defers construction until an instance is first used. You get a real instance of the class, not a proxy subclass, via PHP 8.4 native lazy objects. On 8.3 it is constructed eagerly, which is unobservable apart from the timing
- `writeCompiledFactories()` / `useCompiledFactories()` generate plain `new` expressions for classes whose construction is knowable ahead of time, taking the resolver off the path — roughly 5x faster than reflection on a cold container. Deliberately conservative: bindings, scalars, attributes and cycles are left out and resolve normally

### Fixed

- `extend()` threw instead of scheduling when the id named a class the container could autowire, breaking the documented ability to extend a service before it is defined. Regression from the `has()` change in 1.0.0. `isFactory()` shared the confusion but returned the right answer by accident

### Performance

- Read `#[Singleton]`, `#[Factory]` and `#[Lazy]` in one memoized reflection pass per class rather than a concatenated cache key per attribute. Resolution is faster than before `#[Lazy]` existed

### Internal

- Move code generation and callable-key building out of `Container` into `CompiledCacheWriter` and `CallableKey`
- Extract byte formatting so it can be tested directly, and cover the resolution core's untested branches: 248 tests, Infection gate raised 80 to 87
- Gate three benchmark subjects at 20% over baseline in CI, advisory for now
- Add a cookbook of verified recipes; document every exception with its real message text
- Adopt PHP 8.3 typed class constants and `readonly` where they add type safety

## [1.0.0](https://github.com/gacela-project/container/compare/0.10.0...1.0.0) - 2026-07-26

Upgrading from 0.10.0? See [UPGRADE.md](UPGRADE.md).

### Changed

- ⚠ Require PHP >= 8.3 (was 8.1)
- ⚠ `Container` is now `final` — decorate by composition against `ContainerInterface`, or use `extend()`/`afterResolving()` per service
- ⚠ `has()` answers the PSR-11 question "will `get()` resolve this?", so it is now `true` for autowirable classes. `bound()` is unchanged and remains the check for explicit registration
- ⚠ `ContainerInterface` gained `when()`, `compile()`, `writeCompiledCache()`, `getStats()`, and extends `ArrayAccess`. Affects implementers only
- Every class is marked `@api` or `@internal`; only `@api` is covered by semver. The `getStats()` return shape is excluded

### Fixed

- Use float division in `FuzzyMatcher::calculateSimilarity()` and the stats byte formatter, which relied on implicit int/float coercion

### Performance

- Short-circuit alias resolution when no aliases are registered; it previously cached an identity entry per id, growing unboundedly. Cold-container peak memory drops 4-7%
- Short-circuit `afterResolving()` dispatch when no hooks are registered

### Internal

- CI: test on PHP 8.3/8.4/8.5; add coverage gate (95% lines) and Infection (80% MSI)
- Add a `phpbench` suite covering the resolution hot paths
- Upgrade to PHPStan 2, Psalm 6, PHPUnit 12, var-dumper 7
- Remove Scrutinizer; PHPStan, Psalm and the coverage gate cover it
- Bound `psr/container` to `^1.1 || ^2.0`, set `minimum-stability: stable`, and trim the published archive to `src/` plus metadata

## [0.10.0](https://github.com/gacela-project/container/compare/0.9.0...0.10.0) - 2026-07-20

### Added

- `bind()` and `singleton()` for fluent registration after construction
- Typed `make()` and non-null `getOrFail()`
- Runtime parameters in `make()` and `resolve()`, overriding constructor arguments by name
- Named/scalar contextual bindings: `when(X)->needs('$paramName')->give(...)`
- The container is passed into binding closures, so factories can compose from other services
- Service tagging: `tag()` groups ids under a label, `tagged()` resolves them lazily
- Conditional registration: `bound()`, `bindIf()`, `singletonIf()`
- `afterResolving()` hooks
- `ArrayAccess` on the container
- Compiled constructor plans: `compile()`, `writeCompiledCache()`, `loadCompiledCache()`

### Fixed

- Stop sharing child instances between transient resolutions; dependencies are rebuilt per resolution

### Performance

- Memoize `#[Inject]` lookups on the recursive resolve path
- Short-circuit contextual-binding resolution when none are registered

## [0.9.0](https://github.com/gacela-project/container/compare/0.8.1...0.9.0) - 2026-07-19

### Changed

- Narrow the return type of `ContainerInterface::factory()` and `protect()` from `object` to `Closure`

## [0.8.1](https://github.com/gacela-project/container/compare/0.8.0...0.8.1) - 2026-06-05

### Fixed

- PHP 8.5 compatibility: use `SplObjectStorage::offsetSet()`/`offsetUnset()` instead of the deprecated `attach()`/`detach()`

## [0.8.0](https://github.com/gacela-project/container/compare/0.7.0...0.8.0) - 2025-11-08

### Added

- Attributes: `#[Inject]`, `#[Singleton]`, `#[Factory]`
- Contextual bindings via `when()->needs()->give()`, so the same interface can resolve differently per requesting class
- `alias()` for alternative service names
- Introspection: `getStats()`, `getRegisteredServices()`, `isFactory()`, `isFrozen()`, `getBindings()`, `getDependencyTree()`
- `warmUp()` to pre-resolve dependencies

### Fixed

- Constructor caching keyed on the concrete class name instead of the interface name

### Performance

- Cache attribute reflection, alias resolution, constructor lookups, `class_exists()`/`interface_exists()`, and `ReflectionClass` instances
- `callableKey()` uses `spl_object_id()` instead of `md5` + `var_export`

### Changed

- Error messages include the resolution chain and fuzzy-matched name suggestions for typos
- Circular dependencies are detected and reported explicitly
- Extract `AliasRegistry`, `FactoryManager`, `InstanceRegistry`, `DependencyCacheManager`, `BindingResolver` and `DependencyTreeAnalyzer` out of `Container`
- Add generic type annotations for static analysis

## [0.7.0](https://github.com/gacela-project/container/compare/0.6.1...0.7.0) - 2025-08-02

### Fixed

- Factory services

### Performance

- Avoid reflection on the resolve path; cache `ReflectionClass` instances

## [0.6.1](https://github.com/gacela-project/container/compare/0.6.0...0.6.1) - 2024-07-06

### Changed

- Support `psr/container` `>=1.1`

## [0.6.0](https://github.com/gacela-project/container/compare/0.5.1...0.6.0) - 2023-12-21

### Changed

- ⚠ Require PHP >= 8.1

## [0.5.1](https://github.com/gacela-project/container/compare/0.5.0...0.5.1) - 2023-06-24

### Changed

- Improve the error message when no concrete bound class is found

## [0.5.0](https://github.com/gacela-project/container/compare/0.4.0...0.5.0) - 2023-05-19

### Added

- `resolve(callable)` on `ContainerInterface`

### Changed

- Accept `Closure|string` in `getParametersToResolve()`

## [0.4.0](https://github.com/gacela-project/container/compare/0.3.0...0.4.0) - 2023-04-27

### Added

- `set()`, `factory()`, `extend()`, `remove()`, `protect()`

### Changed

- Remove `final` from `Container` to allow decorating it

## [0.3.0](https://github.com/gacela-project/container/compare/0.1.0...0.3.0) - 2023-04-24

### Added

- [PSR-11](https://www.php-fig.org/psr/psr-11/) support

### Changed

- ⚠ Rename `InstanceCreator` to `Container`

### Removed

- ⚠ `createByClassName()` — use `get()`

## [0.1.0](https://github.com/gacela-project/container/releases/tag/0.1.0) - 2023-03-11

Initial release, extracted from `gacela-project/gacela`.
