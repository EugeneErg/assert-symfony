<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures\App;

use EugeneErg\Assert\Assert;
use EugeneErg\AssertSymfony\Tests\Fixtures\ShowOrder;
use Symfony\Component\HttpFoundation\Response;

final class SaveController
{
    public static function save(string $email): Response
    {
        $valid = Assert::email(Assert::value())->validate($email);

        return new Response('<html><body>' . ($valid ? 'saved' : 'refused') . '</body></html>');
    }

    public static function idle(): Response
    {
        return new Response('<html><body>idle</body></html>');
    }

    public static function order(ShowOrder $order): Response
    {
        return new Response("<html><body>{$order->id}</body></html>");
    }
}
