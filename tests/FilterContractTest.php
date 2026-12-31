<?php

declare(strict_types=1);

use Componenta\ClassFinder\Attribute\ListenTo;
use Componenta\ClassFinder\ClassIterator;
use Componenta\ClassFinder\ClassListenerNotifier;
use Componenta\ClassFinder\ClassListenerProviderInterface;
use Componenta\ClassFinder\Exception\ListenerAlreadyFinalizedException;
use Componenta\ClassFinder\Filter\AnyAttributeFilter;
use Componenta\ClassFinder\Filter\AttributePatternFilter;
use Componenta\ClassFinder\Filter\AttributeSearchFilter;
use Componenta\ClassFinder\Filter\CallableFilter;
use Componenta\ClassFinder\Filter\HasAnyAttributesFilter;
use Componenta\ClassFinder\Filter\ImplementsAnyFilter;
use Componenta\ClassFinder\Filter\ImplementsFilter;
use Componenta\ClassFinder\Filter\InValuesFilter;
use Componenta\ClassFinder\Filter\PatternFilter;
use Componenta\ClassFinder\Filter\PatternMatcher;
use Componenta\ClassFinder\Filter\SubclassFilter;
use Componenta\ClassFinder\Tests\Fixture\AnotherAttribute;
use Componenta\ClassFinder\Tests\Fixture\CallableClass;
use Componenta\ClassFinder\Tests\Fixture\ChildOfConcrete;
use Componenta\ClassFinder\Tests\Fixture\ClassInfoFactory;
use Componenta\ClassFinder\Tests\Fixture\ClassWithAttribute;
use Componenta\ClassFinder\Tests\Fixture\ClassWithConstantAttribute;
use Componenta\ClassFinder\Tests\Fixture\ConcreteClass;
use Componenta\ClassFinder\Tests\Fixture\SampleAttribute;
use Componenta\ClassFinder\Tests\Fixture\SampleInterface;
use Componenta\ClassFinder\Tests\Fixture\SampleTrait;

enum MemberAttributeExample
{
    #[SampleAttribute]
    case First;

    #[AnotherAttribute]
    case Second;

    public function unmarked(): void {}
}

#[ListenTo(SampleAttribute::class)]
#[ListenTo(AnotherAttribute::class, deepSearch: true)]
final class RepeatableListenerExample {}

it('preserves input keys when predicates are used as collection filters', function (): void {
    $child = ClassInfoFactory::fromClass(ChildOfConcrete::class);
    $marked = ClassInfoFactory::fromClass(ClassWithAttribute::class);
    $source = ['child' => $child, 'marked' => $marked];
    foreach ([
        new PatternFilter('Child*', $source),
        new InValuesFilter(['ChildOfConcrete'], $source),
        new ImplementsFilter(SampleInterface::class, $source),
        new ImplementsAnyFilter([SampleInterface::class], $source),
        new SubclassFilter(ConcreteClass::class, $source),
    ] as $filter) {
        expect(iterator_to_array($filter))->toBe(['child' => $child]);
    }
    foreach ([
        new AttributePatternFilter('*SampleAttribute', iterable: $source),
        new AnyAttributeFilter([SampleAttribute::class], iterable: $source),
        new AttributeSearchFilter([SampleAttribute::class], iterable: $source),
        new HasAnyAttributesFilter(iterable: $source),
    ] as $filter) {
        expect(iterator_to_array($filter))->toBe(['marked' => $marked]);
    }
});

it('rejects unrelated values and excludes non-class declarations before resolving interfaces', function (): void {
    foreach ([
        new HasAnyAttributesFilter(),
        new InValuesFilter(['ConcreteClass']),
        new ImplementsAnyFilter([SampleInterface::class]),
        new AnyAttributeFilter([SampleAttribute::class]),
    ] as $filter) {
        expect($filter->accept(new stdClass()))->toBeFalse();
    }
    $filter = new ImplementsAnyFilter([SampleInterface::class]);
    expect($filter->accept(ClassInfoFactory::fromInterface(SampleInterface::class)))->toBeFalse()
        ->and($filter->accept(ClassInfoFactory::fromTrait(SampleTrait::class)))->toBeFalse();
});

it('rejects objects that only look like callable declarations', function (): void {
    $lookalike = (object) [
        'name' => 'CallableClass',
        'isConcrete' => true,
        'isEnum' => false,
        'reflector' => new ReflectionClass(CallableClass::class),
    ];
    expect((new InValuesFilter(['CallableClass']))->accept($lookalike))->toBeFalse()
        ->and((new CallableFilter())->accept($lookalike))->toBeFalse();
});

it('matches normalized attribute names but never an empty set of requests', function (): void {
    $marked = ClassInfoFactory::fromClass(ClassWithAttribute::class);
    $name = '\\' . strtolower(SampleAttribute::class);
    expect((new AnyAttributeFilter([$name]))->accept($marked))->toBeTrue()
        ->and(AttributeSearchFilter::hasAttribute($name)->accept($marked))->toBeTrue()
        ->and(AttributePatternFilter::exactAttribute($name)->accept($marked))->toBeTrue()
        ->and((new AnyAttributeFilter([]))->accept($marked))->toBeFalse()
        ->and(AttributeSearchFilter::hasAllAttributes([], true)->accept($marked))->toBeFalse()
        ->and(AttributeSearchFilter::hasAnyAttribute([], true)->accept($marked))->toBeFalse();
});

