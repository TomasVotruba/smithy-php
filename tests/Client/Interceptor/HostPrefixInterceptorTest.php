<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Interceptor;

use PHPUnit\Framework\Attributes\{
    CoversClass,
    DataProvider
};
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Smithy\Client\ClientConfig;
use Smithy\Client\Endpoint\StaticEndpointResolver;
use Smithy\Client\Interceptor\{
    HostPrefixInterceptor,
    InterceptorChain,
    RequestContext
};
use Smithy\Core\Endpoint\Endpoint;
use Smithy\Core\Transport\TransportRequestInterface;
use Smithy\Http\Message\{
    HttpTransportRequest,
    Request
};
use Smithy\Tests\Client\Fake\FakeProtocol;
use Smithy\Tests\Client\Utils\HostPrefixServiceFixture;
use Smithy\Tests\Utils\Http\MockHttpClient;

#[CoversClass(HostPrefixInterceptor::class)]
final class HostPrefixInterceptorTest extends TestCase
{
    public function testPrependsHostPrefixWithoutLabel(): void
    {
        $request = (new HostPrefixInterceptor())->modifyBeforeSigning(
            $this->context('GetPrefix', [])
        );

        self::assertSame(
            'https://foo.example.com/path?a=b',
            (string) self::httpRequest($request)->getUri()
        );
        self::assertSame(
            'foo.example.com',
            self::httpRequest($request)->getHeaderLine('Host')
        );
    }

