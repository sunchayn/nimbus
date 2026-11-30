<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Magic\Actions;

use Generator;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Modules\Magic\Actions\SignRouteUrlAction;
use Sunchayn\Nimbus\Modules\Magic\Exceptions\UnsignableUrlException;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(SignRouteUrlAction::class)]
#[CoversClass(UnsignableUrlException::class)]
class SignRouteUrlActionFunctionalTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        /** @var Router $router */
        $router->prefix('demo')->group(__DIR__.'/../../../../../workbench/routes/demo.php');

        Route::get('/plain', fn () => 'ok')->name('plain');
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The HTTP kernel registers aliases such as the signed middleware...
        resolve(Kernel::class);
    }

    public function test_it_signs_a_route_that_uses_the_signed_middleware(): void
    {
        // Arrange

        $action = resolve(SignRouteUrlAction::class);

        // Act

        $signed = $action->execute(
            method: 'GET',
            url: url('demo/signed/unsubscribe/42').'?ref=mail',
        );

        // Assert

        $this->assertStringContainsString(
            needle: 'ref=mail',
            haystack: $signed,
        );

        $this->assertStringContainsString(
            needle: 'signature=',
            haystack: $signed,
        );

        $this->get($signed)->assertOk();
    }

    public function test_it_signs_for_the_host_of_the_given_url(): void
    {
        // Arrange

        $action = resolve(SignRouteUrlAction::class);

        // Act

        $signed = $action->execute(
            method: 'GET',
            url: 'http://127.0.0.1:8001/demo/signed/unsubscribe/42?ref=mail&tag=a%20b',
        );

        // Assert

        $this->assertStringStartsWith(
            prefix: 'http://127.0.0.1:8001/demo/signed/unsubscribe/42',
            string: $signed,
        );

        $this->assertTrue(Request::create($signed)->hasValidSignature());

        $this->assertStringContainsString(
            needle: 'tag=a%20b',
            haystack: $signed,
        );
    }

    public function test_it_replaces_an_old_signature(): void
    {
        // Arrange

        $action = resolve(SignRouteUrlAction::class);

        // Act

        $signed = $action->execute(
            method: 'GET',
            url: url('demo/signed/unsubscribe/42').'?signature=old',
        );

        // Assert

        $this->assertStringNotContainsString(
            needle: 'signature=old',
            haystack: $signed,
        );

        $this->get($signed)->assertOk();
    }

    #[DataProvider('unsignableUrlProvider')]
    public function test_it_refuses_a_url_that_cannot_be_signed(string $path, string $message): void
    {
        // Arrange

        $action = resolve(SignRouteUrlAction::class);

        // Anticipate

        $this->expectException(UnsignableUrlException::class);
        $this->expectExceptionMessage($message);

        // Act

        $action->execute(
            method: 'GET',
            url: url($path),
        );
    }

    public static function unsignableUrlProvider(): Generator
    {
        yield 'route without the signed middleware' => [
            'path' => 'plain',
            'message' => 'The route does not use the signed middleware.',
        ];

        yield 'url that matches no route' => [
            'path' => 'does/not/exist',
            'message' => 'The URL does not match a route of this application.',
        ];
    }
}
