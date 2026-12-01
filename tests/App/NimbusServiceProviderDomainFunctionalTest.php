<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\NimbusServiceProvider;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(NimbusServiceProvider::class)]
class NimbusServiceProviderDomainFunctionalTest extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('nimbus.domain', 'nimbus.example.test');
        $app['config']->set('nimbus.mcp.http', true);
    }

    public function test_it_serves_the_interface_the_api_and_the_mcp_endpoint_on_the_configured_domain(): void
    {
        // Act & Assert

        foreach (['nimbus.index', 'nimbus.api.routes', 'nimbus.api.relay', 'nimbus.mcp'] as $name) {
            $this->assertSame(
                expected: 'nimbus.example.test',
                actual: Route::getRoutes()->getByName($name)?->getDomain(),
                message: $name,
            );
        }
    }
}
