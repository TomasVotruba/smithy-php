<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Protocol\Aws\RestJson\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\{
    RequestInterface,
    ResponseInterface,
    StreamInterface
};
use Smithy\Client\ClientInterface;
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Shape\Document\{
    AbstractDocument,
    BooleanDocument,
    FloatDocument,
    IntegerDocument,
    ListDocument,
    MapDocument,
    StringDocument
};
use Smithy\Core\Shape\{
    EnumInterface,
    OperationInterface
};
use Smithy\Core\Shape\Utils\ArrayShapeSerializer;
use Smithy\Http\Message\Response;
use Smithy\Tests\Protocol\ProtocolTestLoader;
use Smithy\Tests\Utils\Http\{
    GenericPsrResponse,
    MockHttpClient
};

/**
 * Run the official Rest JSON fixtures through a client projection.
 */
abstract class RestJsonClientProtocolTestCase extends TestCase
{
    protected const MODEL_PATH = __DIR__
        . '/../../../../../tools/codegen-output/models/rest-json.json';

    /**
     * @param array<string, mixed> $test
     */
    #[DataProvider('requestCases')]
    final public function testRequestSerialization(
        string $operationId,
        array $test
    ): void
    {
        $endpoint = isset($test['host'])
            ? 'https://' . $test['host']
            : 'https://example.amazonaws.com';
        $http = new MockHttpClient();
        $client = $this->createClient($http, $endpoint);
        $operation = $this->resolveOperation($client, $operationId);
        if ($this->shouldSkipOperation($operation)) {
            $this->markTestSkipped(
                'Dynamic-client event streams are outside the preview scope.'
            );
        }
        $request = self::captureRequest(
            $client,
            $http,
            $operation,
            $this->createInput(
                $operation,
                self::fixtureParams($test)
            )
        );

        $this->assertRequestMatches($request, $test);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    final public static function requestCases(): iterable
    {
        $loader = self::loader();
        foreach ($loader->getOperationIds() as $operationId) {
            foreach ($loader->getRequestTests($operationId) as $test) {
                yield $test['id'] => [$operationId, $test];
            }
        }
    }

    /**
     * @param array<string, mixed> $test
     * @param array<string, mixed> $inputParams
     */
    #[DataProvider('responseCases')]
    final public function testResponseDeserialization(
        string $operationId,
        array $test,
        array $inputParams
    ): void
    {
        $this->assertResponseDeserialization(
            $operationId,
            $test,
            $inputParams,
            false
        );
    }

    /**
     * @param array<string, mixed> $test
     * @param array<string, mixed> $inputParams
     */
    #[DataProvider('responseCases')]
    final public function testResponseDeserializationFromGenericPsrResponse(
        string $operationId,
        array $test,
        array $inputParams
    ): void
    {
        $this->assertResponseDeserialization(
            $operationId,
            $test,
            $inputParams,
            true
        );
    }

    /**
     * @param array<string, mixed> $test
     * @param array<string, mixed> $inputParams
     */
    private function assertResponseDeserialization(
        string $operationId,
        array $test,
        array $inputParams,
        bool $genericPsrResponse
    ): void
    {
        $response = self::response(
            $test['code'],
            $test['headers'] ?? [],
            self::decodeBody($test['body'] ?? null)
        );
        $http = new MockHttpClient();
        $client = $this->createClient(
            $http,
            'https://example.amazonaws.com'
        );
        $operation = $this->resolveOperation($client, $operationId);
        if ($this->shouldSkipOperation($operation)) {
            $this->markTestSkipped(
                'Dynamic-client event streams are outside the preview scope.'
            );
        }
        $output = self::executeResponse(
            $client,
            $http,
            $operation,
            $this->createInput($operation, $inputParams),
            $genericPsrResponse
                ? new GenericPsrResponse($response)
                : $response
        );

        self::assertSame(
            $operation->getOutputSchema()->id,
            $output->getSchema()->id
        );
        $actual = $this->normalize(
            ArrayShapeSerializer::toArray($output)
        );
        foreach (self::fixtureParams($test) as $name => $expected) {
            self::assertEquals(
                $expected,
                $actual[$name] ?? null,
                "Response member '{$name}' mismatch"
            );
        }
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, array<string, mixed>}>
     */
    final public static function responseCases(): iterable
    {
        $loader = self::loader();
        foreach ($loader->getOperationIds() as $operationId) {
            $inputParams = self::defaultInputParams(
                $loader,
                $operationId
            );
            foreach ($loader->getResponseTests($operationId) as $test) {
                if (($test['code'] ?? 200) >= 300) {
                    continue;
                }

                yield $test['id'] => [
                    $operationId,
                    $test,
                    $inputParams
                ];
            }
        }
    }

    /**
     * @param array<string, mixed> $test
     * @param array<string, mixed> $inputParams
     */
    #[DataProvider('errorResponseCases')]
    final public function testErrorResponseDeserialization(
        string $operationId,
        array $test,
        array $inputParams
    ): void
    {
        $http = new MockHttpClient();
        $client = $this->createClient(
            $http,
            'https://example.amazonaws.com'
        );
        $operation = $this->resolveOperation($client, $operationId);
        if ($this->shouldSkipOperation($operation)) {
            $this->markTestSkipped(
                'Dynamic-client event streams are outside the preview scope.'
            );
        }
        $response = self::response(
            $test['code'],
            $test['headers'] ?? [],
            self::decodeBody($test['body'] ?? null)
        );

        try {
            self::executeResponse(
                $client,
                $http,
                $operation,
                $this->createInput($operation, $inputParams),
                $response
            );
        } catch (\Throwable $error) {
            $modeledError = $this->expectModeledError($error);
            self::assertSame(
                $test['errorShapeId'],
                $modeledError->getSchema()->id
            );
            self::assertEquals(
                $test['params'] ?? [],
                $this->normalize(
                    ArrayShapeSerializer::toArray($modeledError)
                ),
                'Error members mismatch'
            );

            return;
        }

        self::fail("Expected modeled error {$test['errorShapeId']}.");
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, array<string, mixed>}>
     */
    final public static function errorResponseCases(): iterable
    {
        $loader = self::loader();
        foreach ($loader->getOperationIds() as $operationId) {
            $inputParams = self::defaultInputParams(
                $loader,
                $operationId
            );
            foreach ($loader->getErrorResponseTests($operationId) as $test) {
                yield $test['id'] => [
                    $operationId,
                    $test,
                    $inputParams
                ];
            }
        }
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $discriminators
     */
    #[DataProvider('errorDiscriminators')]
    final public function testResolvesRestJsonErrorDiscriminator(
        array $headers,
        array $discriminators
    ): void
    {
        $http = new MockHttpClient();
        $client = $this->createClient($http, 'https://example.com');
        $operation = $this->resolveOperation(
            $client,
            'aws.protocoltests.restjson#GreetingWithErrors'
        );
        $body = \json_encode(
            $discriminators + [
                'TopLevel' => 'Top level',
                'Nested' => ['Fooooo' => 'bar']
            ],
            \JSON_THROW_ON_ERROR
        );

        try {
            self::executeResponse(
                $client,
                $http,
                $operation,
                $this->createInput($operation, []),
                new Response(403, $headers + ['X-Header' => 'Header'], $body)
            );
        } catch (\Throwable $error) {
            $modeledError = $this->expectModeledError($error);
            self::assertSame(
                'aws.protocoltests.restjson#ComplexError',
                $modeledError->getSchema()->id
            );
            self::assertSame(
                [
                    'Header' => 'Header',
                    'TopLevel' => 'Top level',
                    'Nested' => ['Foo' => 'bar']
                ],
                ArrayShapeSerializer::toArray($modeledError)
            );

            return;
        }

        self::fail('Expected a modeled ComplexError.');
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>}>
     */
    final public static function errorDiscriminators(): iterable
    {
        yield 'header overrides both body fields' => [
            [
                'x-amzn-errortype' => 'aws.protocoltests.restjson#'
                    . 'ComplexError:http://example.com'
            ],
            ['__type' => 'InvalidGreeting', 'code' => 'FooError']
        ];
        yield 'body type without header' => [
            [],
            ['__type' => 'aws.protocoltests.restjson#ComplexError']
        ];
        yield 'body code without header' => [
            [],
            ['code' => 'ComplexError:http://example.com']
        ];
    }

    abstract protected function createClient(
        MockHttpClient $http,
        string $endpoint
    ): ClientInterface;

    abstract protected function resolveOperation(
        ClientInterface $client,
        string $operationId
    ): OperationInterface;

    /**
     * @param array<string, mixed> $params
     */
    abstract protected function createInput(
        OperationInterface $operation,
        array $params
    ): SerializableStructInterface;

    abstract protected function expectModeledError(
        \Throwable $error
    ): SerializableStructInterface;

    protected function shouldSkipOperation(
        OperationInterface $operation
    ): bool
    {
        return false;
    }

    final protected function assertJsonBodiesEqual(
        string $expected,
        string $actual
    ): void
    {
        self::assertSame(
            self::decodeJson($expected),
            self::decodeJson($actual),
            'JSON body mismatch'
        );
    }

    /**
     * @param array<string, mixed> $test
     */
    private function assertRequestMatches(
        RequestInterface $request,
        array $test
    ): void
    {
        self::assertSame($test['method'], $request->getMethod());
        self::assertSame(
            $test['uri'],
            $request->getUri()->getPath(),
            'URI path mismatch'
        );
        self::assertSame(
            self::queryPairs($test['queryParams'] ?? []),
            self::queryPairs($request->getUri()->getQuery()),
            'Query parameters mismatch'
        );
        foreach ($test['forbidQueryParams'] ?? [] as $name) {
            self::assertStringNotContainsString(
                \rawurlencode((string) $name) . '=',
                $request->getUri()->getQuery()
            );
        }

        foreach ($test['headers'] ?? [] as $name => $value) {
            self::assertSame(
                $value,
                $request->getHeaderLine((string) $name),
                "Header '{$name}' value mismatch"
            );
        }
        foreach ($test['forbidHeaders'] ?? [] as $name) {
            self::assertFalse($request->hasHeader((string) $name));
        }
        foreach ($test['requireHeaders'] ?? [] as $name) {
            self::assertTrue($request->hasHeader((string) $name));
        }

        if (!\array_key_exists('body', $test)) {
            return;
        }

        $expected = self::decodeBody($test['body']) ?? '';
        $actual = (string) $request->getBody();
        if ($expected === '' || $actual === '') {
            self::assertSame($expected, $actual, 'Body mismatch');

            return;
        }

        if (($test['bodyMediaType'] ?? null) === 'application/json'
            || \str_contains(
                $request->getHeaderLine('Content-Type'),
                'json'
            )
        ) {
            $this->assertJsonBodiesEqual($expected, $actual);

            return;
        }

        self::assertSame($expected, $actual, 'Body mismatch');
    }

    private function normalize(mixed $value): mixed
    {
        if ($value instanceof StreamInterface) {
            return (string) $value;
        }
        if ($value instanceof \DateTimeInterface) {
            $timestamp = (float) $value->format('U.u');

            return $timestamp == (int) $timestamp
                ? (int) $timestamp
                : $timestamp;
        }
        if ($value instanceof AbstractDocument) {
            return $this->unwrapDocument($value);
        }
        if ($value instanceof EnumInterface) {
            return $value->getValue();
        }
        if (\is_float($value)) {
            return match (true) {
                \is_nan($value) => 'NaN',
                \is_infinite($value) && $value > 0 => 'Infinity',
                \is_infinite($value) => '-Infinity',
                default => $value
            };
        }
        if ($value instanceof SerializableStructInterface) {
            $value = ArrayShapeSerializer::toArray($value);
        } elseif (\is_object($value)
            && \method_exists($value, 'tag')
            && \method_exists($value, 'value')
        ) {
            return [
                $value->tag() => $this->normalize($value->value())
            ];
        }
        if (\is_array($value)) {
            foreach ($value as $key => $member) {
                $value[$key] = $this->normalize($member);
            }
        }

        return $value;
    }

    private function unwrapDocument(AbstractDocument $document): mixed
    {
        return match (true) {
            $document instanceof MapDocument => \array_map(
                fn(?AbstractDocument $value): mixed =>
                    $value === null ? null : $this->unwrapDocument($value),
                $document->entries
            ),
            $document instanceof ListDocument => \array_map(
                fn(?AbstractDocument $value): mixed =>
                    $value === null ? null : $this->unwrapDocument($value),
                $document->items
            ),
            $document instanceof StringDocument => $document->value,
            $document instanceof BooleanDocument => $document->value,
            $document instanceof IntegerDocument => $document->value,
            $document instanceof FloatDocument => $document->value,
            default => $document
        };
    }

    private static function decodeJson(string $body): mixed
    {
        $decoded = \json_decode(
            $body,
            false,
            512,
            \JSON_BIGINT_AS_STRING | \JSON_THROW_ON_ERROR
        );

        return self::normalizeJsonValue($decoded);
    }

    private static function captureRequest(
        ClientInterface $client,
        MockHttpClient $http,
        OperationInterface $operation,
        SerializableStructInterface $input
    ): RequestInterface
    {
        $sentinel = new \RuntimeException('Request captured.');
        $http->reset()->fallbackException($sentinel);

        try {
            $client->executeOperation($operation, $input);
        } catch (\RuntimeException $error) {
            if ($error !== $sentinel) {
                throw $error;
            }

            return $http->getLastRequest()
                ?? throw new \LogicException('No request was captured.', previous: $error);
        }

        throw new \LogicException('The request reached no HTTP transport.');
    }

    private static function executeResponse(
        ClientInterface $client,
        MockHttpClient $http,
        OperationInterface $operation,
        SerializableStructInterface $input,
        ResponseInterface $response
    ): SerializableStructInterface
    {
        $http->reset()->queueResponse($response);

        return $client->executeOperation($operation, $input);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    private static function response(
        int $status,
        array $headers,
        ?string $body
    ): Response
    {
        $response = new Response($status, $headers, $body);
        if (!$response->hasHeader('Content-Length')
            && $response->getBody()->getSize() !== null
        ) {
            $response = $response->withHeader(
                'Content-Length',
                (string) $response->getBody()->getSize()
            );
        }

        return $response;
    }

    private static function loader(): ProtocolTestLoader
    {
        static $loader;

        return $loader ??= new ProtocolTestLoader(self::MODEL_PATH);
    }

    /**
     * @return array<string, mixed>
     */
    private static function defaultInputParams(
        ProtocolTestLoader $loader,
        string $operationId
    ): array
    {
        $tests = $loader->getRequestTests($operationId);

        return isset($tests[0]) ? self::fixtureParams($tests[0]) : [];
    }

    private static function decodeBody(?string $body): ?string
    {
        return $body;
    }

    /**
     * @param array<string, mixed> $test
     *
     * @return array<string, mixed>
     */
    private static function fixtureParams(array $test): array
    {
        return $test['params'] ?? [];
    }

    private static function normalizeJsonValue(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $members = \get_object_vars($value);
            foreach ($members as $key => $member) {
                $members[$key] = self::normalizeJsonValue($member);
            }
            \ksort($members);

            return ['__smithy_json_object__' => $members];
        }

        if (\is_float($value) && $value == (int) $value) {
            return (int) $value;
        }

        if (!\is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $member) {
            $value[$key] = self::normalizeJsonValue($member);
        }

        return $value;
    }

    /**
     * @param list<string>|string $query
     * @return list<string>
     */
    private static function queryPairs(array|string $query): array
    {
        $pairs = \is_array($query)
            ? $query
            : ($query === '' ? [] : \explode('&', $query));
        foreach ($pairs as &$pair) {
            $pair = (string) $pair;
        }
        unset($pair);
        \sort($pairs, \SORT_STRING);

        return $pairs;
    }
}
