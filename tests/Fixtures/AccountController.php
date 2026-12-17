<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\AssertHttp\Attributes\Responds;

final class AccountController
{
    #[Responds(Account::class)]
    public function show(): void {}
}
