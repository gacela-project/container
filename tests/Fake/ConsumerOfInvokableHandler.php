<?php

declare(strict_types=1);

namespace GacelaTest\Fake;

final class ConsumerOfInvokableHandler
{
    public function __construct(
        public readonly InvokableHandler $handler,
    ) {
    }
}
