<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Relay\Actions;

use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Request as Psr7Request;
use GuzzleHttp\Psr7\Response as Psr7Response;
use GuzzleHttp\TransferStats;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Ramsey\Uuid\Uuid;
use Sunchayn\Nimbus\Modules\Magic\Actions\PullInsightAction;
use Sunchayn\Nimbus\Modules\Magic\DataTransferObjects\InsightData;
use Sunchayn\Nimbus\Modules\Magic\Services\Insights\InsightStore;
use Sunchayn\Nimbus\Modules\Relay\Actions\RequestRelayAction;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RelayedRequestResponseData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RequestRelayData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\ResponseCookieData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\SentRequestData;
use Sunchayn\Nimbus\Modules\Relay\Responses\DumpAndDieResponse;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\DataTransferObjects\AuthorizationCredentials;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Enums\AuthorizationTypeEnum;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\AuthorizationHandler;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\AuthorizationHandlerFactory;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Handlers\RevokesAfterResponse;
use Sunchayn\Nimbus\Modules\Relay\Services\VarDumpParser\DataTransferObjects\ParseResult;
use Sunchayn\Nimbus\Modules\Relay\Services\VarDumpParser\VarDumpParser;
use Sunchayn\Nimbus\Tests\TestCase;
use Symfony\Component\HttpFoundation\ParameterBag;

#[CoversClass(RequestRelayAction::class)]
#[CoversClass(RequestRelayData::class)]
#[CoversClass(RelayedRequestResponseData::class)]
#[CoversClass(DumpAndDieResponse::class)]
class RequestRelayActionFunctionalTest extends TestCase
{
    private const ENDPOINT = 'https://localhost/api/test-endpoint';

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

