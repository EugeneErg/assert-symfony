<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\AssertHttp\Attributes\Responds;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminController
{
    #[Responds(status: 204)]
    #[IsGranted('ROLE_ADMIN')]
    #[IsGranted('ROLE_EDITOR')]
    public function roles(): void {}

    #[Responds(status: 204)]
    #[IsGranted('POST_EDIT')]
    public function voter(): void {}

    /**
     * Not described: what it answers is not declared.
     */
    #[IsGranted('ROLE_ADMIN')]
    public function undeclared(): void {}
}