    public function testExpandsHostLabelFromInputMember(): void
    {
        $request = (new HostPrefixInterceptor())->modifyBeforeSigning(
            $this->context('GetLabel', ['label' => 'bar'])
        );

        self::assertSame(
            'foo.bar.example.com',
            self::httpRequest($request)->getUri()->getHost()
        );
        self::assertSame(
            'foo.bar.example.com',
            self::httpRequest($request)->getHeaderLine('Host')
        );
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('missingLabelProvider')]
    public function testRejectsNullOrEmptyHostLabel(array $input): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "Host label 'label' of operation example#GetLabel must be a "
            . 'non-empty string.'
        );

        (new HostPrefixInterceptor())->modifyBeforeSigning(
            $this->context('GetLabel', $input)
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function missingLabelProvider(): array
    {
        return [
            'null' => [['label' => null]],
            'unset' => [[]],
            'empty' => [['label' => '']]
        ];
    }

    #[DataProvider('invalidHostLabelProvider')]
    public function testRejectsInvalidHostLabelValue(
        string $value,
        string $message
    ): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        (new HostPrefixInterceptor())->modifyBeforeSigning(
            $this->context('GetLabel', ['label' => $value])
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidHostLabelProvider(): array
    {
        $invalidLabel = "Host label 'label' of operation example#GetLabel "
            . 'is not a valid host label.';

        return [
            'empty part' => ['a..b', $invalidLabel],
            'trailing dot' => ['abc.', $invalidLabel],
            'leading dot' => ['.abc', $invalidLabel],
            'leading hyphen' => ['-abc', $invalidLabel],
            'trailing hyphen' => ['abc-', $invalidLabel],
            'underscore' => ['a_b', $invalidLabel],
            'percent-encoded slash' => ['a%2Fb', $invalidLabel],
            'percent-encoded dot' => ['x%2e', $invalidLabel],
            'sub-delimiter' => ['a!b', $invalidLabel],
            'tilde' => ['a~b', $invalidLabel],
            'part of 64 characters' => [
                \str_repeat('a', 64),
                $invalidLabel
            ],
            'final newline' => [
                "abc\n",
                "Host prefix 'foo.{label}.' of operation example#GetLabel "
                . "gives the invalid host 'foo.abc\n.example.com'."
            ]
        ];
    }

    #[DataProvider('validHostLabelProvider')]
    public function testAcceptsValidHostLabelValue(
        string $value,
        string $host
    ): void
    {
        $request = (new HostPrefixInterceptor())->modifyBeforeSigning(
            $this->context('GetLabel', ['label' => $value])
        );

        self::assertSame(
            $host,
            self::httpRequest($request)->getUri()->getHost()
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function validHostLabelProvider(): array
    {
        $part = \str_repeat('a', 63);

        return [
            'letters' => ['abc', 'foo.abc.example.com'],
            'dotted' => ['a.b', 'foo.a.b.example.com'],
            'hyphen' => ['a-b', 'foo.a-b.example.com'],
            'upper case' => ['ABC', 'foo.abc.example.com'],
            'part of 63 characters' => [$part, "foo.{$part}.example.com"],
            'leading digit' => ['1a', 'foo.1a.example.com']
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    #[DataProvider('invalidHostProvider')]
    public function testRejectsPrefixThatMakesAnInvalidHost(
        string $operation,
        array $input,
        string $uri,
        string $message
    ): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        (new HostPrefixInterceptor())->modifyBeforeSigning(
            $this->context($operation, $input, $uri)
        );
    }

    /**
     * @return array<string, array{
     *     string,
     *     array<string, mixed>,
     *     string,
     *     string
     * }>
     */
    public static function invalidHostProvider(): array
    {
        return [
            'slash in the prefix' => [
                'GetSlash',
                [],
                'https://example.com/path',
                "Host prefix 'a/b.' of operation example#GetSlash gives the "
                . "invalid host 'a/b.example.com'."
            ],
            'IPv6 endpoint host' => [
                'GetLabel',
                ['label' => 'bar'],
                'https://[::1]/path',
                "Host prefix 'foo.{label}.' of operation example#GetLabel "
                . "gives the invalid host 'foo.bar.[::1]'."
            ]
        ];
    }

    public function testThrowsWhenHostPrefixCannotBeExpanded(): void
    {
        $context = $this->context('GetLabel', ['label' => 'bar']);
        $interceptor = new HostPrefixInterceptor();
        $jit = \ini_get('pcre.jit');
        $backtrackLimit = \ini_get('pcre.backtrack_limit');
        self::assertIsString($jit);
        self::assertIsString($backtrackLimit);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            "Unable to expand host prefix 'foo.{label}.' of operation "
            . 'example#GetLabel: Backtrack limit exhausted'
        );

        // A backtrack limit of 0 makes each match of the label pattern fail.
        \ini_set('pcre.jit', '0');
        \ini_set('pcre.backtrack_limit', '0');
        try {
            $interceptor->modifyBeforeSigning($context);
        } finally {
            \ini_set('pcre.jit', $jit);
            \ini_set('pcre.backtrack_limit', $backtrackLimit);
        }
    }

    public function testLeavesInputUnchanged(): void
    {
        $context = $this->context('GetLabel', ['label' => 'bar']);
        $input = $context->input;

        (new HostPrefixInterceptor())->modifyBeforeSigning($context);

        self::assertSame($input, $context->input);
        $member = $input->getSchema()->getMember('label');
        self::assertNotNull($member);
        self::assertSame('bar', $input->getMemberValue($member));
    }

    public function testAppliesOnlyToOperationsWithHostPrefix(): void
    {
        $service = HostPrefixServiceFixture::service();
        $interceptor = new HostPrefixInterceptor();
        $chain = new InterceptorChain($interceptor);

        self::assertTrue($interceptor->appliesTo(
            HostPrefixServiceFixture::operation('GetPrefix', $service)
        ));
        self::assertTrue($interceptor->appliesTo(
            HostPrefixServiceFixture::operation('GetLabel', $service)
        ));
        self::assertFalse($interceptor->appliesTo(
            HostPrefixServiceFixture::operation('GetPlain', $service)
        ));
        self::assertFalse($chain->forOperation(
            HostPrefixServiceFixture::operation('GetPlain', $service)
        )->contains(HostPrefixInterceptor::class));
    }

    /**
     * @param array<string, mixed> $input
     */
    private function context(
        string $operation,
        array $input,
        string $uri = 'https://example.com/path?a=b'
    ): RequestContext
    {
        $operation = HostPrefixServiceFixture::operation($operation);

        return new RequestContext(
            $operation,
            $operation->createInputFromValue($input),
            new ClientConfig(
                protocol: new FakeProtocol(),
                transport: new \Smithy\Http\Client\HttpClientTransport(
                    new MockHttpClient()
                ),
                endpointResolver: new StaticEndpointResolver(
                    new Endpoint('https://example.com')
                )
            ),
            new HttpTransportRequest(
                new Request('POST', $uri)
            )
        );
    }

    private static function httpRequest(
        TransportRequestInterface $request
    ): RequestInterface
    {
        return HttpTransportRequest::expect($request)->request;
    }
}