        $this->assertEqualsWithDelta(
            expected: 5,
            actual: $response->durationMs,
            delta: 50,
        );
    }

    #[TestWith(['get'])]
    #[TestWith(['head'])]
    public function test_it_merges_body_into_query_parameters_for_get_and_head_requests(string $method): void
    {
        // Arrange

        $bodyData = ['filter' => 'active', 'sort' => 'desc'];

        $queryParameters = ['page' => '1', 'limit' => '10'];

        $requestData = new RequestRelayData(
            method: $method,
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: ['X-Custom-Header' => 'test'],
            body: $bodyData,
            cookies: new ParameterBag,
            queryParameters: $queryParameters,
        );

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(function (Request $request) use ($bodyData, $queryParameters) {
            // Assert that body data is merged into query parameters
            $expectedQueryParams = array_merge($queryParameters, $bodyData);

            foreach ($expectedQueryParams as $key => $value) {
                if (! str_contains($request->url(), "{$key}={$value}")) {
                    return Http::response(['error' => 'Missing query parameter'], 400);
                }
            }

            // Assert that the request body is empty
            if (! empty($request->body())) {
                return Http::response(['error' => 'Body should be empty'], 400);
            }

            return Http::response([
                'success' => true,
            ]);
        });

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->statusCode,
        );

        $this->assertEquals(
            expected: [
                'success' => true,
            ],
            actual: $response->body->body,
        );
    }

    #[TestWith(['get'])]
    #[TestWith(['head'])]
    public function test_it_does_not_merge_string_body_into_query_parameters_for_get_and_head_requests(string $method): void
    {
        // Arrange

        $bodyData = 'plain text content';

        $queryParameters = ['page' => '1'];

        $requestData = new RequestRelayData(
            method: $method,
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: $bodyData,
            cookies: new ParameterBag,
            queryParameters: $queryParameters,
        );

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(function (Request $request) use ($queryParameters) {
            // Assert that the request URL contains the original query parameters
            foreach ($queryParameters as $key => $value) {
                if (! str_contains($request->url(), "{$key}={$value}")) {
                    return Http::response(['error' => 'Missing query parameter'], 400);
                }
            }

            // Assert that the request URL does NOT contain the string body
            if (str_contains($request->url(), 'plain+text+content') || str_contains($request->url(), 'plain%20text%20content')) {
                return Http::response(['error' => 'Body should not be in query parameters'], 400);
            }

            return Http::response([
                'success' => true,
            ]);
        });

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->statusCode,
        );
    }

    public function test_it_sends_json_body_by_default(): void
    {
        // Arrange

        $bodyData = ['user' => 'john', 'action' => 'login'];

        $requestData = new RequestRelayData(
            method: 'post',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [], // <- Content-Type is missing => Json by default.
            body: $bodyData,
            cookies: new ParameterBag,
        );

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(function (Request $request) use ($bodyData) {
            $requestBody = json_decode($request->body(), true);

            return Http::response([
                'receivedBody' => $requestBody,
                'bodyMatches' => $requestBody === $bodyData,
            ], 200);
        });

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertTrue(
            condition: $response->body->body['bodyMatches'],
            message: 'POST body should be sent as JSON',
        );

        $this->assertEquals(
            expected: $bodyData,
            actual: $response->body->body['receivedBody'],
        );
    }

    public function test_it_sends_a_single_content_type_header_with_a_json_body(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'post',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: ['content-type' => 'application/vnd.api+json'],
            body: ['user' => 'john'],
            cookies: new ParameterBag,
        );

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake();

        // Act

        $requestRelayAction->execute($requestData);

        // Assert

        Http::assertSent(function (Request $request): bool {
            $this->assertSame(
                expected: ['application/vnd.api+json'],
                actual: $request->header('Content-Type'),
            );

            return true;
        });
    }

    public function test_it_sends_files_as_multipart_parts(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'post',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: ['content-type' => 'multipart/form-data'],
            body: [
                'title' => 'Holiday',
                'photos' => [
                    UploadedFile::fake()->createWithContent('first.txt', 'first contents'),
                    UploadedFile::fake()->createWithContent('second.txt', 'second contents'),
                ],
                'user' => ['avatar' => UploadedFile::fake()->createWithContent('me.txt', 'avatar contents')],
            ],
            cookies: new ParameterBag,
        );

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake();

        // Act

        $requestRelayAction->execute($requestData);

        // Assert

        Http::assertSent(function (Request $request): bool {
            $this->assertStringStartsWith(
                prefix: 'multipart/form-data; boundary=',
                string: $request->header('Content-Type')[0],
            );

            $body = $request->body();

            $this->assertMultipartPart($body, 'name="title"', 'Holiday');
            $this->assertMultipartPart($body, 'name="photos[]"; filename="first.txt"', 'first contents');
            $this->assertMultipartPart($body, 'name="photos[]"; filename="second.txt"', 'second contents');
            $this->assertMultipartPart($body, 'name="user[avatar]"; filename="me.txt"', 'avatar contents');

            return true;
        });
    }

    public function test_it_sends_text_only_form_data_as_multipart(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'post',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: ['content-type' => 'multipart/form-data'],
            body: ['name' => 'john', 'tags' => ['a', 'b']],
            cookies: new ParameterBag,
        );

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake();

        // Act

        $requestRelayAction->execute($requestData);

        // Assert

        Http::assertSent(function (Request $request): bool {
            $this->assertStringStartsWith(
                prefix: 'multipart/form-data; boundary=',
                string: $request->header('Content-Type')[0],
            );

            $body = $request->body();

            $this->assertMultipartPart($body, 'name="name"', 'john');
            $this->assertMultipartPart($body, 'name="tags[]"', 'a');
            $this->assertMultipartPart($body, 'name="tags[]"', 'b');

            return true;
        });
    }

    public function test_it_relays_plain_text_body(): void
    {
        // Arrange

        $bodyData = 'plain text content';

        $requestData = new RequestRelayData(
            method: 'post',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: ['Content-Type' => 'text/plain'],
            body: $bodyData,
            cookies: new ParameterBag,
        );

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(function (Request $request) use ($bodyData) {
            return Http::response([
                'receivedBody' => $request->body(),
                'bodyMatches' => $request->body() === $bodyData,
            ], 200);
        });

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertTrue(
            condition: $response->body->body['bodyMatches'],
            message: 'POST body should be sent as plain text',
        );

        $this->assertEquals(
            expected: $bodyData,
            actual: $response->body->body['receivedBody'],
        );
    }

    public function test_it_url_decodes_cookie_values(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'get',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        $encodedValue = urlencode('test value with spaces');

        $stubHeaders = [
            'Set-Cookie' => [
                "testCookie={$encodedValue}; Path=/; HttpOnly",
            ],
        ];

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(fn () => Http::response(['success' => true], 200, $stubHeaders));

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertCount(
            expectedCount: 1,
            haystack: $response->cookies,
        );

        $this->assertEquals(
            expected: 'test value with spaces',
            actual: $response->cookies[0]->toArray()['value']['raw'],
        );
    }

    public function test_it_parses_dump_and_die_responses(): void
    {
        // Arrange

        $this->freezeTime();

        $requestData = new RequestRelayData(
            method: 'GET',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [
                'Content-Type' => 'application/json',
                'X-Custom-Header' => $customHeaderValue = uniqid(),
            ],
            body: ['test' => 'data'],
            cookies: new ParameterBag,
        );

        $uuid = fake()->uuid;
        $stubSource = fake()->filePath();

        $stubDumps = [
            'type' => fake()->word(),
            'value' => fake()->word(),
        ];

        $parseResultMock = Mockery::mock(ParseResult::class);
        $varDumpParserMock = $this->mock(VarDumpParser::class);

        $dumpHtml = '<script> Sfdump = window.Sfdump;</script><span>Hello World!</span>';

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Str::createUuidsUsing(fn () => Uuid::fromString($uuid));

        Http::fake(fn (Request $request) => Http::response(
            body: $dumpHtml,
            status: 500,
            headers: [],
        ));

        $parseResultMock
            ->shouldReceive('toArray')
            ->andReturn([
                'source' => $stubSource,
                'dumps' => $stubDumps,
            ]);

        $varDumpParserMock
            ->shouldReceive('parse')
            ->andReturn($parseResultMock);

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $parseResultMock
            ->shouldHaveReceived('toArray')
            ->once();

        $varDumpParserMock
            ->shouldHaveReceived('parse')
            ->once()
            ->with($dumpHtml);

        $this->assertEquals(
            expected: DumpAndDieResponse::DUMP_AND_DIE_STATUS_CODE,
            actual: $response->statusCode,
        );

        $this->assertEquals(
            expected: [
                'id' => $uuid,
                'timestamp' => now()->format('Y-m-d H:i:s'),
                'source' => $stubSource,
                'dumps' => $stubDumps,
            ],
            actual: $response->body->body,
        );
    }

    public function test_it_returns_dump_source_relative_to_app_root(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'GET',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        $dumpHtml = sprintf(
            '<script> Sfdump = window.Sfdump;</script><pre class=sf-dump><span class=sf-dump-num>42</span><span style="color: #A0A0A0;"> // %s</span></pre>',
            base_path('app/Services/PaymentService.php:100'),
        );

        // Anticipate

        Http::fake(fn () => Http::response(body: $dumpHtml, status: 500));

        $this->mockAuthorizationHandler();

        // Act

        $response = resolve(RequestRelayAction::class)->execute($requestData);

        // Assert

        $this->assertEquals(
            expected: 'app/Services/PaymentService.php:100',
            actual: $response->body->body['source'],
        );
    }

    public function test_it_relays_transaction_mode_header(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'POST',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [
                'Content-Type' => 'application/json',
            ],
            body: ['test' => 'data'],
            cookies: new ParameterBag,
            transactionMode: true,
        );

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(function (Request $request) {
            return Http::response([
                'receivedHeaders' => $request->headers(),
            ], 200);
        });

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->statusCode,
        );

        $this->assertArrayHasKey(
            key: 'x-nimbus-transaction-mode',
            array: $response->body->body['receivedHeaders'],
            message: 'The transaction mode header should be present in the relayed request.',
        );

        $this->assertEquals(
            expected: '1',
            actual: $response->body->body['receivedHeaders']['x-nimbus-transaction-mode'][0],
            message: 'The transaction mode header should have the value "1".',
        );
    }

    public function test_it_relays_time_travel_header(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'POST',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [
                'Content-Type' => 'application/json',
            ],
            body: ['test' => 'data'],
            cookies: new ParameterBag,
            timeTravel: '+31 days',
        );

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(function (Request $request) {
            return Http::response([
                'receivedHeaders' => $request->headers(),
            ], 200);
        });

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->statusCode,
        );

        $this->assertArrayHasKey(
            key: 'x-nimbus-time-travel',
            array: $response->body->body['receivedHeaders'],
            message: 'The time travel header should be present in the relayed request.',
        );

        $this->assertEquals(
            expected: '+31 days',
            actual: $response->body->body['receivedHeaders']['x-nimbus-time-travel'][0],
            message: 'The time travel header should keep its value.',
        );
    }

    public function test_it_revokes_what_the_handler_created_even_when_sending_fails(): void
    {
        // Arrange

        $authorizationHandlerMock = Mockery::mock(AuthorizationHandler::class, RevokesAfterResponse::class);

        $authorizationHandlerFactoryMock = $this->mock(AuthorizationHandlerFactory::class);

        $requestData = new RequestRelayData(
            method: 'GET',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(fn () => throw new ConnectionException('Connection refused.'));

        $authorizationHandlerMock
            ->shouldReceive('authorize')
            ->andReturnArg(0);

        $authorizationHandlerMock->shouldReceive('revoke');

        $authorizationHandlerFactoryMock
            ->shouldReceive('create')
            ->andReturn($authorizationHandlerMock);

        // Act & Assert

        $this->assertThrows(
            test: fn () => $requestRelayAction->execute($requestData),
            expectedClass: ConnectionException::class,
        );

        $authorizationHandlerMock
            ->shouldHaveReceived('revoke')
            ->once();
    }

    public function test_it_forwards_the_reset_limiter_header(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'get',
            endpoint: 'https://example.test/api/limited',
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
            resetLimiter: true,
        );

        // Anticipate

        Http::fake(fn (Request $request) => Http::response(['receivedHeaders' => $request->headers()], 200));

        $this->mockAuthorizationHandler();

        // Act

        $response = resolve(RequestRelayAction::class)->execute($requestData);

        // Assert

        $this->assertSame(
            expected: '1',
            actual: $response->body->body['receivedHeaders']['x-nimbus-reset-limiter'][0],
        );
    }

    public function test_it_auto_injects_csrf_token_header_when_missing(): void
    {
        // Arrange

        $this->app['session']->start();

        $requestData = new RequestRelayData(
            method: 'POST',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        Http::fake(function (Request $request) {
            return Http::response([
                'receivedHeaders' => $request->headers(),
            ], 200);
        });

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->statusCode,
        );

        $this->assertArrayHasKey(
            key: 'X-CSRF-TOKEN',
            array: $response->body->body['receivedHeaders'],
        );

        $this->assertEquals(
            expected: csrf_token(),
            actual: $response->body->body['receivedHeaders']['X-CSRF-TOKEN'][0],
        );
    }

    public function test_it_preserves_explicit_csrf_token_header(): void
    {
        // Arrange

        $customCsrfToken = 'custom-csrf-token-12345';

        $requestData = new RequestRelayData(
            method: 'POST',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: ['X-CSRF-TOKEN' => $customCsrfToken],
            body: [],
            cookies: new ParameterBag,
        );

        Http::fake(function (Request $request) {
            return Http::response([
                'receivedHeaders' => $request->headers(),
            ], 200);
        });

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->statusCode,
        );

        $this->assertEquals(
            expected: $customCsrfToken,
            actual: $response->body->body['receivedHeaders']['X-CSRF-TOKEN'][0],
        );
    }

    public function test_it_doesnt_crash_when_session_is_not_bound(): void
    {
        // Arrange

        $this->app->singleton('session', null);

        $requestData = new RequestRelayData(
            method: 'POST',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        Http::fake(function (Request $request) {
            return Http::response([
                'receivedHeaders' => $request->headers(),
            ], 200);
        });

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->statusCode,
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

    public function test_it_asks_the_current_host_for_insight_and_returns_it(): void
    {
        // Arrange

        $insight = new InsightData(peakMemory: 123);

        $pullInsightActionSpy = $this->spy(PullInsightAction::class);

        $sentId = null;

        Http::fake(function (Request $request) use (&$sentId) {
            $sentId = $request->header(strtolower(PullInsightAction::HEADER))[0] ?? null;

            return Http::response(['ok' => true], 200);
        });

        $this->mockAuthorizationHandler();

        $action = resolve(RequestRelayAction::class);

        // Anticipate

        $pullInsightActionSpy->shouldReceive('execute')->andReturn($insight);

        // Act

        $response = $action->execute($this->relayData(isCurrentHost: true));

        // Assert

        $this->assertTrue(InsightStore::isValidId($sentId));

        $this->assertSame(
            expected: $insight,
            actual: $response->insight,
        );

        $pullInsightActionSpy
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (string $id) use ($sentId): bool {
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

        $pullInsightActionSpy = $this->spy(PullInsightAction::class);

        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->mockAuthorizationHandler();

        $action = resolve(RequestRelayAction::class);

        // Anticipate

        $pullInsightActionSpy->shouldReceive('execute')->andReturn(null);

        // Act

        $response = $action->execute($this->relayData(isCurrentHost: true));

        // Assert

        $this->assertNull($response->insight);
    }

    public function test_it_does_not_ask_other_hosts_for_insight(): void
    {
        // Arrange

        $pullInsightActionSpy = $this->spy(PullInsightAction::class);

        $headerSent = true;

        Http::fake(function (Request $request) use (&$headerSent) {
            $headerSent = $request->hasHeader(PullInsightAction::HEADER);

            return Http::response(['ok' => true], 200);
        });

        $this->mockAuthorizationHandler();

        $action = resolve(RequestRelayAction::class);

        // Act

        $response = $action->execute($this->relayData(isCurrentHost: false));

        // Assert

        $this->assertFalse($headerSent);
        $this->assertNull($response->insight);

        $pullInsightActionSpy->shouldNotHaveReceived('execute');
    }

    public function test_it_relays_sandbox_header(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'POST',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [
                'Content-Type' => 'application/json',
            ],
            body: ['test' => 'data'],
            cookies: new ParameterBag,
            sandbox: 'mail,queue',
        );

        $this->mockAuthorizationHandler();

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(function (Request $request) {
            return Http::response([
                'receivedHeaders' => $request->headers(),
            ], 200);
        });

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->statusCode,
        );

        $this->assertArrayHasKey(
            key: 'x-nimbus-sandbox',
            array: $response->body->body['receivedHeaders'],
            message: 'The sandbox header should be present in the relayed request.',
        );

        $this->assertEquals(
            expected: 'mail,queue',
            actual: $response->body->body['receivedHeaders']['x-nimbus-sandbox'][0],
            message: 'The sandbox header should carry the chosen options.',
        );
    }

    public function test_it_skips_host_credentials_and_cookie_decryption_for_other_environments(): void
    {
        // Arrange

        $this->app['session']->start();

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

        Http::fake(fn (Request $request) => Http::response(
            body: ['requestHeaders' => $request->headers()],
            headers: ['Set-Cookie' => ["sessionIdEncrypted={$encryptedCookieValue}; Path=/"]],
        ));

        // Act

        $response = $requestRelayAction->execute($requestData);

        // Assert

        $this->assertArrayNotHasKey(
            key: 'X-CSRF-TOKEN',
            array: $response->body->body['requestHeaders'],
        );

        $this->assertRelayResponseCookies(
            expectedCookies: [
                ['name' => 'sessionIdEncrypted', 'raw' => $encryptedCookieValue, 'decrypted' => null],
            ],
            actualCookies: $response->cookies,
        );
    }

    #[TestWith(['production', true])]
    #[TestWith(['staging', false])]
    #[TestWith(['current', false])]
    public function test_it_verifies_ssl_only_for_production(string $environment, bool $expectedVerify): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'get',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
            environment: $environment,
            isCurrentHost: $environment === 'current',
        );

        $capturedVerify = null;

        $requestRelayAction = resolve(RequestRelayAction::class);

        // Anticipate

        Http::fake(function (Request $request, array $options) use (&$capturedVerify) {
            $capturedVerify = $options['verify'] ?? null;

            return Http::response([]);
        });

        // Act

        $requestRelayAction->execute($requestData);

        // Assert

        $this->assertSame(
            expected: $expectedVerify,
            actual: $capturedVerify,
        );
    }

    public function test_it_verifies_ssl_for_current_host_detected_as_production(): void
    {
        // Arrange

        config()->set('nimbus.environments', [
            'production' => ['name' => 'Production', 'base_url' => 'https://prod.test', 'enabled' => true],
        ]);

        config()->set('app.url', 'https://prod.test');

        $requestData = new RequestRelayData(
            method: 'get',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
            environment: 'current',
            isCurrentHost: true,
        );

        $capturedVerify = null;

        // Anticipate

        Http::fake(function (Request $request, array $options) use (&$capturedVerify) {
            $capturedVerify = $options['verify'] ?? null;

            return Http::response([]);
        });

        // Act

        resolve(RequestRelayAction::class)->execute($requestData);

        // Assert

        $this->assertTrue($capturedVerify);
    }

    public function test_it_applies_request_options(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'get',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
            followRedirects: false,
            timeout: 7,
            verifySsl: true,
        );

        $capturedOptions = [];

        // Anticipate

        Http::fake(function (Request $request, array $options) use (&$capturedOptions) {
            $capturedOptions = $options;

            return Http::response([]);
        });

        // Act

        resolve(RequestRelayAction::class)->execute($requestData);

        // Assert

        $this->assertFalse($capturedOptions['allow_redirects']);

        $this->assertSame(
            expected: 7,
            actual: $capturedOptions['timeout'],
        );

        $this->assertTrue($capturedOptions['verify']);
    }

    public function test_it_recognizes_multipart_content_type_with_parameters(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'post',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: ['content-type' => 'Multipart/Form-Data; charset=utf-8'],
            body: ['title' => 'Holiday'],
            cookies: new ParameterBag,
        );

        // Anticipate

        Http::fake();

        $this->mockAuthorizationHandler();

        // Act

        resolve(RequestRelayAction::class)->execute($requestData);

        // Assert

        Http::assertSent(function (Request $request): bool {
            $this->assertStringStartsWith(
                prefix: 'multipart/form-data; boundary=',
                string: $request->header('Content-Type')[0],
            );

            return true;
        });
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

    public function test_it_returns_the_redirect_hops_before_the_final_response(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'get',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        // Anticipate

        // Guzzle reports one transfer per hop, so the fake reports the redirect by hand.
        Http::fake(function (Request $request, array $options) {
            $redirectingRequest = new Psr7Request('GET', 'https://localhost/api/start');

            $redirectResponse = new Psr7Response(
                302,
                ['Location' => 'https://localhost/api/test-endpoint'],
            );

            $options['on_stats'](new TransferStats($redirectingRequest, $redirectResponse));

            return Http::response('done');
        });

        $this->mockAuthorizationHandler();

        // Act

        $result = resolve(RequestRelayAction::class)->execute($requestData);

        // Assert

        $this->assertCount(
            expectedCount: 1,
            haystack: $result->redirects,
        );

        $hop = $result->redirects[0];

        $this->assertSame(
            expected: 'https://localhost/api/start',
            actual: $hop->request->url,
        );

        $this->assertSame(
            expected: 302,
            actual: $hop->statusCode,
        );

        $this->assertSame(
            expected: 'Found',
            actual: $hop->statusText,
        );

        $this->assertSame(
            expected: ['https://localhost/api/test-endpoint'],
            actual: $hop->headers['Location'],
        );

        $this->assertSame(
            expected: self::ENDPOINT,
            actual: $result->sent->url,
        );
    }

    public function test_it_returns_no_redirect_hops_for_a_direct_response(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'get',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
        );

        // Anticipate

        Http::fake();

        $this->mockAuthorizationHandler();

        // Act

        $result = resolve(RequestRelayAction::class)->execute($requestData);

        // Assert

        $this->assertSame(
            expected: [],
            actual: $result->redirects,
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

    public function test_it_sends_the_query_parameters_as_given(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'get',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
            queryParameters: ['flag' => '', 'filter' => 'a=b', 'ids' => ['1', '2']],
        );

        // Anticipate

        Http::fake();

        $this->mockAuthorizationHandler();

        // Act

        resolve(RequestRelayAction::class)->execute($requestData);

        // Assert

        Http::assertSent(function (Request $request): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            $this->assertSame(
                expected: ['flag' => '', 'filter' => 'a=b', 'ids' => ['1', '2']],
                actual: $query,
            );

            return true;
        });
    }

    public function test_it_builds_urlencoded_bodies_with_http_build_query(): void
    {
        // Arrange

        $requestData = new RequestRelayData(
            method: 'post',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: ['content-type' => 'application/x-www-form-urlencoded'],
            body: ['name' => 'Ada Lovelace', 'tags' => ['a', 'b']],
            cookies: new ParameterBag,
        );

        // Anticipate

        Http::fake();

        $this->mockAuthorizationHandler();

        // Act

        resolve(RequestRelayAction::class)->execute($requestData);

        // Assert

        Http::assertSent(function (Request $request): bool {
            $this->assertSame(
                expected: 'application/x-www-form-urlencoded',
                actual: $request->header('Content-Type')[0],
            );

            $this->assertSame(
                expected: http_build_query(['name' => 'Ada Lovelace', 'tags' => ['a', 'b']]),
                actual: $request->body(),
            );

            return true;
        });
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

    private function assertMultipartPart(string $body, string $disposition, string $contents): void
    {
        $this->assertMatchesRegularExpression(
            pattern: '/'.preg_quote($disposition, '/').'\r\n(?:[A-Za-z-]+: [^\r]*\r\n)*\r\n'.preg_quote($contents, '/').'\r\n/',
            string: $body,
        );
    }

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
