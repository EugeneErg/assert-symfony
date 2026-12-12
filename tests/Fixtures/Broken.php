<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\AssertSymfony\Matches;

final class Broken
{
    public function __construct(
        #[Matches([Rules::class, 'nothing'])]
        public string $email = '',
    ) {}
}
