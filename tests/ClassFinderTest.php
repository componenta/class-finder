<?php

declare(strict_types=1);

use Componenta\ClassFinder\ClassFinder;
use Componenta\ClassFinder\Filter\PatternFilter;
use Componenta\ClassFinder\Filter\InstantiableFilter;
use Componenta\Filter\PredicateInterface;
use Componenta\Tokenizer\TokenizerInterface;

beforeEach(function () {
    $this->scanDir = __DIR__ . '/Fixture/ScanTarget';
});

it('discovers all PHP declarations in a directory', function () {
    $finder = new ClassFinder();

    $names = array_map(fn($info) => $info->name, $finder->find($this->scanDir)->toArray());

    expect($names)
        ->toContain('ScannedClass')
        ->toContain('ScannedInterface')
        ->toContain('ScannedTrait')
        ->toContain('ScannedEnum')
        ->toContain('ScannedAbstract');
});

it('skips repeated paths without losing later declarations from another directory', function (): void {
    $names = static function (string|array $directories): array {
        $items = (new ClassFinder())->find($directories)->toArray();
        $names = array_map(static fn ($info) => $info->fullyQualifiedName, $items);
        sort($names);
        return $names;
    };
    $root = dirname($this->scanDir);
    $expected = $names($root);
    expect(count($expected))->toBeGreaterThan(count($names($this->scanDir)))
        ->and($names([$this->scanDir, $this->scanDir . '/.', $root]))->toBe($expected);
});

it('filters declaration types by search mode', function () {
    $finder = new ClassFinder();

    $names = array_map(
        fn($info) => $info->name,
        $finder->find($this->scanDir, [], TokenizerInterface::SEARCH_CLASSES)->toArray(),
    );

    expect($names)
        ->toContain('ScannedClass')
        ->toContain('ScannedAbstract')
        ->not->toContain('ScannedInterface')
        ->not->toContain('ScannedTrait')
        ->not->toContain('ScannedEnum');
});

it('applies constructor filters to results', function () {
    $finder = new ClassFinder(new PatternFilter('*Abstract'));

    $names = array_map(fn($info) => $info->name, $finder->find($this->scanDir)->toArray());

    expect($names)->toBe(['ScannedAbstract']);
});

it('accepts a pure predicate without iterable behavior', function () {
    $predicate = new class implements PredicateInterface {
        public function accept(mixed $value, string|int|null $key = null): bool
        {
            return $value->name === 'ScannedClass';
        }
    };

    $finder = new ClassFinder($predicate);

    expect(array_map(fn($info) => $info->name, $finder->find($this->scanDir)->toArray()))
        ->toBe(['ScannedClass']);
});

it('applies multiple filters with AND logic', function () {
    $finder = new ClassFinder([
        new PatternFilter('Scanned*'),
        new InstantiableFilter(),
    ]);

    $names = array_map(fn($info) => $info->name, $finder->find($this->scanDir)->toArray());

    expect($names)
        ->toContain('ScannedClass')
        ->not->toContain('ScannedAbstract')
        ->not->toContain('ScannedInterface');
});

it('excludes directories from scanning', function () {
    $finder = new ClassFinder();

    $names = array_map(
        fn($info) => $info->name,
        $finder->find(__DIR__ . '/Fixture', ['ScanTarget'])->toArray(),
    );

    expect($names)
        ->not->toContain('ScannedClass')
        ->toContain('UserController');
});

it('accepts an array of directories', function () {
    $finder = new ClassFinder();

    expect($finder->find([$this->scanDir])->count())->toBe(5);
});

it('throws on invalid predicate in constructor', function () {
    new ClassFinder(['not a predicate']);
})->throws(InvalidArgumentException::class, 'must implement PredicateInterface');
