<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Magic;

use Generator;
use Illuminate\Routing\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Http\Api\Magic\Controllers\SignedUrlController;
use Sunchayn\Nimbus\Http\Api\Magic\Requests\SignedUrlRequest;
use Sunchayn\Nimbus\Modules\Magic\Actions\SignRouteUrlAction;
use Sunchayn\Nimbus\Modules\Magic\Exceptions\UnsignableUrlException;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(SignedUrlController::class)]
#[CoversClass(SignedUrlRequest::class)]
class SignedUrlIntegrationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->prefix('demo')->group(__DIR__.'/../../../../../workbench/routes/demo.php');
    }

    public function test_it_returns_the_signed_url(): void
    {
        // Arrange

        $signRouteUrlActionMock = $this->mock(SignRouteUrlAction::class);

        // Anticipate

        $signRouteUrlActionMock
            ->shouldReceive('execute')
            ->andReturn('http://localhost/signed?signature=abc');

        // Act

        $response = $this->postJson(
            route('nimbus.api.magic.signed-url'),
            ['method' => 'GET', 'url' => 'http://localhost/signed'],
        );

        // Assert

        $signRouteUrlActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $method, string $url): bool {
                $this->assertSame(
                    expected: 'GET',
                    actual: $method,
                );

                $this->assertSame(
                    expected: 'http://localhost/signed',
                    actual: $url,
                );

                return true;
            });

        $response
            ->assertOk()
            ->assertExactJson(['url' => 'http://localhost/signed?signature=abc']);
    }

    #[DataProvider('invalidPayloadProvider')]
    public function test_it_rejects_an_invalid_payload(array $payload, string $field): void
    {
        // Arrange

        $signRouteUrlActionSpy = $this->spy(SignRouteUrlAction::class);

        // Act

        $response = $this->postJson(
            route('nimbus.api.magic.signed-url'),
            $payload,
        );

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $signRouteUrlActionSpy->shouldNotHaveReceived('execute');
    }

    public static function invalidPayloadProvider(): Generator
    {
        yield 'missing method' => [
            'payload' => ['url' => 'http://localhost/signed'],
            'field' => 'method',
        ];

        yield 'missing url' => [
            'payload' => ['method' => 'GET'],
            'field' => 'url',
        ];

        yield 'text that is not a url' => [
            'payload' => ['method' => 'GET', 'url' => 'not a url'],
            'field' => 'url',
        ];
    }

    #[DataProvider('unsignableUrlProvider')]
    public function test_it_reports_a_url_that_cannot_be_signed(UnsignableUrlException $exception): void
    {
        // Arrange

        $signRouteUrlActionMock = $this->mock(SignRouteUrlAction::class);

        // Anticipate

        $signRouteUrlActionMock
            ->shouldReceive('execute')
            ->andThrow($exception);

        // Act

        $response = $this->postJson(
            route('nimbus.api.magic.signed-url'),
            ['method' => 'GET', 'url' => 'http://localhost/plain'],
        );

        // Assert

        $signRouteUrlActionMock->shouldHaveReceived('execute')->once();

        $response
            ->assertUnprocessable()
            ->assertExactJson(['message' => $exception->getMessage()]);
    }

    public static function unsignableUrlProvider(): Generator
    {
        yield 'route without the signed middleware' => [
            'exception' => UnsignableUrlException::notSigned(),
        ];

        yield 'route without a name' => [
            'exception' => UnsignableUrlException::unnamed(),
        ];

        yield 'url that matches no route' => [
            'exception' => UnsignableUrlException::noRoute(),
        ];
    }

    public function test_it_integrates(): void
    {
        // Act

        $response = $this->postJson(
            route('nimbus.api.magic.signed-url'),
            ['method' => 'GET', 'url' => url('demo/signed/unsubscribe/42')],
        );

        // Assert

        $response
            ->assertOk()
            ->assertJsonStructure(['url']);
    }
}
