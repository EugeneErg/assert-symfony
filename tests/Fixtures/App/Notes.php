<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures\App;

use EugeneErg\Assert\Check;
use EugeneErg\Assert\Observer;
use Override;

/**
 * An observer of the application itself.
 */
final class Notes implements Observer
{
    /** @var list<mixed> */
    public array $data = [];

    #[Override]
    public function checked(Check $check): void
    {
        $this->data[] = $check->data;
    }
}
