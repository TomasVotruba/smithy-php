<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Protocol\Aws;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Shape\OperationInterface;
use Smithy\Http\Message\HttpTransportRequest;
use Smithy\Protocol\Aws\RestXmlClientProtocol;
use Smithy\ProtocolTests\RestXml\Operation\ConstantQueryStringOperation;
use Smithy\ProtocolTests\RestXml\RestXmlService;
use Smithy\ProtocolTests\RestXml\Operation\HttpPayloadTraitsOperation;
use Smithy\ProtocolTests\RestXml\Operation\HttpPayloadWithStructureOperation;
use Smithy\ProtocolTests\RestXml\Input\ConstantQueryStringInput;
use Smithy\ProtocolTests\RestXml\Shape\HttpPayloadTraitsInputOutput;
use Smithy\ProtocolTests\RestXml\Shape\HttpPayloadWithStructureInputOutput;
use Smithy\ProtocolTests\RestXml\Shape\NestedPayload;
use Smithy\Tests\Client\Protocol\Utils\ProtocolServiceFixture;

/**
 * Verify when the HTTP binding protocol sets Content-Length: for any request
 * that has a payload, including an empty one, and for no other request.
 */
final class RestXmlClientProtocolTest extends TestCase
{
    /**
     * @return iterable<string, array{OperationInterface, SerializableStructInterface, string, ?string}>
     */
    public static function contentLengthCases(): iterable
    {
        $post = HttpPayloadTraitsOperation::instance();

        yield 'POST with an empty blob payload' => [
            $post,
            new HttpPayloadTraitsInputOutput(blob: ''),
            'POST',
            '0'
        ];
        yield 'POST with a blob payload' => [
            $post,
            new HttpPayloadTraitsInputOutput(blob: 'abc'),
            'POST',
            '3'
        ];
        yield 'POST without a payload member value' => [
            $post,
            new HttpPayloadTraitsInputOutput(foo: 'x'),
            'POST',
            null
        ];
        yield 'PUT with an empty structure payload' => [
            HttpPayloadWithStructureOperation::instance(),
            new HttpPayloadWithStructureInputOutput(new NestedPayload()),
            'PUT',
            'body'
        ];
        yield 'GET without a body' => [
            ConstantQueryStringOperation::instance(),
            new ConstantQueryStringInput(hello: 'hi'),
            'GET',
            null
        ];
    }

    public function testServiceXmlNamespaceIsTheDefaultNamespace(): void
    {
        $body = $this->serializePayloadBody(new ProtocolServiceFixture([
            'smithy.api#xmlNamespace' => ['uri' => 'http://foo.com']
        ]));

        self::assertStringContainsString('xmlns="http://foo.com"', $body);
    }

    public function testOmitsDefaultNamespaceWhenServiceHasNone(): void
    {
        $body = $this->serializePayloadBody(new ProtocolServiceFixture([]));

        self::assertStringNotContainsString('xmlns=', $body);
    }

    private function serializePayloadBody(ProtocolServiceFixture $service): string
    {
        $request = HttpTransportRequest::expect(
            (new RestXmlClientProtocol($service))->serializeRequest(
                HttpPayloadWithStructureOperation::instance(),
                new HttpPayloadWithStructureInputOutput(
                    new NestedPayload('hello', 'Phreddy')
                )
            )
        )->request;

        return (string) $request->getBody();
    }

    #[DataProvider('contentLengthCases')]
    public function testSetsContentLengthOnlyForARequestWithAPayload(
        OperationInterface $operation,
        SerializableStructInterface $input,
        string $method,
        ?string $expected
    ): void
    {
        $request = HttpTransportRequest::expect(
            (new RestXmlClientProtocol(RestXmlService::instance()))
                ->serializeRequest($operation, $input)
        )->request;

        self::assertSame($method, $request->getMethod());
        if ($expected === 'body') {
            $expected = (string) \strlen((string) $request->getBody());
        }
        self::assertSame(
            $expected === null ? [] : [$expected],
            $request->getHeader('content-length')
        );
    }
}
