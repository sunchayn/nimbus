<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Console\Intellisense\Stubs\Providers;

class FakeProviderTwo extends FakeProviderOne
{
    public function getStub(): string
    {
        return 'fake-provider-two.ts.stub';
    }
}
