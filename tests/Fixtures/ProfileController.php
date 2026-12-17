<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\AssertHttp\Attributes\Responds;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ProfileController
{
    #[Responds(status: 204)]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function signedIn(): void {}

    #[Responds(status: 204)]
    #[IsGranted('PUBLIC_ACCESS')]
    public function open(): void {}

    #[Responds(status: 204)]
    #[IsGranted('PUBLIC_ACCESS')]
    #[IsGranted('ROLE_USER')]
    public function publicThenRole(): void {}

    #[Responds(status: 204)]
    public function upload(string $other, Line $line, Upload $upload): void {}

    #[Responds(status: 204)]
    public function __invoke(): void {}

    /**
     * Shows the profile.
     *
     * Of the user signed in.
     */
    #[Responds(status: 204)]
    public function documented(): void {}
}
