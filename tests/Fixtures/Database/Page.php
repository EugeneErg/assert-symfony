<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures\Database;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Page
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column]
        public int $id,
        #[ORM\Column(options: ['collation' => 'NOCASE'])]
        public string $slug,
        #[ORM\ManyToOne]
        public ?Site $site = null,
        #[ORM\Column]
        public bool $live = true,
        #[ORM\Column(enumType: Kind::class)]
        public Kind $kind = Kind::Page,
        #[ORM\Column]
        public DateTimeImmutable $made = new DateTimeImmutable('2026-12-22'),
    ) {}
}
