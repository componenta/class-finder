# Componenta ClassFinder

[Русская версия](README.ru.md)

Lazy PHP declaration discovery with composable predicates and listener notification.

ClassFinder scans PHP files, extracts named class/interface/trait/enum declarations
through `componenta/tokenizer`, applies predicates, and returns a replayable iterator of
`ClassInfo` metadata.

## Installation

```bash
composer require componenta/class-finder
```

## Requirements

- PHP 8.4+
- `symfony/finder`
- `componenta/tokenizer` ^1.0.3
- `componenta/filter` ^3.0.2
- `componenta/config` ^4.1
- `componenta/arrayable`
- `componenta/iterator` ^3.0
- `psr/container`
- `psr/log`

## Related Packages

| Package | Why it matters here |
|---|---|
| `componenta/tokenizer` | Parses PHP source and returns `ClassInfo` declarations. |
| `symfony/finder` | Walks directories and selects PHP files. |
| `componenta/iterator` | Provides replayable iteration over discovered declarations. |
| `componenta/filter` | Provides `PredicateInterface` and reusable predicate-backed filters. |
| `componenta/app` and `*-app` packages | Run class discovery while building application cache. |

## Quick Start

```php
use Componenta\ClassFinder\ClassFinder;
use Componenta\ClassFinder\Filter\InstantiableFilter;
use Componenta\ClassFinder\Filter\PatternFilter;

$finder = new ClassFinder([
    PatternFilter::endsWith('Controller'),
    new InstantiableFilter(),
]);

$controllers = $finder->find(__DIR__ . '/src', exclude: ['tests']);

foreach ($controllers as $file => $classInfo) {
    echo $classInfo->fullyQualifiedName . PHP_EOL;
}
```

## Predicates

`ClassFinder` and `ClassIterator` accept `Componenta\Filter\PredicateInterface`.
A predicate does not need iterable/filter behavior:

```php
use Componenta\ClassFinder\ClassFinder;
use Componenta\Filter\PredicateInterface;

$controllers = new class implements PredicateInterface {
    public function accept(mixed $value, string|int|null $key = null): bool
    {
        return str_ends_with($value->name, 'Controller');
    }
};

$finder = new ClassFinder($controllers);
```

The built-in ClassFinder filters still extend `Componenta\Filter\AbstractFilter`, so they
also implement `FilterInterface` and remain usable as both predicates and iterable filters.
Collection-only operators such as `PercentageFilter` and `MergingFilter` are intentionally
not valid ClassFinder predicates.

## Search Modes

`find()` accepts the tokenizer search bitmask directly:

```php
use Componenta\Tokenizer\TokenizerInterface;

$classes = $finder->find('src/', mode: TokenizerInterface::SEARCH_CLASSES);
$contracts = $finder->find(
    'src/',
    mode: TokenizerInterface::SEARCH_INTERFACES | TokenizerInterface::SEARCH_TRAITS,
);
```

Search mode is a per-call argument. It is not a DI configuration key.

Discovery reads files lazily and propagates read and tokenizer exceptions rather
than returning an incomplete scan. Directory and exclusion strings are captured
when `find()` is called. Each canonical file path is scanned once, even when
roots overlap; all declarations in a file remain independent. The tokenizer assumes syntactically valid PHP;
class discovery is not a syntax validator.

## ClassIterator

`ClassFinder::find()` returns `ClassIteratorInterface`: lazy, replayable,
countable, arrayable, and predicate-filterable.

```php
$classes = $finder->find('src/');

$classes->count();   // counts declarations matching the current predicates
$classes->toArray(); // list<ClassInfo>

$filtered = $classes->withFilter(PatternFilter::namespace('App\\Http'));
```

`withFilter()` and `withoutFilter()` accept `PredicateInterface`. The iterator caches
traversed declarations so it can be iterated more than once. A filtered `count()` evaluates
its current predicates again; changing a predicate or creating a filtered clone does
not reuse a count computed for another predicate state. Interleaved iterations use
independent cursors over the shared source cache. Nested traversal, filtered clones,
and `count()` do not interrupt an active traversal. If the source throws, later reads
rethrow the original exception, so partial discovery cannot be mistaken for a complete
result.

