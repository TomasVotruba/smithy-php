<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Http\Client;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smithy\Http\Client\Cancellation\Cancellation;
use Smithy\Http\Client\{
    HttpRequestOptions,
    HttpRequestOverride,
    RequestTrailers
};
use Smithy\Http\Message\{
    HttpTransportRequest,
    Request,
    Uri
};

#[CoversClass(HttpRequestOverride::class)]
final class HttpRequestOverrideTest extends TestCase
{
    public function testTypedOverrideKeepsUnsetClientValues(): void
    {
        $trailers = RequestTrailers::fromArray(['x-checksum' => 'value']);
        $cancellation = new Cancellation();
        $defaults = new HttpRequestOptions(
            timeout: 9.0,
            proxy: 'http://proxy.example',
            decodeContent: false,
            trailers: $trailers,
            cancellation: $cancellation,
            responseBufferSize: 32768,
            maxBufferedResponseBytes: 2048,
            readTimeout: 8.0,
            maxResponseBodyBytes: 4096,
            uploadBufferSize: 65536,
            bufferedDownloadBufferSize: 32768
        );

        $resolved = (new HttpRequestOverride(timeout: 10.0))
            ->resolveHttpOptions($defaults);

        self::assertNotNull($resolved);
        self::assertSame(10.0, $resolved->timeout);
        self::assertSame('http://proxy.example', $resolved->proxy);
        self::assertFalse($resolved->decodeContent);
        self::assertSame($trailers, $resolved->trailers);
        self::assertSame($cancellation, $resolved->cancellation);
        self::assertSame(32768, $resolved->responseBufferSize);
        self::assertSame(2048, $resolved->maxBufferedResponseBytes);
        self::assertSame(8.0, $resolved->readTimeout);
        self::assertSame(4096, $resolved->maxResponseBodyBytes);
        self::assertSame(65536, $resolved->uploadBufferSize);
        self::assertSame(32768, $resolved->bufferedDownloadBufferSize);
    }

    public function testTypedOverrideReplacesEveryField(): void
    {
        $trailers = RequestTrailers::fromArray(['x-checksum' => 'value']);
        $cancellation = new Cancellation();

        $resolved = (new HttpRequestOverride(
            timeout: 1.0,
            proxy: 'http://p',
            decodeContent: false,
            trailers: $trailers,
            cancellation: $cancellation,
            responseBufferSize: 32768,
            maxBufferedResponseBytes: 2048,
            readTimeout: 2.0,
            maxResponseBodyBytes: 4096,
            uploadBufferSize: 65536,
            bufferedDownloadBufferSize: 32768
        ))->resolveHttpOptions(new HttpRequestOptions());

        self::assertNotNull($resolved);
        self::assertSame(1.0, $resolved->timeout);
        self::assertSame('http://p', $resolved->proxy);
        self::assertFalse($resolved->decodeContent);
        self::assertSame($trailers, $resolved->trailers);
        self::assertSame($cancellation, $resolved->cancellation);
        self::assertSame(32768, $resolved->responseBufferSize);
        self::assertSame(2048, $resolved->maxBufferedResponseBytes);
        self::assertSame(2.0, $resolved->readTimeout);
        self::assertSame(4096, $resolved->maxResponseBodyBytes);
        self::assertSame(65536, $resolved->uploadBufferSize);
        self::assertSame(32768, $resolved->bufferedDownloadBufferSize);
    }

    public function testClearProxyForcesDirectConnection(): void
    {
        $defaults = new HttpRequestOptions(proxy: 'http://proxy.example');

        $resolved = (new HttpRequestOverride(clearProxy: true))
            ->resolveHttpOptions($defaults);

        self::assertNotNull($resolved);
        self::assertNull($resolved->proxy);
    }

    public function testRejectsProxyWithClearProxy(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'proxy and clearProxy cannot both be provided.'
        );

