<?php

declare(strict_types=1);

use Componenta\ClassFinder\ConfigKey;
use Componenta\ClassFinder\Factory\ClassFinderFactory;
use Componenta\ClassFinder\Factory\ClassListenerProviderFactory;
use Componenta\ClassFinder\Tests\Factory\FactoryServices;

it('rejects explicit malformed configuration entries', function (mixed $value): void {
    $container = (new FactoryServices())->withConfig([
        ConfigKey::FILTERS => $value,
        ConfigKey::LISTENERS => $value,
    ]);

    expect(fn () => (new ClassFinderFactory())($container))->toThrow(InvalidArgumentException::class, ConfigKey::FILTERS)
        ->and(fn () => (new ClassListenerProviderFactory())($container))->toThrow(InvalidArgumentException::class, ConfigKey::LISTENERS);
})->with([null, false, 'invalid']);

it('uses only the supplied configuration even when a separate config service exists', function (): void {
    $container = (new FactoryServices(['config' => 'unused']))->withConfig();

    expect((new ClassFinderFactory())($container)->find(dirname(__DIR__) . '/Fixture/ScanTarget')->count())->toBe(5)
        ->and((new ClassListenerProviderFactory())($container)->getClassListeners())->toBe([]);
});
