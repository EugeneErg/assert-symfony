<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\Assert\Attributes as A;
use EugeneErg\AssertSymfony\Matches;

#[Matches]
final readonly class Order
{
    /**
     * @param list<array<string, mixed>|Line> $lines
     */
    public function __construct(
        #[A\Email]
        public string $email,
        #[A\Each(Line::class)]
        public array $lines,
    ) {}
}
