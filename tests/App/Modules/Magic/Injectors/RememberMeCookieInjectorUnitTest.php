<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Magic\Injectors;

use Illuminate\Auth\AuthManager;
use Illuminate\Auth\SessionGuard;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Magic\Injectors\RememberMeCookieInjector;
use Sunchayn\Nimbus\Tests\App\Modules\Relay\Authorization\Injectors\MockInterface;

#[CoversClass(RememberMeCookieInjector::class)]
class RememberMeCookieInjectorUnitTest extends TestCase
{
    private Container $containerMock;

    private ActiveApplicationResolver|MockInterface $projectManagerMock;

    private SessionGuard $authGuardMock;

    private UserProvider $userProviderMock;

    private Encrypter $encrypterMock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->containerMock = Mockery::mock(Container::class);
        $this->projectManagerMock = Mockery::mock(ActiveApplicationResolver::class);
        $this->authGuardMock = Mockery::mock(SessionGuard::class);
        $this->userProviderMock = Mockery::mock(UserProvider::class);
        $this->encrypterMock = Mockery::mock(Encrypter::class);
    }

    public function test_it_generates_and_attaches_remember_me_cookie_for_new_user(): void
    {
        // Arrange

        $authenticatable = $this->createAuthenticatable(
            id: 123,
            rememberToken: 'existing_token',
            passwordField: 'password'
        );

        $relayRequest = Request::create('ping', server: ['HTTP_HOST' => 'example.com']);
        $relayRequest->setUserResolver(fn () => null); // <- no authenticated user in relay request

        $pendingRequestMock = Mockery::mock(PendingRequest::class);

        $injector = $this->instantiateInjector($relayRequest);

        // Anticipate

        $this->authGuardMock
            ->shouldReceive('getRecallerName')
            ->andReturn('remember_web');

        $this->encrypterMock
            ->shouldReceive('getKey')
            ->andReturn('base64:test-key');

        $this->encrypterMock
            ->shouldReceive('encrypt')
            ->andReturn('encrypted_recaller_token');

        $pendingRequestMock
            ->shouldReceive('withCookies')
            ->andReturnSelf();

        // Act

        $result = $injector->attach($pendingRequestMock, $authenticatable);

        // Assert

        $this->encrypterMock
            ->shouldHaveReceived('encrypt')
            ->once()
            ->withArgs(function (mixed $value, bool $serialize) {
                $this->assertStringEndsWith(
                    suffix: '|123|existing_token|password',
                    string: $value,
                );

                $this->assertFalse($serialize);

                return true;
            });

        $pendingRequestMock
            ->shouldHaveReceived('withCookies')
            ->once()
            ->withArgs(function (array $withCookiesArg, string $domain) {
                $this->assertEquals(
                    expected: ['remember_web' => 'encrypted_recaller_token'],
                    actual: $withCookiesArg,
                );

                $this->assertEquals(
                    expected: 'example.com',
                    actual: $domain,
                );

                return true;
            });

        $this->assertSame(
            expected: $pendingRequestMock,
            actual: $result,
        );
    }

    public function test_it_generates_new_remember_token_when_user_has_none(): void
    {
        // Arrange

        $authenticatable = $this->createAuthenticatable(
            id: 456,
            rememberToken: null, // <- no existing token
            passwordField: 'password'
        );

        $relayRequest = Request::create('ping', server: ['HTTP_HOST' => 'example.com']);
        $relayRequest->setUserResolver(fn () => null);

        $pendingRequestMock = Mockery::mock(PendingRequest::class);

        $injector = $this->instantiateInjector($relayRequest);

        // Anticipate

        $this->authGuardMock
            ->shouldReceive('getRecallerName')
            ->andReturn('remember_web');

        $this->encrypterMock
            ->shouldReceive('getKey')
            ->andReturn('base64:test-key');

        $this->encrypterMock
            ->shouldReceive('encrypt')
            ->andReturn('encrypted_recaller_token');

        $pendingRequestMock
            ->shouldReceive('withCookies')
            ->andReturnSelf();

        $this->userProviderMock->expects('updateRememberToken');

        // Act

        $injector->attach($pendingRequestMock, $authenticatable);

        // Assert

        $this
            ->userProviderMock
            ->shouldHaveReceived('updateRememberToken')
            ->once()
            ->withArgs(function (Authenticatable $user, string $token) {
                $this->assertSame(
                    expected: 456,
                    actual: $user->getAuthIdentifier(),
                );

                $this->assertMatchesRegularExpression(
                    pattern: '/^[a-f0-9]{64}$/',
                    string: $token,
                );

                return true;
            });
    }

    public function test_it_forwards_existing_remember_me_cookie_for_same_user(): void
    {
        // Arrange

        $currentUser = $this->createAuthenticatable(
            id: 789,
            rememberToken: 'current_token',
            passwordField: 'password'
        );

        $targetUser = $this->createAuthenticatable(
            id: 789, // <- same ID as current user
            rememberToken: 'target_token',
            passwordField: 'password'
        );

        $relayRequest = Request::create('ping', server: ['HTTP_HOST' => 'example.com']);
        $relayRequest->setUserResolver(fn () => $currentUser);
        $relayRequest->cookies->set('remember_web', $encrytpedCookieValue = sha1('::value::'));

        $pendingRequestMock = Mockery::mock(PendingRequest::class);

        $injector = $this->instantiateInjector($relayRequest);

        // Anticipate

        $this->authGuardMock
            ->shouldReceive('getRecallerName')
            ->andReturn('remember_web');

        $this->encrypterMock
            ->shouldReceive('getKey')
            ->andReturn('base64:test-key');

        $this->encrypterMock->shouldNotReceive('encrypt');

        $pendingRequestMock
            ->expects('withCookies')
            ->andReturnSelf();

        // Act

        $result = $injector->attach($pendingRequestMock, $targetUser);

        // Assert

        $this->assertSame(
            expected: $pendingRequestMock,
            actual: $result,
        );

        $pendingRequestMock
            ->shouldHaveReceived('withCookies')
            ->once()
            ->withArgs(function (array $cookies, string $domain) use ($encrytpedCookieValue) {
                $this->assertEquals(
                    expected: ['remember_web' => $encrytpedCookieValue],
                    actual: $cookies,
                );

                $this->assertEquals(
                    expected: 'example.com',
                    actual: $domain,
                );

                return true;
            });
    }

    public function test_it_does_not_forward_cookie_when_users_differ(): void
    {
        // Arrange

        $currentUser = $this->createAuthenticatable(
            id: 100,
            rememberToken: 'current_token',
            passwordField: 'password'
        );

        $targetUser = $this->createAuthenticatable(
            id: 200, // <- different ID
            rememberToken: 'target_token',
            passwordField: 'password2'
        );

        $relayRequest = Request::create('ping', server: ['HTTP_HOST' => 'example.com']);
        $relayRequest->setUserResolver(fn () => $currentUser);
        $relayRequest->cookies->set('remember_web', 'existing_cookie_value');

        $pendingRequestMock = Mockery::mock(PendingRequest::class);

        $injector = $this->instantiateInjector($relayRequest);

        // Anticipate

        $this->authGuardMock
            ->shouldReceive('getRecallerName')
            ->andReturn('remember_web');

        $this->encrypterMock
            ->shouldReceive('getKey')
            ->andReturn('base64:test-key');

        $this->encrypterMock
            ->shouldReceive('encrypt')
            ->andReturn('encrypted_new_cookie');

        $pendingRequestMock
            ->shouldReceive('withCookies')
            ->andReturnSelf();

        // Act

        $result = $injector->attach($pendingRequestMock, $targetUser);

        // Assert

        $this->encrypterMock
            ->shouldHaveReceived('encrypt')
            ->once()
            ->withArgs(function (mixed $value, bool $serialize) {
                $this->assertStringEndsWith(
                    suffix: '|200|target_token|password2',
                    string: $value,
                );

                $this->assertFalse($serialize);

                return true;
            });

        $pendingRequestMock
            ->shouldHaveReceived('withCookies')
            ->once()
            ->withArgs(function (array $cookies, string $domain) {
                $this->assertEquals(
                    expected: ['remember_web' => 'encrypted_new_cookie'],
                    actual: $cookies,
                );

                $this->assertEquals(
                    expected: 'example.com',
                    actual: $domain,
                );

                return true;
            });

        $this->assertSame(
            expected: $pendingRequestMock,
            actual: $result,
        );
    }

    public function test_it_does_not_forward_when_no_cookie_exists(): void
    {
        // Arrange

        $currentUser = $this->createAuthenticatable(
            id: 100,
            rememberToken: 'current_token',
            passwordField: 'password'
        );

        $targetUser = $this->createAuthenticatable(
            id: 100,
            rememberToken: 'target_token',
            passwordField: 'password'
        );

        $relayRequest = Request::create('ping', server: ['HTTP_HOST' => 'example.com']);
        $relayRequest->setUserResolver(fn () => $currentUser);

        $pendingRequestMock = Mockery::mock(PendingRequest::class);

        $injector = $this->instantiateInjector($relayRequest);

        // Anticipate

        // No cookie set

        $this->authGuardMock
            ->shouldReceive('getRecallerName')
            ->andReturn('remember_web');

        $this->encrypterMock
            ->shouldReceive('getKey')
            ->andReturn('base64:test-key');

        $this->encrypterMock
            ->shouldReceive('encrypt')
            ->andReturn('encrypted_new_cookie');

        $pendingRequestMock
            ->shouldReceive('withCookies')
            ->andReturnSelf();

        // Act

        $result = $injector->attach($pendingRequestMock, $targetUser);

        // Assert

        $this->encrypterMock
            ->shouldHaveReceived('encrypt')
            ->once()
            ->withArgs(function (mixed $value, bool $serialize) {
                $this->assertStringEndsWith(
                    suffix: '|100|target_token|password',
                    string: $value,
                );

                $this->assertFalse($serialize);

                return true;
            });

        $pendingRequestMock
            ->shouldHaveReceived('withCookies')
            ->once();

        $this->assertSame(
            expected: $pendingRequestMock,
            actual: $result,
        );
    }

    /*
     * Helpers.
     */

    private function instantiateInjector(Request $relayRequest): RememberMeCookieInjector
    {
        $this->projectManagerMock
            ->shouldReceive('getAuthGuard')
            ->andReturn('web');

        $authManagerMock = Mockery::mock(AuthManager::class);
        $authManagerMock
            ->shouldReceive('guard')
            ->with('web')
            ->andReturn($this->authGuardMock);

        $this->authGuardMock
            ->shouldReceive('getProvider')
            ->andReturn($this->userProviderMock);

        $this->containerMock
            ->shouldReceive('get')
            ->with('encrypter')
            ->andReturn($this->encrypterMock);

        $this->containerMock
            ->shouldReceive('get')
            ->with('auth')
            ->andReturn($authManagerMock);

        return new RememberMeCookieInjector(
            relayRequest: $relayRequest,
            container: $this->containerMock,
            activeApplicationResolver: $this->projectManagerMock,
        );
    }

    private function createAuthenticatable(
        int $id,
        ?string $rememberToken,
        string $passwordField
    ): Authenticatable {
        $authenticatable = Mockery::mock(Authenticatable::class);

        $authenticatable
            ->shouldReceive('getAuthIdentifier')
            ->andReturn($id);

        $authenticatable
            ->shouldReceive('getRememberToken')
            ->andReturn($rememberToken);

        $authenticatable
            ->shouldReceive('getAuthPassword')
            ->andReturn($passwordField);

        return $authenticatable;
    }
}
