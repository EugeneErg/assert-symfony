<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures\Database;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Site
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        public int $id,
    ) {}
}
