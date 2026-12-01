<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Routes;

use PHPUnit\Framework\Attributes\CoversClass;
use Sunchayn\Nimbus\Http\Api\Routes\Controllers\IgnoreRouteController;
use Sunchayn\Nimbus\Http\Api\Routes\Requests\IgnoreRouteRequest;
use Sunchayn\Nimbus\Modules\Routes\Actions\IgnoreRouteErrorAction;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(IgnoreRouteController::class)]
#[CoversClass(IgnoreRouteRequest::class)]
class IgnoreRouteIntegrationTest extends TestCase
{
    public function test_it_ignores_the_route(): void
    {
        // Arrange

        $ignoreRouteErrorActionMock = $this->mock(IgnoreRouteErrorAction::class);

        // Anticipate

        $ignoreRouteErrorActionMock->shouldReceive('execute');

        // Act

        $response = $this->postJson(route('nimbus.api.routes.ignore'), ['ignore' => 'api/users|["GET"]']);

        // Assert

        $response->assertNoContent();

        $ignoreRouteErrorActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->with('api/users|["GET"]');
    }

    public function test_it_requires_the_ignore_data(): void
    {
        // Arrange

        $ignoreRouteErrorActionMock = $this->mock(IgnoreRouteErrorAction::class);

        // Act

        $response = $this->postJson(route('nimbus.api.routes.ignore'), []);

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ignore');

        $ignoreRouteErrorActionMock->shouldNotHaveReceived('execute');
    }
}
