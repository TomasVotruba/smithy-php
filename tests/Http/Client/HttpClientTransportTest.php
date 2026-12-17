<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Http\Client;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Smithy\Core\Transport\TransportContext;
use Smithy\Http\Client\{
    HttpClientTransport,
    HttpRequestOptions
};
use Smithy\Http\Message\{
    HttpTransportRequest,
    Request
};
use Smithy\Tests\Http\Client\Utils\StreamingOutputOperation;
use Smithy\Tests\Utils\Http\MockHttpClient;

#[CoversClass(HttpClientTransport::class)]
final class HttpClientTransportTest extends TestCase
{
    public function testStreamingOutputOperationStreamsEveryResponse(): void
    {
        $client = new MockHttpClient();
        $client->fallbackResponse('ok');

        $this->send($client, true, null);

        $this->assertSame(
            0,
            $client->sentOptions[0]->maxBufferedResponseBytes
        );
    }

    public function testStreamingOutputOperationKeepsOtherClientDefaults(): void
    {
        $defaults = new HttpRequestOptions(
            timeout: 7.0,
            proxy: 'http://proxy.example',
            decodeContent: false,
            responseBufferSize: 262144,
            readTimeout: 9.0,
            maxResponseBodyBytes: 4096,
            uploadBufferSize: 32768,
            bufferedDownloadBufferSize: 65536
        );
        $client = new MockHttpClient();
        $client->withDefaultRequestOptions($defaults)->fallbackResponse('ok');

        $this->send($client, true, null);

        $sent = $client->sentOptions[0];
        $this->assertSame(0, $sent->maxBufferedResponseBytes);
        $this->assertSame(7.0, $sent->timeout);
        $this->assertSame('http://proxy.example', $sent->proxy);
        $this->assertFalse($sent->decodeContent);
        $this->assertSame(262144, $sent->responseBufferSize);
        $this->assertSame(9.0, $sent->readTimeout);
        $this->assertSame(4096, $sent->maxResponseBodyBytes);
        $this->assertSame(32768, $sent->uploadBufferSize);
        $this->assertSame(65536, $sent->bufferedDownloadBufferSize);
    }

    public function testExplicitBufferLimitIsKeptForStreamingOutput(): void
    {
        $client = new MockHttpClient();
        $client->fallbackResponse('ok');
        $options = new HttpRequestOptions(
            maxBufferedResponseBytes: 8 * 1024 * 1024
        );

        $this->send($client, true, $options);

        $this->assertSame($options, $client->sentOptions[0]);
    }

    public function testOperationWithoutStreamingOutputKeepsDefaults(): void
    {
        $client = new MockHttpClient();
        $client->fallbackResponse('ok');

        $this->send($client, false, null);

        $this->assertSame(
            1024 * 1024,
            $client->sentOptions[0]->maxBufferedResponseBytes
        );
    }

    private function send(
        MockHttpClient $client,
        bool $streamsOutput,
        ?HttpRequestOptions $options
    ): void
    {
        (new HttpClientTransport($client))->send(
            new HttpTransportRequest(
                new Request('GET', 'https://example.com/object')
            ),
            new TransportContext(
                new StreamingOutputOperation($streamsOutput),
                $options
            )
        );
    }
}
