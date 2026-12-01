<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Tests\App\Modules\Relay\Services\PendingRequest;

use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use Sunchayn\Nimbus\Modules\Magic\Actions\PullInsightAction;
use Sunchayn\Nimbus\Modules\Relay\DataTransferObjects\RequestRelayData;
use Sunchayn\Nimbus\Modules\Relay\Services\Authorization\DataTransferObjects\AuthorizationCredentials;
use Sunchayn\Nimbus\Modules\Relay\Services\PendingRequest\PendingRequestFactory;
use Sunchayn\Nimbus\Tests\TestCase;
use Symfony\Component\HttpFoundation\ParameterBag;

#[CoversClass(PendingRequestFactory::class)]
class PendingRequestFactoryFunctionalTest extends TestCase
{
    private const ENDPOINT = 'https://localhost/api/test-endpoint';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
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

        $response = $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->status(),
        );

        $this->assertEquals(
            expected: [
                'success' => true,
            ],
            actual: $response->json(),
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

        $response = $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->status(),
        );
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

        // Act

        $this->sendCreatedRequest($requestData);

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

        // Anticipate

        Http::fake(function (Request $request) use ($bodyData) {
            $requestBody = json_decode($request->body(), true);

            return Http::response([
                'receivedBody' => $requestBody,
                'bodyMatches' => $requestBody === $bodyData,
            ], 200);
        });

        // Act

        $response = $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertTrue(
            condition: $response->json('bodyMatches'),
            message: 'POST body should be sent as JSON',
        );

        $this->assertEquals(
            expected: $bodyData,
            actual: $response->json('receivedBody'),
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

        // Anticipate

        Http::fake();

        // Act

        $this->sendCreatedRequest($requestData);

        // Assert

        Http::assertSent(function (Request $request): bool {
            $this->assertSame(
                expected: ['application/vnd.api+json'],
                actual: $request->header('Content-Type'),
            );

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

        // Anticipate

        Http::fake(function (Request $request) use ($bodyData) {
            return Http::response([
                'receivedBody' => $request->body(),
                'bodyMatches' => $request->body() === $bodyData,
            ], 200);
        });

        // Act

        $response = $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertTrue(
            condition: $response->json('bodyMatches'),
            message: 'POST body should be sent as plain text',
        );

        $this->assertEquals(
            expected: $bodyData,
            actual: $response->json('receivedBody'),
        );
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

        // Act

        $this->sendCreatedRequest($requestData);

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

        // Anticipate

        Http::fake();

        // Act

        $this->sendCreatedRequest($requestData);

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

        // Anticipate

        Http::fake();

        // Act

        $this->sendCreatedRequest($requestData);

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

        // Act

        $this->sendCreatedRequest($requestData);

        // Assert

        Http::assertSent(function (Request $request): bool {
            $this->assertStringStartsWith(
                prefix: 'multipart/form-data; boundary=',
                string: $request->header('Content-Type')[0],
            );

            return true;
        });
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

        // Act

        $response = $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->status(),
        );

        $this->assertArrayHasKey(
            key: 'X-CSRF-TOKEN',
            array: $response->json('receivedHeaders'),
        );

        $this->assertEquals(
            expected: csrf_token(),
            actual: $response->json('receivedHeaders')['X-CSRF-TOKEN'][0],
        );
    }

    #[TestWith(['X-CSRF-TOKEN'])]
    #[TestWith(['x-csrf-token'])]
    #[TestWith(['X-XSRF-TOKEN'])]
    #[TestWith(['x-xsrf-token'])]
    public function test_it_preserves_explicit_csrf_token_header(string $headerName): void
    {
        // Arrange

        $this->app['session']->start();

        $customCsrfToken = 'custom-csrf-token-12345';

        $requestData = new RequestRelayData(
            method: 'POST',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [$headerName => $customCsrfToken],
            body: [],
            cookies: new ParameterBag,
        );

        Http::fake();

        // Act

        $this->sendCreatedRequest($requestData);

        // Assert

        Http::assertSent(function (Request $request) use ($headerName, $customCsrfToken): bool {
            $headers = array_change_key_case($request->headers());

            $csrfHeaders = Arr::only($headers, ['x-csrf-token', 'x-xsrf-token']);

            $this->assertSame(
                expected: [strtolower($headerName) => [$customCsrfToken]],
                actual: $csrfHeaders,
            );

            return true;
        });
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

        // Act

        $response = $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->status(),
        );
    }

    public function test_it_skips_the_csrf_token_for_other_environments(): void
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

        Http::fake(fn (Request $request) => Http::response(['requestHeaders' => $request->headers()]));

        // Act

        $response = $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertArrayNotHasKey(
            key: 'X-CSRF-TOKEN',
            array: $response->json('requestHeaders'),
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

        // Anticipate

        Http::fake(function (Request $request) {
            return Http::response([
                'receivedHeaders' => $request->headers(),
            ], 200);
        });

        // Act

        $response = $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->status(),
        );

        $this->assertArrayHasKey(
            key: 'x-nimbus-transaction-mode',
            array: $response->json('receivedHeaders'),
            message: 'The transaction mode header should be present in the relayed request.',
        );

        $this->assertEquals(
            expected: '1',
            actual: $response->json('receivedHeaders')['x-nimbus-transaction-mode'][0],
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

        // Anticipate

        Http::fake(function (Request $request) {
            return Http::response([
                'receivedHeaders' => $request->headers(),
            ], 200);
        });

        // Act

        $response = $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->status(),
        );

        $this->assertArrayHasKey(
            key: 'x-nimbus-time-travel',
            array: $response->json('receivedHeaders'),
            message: 'The time travel header should be present in the relayed request.',
        );

        $this->assertEquals(
            expected: '+31 days',
            actual: $response->json('receivedHeaders')['x-nimbus-time-travel'][0],
            message: 'The time travel header should keep its value.',
        );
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

        // Act

        $response = $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertSame(
            expected: '1',
            actual: $response->json('receivedHeaders')['x-nimbus-reset-limiter'][0],
        );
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

        // Anticipate

        Http::fake(function (Request $request) {
            return Http::response([
                'receivedHeaders' => $request->headers(),
            ], 200);
        });

        // Act

        $response = $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertEquals(
            expected: 200,
            actual: $response->status(),
        );

        $this->assertArrayHasKey(
            key: 'x-nimbus-sandbox',
            array: $response->json('receivedHeaders'),
            message: 'The sandbox header should be present in the relayed request.',
        );

        $this->assertEquals(
            expected: 'mail,queue',
            actual: $response->json('receivedHeaders')['x-nimbus-sandbox'][0],
            message: 'The sandbox header should carry the chosen options.',
        );
    }

    public function test_it_adds_the_insight_header(): void
    {
        // Arrange

        $insightId = PullInsightAction::newId();

        Http::fake();

        // Act

        $this->sendCreatedRequest(
            requestData: $this->relayData(),
            insightId: $insightId,
        );

        // Assert

        Http::assertSent(function (Request $request) use ($insightId): bool {
            $this->assertSame(
                expected: $insightId,
                actual: $request->header(strtolower(PullInsightAction::HEADER))[0] ?? null,
            );

            return true;
        });
    }

    public function test_it_adds_no_insight_header_without_an_insight_id(): void
    {
        // Arrange

        Http::fake();

        // Act

        $this->sendCreatedRequest($this->relayData());

        // Assert

        Http::assertSent(function (Request $request): bool {
            $this->assertFalse($request->hasHeader(PullInsightAction::HEADER));

            return true;
        });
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

        $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertFalse($capturedOptions['allow_redirects']);

        $this->assertSame(
            expected: 7,
            actual: $capturedOptions['timeout'],
        );

        $this->assertTrue($capturedOptions['verify']);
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

        // Anticipate

        Http::fake(function (Request $request, array $options) use (&$capturedVerify) {
            $capturedVerify = $options['verify'] ?? null;

            return Http::response([]);
        });

        // Act

        $this->sendCreatedRequest($requestData);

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

        $this->sendCreatedRequest($requestData);

        // Assert

        $this->assertTrue($capturedVerify);
    }

    /*
     * Generators.
     */

    private function relayData(): RequestRelayData
    {
        return new RequestRelayData(
            method: 'GET',
            endpoint: self::ENDPOINT,
            authorization: AuthorizationCredentials::none(),
            headers: [],
            body: [],
            cookies: new ParameterBag,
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

    /*
     * Helpers.
     */

    private function sendCreatedRequest(RequestRelayData $requestData, ?string $insightId = null): Response
    {
        return resolve(PendingRequestFactory::class)
            ->create($requestData, $insightId)
            ->send($requestData->method, $requestData->endpoint);
    }
}
