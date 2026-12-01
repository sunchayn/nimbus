<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\Integration\Http\Api\Relay;

use Generator;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Sunchayn\Nimbus\Http\Api\Relay\Controllers\NimbusRelayController;
use Sunchayn\Nimbus\Http\Api\Relay\Requests\NimbusRelayRequest;
use Sunchayn\Nimbus\Http\Api\Relay\Resources\RelayResponseResource;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Magic\DataTransferObjects\InsightData;
use Sunchayn\Nimbus\Modules\Relay\Actions\RequestRelayAction;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\DownloadResponseBodyData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\PrintableResponseBodyData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RelayedRequestResponseData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RequestRelayData;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\ResponseCookieData;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Enums\AuthorizationTypeEnum;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\Exceptions\InvalidAuthorizationValueException;
use Sunchayn\Nimbus\Modules\Relay\Services\PendingRequest\PendingRequestFactory;
use Sunchayn\Nimbus\Tests\App\Modules\Relay\Services\Authorization\Handlers\Stubs\DummyAuthenticatable;
use Sunchayn\Nimbus\Tests\TestCase;

#[CoversClass(NimbusRelayController::class)]
#[CoversClass(NimbusRelayRequest::class)]
#[CoversClass(RelayResponseResource::class)]
#[CoversClass(PendingRequestFactory::class)]
#[CoversClass(ActiveApplicationResolver::class)]
class RelayIntegrationTest extends TestCase
{
    #[DataProvider('relayRequestProvider')]
    public function test_it_relays_requests(array $payload, RelayedRequestResponseData $relayResponseStub): void
    {
        // Arrange

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // We want to test that the logic is resilient with or without these middlewares.
        $this->withoutMiddleware(TrimStrings::class);
        $this->withoutMiddleware(ConvertEmptyStringsToNull::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayResponseStub);

        // Act

        $response = $this->post(
            route('nimbus.api.relay'),
            $payload,
            [
                'Content-Type' => 'multipart/form-data',
                'Accept' => 'application/json',
            ]
        );

        // Assert

        $requestRelayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (RequestRelayData $requestRelayData) use ($payload): bool {
                $this->assertSame(
                    expected: strtolower($payload['method']),
                    actual: $requestRelayData->method,
                );

                $this->assertSame(
                    expected: $payload['endpoint'],
                    actual: $requestRelayData->endpoint,
                );

                return true;
            });

        $response->assertStatus(200);

