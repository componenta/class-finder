<?php

declare(strict_types=1);

namespace Componenta\ClassFinder\Factory;

use Componenta\ClassFinder\ClassFinder;
use Componenta\ClassFinder\ConfigKey;
use Componenta\Config\ContainerValue;
use Componenta\Filter\PredicateInterface;
use Componenta\Tokenizer\TokenizerInterface;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;

final class ClassFinderFactory
{
    public function __invoke(ContainerValue $container): ClassFinder
    {
        $filters = $container->config->get(ConfigKey::FILTERS, []);
        if (!$filters instanceof PredicateInterface && !is_iterable($filters)) {
            throw new InvalidArgumentException(sprintf(
                'Configuration "%s" must be a predicate or an iterable of predicates, got %s.',
                ConfigKey::FILTERS,
                get_debug_type($filters),
            ));
        }

        return new ClassFinder(
            $filters,
            $container->findService(TokenizerInterface::class),
            $container->findService(LoggerInterface::class),
        );
    }
}
