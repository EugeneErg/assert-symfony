<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\AssertSymfony\Matches;

final class Signup
{
    public function __construct(
        #[Matches([Rules::class, 'email'])]
        public string $email,
        /** @var array<string, mixed> */
        #[Matches([Rules::class, 'named'])]
        public array $profile = ['name' => 'Ann'],
    ) {}
}
