<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\Assert\Attributes as A;

final readonly class Account
{
    public function __construct(
        #[A\Iban]
        public string $iban,
    ) {}
}
