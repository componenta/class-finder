<?php

declare(strict_types=1);

namespace Componenta\ClassFinder;

use Componenta\Filter\Filterable;
use Componenta\Filter\FilterableInterface;
use Componenta\Filter\PredicateInterface;
use Componenta\Tokenizer\ClassInfo;
use Componenta\Tokenizer\Tokenizer;
use Componenta\Tokenizer\TokenizerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Finder\Finder;

/**
 * @method ClassFinder withFilter(PredicateInterface $filter, bool $prepend = false)
 * @method ClassFinder withoutFilter(PredicateInterface $filter)
 */
final class ClassFinder implements ClassFinderInterface, FilterableInterface
{
    use Filterable {
        accept as private;
    }

    private TokenizerInterface $tokenizer;
    private LoggerInterface $logger;

    /**
     * @param iterable<mixed, mixed>|PredicateInterface $filters Each element is checked by Filterable.
     */
    public function __construct(
        iterable|PredicateInterface $filters = [],
        ?TokenizerInterface $tokenizer = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->initFilters($filters);
        $this->tokenizer = $tokenizer ?? new Tokenizer();
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @param string|string[] $dirs
     * @param string|string[] $exclude
     * @param int-mask-of<TokenizerInterface::SEARCH_*> $mode
     */
    public function find(
        string|array $dirs,
        string|array $exclude = [],
        int $mode = TokenizerInterface::SEARCH_ALL,
    ): ClassIterator {
        return new ClassIterator(
            $this->createGenerator(self::snapshotPaths($dirs), self::snapshotPaths($exclude), $mode),
            $this->filters,
        );
    }

    /**
     * @param string|string[] $paths
     * @return string|string[]
     */
    private static function snapshotPaths(string|array $paths): string|array
    {
        if (is_string($paths)) {
            return $paths;
        }

        $snapshot = [];
        foreach ($paths as $key => $path) {
            $snapshot[$key] = $path;
        }

        return $snapshot;
    }

    /**
     * @param string|string[] $dirs
     * @param string|string[] $exclude
     * @param int-mask-of<TokenizerInterface::SEARCH_*> $mode
     * @return \Generator<string, ClassInfo>
     */
    private function createGenerator(
        string|array $dirs,
        string|array $exclude,
        int $mode,
    ): \Generator {
        $finder = new Finder()
            ->in($dirs)
            ->files()
            ->exclude($exclude)
            ->name('*.php');

        $seen = [];
        foreach ($finder as $file) {
            $filePath = $file->getRealPath();

            if ($filePath === false) {
                throw new \RuntimeException(sprintf('Cannot resolve discovered file "%s".', $file->getPathname()));
            }

            if (isset($seen[$filePath])) {
                continue;
            }
            $seen[$filePath] = true;

            try {
                $content = $file->getContents();
                // Custom tokenizers can return entries outside their PHPDoc contract.
                /** @var iterable<mixed, mixed> $declarations */
                $declarations = $this->tokenizer->parse($content, $mode);

                foreach ($declarations as $declaration) {
                    if (!$declaration instanceof ClassInfo) {
                        throw new \UnexpectedValueException(sprintf(
                            'Tokenizer returned %s instead of %s.',
                            get_debug_type($declaration),
                            ClassInfo::class,
                        ));
                    }

                    yield $filePath => $declaration;
                }
            } catch (\Throwable $e) {
                try {
                    $this->logger->warning('Failed to parse file: {file}', [
                        'file' => $filePath,
                        'exception' => $e,
                    ]);
                } finally {
                    // Reporting must not replace the original discovery error.
                    throw $e;
                }
            }
        }
    }
}
