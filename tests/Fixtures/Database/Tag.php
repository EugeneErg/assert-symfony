<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures\Database;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Tag
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: 'code')]
        public string $code,
        #[ORM\Column(options: ['collation' => 'NOCASE'])]
        public string $name,
    ) {}
}