An unfiltered iterator delegates counting and array materialization to its replay
cache after a successful traversal. Direct iterator sources may use string, integer
or null keys and must yield `ClassInfo` instances. Invalid entries cause
`UnexpectedValueException`, including before a predicate could discard them.
A custom tokenizer returning invalid metadata aborts discovery.

`toArray()` returns a list: use `foreach` to retain filenames, since converting
with preserved keys may overwrite repeated filenames. `hasFilter()` tests whether
the identical predicate instance is registered; adding or removing a filter
returns a new view without mutating the original predicate list.

### Restoring a prepared map

`ClassIterator::fromMap()` creates an iterator from an ordered list of declaration records:

```php
use Componenta\ClassFinder\ClassIterator;

$classes = ClassIterator::fromMap([
    [
        'file' => '/app/src/OrderDto.php',
        'name' => 'App\\OrderDto',
        'type' => 'class',
        'abstract' => false,
        'final' => true,
        'readonly' => true,
    ],
]);
```

Every record requires non-empty `file` and `name` strings, a `type` of `class`,
`interface`, `trait` or `enum`, and boolean `abstract`, `final` and `readonly` flags.
The entire map is validated before the iterator is returned; invalid records throw
`RuntimeException`. An empty list is valid. The validated scalar records are
copied into a snapshot, including when the input contains PHP references.

The factory preserves declaration order and repeated filenames. It does not read
files or scan directories. Iteration, filtering and replay use the same `ClassIterator`
behavior as discovery. Loading and storing the map belong to the caller.

## Pattern Filters

`PatternFilter` matches `ClassInfo` metadata without reflection.

```php
use Componenta\ClassFinder\Filter\PatternFilter;

new PatternFilter('*Controller');        // class name suffix
new PatternFilter('User*');              // class name prefix
new PatternFilter('App\\User');          // exact fully-qualified class name
new PatternFilter('*\\Api\\*Controller'); // fully-qualified wildcard pattern

PatternFilter::exactMatch('UserController');
PatternFilter::namespace('App\\Http');              // namespace and children
PatternFilter::exactNamespace('App\\Http\\Admin');  // exact namespace only
PatternFilter::exactFqn('App\\Http\\UserController');
PatternFilter::fqn('App\\*\\*Controller');
PatternFilter::in(['UserController', 'PostController']);
```

`exactMatch()`, `exactFqn()`, `exactNamespace()` and `AttributePatternFilter::exactAttribute()` treat `*`, `?` and brackets literally. Use the pattern constructors or `fqn()` to expand wildcards.

Patterns are case-sensitive. A pattern ending in a single `\\*` selects a namespace
and its children; other patterns containing namespace separators target the full name.
Use `fqn()` to explicitly target the fully qualified name.
Use `exactNamespace('')` to select declarations in the global namespace.

## Reflection Filters

Some predicates require the declaration to be loaded because they use
`ClassInfo::$reflector`:

- `AttributeSearchFilter`
- `AttributePatternFilter`
- `AnyAttributeFilter`
- `HasAnyAttributesFilter`
- `ImplementsFilter`
- `ImplementsAnyFilter`
- `SubclassFilter`
- `InstantiableFilter`
- `CallableFilter` (concrete classes and enums declaring or inheriting a public `__invoke`; constructor visibility is not considered)

These predicates are appropriate when scanned classes are autoloadable. For pure
source inspection of unloaded files, prefer metadata-only predicates such as
`PatternFilter`, `IsAbstractFilter`, and `IsFinalFilter`. Reflection predicates can
trigger autoloading, so use them only with trusted code.

## Attribute Filters

Class-name and attribute-name lists accept string values only. Invalid entries
raise `InvalidArgumentException` during predicate construction, without implicit
string conversion.

Exact attribute identifiers are case-insensitive and accept a leading namespace
separator. Wildcard matching is case-sensitive. Deep searches inspect reflected
methods, properties and constants, including inherited members exposed by reflection.