        new HttpRequestOverride(proxy: 'http://p', clearProxy: true);
    }

    /** @param array<string, mixed> $arguments */
    #[DataProvider('internalArguments')]
    public function testConstructorRejectsInternalArguments(
        array $arguments
    ): void
    {
        $this->expectException(\Error::class);

        new HttpRequestOverride(...$arguments);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function internalArguments(): iterable
    {
        yield 'options' => [['options' => new HttpRequestOptions()]];
        yield 'rawOptionOverrides' => [
            ['rawOptionOverrides' => ['timeout' => 1]]
        ];
    }

    public function testHeadersOnlyOverrideLeavesOptionsAlone(): void
    {
        $override = new HttpRequestOverride(headers: ['x-one' => 'one']);

        self::assertNull(
            $override->resolveHttpOptions(new HttpRequestOptions())
        );
    }

    public function testAppliesConstructorHeadersToRequest(): void
    {
        $override = new HttpRequestOverride(headers: [
            'X-One' => 'one',
            'x-many' => ['two', 'three']
        ]);
        $request = new HttpTransportRequest(
            new Request('GET', new Uri('/'), ['x-one' => 'old'])
        );

        $applied = HttpTransportRequest::expect(
            $override->applyToRequest($request)
        )->request;

        self::assertSame(['one'], $applied->getHeader('x-one'));
        self::assertSame(['two', 'three'], $applied->getHeader('x-many'));
    }

    public function testRejectsInvalidHeaderValueLikeFromValue(): void
    {
        $this->assertSameHeaderError(['x-test' => [1]]);
    }

    public function testRejectsAssociativeHeaderValuesLikeFromValue(): void
    {
        $this->assertSameHeaderError(['x-test' => ['first' => 'value']]);
    }

    public function testRejectsEmptyHeaderValuesLikeFromValue(): void
    {
        $this->assertSameHeaderError(['x-test' => []]);
    }

    public function testRejectsInvalidHeaderNameLikeFromValue(): void
    {
        $this->assertSameHeaderError([0 => 'value']);
    }

    public function testInvalidTimeoutFailsLikeFromValue(): void
    {
        $this->assertSameError(
            static fn(): ?HttpRequestOptions => (new HttpRequestOverride(timeout: -1.0))
                ->resolveHttpOptions(new HttpRequestOptions()),
            static fn(): ?HttpRequestOptions => HttpRequestOverride::fromValue(['timeout' => -1.0])
                ->resolveHttpOptions(new HttpRequestOptions())
        );
    }

    public function testFromValueWholeOptionsReplaceEveryField(): void
    {
        $options = new HttpRequestOptions(
            timeout: 2.0,
            proxy: null,
            decodeContent: false,
            responseBufferSize: 32768,
            maxBufferedResponseBytes: 2048,
            readTimeout: 3.0,
            maxResponseBodyBytes: 4096,
            uploadBufferSize: 65536,
            bufferedDownloadBufferSize: 32768
        );

        $resolved = HttpRequestOverride::fromValue($options)
            ->resolveHttpOptions(new HttpRequestOptions(
                timeout: 9.0,
                proxy: 'http://proxy.example',
                decodeContent: true,
                responseBufferSize: 131072,
                maxBufferedResponseBytes: 8192,
                readTimeout: 8.0,
                maxResponseBodyBytes: 1024,
                uploadBufferSize: 32768,
                bufferedDownloadBufferSize: 65536
            ));

        self::assertNotNull($resolved);
        self::assertSame(2.0, $resolved->timeout);
        self::assertNull($resolved->proxy);
        self::assertFalse($resolved->decodeContent);
        self::assertSame(32768, $resolved->responseBufferSize);
        self::assertSame(2048, $resolved->maxBufferedResponseBytes);
        self::assertSame(3.0, $resolved->readTimeout);
        self::assertSame(4096, $resolved->maxResponseBodyBytes);
        self::assertSame(65536, $resolved->uploadBufferSize);
        self::assertSame(32768, $resolved->bufferedDownloadBufferSize);
    }

    public function testFromValueArrayProxyNullClearsProxy(): void
    {
        $resolved = HttpRequestOverride::fromValue(['proxy' => null])
            ->resolveHttpOptions(
                new HttpRequestOptions(proxy: 'http://proxy.example')
            );

        self::assertNotNull($resolved);
        self::assertNull($resolved->proxy);
    }

    public function testFromValueArrayNullTrailersAndCancellationKeepClient(): void
    {
        $trailers = RequestTrailers::fromArray(['x' => 'y']);
        $cancellation = new Cancellation();
        $defaults = new HttpRequestOptions(
            trailers: $trailers,
            cancellation: $cancellation
        );

        $resolved = HttpRequestOverride::fromValue([
            'timeout' => 1.0,
            'trailers' => null,
            'cancellation' => null
        ])->resolveHttpOptions($defaults);

        self::assertNotNull($resolved);
        self::assertSame($trailers, $resolved->trailers);
        self::assertSame($cancellation, $resolved->cancellation);
    }

    public function testFromValueArrayMapsTrailersAndCancellation(): void
    {
        $trailers = RequestTrailers::fromArray(['x' => 'y']);
        $cancellation = new Cancellation();

        $resolved = HttpRequestOverride::fromValue([
            'trailers' => $trailers,
            'cancellation' => $cancellation
        ])->resolveHttpOptions(new HttpRequestOptions());

        self::assertNotNull($resolved);
        self::assertSame($trailers, $resolved->trailers);
        self::assertSame($cancellation, $resolved->cancellation);
    }

    private function assertSameHeaderError(mixed $headers): void
    {
        $this->assertSameError(
            static fn(): HttpRequestOverride => new HttpRequestOverride(headers: $headers),
            static fn(): HttpRequestOverride => HttpRequestOverride::fromValue([
                'headers' => $headers
            ])
        );
    }

    /**
     * @param \Closure(): mixed $typed
     * @param \Closure(): mixed $array
     */
    private function assertSameError(\Closure $typed, \Closure $array): void
    {
        $messages = [];
        foreach ([$typed, $array] as $call) {
            try {
                $call();
                self::fail('Expected InvalidArgumentException.');
            } catch (\InvalidArgumentException $e) {
                $messages[] = $e->getMessage();
            }
        }

        self::assertSame($messages[1], $messages[0]);
    }
}
