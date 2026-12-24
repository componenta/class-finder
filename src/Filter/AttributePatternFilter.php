<?php

declare(strict_types=1);

namespace Componenta\ClassFinder\Filter;

use Componenta\Filter\AbstractFilter;
use Componenta\Tokenizer\ClassInfo;

final class AttributePatternFilter extends AbstractFilter
{
    use SearchesClassMembers;

    /** @var \Closure(string): bool */
    private \Closure $matcher;

    public function __construct(
        private readonly string $pattern,
        private readonly bool $deepSearch = false,
        iterable $iterable = []
    ) {
        parent::__construct($iterable);
        // Exact attribute identifiers follow PHP's case-insensitive name
        // matching. Wildcard patterns retain their textual semantics.
        $this->matcher = strpbrk($pattern, '*?[') === false
            ? self::exactMatcher($pattern)
            : PatternMatcher::create($pattern);
    }

    public function accept(mixed $value, string|int|null $key = null): bool
    {
        if (!$value instanceof ClassInfo) {
            return false;
        }

        $reflector = $value->reflector;
        if ($this->checkAttributes($reflector->getAttributes())) {
            return true;
        }

        if (!$this->deepSearch) {
            return false;
        }

        return $this->searchMemberAttributes($reflector, $this->checkAttributes(...));
    }

    /** @param list<\ReflectionAttribute<object>> $attributes */
    private function checkAttributes(array $attributes): bool
    {
        if (empty($attributes)) {
            return false;
        }

        foreach ($attributes as $attribute) {
            if (($this->matcher)($attribute->getName())) {
                return true;
            }
        }

        return false;
    }

    public static function exactAttribute(string $attributeName, bool $deepSearch = false): self
    {
        $filter = new self($attributeName, $deepSearch);
        $filter->matcher = self::exactMatcher($attributeName);

        return $filter;
    }

    /** @return \Closure(string): bool */
    private static function exactMatcher(string $attributeName): \Closure
    {
        $identifier = ltrim($attributeName, '\\');

        return static fn (string $name): bool => strcasecmp($name, $identifier) === 0;
    }

    /** @param array<array-key, string> $attributeNames */
    public static function anyAttribute(array $attributeNames, bool $deepSearch = false): AbstractFilter
    {
        return new AnyAttributeFilter($attributeNames, $deepSearch);
    }

    public static function attributePrefix(string $prefix, bool $deepSearch = false): self
    {
        return new self("$prefix*", $deepSearch);
    }
}
