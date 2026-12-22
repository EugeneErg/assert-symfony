<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures\Database;

enum Kind: string
{
    case Page = 'page';
    case Post = 'post';
}
