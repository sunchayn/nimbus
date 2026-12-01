<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Relay\Actions;

use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use GuzzleHttp\TransferStats;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Sunchayn\Nimbus\Modules\Magic\Actions\PullInsightAction;
use Sunchayn\Nimbus\Modules\Magic\DataTransferObjects\InsightData;
use Sunchayn\Nimbus\Modules\Magic\Services\Insights\InsightStore;
use Sunchayn\Nimbus\Modules\Relay\Actions\RequestRelayAction;
use Sunchayn\Nimbus\Modules\Relay\Actions\SendPendingRequestAction;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\PendingRequestSendResult;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RelayedRequestResponseData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RequestRelayData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\ResponseCookieData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\SentRequestData;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\DataTransferObjects\AuthorizationCredentials;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Enums\AuthorizationTypeEnum;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\AuthorizationHandler;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\AuthorizationHandlerFactory;
use Sunchayn\Nimbus\Modules\Relay\Services\PendingRequest\PendingRequestFactory;
use Sunchayn\Nimbus\Tests\TestCase;
use Symfony\Component\HttpFoundation\ParameterBag;

#[CoversClass(RequestRelayAction::class)]
#[CoversClass(RequestRelayData::class)]
#[CoversClass(RelayedRequestResponseData::class)]
class RequestRelayActionFunctionalTest extends TestCase
{
    private const ENDPOINT = 'https://localhost/api/test-endpoint';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    #[TestWith([200, 'OK'])]
    #[TestWith([404, 'Not Found'])]
    #[TestWith([301, 'Moved Permanently'])]
    #[TestWith([500, 'Internal Server Error'])]
    #[TestWith([419, 'Page Expired'])]
    public function test_it_relays_requests(
        int $stubStatusCode,
        string $expectedStatusText,
    ): void {
        // Arrange

        $this->app['session']->start();

        $requestData = new RequestRelayData(
            method: Arr::random([
                'POST',
                'GET',
                'PUT',
            ]),
            endpoint: self::ENDPOINT,
            authorization: $authorizationCredentials = $this->getRandomAuthorizationCredentials(),
            headers: [
                'Content-Type' => fake()->mimeType(),
                'X-Custom-Header' => $customHeaderValue = uniqid(),
            ],
            body: ['test' => 'data'],
            cookies: new ParameterBag,
        );

        CarbonImmutable::setTestNow(CarbonImmutable::now());

        $stubBody = ['message' => 'success', 'data' => ['test' => 'data']];

        $encryptedCookieOriginalValue = 'abc123xyzEncrypted';
        $encryptedCookieValue = $this->getEncryptedCookieValue('sessionIdEncrypted', $encryptedCookieOriginalValue);

        $stubHeaders = [
            'Set-Cookie' => [
                'sessionId=abc123xyz; Path=/; HttpOnly; Secure; SameSite=Strict; Expires=Mon, 30 Sep 2025 23:59:59 GMT',
                "sessionIdEncrypted={$encryptedCookieValue}; Path=/; HttpOnly; Secure; SameSite=Strict; Expires=Mon, 30 Sep 2025 23:59:59 GMT",
            ],
        ];

        $authorizationHandlerMock = $this->mock(AuthorizationHandler::class);

        $authorizationHandlerFactoryMock = $this->mock(AuthorizationHandlerFactory::class);

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(function (Request $request) use ($stubStatusCode, $stubBody, $stubHeaders) {
            if ($request->url() !== self::ENDPOINT) {
                return null;
            }

            return Http::response(
                body: $stubBody + ['requestHeaders' => $request->headers()],
                status: $stubStatusCode,
                headers: $stubHeaders,
            );
        });

        $authorizationHandlerMock
            ->shouldReceive('authorize')
            ->with(Mockery::type(PendingRequest::class))
            ->andReturnArg(index: 0);

        $authorizationHandlerFactoryMock
            ->shouldReceive('create')
            ->with($authorizationCredentials, true)
            ->andReturn($authorizationHandlerMock);

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertEquals(
            expected: $stubStatusCode,
            actual: $response->statusCode,
        );

        $this->assertEquals(
            expected: $expectedStatusText,
            actual: $response->statusText,
        );

        $this->assertEquals(
            expected: $stubBody,
            actual: Arr::except(
                $response->body->body,
                'requestHeaders',
            ),
        );

        $this->assertEquals(
            expected: $customHeaderValue,
            actual: $response->body->body['requestHeaders']['X-Custom-Header'][0] ?? -1,
        );

        $this->assertEquals(
            expected: csrf_token(),
            actual: $response->body->body['requestHeaders']['X-CSRF-TOKEN'][0] ?? null,
        );

        $this->assertEquals(
            expected: CarbonImmutable::now()->timestamp,
            actual: $response->timestamp,
        );

        $this->assertRelayResponseCookies(
            expectedCookies: [
                [
                    'name' => 'sessionId',
                    'raw' => 'abc123xyz',
                    'decrypted' => null,
                ],
                [
                    'name' => 'sessionIdEncrypted',
                    'raw' => $encryptedCookieValue,
                    'decrypted' => $encryptedCookieOriginalValue,
                ],
            ],
            actualCookies: $response->cookies,
        );

        $this->assertEquals(
            expected: [
                'Content-Type' => ['application/json'],
                ...$stubHeaders,
            ],
            actual: $response->headers,
        );
    }

