<?php

declare(strict_types=1);

namespace Componenta\ClassFinder\Factory;

use Componenta\ClassFinder\ClassListenerInterface;
use Componenta\ClassFinder\ClassListenerProvider;
use Componenta\ClassFinder\ConfigKey;
use Componenta\Config\ContainerValue;
use Componenta\Config\Exception\InvalidContainerValueException;

final class ClassListenerProviderFactory
{
    /**
     * @throws \InvalidArgumentException For malformed listener configuration.
     * @throws InvalidContainerValueException For a service that is not a class listener.
     */
    public function __invoke(ContainerValue $container): ClassListenerProvider
    {
        $listenerEntries = $container->config->get(ConfigKey::LISTENERS, []);
        if (!is_array($listenerEntries)) {
            throw new \InvalidArgumentException(sprintf(
                'Configuration "%s" must be an array of listeners, got %s.',
                ConfigKey::LISTENERS,
                get_debug_type($listenerEntries),
            ));
        }

        $listeners = [];

        foreach ($listenerEntries as $key => $listener) {
            if ($listener instanceof ClassListenerInterface) {
                $listeners[] = $listener;

                continue;
            }

            if (!is_string($listener)) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'Listener entry at key "%s" must be %s instance or service id string, got %s',
                        $key,
                        ClassListenerInterface::class,
                        get_debug_type($listener),
                    ),
                );
            }

            $listeners[] = $container->service($listener, ClassListenerInterface::class);
        }

        return new ClassListenerProvider($listeners);
    }
}