```php
use Componenta\ClassFinder\Filter\AttributePatternFilter;
use Componenta\ClassFinder\Filter\AttributeSearchFilter;
use Componenta\ClassFinder\Filter\AnyAttributeFilter;

AttributeSearchFilter::hasAttribute(Route::class);
AttributeSearchFilter::hasAnyAttribute([Route::class, Command::class]);
AttributeSearchFilter::hasAllAttributes([Cache::class, Validate::class]);
AttributeSearchFilter::hasAttribute(Inject::class, deepSearch: true);

new AttributePatternFilter('*Attribute', deepSearch: true);
AttributePatternFilter::attributePrefix('App\\Attribute\\');

new AnyAttributeFilter([Route::class, Command::class], deepSearch: true);
```

Deep matching does not examine method parameters or instantiate attributes. In AND
mode, required attributes may be distributed across the declaration and its members.
An empty attribute or interface selection matches nothing.

## Listeners

Listeners are notified for each accepted declaration. Finalizable listeners are
finalized after a successful scan, even when no declarations were found. Discovery,
handling and finalization errors propagate immediately; completed listener effects
are not rolled back. Finalization is not an error-cleanup callback.

```php
use Componenta\ClassFinder\FinalizableListenerInterface;
use Componenta\Tokenizer\ClassInfo;

final class RouteCollector implements FinalizableListenerInterface
{
    /** @var list<class-string> */
    private array $routes = [];

    public function handle(ClassInfo $info): void
    {
        if ($info->reflector->getAttributes(Route::class) !== []) {
            $this->routes[] = $info->fullyQualifiedName;
        }
    }

    public function finalize(): void
    {
        // Build final registry or cache.
    }
}
```

`ClassListenerNotifier` snapshots the provider's listeners once per `notify()`
call, so the same listener instances receive `handle()` and `finalize()`. Repeated registrations of the same object are coalesced in first-registration order; distinct objects of the same class remain independent.

A listener can expose its completion state through `FinalizationStateInterface`. The `finalized`
property becomes `true` only after a successful `finalize()` call. Repeated
finalization may be rejected by the listener; the package provides
`FinalizationExceptionInterface` and `ListenerAlreadyFinalizedException` for
that case.

## Application build integration

Applications and integration packages register independent builders through
`Componenta\App\ConfigKey::BUILDERS`. Each builder implements
`ApplicationBuilderInterface::build(): void` and receives the shared source
iterator or a prepared listener through its constructor. The builder owns its
artifact format and writes. Class discovery and listener notification remain
available independently of application builds.

## Container Integration

The factories receive `Componenta\Config\ContainerValue` and use its configuration
for filters and listeners. To invoke them directly, pass
`new ContainerValue($services, $config)` with a PSR-11 container and the runtime
configuration. The listener provider resolves named services via
`service($id, ClassListenerInterface::class)`. Optional dependencies such as
the logger use `findService(LoggerInterface::class)`.
The Config 4.1 contract tests also run independently of Componenta DI.

Pass the package's configuration provider to your composition root. It returns
factory registrations for the finder, listener provider and notifier:

```php
$contribution = (new Componenta\ClassFinder\ConfigProvider())();
```

Runtime configuration keys are defined in `Componenta\ClassFinder\ConfigKey`:

| Constant | Value | Description |
|----------|-------|-------------|
| `ConfigKey::FILTERS` | `Componenta\ClassFinder:filters` | Default `PredicateInterface` instances for `ClassFinderFactory`. |
| `ConfigKey::LISTENERS` | `Componenta\ClassFinder:listeners` | Listener service ids or `ClassListenerInterface` instances. |

The `FILTERS` key keeps its existing name, but entries are predicates in 2.x. Listener
config remains fail-fast: every listener entry must be an instance or a service id string
resolving to `ClassListenerInterface`.

Optional tokenizer and logger services may be omitted. If registered under their
interface IDs, they must resolve to compatible instances. A registered `null`
or incompatible service raises `InvalidContainerValueException`.

## Development

```bash
composer install
composer test
```

Tests run on PHP 8.4 and 8.5, including reverse-order execution.

## License

MIT

## Benchmarks

Run `composer bench` to measure cold filesystem discovery, restored maps, warm replay,
metadata and reflection predicates, and listener notification. PHPBench fixtures
are prepared outside the measured subject; after hooks verify expected results.

