<?php

declare(strict_types=1);

use Componenta\ClassFinder\Factory\ClassFinderFactory;
use Componenta\ClassFinder\Tests\Factory\FactoryServices;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Tokenizer\TokenizerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;

it('rejects an explicitly registered service with an incompatible implementation', function (string $id, mixed $service): void {
    $container = (new FactoryServices([$id => $service]))->withConfig();

    expect(fn () => (new ClassFinderFactory())($container))
        ->toThrow(InvalidContainerValueException::class, $id);
})->with([
    'null tokenizer' => [TokenizerInterface::class, null],
    'wrong tokenizer' => [TokenizerInterface::class, new stdClass()],
    'null logger' => [LoggerInterface::class, null],
    'wrong logger' => [LoggerInterface::class, new stdClass()],
]);

it('uses explicitly supplied tokenizer and logger services without resolving absent defaults', function (): void {
    $failure = new RuntimeException('Custom tokenizer failure.');
    $tokenizer = new class($failure) implements TokenizerInterface {
        public function __construct(private Throwable $failure) {}
        public function parse(string $source, int $mode = self::SEARCH_ALL): array
        {
            throw $this->failure;
        }
    };
    $logger = new class extends AbstractLogger {
        public array $records = [];
        public function log($level, string|Stringable $message, array $context = []): void
        {
            $this->records[] = [$level, $message, $context];
        }
    };
    $container = (new FactoryServices([
        TokenizerInterface::class => $tokenizer,
        LoggerInterface::class => $logger,
    ]))->withConfig();
    $classes = (new ClassFinderFactory())($container)->find(dirname(__DIR__) . '/Fixture/ScanTarget');

    expect(fn () => count($classes))->toThrow($failure)
        ->and($logger->records)->toHaveCount(1)
        ->and($logger->records[0][2]['exception'])->toBe($failure);
});
