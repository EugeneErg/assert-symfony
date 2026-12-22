<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures\Database;

use EugeneErg\Assert\Attributes as A;
use EugeneErg\AssertSymfony\Attributes\Exists;
use EugeneErg\AssertSymfony\Attributes\Unique;

final readonly class PageForm
{
    /**
     * @param list<int> $related
     */
    public function __construct(
        #[Unique(Page::class, 'slug', except: new A\Field('id'), with: ['site' => new A\Field('site')])]
        #[A\Length(max: 10)]
        public string $slug,
        public ?int $site = null,
        public ?int $id = null,
        #[A\Each(new Exists(Page::class, with: ['live' => true]))]
        public array $related = [],
    ) {}
}