        $response->assertJson([
            'statusCode' => $relayResponseStub->statusCode,
            'statusText' => $relayResponseStub->statusText,
            'body' => $relayResponseStub->body->toPrettyJSON(),
            'headers' => [
                [
                    'key' => 'header1',
                    'value' => 'value1',
                ],
            ],
            'cookies' => collect($relayResponseStub->cookies)->map(fn ($cookie) => $cookie->toArray())->all(),
            'duration' => $relayResponseStub->durationMs,
            'timestamp' => $relayResponseStub->timestamp,
        ]);
    }

    public static function relayRequestProvider(): Generator
    {
        yield 'POST request without authorization' => [
            'payload' => [
                'method' => 'POST',
                'endpoint' => 'http://localhost/test-endpoint',
                'body' => ['test' => 'data'],
                'headers' => [
                    ['key' => 'Content-Type', 'value' => 'application/json'],
                ],
            ],
            'relayResponseStub' => new RelayedRequestResponseData(
                statusCode: 200,
                statusText: 'OK',
                body: new PrintableResponseBodyData('Hey!'),
                headers: [
                    'header1' => ['value1'],
                ],
                durationMs: fake('en')->randomFloat(),
                timestamp: fake('en')->dateTime()->getTimestamp(),
                cookies: [
                    new ResponseCookieData(
                        key: 'cookie1',
                        rawValue: '::value::',
                        prefix: '::prefix::',
                    ),
                ],
            ),
        ];

        yield 'GET request with Bearer authorization' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'http://localhost/protected-endpoint',
                'authorization' => [
                    'type' => AuthorizationTypeEnum::Bearer->value,
                    'value' => 'test-token-123',
                ],
            ],
            'relayResponseStub' => new RelayedRequestResponseData(
                statusCode: 200,
                statusText: 'OK',
                body: new PrintableResponseBodyData('Authentoicated!'),
                headers: [
                    'header1' => ['value1'],
                ],
                durationMs: fake('en')->randomFloat(),
                timestamp: fake('en')->dateTime()->getTimestamp(),
                cookies: [
                    new ResponseCookieData(
                        key: 'cookie1',
                        rawValue: '::value::',
                        prefix: '::prefix::',
                    ),
                ],
            ),
        ];

        yield 'GET request with invalid endpoint' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'http://localhost/non-existent-endpoint',
                'body' => ' ',
            ],
            'relayResponseStub' => new RelayedRequestResponseData(
                statusCode: 404,
                statusText: 'Not Found',
                body: new PrintableResponseBodyData('Not Found!'),
                headers: [
                    'header1' => ['value1'],
                ],
                durationMs: fake('en')->randomFloat(),
                timestamp: fake('en')->dateTime()->getTimestamp(),
                cookies: [],
            ),
        ];

        yield 'POST request with plain text body' => [
            'payload' => [
                'method' => 'POST',
                'endpoint' => 'http://localhost/test-endpoint',
                'body' => 'plain text content',
                'headers' => [
                    ['key' => 'Content-Type', 'value' => 'text/plain'],
                ],
            ],
            'relayResponseStub' => new RelayedRequestResponseData(
                statusCode: 200,
                statusText: 'OK',
                body: new PrintableResponseBodyData('Received plain text!'),
                headers: [
                    'header1' => ['value1'],
                ],
                durationMs: fake('en')->randomFloat(),
                timestamp: fake('en')->dateTime()->getTimestamp(),
                cookies: [],
            ),
        ];
    }

    public function test_it_hands_the_query_string_to_the_action(): void
    {
        // Arrange

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        $relayedRequestResponseData = $this->makeRelayedRequestResponseDataObject(null);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayedRequestResponseData);

        // Act

        $response = $this->postJson(
            route('nimbus.api.relay'),
            [
                'method' => 'GET',
                'endpoint' => 'http://localhost/test-endpoint?flag&filter=a=b&ids[]=1&ids[]=2',
            ],
        );

        // Assert

        $requestRelayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (RequestRelayData $requestRelayData): bool {
                $this->assertSame(
                    expected: 'http://localhost/test-endpoint',
                    actual: $requestRelayData->endpoint,
                );

                $this->assertSame(
                    expected: ['flag' => '', 'filter' => 'a=b', 'ids' => ['1', '2']],
                    actual: $requestRelayData->queryParameters,
                );

                return true;
            });

        $response->assertOk();
    }

    #[DataProvider('typedBodyProvider')]
    public function test_it_sends_a_typed_body_as_written(string $body, string|array $expectedBody): void
    {
        // Arrange

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        $relayedRequestResponseData = $this->makeRelayedRequestResponseDataObject(null);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayedRequestResponseData);

        // Act

        $response = $this->postJson(
            route('nimbus.api.relay'),
            [
                'method' => 'POST',
                'endpoint' => 'http://localhost/test-endpoint',
                'body' => $body,
            ],
        );

        // Assert

        $requestRelayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (RequestRelayData $requestRelayData) use ($expectedBody): bool {
                $this->assertSame(
                    expected: $expectedBody,
                    actual: $requestRelayData->body,
                );

                return true;
            });

        $response->assertOk();
    }

    public static function typedBodyProvider(): Generator
    {
        yield 'false' => [
            'body' => 'false',
            'expectedBody' => 'false',
        ];

        yield 'true' => [
            'body' => 'true',
            'expectedBody' => 'true',
        ];

        yield 'zero' => [
            'body' => '0',
            'expectedBody' => '0',
        ];

        yield 'json object' => [
            'body' => '{"a":1}',
            'expectedBody' => ['a' => 1],
        ];

        yield 'plain text' => [
            'body' => 'hello',
            'expectedBody' => 'hello',
        ];
    }

    public function test_it_forwards_uploaded_files_in_the_body(): void
    {
        // Arrange

        $relayResponseStub = new RelayedRequestResponseData(
            statusCode: 200,
            statusText: 'OK',
            body: new PrintableResponseBodyData(''),
            headers: [],
            durationMs: 1.5,
            timestamp: 1_700_000_000,
            cookies: [],
        );

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->withAnyArgs()
            ->andReturn($relayResponseStub);

        // Act

        $response = $this->post(route('nimbus.api.relay'), [
            'method' => 'POST',
            'endpoint' => 'http://localhost/upload',
            'headers' => [['key' => 'Content-Type', 'value' => 'multipart/form-data']],
            'body' => [
                'title' => 'Holiday',
                'photos' => [
                    UploadedFile::fake()->createWithContent('first.txt', 'first'),
                    UploadedFile::fake()->createWithContent('second.txt', 'second'),
                ],
            ],
        ], ['Accept' => 'application/json']);

        // Assert

        $response->assertOk();

        $requestRelayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (RequestRelayData $data): bool {
                $this->assertSame(
                    expected: 'Holiday',
                    actual: $data->body['title'],
                );

                $this->assertCount(
                    expectedCount: 2,
                    haystack: $data->body['photos'],
                );

                $this->assertContainsOnlyInstancesOf(
                    className: UploadedFile::class,
                    haystack: $data->body['photos'],
                );

                $this->assertSame(
                    expected: 'first.txt',
                    actual: $data->body['photos'][0]->getClientOriginalName(),
                );

                return true;
            });
    }

    public function test_it_serializes_download_responses(): void
    {
        // Arrange

        $binary = "\xff\xfe\x00binary";

        $relayResponseStub = new RelayedRequestResponseData(
            statusCode: 200,
            statusText: 'OK',
            body: new PrintableResponseBodyData(''),
            headers: [],
            durationMs: 1.5,
            timestamp: 1_700_000_000,
            cookies: [],
            download: new DownloadResponseBodyData(
                filename: 'file.bin',
                mimeType: 'application/octet-stream',
                sizeInBytes: strlen($binary),
                content: base64_encode($binary),
            ),
        );

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayResponseStub);

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), [
            'method' => 'GET',
            'endpoint' => 'http://localhost/file',
        ]);

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response->assertOk();

        $response->assertJsonPath('body', '');

        $response->assertJsonPath('download', [
            'filename' => 'file.bin',
            'mimeType' => 'application/octet-stream',
            'sizeInBytes' => strlen($binary),
            'content' => base64_encode($binary),
        ]);
    }

    public function test_it_serializes_the_insight(): void
    {
        // Arrange

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        $relayedRequestResponseData = $this->makeRelayedRequestResponseDataObject(
            new InsightData(peakMemory: 99, durationMs: 1.5),
        );

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayedRequestResponseData);

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), ['method' => 'GET', 'endpoint' => 'http://localhost/test']);

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response
            ->assertOk()
            ->assertJsonPath('insight.peak_memory', 99)
            ->assertJsonPath('insight.duration_ms', 1.5)
            ->assertJsonPath('insight.queries', [])
            ->assertJsonPath('insight.exception', null)
            ->assertJsonPath('insight.dropped', ['queries' => 0, 'logs' => 0, 'cache' => 0, 'jobs' => 0, 'mail' => 0, 'notifications' => 0, 'http' => 0, 'events' => 0])
            ->assertJsonPath('insight.truncated', false);
    }

    public function test_it_returns_null_when_there_is_no_insight(): void
    {
        // Arrange

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        $relayedRequestResponseData = $this->makeRelayedRequestResponseDataObject(null);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayedRequestResponseData);

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), ['method' => 'GET', 'endpoint' => 'http://localhost/test']);

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response
            ->assertOk()
            ->assertJsonPath('insight', null);
    }

    public function test_it_accepts_bearer_authorization_on_a_other_environment(): void
    {
        // Arrange

        $this->configureEnvironments();

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        $relayedRequestResponseData = $this->makeRelayedRequestResponseDataObject(null);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($relayedRequestResponseData);

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), [
            'method' => 'GET',
            'endpoint' => 'https://staging.example.com/api/users',
            'environment' => 'staging',
            'authorization' => ['type' => 'bearer', 'value' => 'token'],
        ]);

        // Assert

        $requestRelayActionMock
            ->shouldHaveReceived('execute')
            ->once()
            ->withArgs(function (RequestRelayData $requestRelayData): bool {
                $this->assertSame(
                    expected: 'staging',
                    actual: $requestRelayData->environment,
                );

                $this->assertFalse($requestRelayData->isCurrentHost);

                return true;
            });

        $response->assertOk();
    }

    #[DataProvider('environmentProvider')]
    public function test_it_accepts_the_environments_the_server_knows(string $environment, string $endpoint): void
    {
        // Arrange

        $this->configureEnvironments();

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andReturn($this->makeRelayedRequestResponseDataObject(null));

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), [
            'method' => 'GET',
            'endpoint' => $endpoint,
            'environment' => $environment,
        ]);

        // Assert

        $response->assertOk();
    }

    public static function environmentProvider(): Generator
    {
        yield 'the current host' => [
            'environment' => 'current',
            'endpoint' => 'http://localhost/api/users',
        ];

        yield 'a custom environment of the browser' => [
            'environment' => 'custom',
            'endpoint' => 'https://anything.example.com/api/users',
        ];

        yield 'an enabled configured environment' => [
            'environment' => 'staging',
            'endpoint' => 'https://staging.example.com/api/users',
        ];
    }

    public function test_it_returns_a_message_when_the_user_to_authorize_is_not_found(): void
    {
        // Arrange

        $this->configureEnvironments();

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andThrow(InvalidAuthorizationValueException::becauseUserIsNotFound());

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), [
            'method' => 'GET',
            'endpoint' => 'http://localhost/api/users',
            'authorization' => ['type' => 'impersonate', 'value' => '99999'],
        ]);

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonPath('message', "User ID didn't resolve to a user to impersonate.");
    }

    #[DataProvider('validationFailureProvider')]
    public function test_it_validates_requests(array $payload, string $field): void
    {
        // Arrange

        $this->configureEnvironments();

        $requestRelayActionSpy = $this->spy(RequestRelayAction::class);

        // Act

        $response = $this->postJson(
            route('nimbus.api.relay'),
            $payload,
        );

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $requestRelayActionSpy->shouldNotHaveReceived('execute');
    }

    public static function validationFailureProvider(): Generator
    {
        yield 'missing method' => [
            'payload' => [
                'endpoint' => 'http://localhost/test-endpoint',
            ],
            'field' => 'method',
        ];

        yield 'missing endpoint' => [
            'payload' => [
                'method' => 'GET',
            ],
            'field' => 'endpoint',
        ];

        yield 'current user authorization on a non current host environment' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'https://staging.example.com/test-endpoint',
                'environment' => 'staging',
                'authorization' => ['type' => 'current-user'],
            ],
            'field' => 'authorization.type',
        ];

        yield 'impersonate authorization on a non current host environment' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'https://example.com/test-endpoint',
                'environment' => 'production',
                'authorization' => ['type' => 'impersonate', 'value' => '1'],
            ],
            'field' => 'authorization.type',
        ];

        yield 'method is an array' => [
            'payload' => [
                'method' => ['GET'],
                'endpoint' => 'http://localhost/test-endpoint',
            ],
            'field' => 'method',
        ];

        yield 'method is not a token' => [
            'payload' => [
                'method' => 'GET /admin',
                'endpoint' => 'http://localhost/test-endpoint',
            ],
            'field' => 'method',
        ];

        yield 'unsupported endpoint scheme' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'file:///etc/passwd',
            ],
            'field' => 'endpoint',
        ];

        yield 'headers is a string' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'http://localhost/test-endpoint',
                'headers' => 'X-Test: 1',
            ],
            'field' => 'headers',
        ];

        yield 'header value holds a line break' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'http://localhost/test-endpoint',
                'headers' => [['key' => 'X-Test', 'value' => "a\r\nX-Injected: 1"]],
            ],
            'field' => 'headers.0.value',
        ];

        yield 'header name holds a space' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'http://localhost/test-endpoint',
                'headers' => [['key' => 'bad name', 'value' => '1']],
            ],
            'field' => 'headers.0.key',
        ];

        yield 'endpoint without a host' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => '/_demo/echo',
            ],
            'field' => 'endpoint',
        ];

        yield 'malformed endpoint' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'http://[::1',
            ],
            'field' => 'endpoint',
        ];

        yield 'impersonate value is an array' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'http://localhost/test-endpoint',
                'authorization' => ['type' => 'impersonate', 'value' => ['1']],
            ],
            'field' => 'authorization.value',
        ];

        yield 'bearer value is an array' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'http://localhost/test-endpoint',
                'authorization' => ['type' => 'bearer', 'value' => ['1']],
            ],
            'field' => 'authorization.value',
        ];

        yield 'environment is not configured' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'https://nowhere.example.com/test-endpoint',
                'environment' => 'nowhere',
            ],
            'field' => 'environment',
        ];

        yield 'environment is disabled' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'https://sleeping.example.com/test-endpoint',
                'environment' => 'sleeping',
            ],
            'field' => 'environment',
        ];

        yield 'invalid authorization type' => [
            'payload' => [
                'method' => 'GET',
                'endpoint' => 'http://localhost/test-endpoint',
                'authorization' => [
                    'type' => 'invalid-type',
                    'value' => 'test-value',
                ],
            ],
            'field' => 'authorization.type',
        ];
    }

    public function test_it_returns_a_short_message_when_the_target_is_unreachable_without_debug(): void
    {
        // Arrange

        config()->set('app.debug', false);

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andThrow(new ConnectionException('cURL error 7: Failed to connect'));

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), [
            'method' => 'GET',
            'endpoint' => 'http://127.0.0.1:1/x',
        ]);

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response->assertStatus(500);
        $response->assertExactJson(['message' => 'cURL error 7: Failed to connect']);
    }

    public function test_it_explains_a_timeout_against_the_same_host_and_port(): void
    {
        // Arrange

        // The page host is pinned, so a local .env with another APP_URL does not change the result.
        url()->forceRootUrl('http://localhost');

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andThrow(new ConnectionException('cURL error 28: Operation timed out'));

        // Act

        $response = $this->postJson(
            route('nimbus.api.relay'),
            [
                'method' => 'GET',
                'endpoint' => 'http://localhost/api/users',
            ],
        );

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response->assertStatus(500);

        $this->assertStringContainsString(
            needle: 'single threaded',
            haystack: $response->json('message'),
        );

        $this->assertStringContainsString(
            needle: 'http://localhost:81',
            haystack: $response->json('message'),
        );
    }

    public function test_it_includes_the_trace_when_the_target_is_unreachable_while_debugging(): void
    {
        // Arrange

        config()->set('app.debug', true);

        $requestRelayActionMock = $this->mock(RequestRelayAction::class);

        // Anticipate

        $requestRelayActionMock
            ->shouldReceive('execute')
            ->andThrow(new ConnectionException('cURL error 7: Failed to connect'));

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), [
            'method' => 'GET',
            'endpoint' => 'http://127.0.0.1:1/x',
        ]);

        // Assert

        $requestRelayActionMock->shouldHaveReceived('execute')->once();

        $response->assertStatus(500);
        $response->assertJsonStructure(['message', 'exception', 'trace']);
    }

    public function test_it_sends_nimbus_credentials_to_the_current_host(): void
    {
        // Arrange

        $this->configureEnvironments();

        config()->set('nimbus.applications.main.auth', [
            'guard' => 'web',
            'special' => ['injector' => 'actor_header'],
        ]);

        $this->fakeAuthentication();

        Http::fake(['localhost/*' => Http::response('{}', 200)]);

        $this->withSession(['_token' => 'csrf-token']);

        // Act

        $response = $this
            ->withHeader('X-Nimbus-Transaction-Mode', '1')
            ->withHeader('X-Nimbus-Time-Travel', '2030-01-01')
            ->postJson(route('nimbus.api.relay'), [
                'method' => 'GET',
                'endpoint' => 'http://localhost/api/users',
                'authorization' => ['type' => 'impersonate', 'value' => '7'],
            ]);

        // Assert

        $response->assertOk();

        Http::assertSent(function (Request $request): bool {
            $this->assertSame(['web:7'], $request->header('X-Nimbus-Actor'));
            $this->assertSame(['csrf-token'], $request->header('X-CSRF-TOKEN'));
            $this->assertSame(['1'], $request->header('x-nimbus-transaction-mode'));
            $this->assertSame(['2030-01-01'], $request->header('x-nimbus-time-travel'));

            return true;
        });
    }

    public function test_it_keeps_nimbus_credentials_away_from_another_host_chosen_as_current(): void
    {
        // Arrange

        $this->configureEnvironments();

        Http::fake(['other.example.com/*' => Http::response('{}', 200)]);

        $this->withSession(['_token' => 'csrf-token']);

        // Act

        $response = $this
            ->withHeader('X-Nimbus-Transaction-Mode', '1')
            ->withHeader('X-Nimbus-Time-Travel', '2030-01-01')
            ->withHeader('X-Nimbus-Reset-Limiter', '1')
            ->postJson(route('nimbus.api.relay'), [
                'method' => 'GET',
                'endpoint' => 'https://other.example.com/api/users',
                'environment' => 'current',
                'authorization' => ['type' => 'bearer', 'value' => 'typed-token'],
                'headers' => [['key' => 'X-Typed', 'value' => 'typed']],
            ]);

        // Assert

        $response->assertOk();

        Http::assertSent(function (Request $request): bool {
            $this->assertSame(['Bearer typed-token'], $request->header('Authorization'));
            $this->assertSame(['typed'], $request->header('x-typed'));

            $receivedNames = array_map(strtolower(...), array_keys($request->headers()));

            foreach (['x-csrf-token', 'x-nimbus-actor', 'x-nimbus-transaction-mode', 'x-nimbus-time-travel', 'x-nimbus-reset-limiter', 'x-nimbus-insight'] as $name) {
                $this->assertNotContains($name, $receivedNames, $name);
            }

            return true;
        });
    }

    public function test_it_keeps_nimbus_credentials_away_from_a_configured_environment(): void
    {
        // Arrange

        $this->configureEnvironments();

        Http::fake(['staging.example.com/*' => Http::response('{}', 200)]);

        $this->withSession(['_token' => 'csrf-token']);

        // Act

        $response = $this
            ->withHeader('X-Nimbus-Transaction-Mode', '1')
            ->postJson(route('nimbus.api.relay'), [
                'method' => 'GET',
                'endpoint' => 'https://staging.example.com/api/users',
                'environment' => 'staging',
            ]);

        // Assert

        $response->assertOk();

        Http::assertSent(function (Request $request): bool {
            $receivedNames = array_map(strtolower(...), array_keys($request->headers()));

            $this->assertNotContains('x-csrf-token', $receivedNames);
            $this->assertNotContains('x-nimbus-transaction-mode', $receivedNames);

            return true;
        });
    }

    public function test_it_refuses_a_user_authorization_for_another_host(): void
    {
        // Arrange

        $this->configureEnvironments();

        $this->fakeAuthentication();

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), [
            'method' => 'GET',
            'endpoint' => 'https://other.example.com/api/users',
            'authorization' => ['type' => 'impersonate', 'value' => '7'],
        ]);

        // Assert

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors('authorization.type');

        Http::assertNothingSent();
    }

    public function test_it_integrates(): void
    {
        // Arrange

        Route::get('/test-endpoint', fn () => response()->json(['message' => 'success']))
            ->name('test.endpoint');

        $payload = [
            'method' => 'GET',
            'endpoint' => 'http://localhost/test-endpoint',
            'body' => ['test' => 'data'],
        ];

        Http::fake([
            'test-endpoint?test=data' => Http::response('Hey!', 200),
        ]);

        // Act

        $response = $this->postJson(route('nimbus.api.relay'), $payload);

        // Assert

        $response->assertStatus(200);

        $response->assertJsonStructure([
            'statusCode',
            'statusText',
            'body',
            'headers',
            'cookies',
            'duration',
            'timestamp',
        ]);
    }

    /*
     * Helpers.
     */

    private function fakeAuthentication(): void
    {
        $userProvider = $this->mock(UserProvider::class);
        $userProvider->shouldReceive('retrieveById')->with(7)->andReturn(new DummyAuthenticatable(id: 7));

        $guard = $this->mock(Guard::class);
        $guard->shouldReceive('getProvider')->andReturn($userProvider);

        $authManager = $this->mock(AuthManager::class);
        $authManager->shouldReceive('guard')->andReturn($guard);

        app()->instance('auth', $authManager);
    }

    private function configureEnvironments(): void
    {
        config()->set('nimbus.environments', [
            'staging' => ['name' => 'Staging', 'base_url' => 'https://staging.example.com', 'enabled' => true],
            'production' => ['name' => 'Production', 'base_url' => 'https://example.com', 'enabled' => true],
            'sleeping' => ['name' => 'Sleeping', 'base_url' => 'https://sleeping.example.com', 'enabled' => false],
        ]);

        config()->set('nimbus.base_url', 'http://localhost');
    }

    /*
     * Generators.
     */

    private function makeRelayedRequestResponseDataObject(?InsightData $insight): RelayedRequestResponseData
    {
        return new RelayedRequestResponseData(
            statusCode: 200,
            statusText: 'OK',
            body: new PrintableResponseBodyData(''),
            headers: [],
            durationMs: 1.5,
            timestamp: 1_700_000_000,
            cookies: [],
            insight: $insight,
        );
    }
}
