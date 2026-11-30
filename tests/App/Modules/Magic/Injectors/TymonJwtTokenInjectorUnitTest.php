<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Magic\Injectors;

use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Client\PendingRequest;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Config\Exceptions\MisconfiguredValueException;
use Sunchayn\Nimbus\Modules\Magic\Injectors\TymonJwtTokenInjector;
use Sunchayn\Nimbus\Tests\App\Modules\Relay\Authorization\Injectors\MockInterface;
use Tymon\JWTAuth\JWTGuard;

#[CoversClass(TymonJwtTokenInjector::class)]
class TymonJwtTokenInjectorUnitTest extends TestCase
{
    private ActiveApplicationResolver|MockInterface $projectManagerMock;

    private Container $containerMock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->projectManagerMock = Mockery::mock(ActiveApplicationResolver::class);
        $this->containerMock = Mockery::mock(Container::class);
    }

    public function test_it_throws_exception_when_tymon_jwt_auth_not_installed(): void
    {
        // Arrange

        if (class_exists(JWTGuard::class)) {
            $this->markTestSkipped('Tymon JWT Auth is installed, cannot test missing dependency scenario');
        }

        // Anticipate

        $this->expectException(MisconfiguredValueException::class);
        $this->expectExceptionMessage('The config value for `nimbus.auth.special.injector` is an injector that requires the following dependency <tymon/jwt-auth>');

        // Act

        new TymonJwtTokenInjector(
            activeApplicationResolver: $this->projectManagerMock,
            container: $this->containerMock,
        );
    }

    public function test_it_generates_jwt_token_and_attaches_to_request(): void
    {
        // Arrange

        $authenticatable = Mockery::mock(Authenticatable::class);

        $guardMock = Mockery::mock(Guard::class);

        $pendingRequestMock = Mockery::mock(PendingRequest::class);

        $injector = $this->instantiateInjector($guardMock);

        // Anticipate

        $authenticatable
            ->shouldReceive('getAuthIdentifier')
            ->andReturn(123);

        $guardMock
            ->shouldReceive('login')
            ->andReturn('eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.test.token');

        $pendingRequestMock
            ->shouldReceive('withToken')
            ->andReturnSelf();

        // Act

        $result = $injector->attach($pendingRequestMock, $authenticatable);

        // Assert

        $guardMock
            ->shouldHaveReceived('login')
            ->once()
            ->with($authenticatable);

        $pendingRequestMock
            ->shouldHaveReceived('withToken')
            ->once()
            ->withArgs(function (string $token) {
                $this->assertEquals(
                    expected: 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.test.token',
                    actual: $token,
                );

                return true;
            });

        $this->assertSame(
            expected: $pendingRequestMock,
            actual: $result,
        );
    }

    /*
     * Helpers.
     */

    private function instantiateInjector(
        Guard $guardMock
    ): Mockery\MockInterface&TymonJwtTokenInjector {
        $mock = Mockery::mock(TymonJwtTokenInjector::class)->shouldAllowMockingProtectedMethods()->makePartial();

        $mock->shouldReceive('getGuard')->andReturn($guardMock);

        return $mock;
    }
}
