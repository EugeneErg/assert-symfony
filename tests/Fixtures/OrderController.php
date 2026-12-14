<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertSymfony\Http\Reply;

final class OrderController
{
    #[Responds(ShowOrder::class, 201)]
    #[Responds(status: 404)]
    public function show(ShowOrder $order): Reply
    {
        return new Reply($order, 201);
    }

    public function bare(): Reply
    {
        return new Reply(new ShowOrder(1, 'r'));
    }
}