it('keeps attribute searches shallow unless the caller opts in', function (): void {
    $info = ClassInfoFactory::fromClass(ClassWithConstantAttribute::class);
    $sample = SampleAttribute::class;
    foreach ([
        new AttributeSearchFilter([$sample]),
        new HasAnyAttributesFilter(),
        new AttributePatternFilter($sample),
        new AnyAttributeFilter([$sample]),
        AttributeSearchFilter::hasAttribute($sample),
        AttributeSearchFilter::hasAnyAttribute([$sample]),
        AttributeSearchFilter::hasAllAttributes([$sample]),
        AttributeSearchFilter::hasAnyAttributes(),
        AttributePatternFilter::exactAttribute($sample),
        AttributePatternFilter::anyAttribute([$sample]),
        AttributePatternFilter::attributePrefix($sample),
    ] as $filter) {
        expect($filter->accept($info))->toBeFalse();
    }
    expect(AttributeSearchFilter::hasAnyAttributes()->accept(ClassInfoFactory::fromClass(ClassWithAttribute::class)))->toBeTrue()
        ->and(AttributeSearchFilter::hasAnyAttributes(false)->accept($info))->toBeTrue();
});

it('combines exact names and patterns across separate enum cases', function (): void {
    $info = ClassInfoFactory::fromEnum(MemberAttributeExample::class);
    $both = [SampleAttribute::class, '*SampleAttribute', '*AnotherAttribute'];
    expect(AttributeSearchFilter::hasAllAttributes($both, true)->accept($info))->toBeTrue()
        ->and(AttributeSearchFilter::hasAllAttributes([...$both, '*Unknown'], true)->accept($info))->toBeFalse()
        ->and(AttributeSearchFilter::hasAnyAttribute(['*Unknown', '*AnotherAttribute'], true)->accept($info))->toBeTrue()
        ->and(AttributeSearchFilter::hasAnyAttributes(true, true)->accept($info))->toBeTrue()
        ->and(AttributeSearchFilter::hasAnyAttributes(false, true)->accept($info))->toBeFalse()
        ->and(AttributePatternFilter::exactAttribute(AnotherAttribute::class, true)->accept($info))->toBeTrue()
        ->and(AttributePatternFilter::anyAttribute([AnotherAttribute::class], true)->accept($info))->toBeTrue();
});

it('requires every requested pattern on the class when deep search is disabled', function (): void {
    $info = ClassInfoFactory::fromClass(ClassWithAttribute::class);
    expect(AttributeSearchFilter::hasAllAttributes(['*SampleAttribute', '*Other'])->accept($info))->toBeFalse()
        ->and(AttributeSearchFilter::hasAllAttributes(['*SampleAttribute', '*Attribute'])->accept($info))->toBeTrue()
        ->and(AttributeSearchFilter::hasAnyAttribute(['*SampleAttribute', '*Other'])->accept($info))->toBeTrue();
});

it('resolves literal namespace prefixes separately from qualified wildcard names', function (): void {
    $info = ClassInfoFactory::fromClass(ConcreteClass::class);
    $namespace = 'Componenta\\ClassFinder\\Tests\\Fixture';
    foreach ([$namespace, 'Componenta\\ClassFinder'] as $prefix) {
        $filter = new PatternFilter($prefix . '\\*');
        expect($filter->detectedTarget)->toBe('namespace')
            ->and($filter->accept($info))->toBeTrue();
    }
    expect(PatternFilter::namespace('Componenta\\Class')->accept($info))->toBeFalse()
        ->and(PatternFilter::exactMatch(ConcreteClass::class)->accept($info))->toBeTrue()
        ->and(PatternFilter::exactMatch('ConcreteClass')->accept($info))->toBeTrue()
        ->and(PatternFilter::exactMatch('Concrete*')->accept($info))->toBeFalse();
    foreach (['Componenta\\*\\*', 'Component?\\*', 'Component[a]\\*', 'Componenta\\*Class'] as $pattern) {
        $filter = new PatternFilter($pattern);
        expect($filter->detectedTarget)->toBe('fqn')
            ->and($filter->accept($info))->toBeTrue();
    }
});

it('preserves literal boundaries when optimizing wildcard patterns', function (string $pattern, string $yes, string $no): void {
    $matches = PatternMatcher::create($pattern);
    expect($matches($yes))->toBeTrue()->and($matches($no))->toBeFalse();
})->with([
    ['Exact', 'Exact', 'Exacta'],
    ['Name*', 'Name', 'XName'],
    ['*End', 'End', 'Ends'],
    ['*iddle*', 'MiddleName', 'Idle'],
    ['a*b*c', 'a--b--c', 'a--c'],
    ['*a*b*', 'ab', 'ba'],
    ['?*', 'A', ''],
    ['[AB]*', 'B', 'C'],
]);

it('records repeated listener interests with independent depth settings', function (): void {
    $attributes = (new ReflectionClass(RepeatableListenerExample::class))->getAttributes(ListenTo::class);
    expect(array_map(static function (ReflectionAttribute $attribute): array {
        $interest = $attribute->newInstance();
        return [$interest->attribute, $interest->deepSearch];
    }, $attributes))->toBe([[SampleAttribute::class, false], [AnotherAttribute::class, true]]);
});

it('rejects an invalid listener even if there are no declarations', function (): void {
    $provider = new class implements ClassListenerProviderInterface {
        public function getClassListeners(): iterable
        {
            yield new stdClass();
        }
    };
    expect(fn () => (new ClassListenerNotifier($provider))->notify(new ClassIterator([])))
        ->toThrow(UnexpectedValueException::class, 'Listener provider must yield ClassListenerInterface instances.');
});

it('identifies a finalized listener by instance or class name', function (): void {
    foreach ([new RepeatableListenerExample(), RepeatableListenerExample::class] as $listener) {
        expect(ListenerAlreadyFinalizedException::forListener($listener)->getMessage())
            ->toBe('Listener "RepeatableListenerExample" is already finalized.');
    }
});
