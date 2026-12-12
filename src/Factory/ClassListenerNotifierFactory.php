<?php

declare(strict_types=1);

namespace Componenta\ClassFinder\Factory;

use Componenta\ClassFinder\ClassListenerProvider;
use Componenta\ClassFinder\ClassListenerProviderInterface;
use Componenta\ClassFinder\ClassListenerNotifier;
use Componenta\Config\ContainerValue;

final class ClassListenerNotifierFactory
{
    public function __invoke(ContainerValue $container): ClassListenerNotifier
    {
        return new ClassListenerNotifier(
            $container->find(ClassListenerProviderInterface::class) ?? new ClassListenerProvider(),
        );
    }
}