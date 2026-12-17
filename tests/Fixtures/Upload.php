<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\AssertHttp\Attributes\FromRequest;
use SplFileInfo;

#[FromRequest]
final readonly class Upload
{
    public function __construct(
        public SplFileInfo $file,
    ) {}
}