    public function test_it_forwards_download_responses(): void
    {
        // Arrange

        $binary = "PK\x03\x04\xff\xfe\x00binary";

        $requestData = new RequestRelayData(
            method: 'GET',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        Http::fake(fn () => Http::response($binary, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="archive.zip"',
        ]));

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertSame(
            expected: 200,
            actual: $response->statusCode,
        );

        $this->assertSame(
            expected: '',
            actual: $response->body->body,
        );

        $this->assertSame(
            expected: 'archive.zip',
            actual: $response->download?->filename,
        );

        $this->assertSame(
            expected: 'application/zip',
            actual: $response->download?->mimeType,
        );

        $this->assertSame(
            expected: strlen($binary),
            actual: $response->download?->sizeInBytes,
        );

        $this->assertSame(
            expected: base64_encode($binary),
            actual: $response->download?->content,
        );
    }

    public function test_it_skips_cookie_decryption_for_other_environments(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'get',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
            environment: 'staging',
            isCurrentHost: false,
        );

        $encryptedCookieValue = $this->getEncryptedCookieValue('sessionIdEncrypted', 'secret');

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(fn () => Http::response(
            headers: ['Set-Cookie' => ["sessionIdEncrypted={$encryptedCookieValue}; Path=/"]],
        ));

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertRelayResponseCookies(
            expectedCookies: [
                ['name' => 'sessionIdEncrypted', 'raw' => $encryptedCookieValue, 'decrypted' => null],
            ],
            actualCookies: $response->cookies,
        );
    }

    public function test_it_returns_the_request_as_sent(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'post',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: ['x-custom' => 'yes'],
            body: ['name' => 'Ada'],
            cookies: new ParameterBag,
            queryParameters: ['page' => '2'],
        );

        // Anticipate

        Http::fake();

        $this->mockAuthorizationHandler();

        // Act

        $result = resolve(RequestRelayAction::class)->execute($requestData);

        // Assert

        $sent = $result->sent;

        $this->assertSame(
            expected: 'POST',
            actual: $sent->method,
        );

        $this->assertSame(
            expected: self::ENDPOINT.'?page=2',
            actual: $sent->url,
        );

        $this->assertSame(
            expected: '{"name":"Ada"}',
            actual: $sent->body,
        );

        $this->assertFalse($sent->bodyTruncated);

        $this->assertContains(
            needle: ['key' => 'x-custom', 'value' => 'yes'],
            haystack: $sent->headers,
        );
    }

    public function test_it_truncates_a_large_sent_body(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'post',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: str_repeat('a', SentRequestData::MAX_BODY_BYTES + 10),
            cookies: new ParameterBag,
        );

        // Anticipate

        Http::fake();

        $this->mockAuthorizationHandler();

        // Act

        $sent = resolve(RequestRelayAction::class)->execute($requestData)->sent;

        // Assert

        $this->assertSame(
            expected: SentRequestData::MAX_BODY_BYTES,
            actual: strlen($sent->body),
        );

        $this->assertTrue($sent->bodyTruncated);
    }

    public function test_it_returns_the_redirect_hops_before_the_final_response(): void
    {
        // Arrange

        $requestData = $this->relayData(isCurrentHost: false);

        $sendResult = new PendingRequestSendResult(
            response: new Response(new Psr7Response(200, [], 'done')),
            finalTransfer: new TransferStats(new Psr7Request('GET', self::ENDPOINT)),
            redirectTransfers: [
                new TransferStats(
                    new Psr7Request('GET', 'https://localhost/api/start'),
                    new Psr7Response(302, ['Location' => self::ENDPOINT]),
                ),
            ],
            durationMs: 12.34,
        );

        $pendingRequest = Http::withHeaders([]);

        $pendingRequestFactoryMock = $this->mock(PendingRequestFactory::class);
        $sendPendingRequestActionMock = $this->mock(SendPendingRequestAction::class);

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        $pendingRequestFactoryMock
            ->shouldReceive('create')
            ->andReturn($pendingRequest);

        $sendPendingRequestActionMock
            ->shouldReceive('execute')
            ->andReturn($sendResult);

        // Act

        $result = $requestRelayAction->execute($requestData);

        // Assert

        $sendPendingRequestActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (PendingRequest $givenRequest, RequestRelayData $givenData) use ($pendingRequest, $requestData): bool {
                $this->assertSame(
                    expected: $pendingRequest,
                    actual: $givenRequest,
                );

                $this->assertSame(
                    expected: $requestData,
                    actual: $givenData,
                );

                return true;
            });

        $this->assertCount(
            expectedCount: 1,
            haystack: $result->redirects,
        );

        $this->assertSame(
            expected: 'https://localhost/api/start',
            actual: $result->redirects[0]->request->url,
        );

        $this->assertSame(
            expected: self::ENDPOINT,
            actual: $result->sent->url,
        );

        $this->assertSame(
            expected: 12.34,
            actual: $result->durationMs,
        );
    }

    public function test_it_asks_the_current_host_for_insight_and_returns_it(): void
    {
        // Arrange

        $insight = new InsightData(peakMemory: 123);

        $pendingRequestFactorySpy = $this->spy(PendingRequestFactory::class);
        $sendPendingRequestActionMock = $this->mock(SendPendingRequestAction::class);
        $pullInsightActionMock = $this->mock(PullInsightAction::class);

        $action = resolve(RequestRelayAction::class);

        // Anticipate

        $sendPendingRequestActionMock
            ->shouldReceive('execute')
            ->andReturn($this->sendResult());

        $pullInsightActionMock
            ->shouldReceive('execute')
            ->andReturn($insight);

        // Act

        $response = $action->execute($this->relayData(isCurrentHost: true));

        // Assert

        $this->assertSame(
            expected: $insight,
            actual: $response->insight,
        );

        $sentId = null;

        $pendingRequestFactorySpy
            ->shouldHaveReceived('create')
            ->once()
            ->withArgs(function (RequestRelayData $givenData, ?string $insightId) use (&$sentId): bool {
                $sentId = $insightId;

                $this->assertTrue(InsightStore::isValidId($insightId));

                return true;
            });

        $pullInsightActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $id) use (&$sentId): bool {
                $this->assertSame(
                    expected: $sentId,
                    actual: $id,
                );

                return true;
            });
    }

    public function test_it_returns_no_insight_when_the_target_request_left_none(): void
    {
        // Arrange

        $this->spy(PendingRequestFactory::class);
        $sendPendingRequestActionMock = $this->mock(SendPendingRequestAction::class);
        $pullInsightActionMock = $this->mock(PullInsightAction::class);

        $action = resolve(RequestRelayAction::class);

        // Anticipate

        $sendPendingRequestActionMock
            ->shouldReceive('execute')
            ->andReturn($this->sendResult());

        $pullInsightActionMock
            ->shouldReceive('execute')
            ->andReturn(null);

        // Act

        $response = $action->execute($this->relayData(isCurrentHost: true));

        // Assert

        $this->assertNull($response->insight);
    }

    public function test_it_does_not_ask_other_hosts_for_insight(): void
    {
        // Arrange

        $pendingRequestFactorySpy = $this->spy(PendingRequestFactory::class);
        $sendPendingRequestActionMock = $this->mock(SendPendingRequestAction::class);
        $pullInsightActionSpy = $this->spy(PullInsightAction::class);

        $action = resolve(RequestRelayAction::class);

        // Anticipate

        $sendPendingRequestActionMock
            ->shouldReceive('execute')
            ->andReturn($this->sendResult());

        // Act

        $response = $action->execute($this->relayData(isCurrentHost: false));

        // Assert

        $this->assertNull($response->insight);

        $pendingRequestFactorySpy
            ->shouldHaveReceived('create')
            ->once()
            ->withArgs(function (RequestRelayData $givenData, ?string $insightId): bool {
                $this->assertNull($insightId);

                return true;
            });

        $pullInsightActionSpy->shouldNotHaveReceived('execute');
    }

    /*
     * Generators.
     */

    private function relayData(bool $isCurrentHost): RequestRelayData
    {
        return new RequestRelayData(
            method: 'GET',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
            isCurrentHost: $isCurrentHost,
        );
    }

    private function sendResult(): PendingRequestSendResult
    {
        return new PendingRequestSendResult(
            response: new Response(new Psr7Response(200)),
            finalTransfer: null,
            redirectTransfers: [],
            durationMs: 1.0,
        );
    }

    /*
     * Mocks.
     */

    private function mockAuthorizationHandler(): void
    {
        $authorizationHandlerMock = $this->mock(
            AuthorizationHandler::class,
            fn (MockInterface $mock) => $mock->shouldReceive('authorize')
                ->andReturnArg(0),
        );

        $this->mock(
            AuthorizationHandlerFactory::class,
            fn (MockInterface $mock) => $mock
                ->shouldReceive('create')
                ->andReturn($authorizationHandlerMock),
        );
    }

    /*
     * Asserts.
     */

    private function assertRelayResponseCookies(array $expectedCookies, array $actualCookies): void
    {
        $this->assertCount(
            expectedCount: count($expectedCookies),
            haystack: $actualCookies,
        );

        $this->assertContainsOnlyInstancesOf(
            className: ResponseCookieData::class,
            haystack: $actualCookies,
        );

        foreach ($expectedCookies as $index => $expectedCookie) {
            $this->assertEquals(
                expected: [
                    'key' => $expectedCookie['name'],
                    'value' => [
                        'raw' => $expectedCookie['raw'],
                        'decrypted' => $expectedCookie['decrypted'],
                    ],
                ],
                actual: $actualCookies[$index]->toArray(),
            );
        }
    }

    /*
     * Helpers.
     */

    private function getRandomAuthorizationCredentials(): AuthorizationCredentials
    {
        return Arr::random([
            AuthorizationCredentials::none(),
            new AuthorizationCredentials(AuthorizationTypeEnum::Basic, ['username' => 'user', 'password' => 'pass']),
            new AuthorizationCredentials(AuthorizationTypeEnum::Bearer, 'foobar'),
            new AuthorizationCredentials(AuthorizationTypeEnum::Impersonate, '14'),
            new AuthorizationCredentials(AuthorizationTypeEnum::CurrentUser, value: null),
        ]);
    }

    private function getEncryptedCookieValue(string $cookieName, string $rawValue): string
    {
        return app('encrypter')
            ->encrypt(
                value: CookieValuePrefix::create($cookieName, app('encrypter')->getKey()).$rawValue,
                serialize: false,
            );
    }
}
