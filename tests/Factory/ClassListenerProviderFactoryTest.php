<?php

declare(strict_types=1);

use Componenta\ClassFinder\ClassListenerProvider;
use Componenta\ClassFinder\ConfigKey;
use Componenta\ClassFinder\Factory\ClassListenerProviderFactory;
use Componenta\ClassFinder\Tests\Factory\FactoryServices;
use Componenta\ClassFinder\Tests\Fixture\SimpleListener;
use Componenta\ClassFinder\Tests\Fixture\SpyListener;
use Componenta\Config\Exception\InvalidContainerValueException;

it('builds a listener provider from listener instances and service ids', function () {
    $listener = new SpyListener();
    $serviceListener = new SimpleListener();
    $container = (new FactoryServices(['listener' => $serviceListener]))->withConfig([
        ConfigKey::LISTENERS => [$listener, 'listener'],
    ]);

    $provider = (new ClassListenerProviderFactory())($container);

    expect($provider)->toBeInstanceOf(ClassListenerProvider::class)
        ->and($provider->getClassListeners())->toBe([$listener, $serviceListener]);
});

it('builds a listener provider from the Config object used by the runtime container', function () {
    $serviceListener = new SimpleListener();
    $container = (new FactoryServices([SimpleListener::class => $serviceListener]))->withConfig([
        ConfigKey::LISTENERS => [SimpleListener::class],
    ]);

    $provider = (new ClassListenerProviderFactory())($container);

    expect($provider)->toBeInstanceOf(ClassListenerProvider::class)
        ->and($provider->getClassListeners())->toBe([$serviceListener]);
});

it('requires the listener contract for named service IDs', function (): void {
    $container = (new FactoryServices(['listener' => new stdClass()]))->withConfig([
        ConfigKey::LISTENERS => ['listener'],
    ]);

    expect(fn () => (new ClassListenerProviderFactory())($container))
        ->toThrow(InvalidContainerValueException::class, 'listener');
});

it('rejects invalid listener config entries instead of silently ignoring them', function () {
    $container = (new FactoryServices())->withConfig([
        ConfigKey::LISTENERS => [['not a listener']],
    ]);

    expect(fn () => (new ClassListenerProviderFactory())($container))
        ->toThrow(InvalidArgumentException::class, 'Listener entry at key "0"');
});

it('rejects malformed listener registrations through the runtime container', function (mixed $registrations): void {
    $composition = (new \Componenta\Config\ConfigFactory())->create(
        new \Componenta\Config\Environment([]),
        new \Componenta\ClassFinder\ConfigProvider(),
        static fn (): array => [ConfigKey::LISTENERS => $registrations],
    );
    $container = (new \Componenta\DI\ContainerFactory())->create($composition->config, $composition->dependencies);

    try {
        $container->service(\Componenta\ClassFinder\ClassListenerProviderInterface::class);
    } catch (\Componenta\DI\Exception\ResolutionException $exception) {
        expect($exception->getPrevious())->toBeInstanceOf(InvalidArgumentException::class)
            ->and($exception->getPrevious()->getMessage())->toContain(ConfigKey::LISTENERS);
        return;
    }

    $this->fail('Malformed listener configuration must prevent service creation.');
})->with([
    'service id without list' => ['some-listener-service'],
    'false' => [false],
    'non-list object' => [new stdClass()],
])->group('componenta-di');
