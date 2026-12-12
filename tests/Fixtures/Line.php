<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\Assert\Attributes as A;

final readonly class Line
{
    public function __construct(
        #[A\Regex('/^[A-Z]+$/')]
        public string $sku,
        #[A\Positive]
        public int $qty,
    ) {}
}
