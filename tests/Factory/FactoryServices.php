<?php

declare(strict_types=1);

namespace Componenta\ClassFinder\Tests\Factory;

use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;
use Psr\Container\ContainerInterface;

final readonly class FactoryServices implements ContainerInterface
{
    /** @param array<string, mixed> $services */
    public function __construct(private array $services = []) {}

    /** @param array<string, mixed> $settings */
    public function withConfig(array $settings = []): ContainerValue
    {
        return new ContainerValue($this, new Config($settings, new Environment([])));
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->services);
    }

    public function get(string $id): mixed
    {
        if (!$this->has($id)) {
            throw new \RuntimeException('Unexpected service lookup: ' . $id);
        }

        return $this->services[$id];
    }
}
