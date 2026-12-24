<?php

declare(strict_types=1);

namespace Componenta\ClassFinder;

use Componenta\Arrayable\Arrayable;
use Componenta\Tokenizer\ClassInfo;
use Componenta\Filter\FilterableInterface;

/**
 * @extends \IteratorAggregate<string|int|null, ClassInfo>
 */
interface ClassIteratorInterface extends \IteratorAggregate, \Countable, Arrayable, FilterableInterface
{
}
