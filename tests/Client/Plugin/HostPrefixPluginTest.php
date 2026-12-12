<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Plugin;

use PHPUnit\Framework\Attributes\{
    CoversClass,
    DataProvider
};
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Smithy\Client\ClientConfig;
use Smithy\Client\Dynamic\DynamicClient;
use Smithy\Client\Endpoint\StaticEndpointResolver;
use Smithy\Client\Interceptor\HostPrefixInterceptor;
use Smithy\Client\Plugin\HostPrefixPlugin;
use Smithy\Core\Endpoint\Endpoint;
use Smithy\Http\Message\{
    Response,
    ResponseInterface
};
use Smithy\Tests\Client\Fake\FakeProtocol;
use Smithy\Tests\Client\Utils\HostPrefixServiceFixture;
use Smithy\Tests\Utils\Http\MockHttpClient;

#[CoversClass(HostPrefixPlugin::class)]
final class HostPrefixPluginTest extends TestCase
{
    private const DISABLE_KEY = 'DisableHostPrefixInjection';

    public function testRegistersInterceptorOnce(): void
    {
        $plugin = new HostPrefixPlugin();
        $config = $plugin->configure($this->config());
        $configuredAgain = $plugin->configure($config);

        self::assertSame($config, $configuredAgain);
        self::assertTrue(
            $config->interceptorChain->contains(HostPrefixInterceptor::class)
        );
    }

    #[DataProvider('disabledProvider')]
    public function testContextKeyRemovesInterceptor(mixed $disabled): void
    {
        $config = (new HostPrefixPlugin())->configure($this->config([
            self::DISABLE_KEY => $disabled
        ]));

        self::assertFalse(
            $config->interceptorChain->contains(HostPrefixInterceptor::class)
        );
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function disabledProvider(): array
    {
        return [
            'bool' => [true],
            'string' => ['true']
        ];
    }

    #[DataProvider('enabledProvider')]
    public function testFalseContextKeyKeepsInterceptor(mixed $disabled): void
    {
        $config = (new HostPrefixPlugin())->configure($this->config([
            self::DISABLE_KEY => $disabled
        ]));

        self::assertTrue(
            $config->interceptorChain->contains(HostPrefixInterceptor::class)
        );
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function enabledProvider(): array
    {
        return [
            'bool' => [false],
            'string' => ['false'],
            'null' => [null]
        ];
    }

    public function testRejectsInvalidContextKeyValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'DisableHostPrefixInjection must be true or false.'
        );

        (new HostPrefixPlugin())->configure($this->config([
            self::DISABLE_KEY => 'yes'
        ]));
    }

    public function testClientPrependsHostPrefix(): void
    {
        $http = self::httpClient();
        $client = DynamicClient::create(
            model: HostPrefixServiceFixture::model(),
            httpClient: $http,
            endpoint: 'https://example.com'
        );

        $client->call('GetLabel', ['label' => 'bar']);

        self::assertSame(
            'foo.bar.example.com',
            $http->getLastRequest()?->getUri()->getHost()
        );
    }

    public function testDisabledClientKeepsHostAndSerializesLabel(): void
    {
        $http = self::httpClient();
        $client = DynamicClient::create(
            model: HostPrefixServiceFixture::model(),
            httpClient: $http,
            endpoint: 'https://example.com',
            context: [
                self::DISABLE_KEY => true
            ]
        );

        $client->call('GetLabel', ['label' => 'bar']);
        $request = $http->getLastRequest();

        self::assertNotNull($request);
        self::assertSame('example.com', $request->getUri()->getHost());
        self::assertSame('example.com', $request->getHeaderLine('Host'));
        // The CBOR body holds the member name and value as text strings.
        self::assertStringContainsString(
            "\x65label\x63bar",
            (string) $request->getBody()
        );
    }

    public function testClientPrependsPrefixThatEndpointRulesBind(): void
    {
        $http = self::httpClient();
        $client = DynamicClient::create(
            model: HostPrefixServiceFixture::boundLabelModel(),
            httpClient: $http
        );

        $client->call('GetAccount', ['AccountId' => '123456789012']);

        self::assertSame(
            '123456789012.123456789012.control.example.com',
            $http->getLastRequest()?->getUri()->getHost()
        );
    }

    public function testDisabledClientSendsEndpointRulesHost(): void
    {
        $http = self::httpClient();
        $client = DynamicClient::create(
            model: HostPrefixServiceFixture::boundLabelModel(),
            httpClient: $http,
            context: [self::DISABLE_KEY => true]
        );

        $client->call('GetAccount', ['AccountId' => '123456789012']);

        self::assertSame(
            '123456789012.control.example.com',
            $http->getLastRequest()?->getUri()->getHost()
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function config(array $context = []): ClientConfig
    {
        return new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            context: $context
        );
    }

    private static function httpClient(): MockHttpClient
    {
        $http = new MockHttpClient();
        $http->fallbackHandler(
            static fn(RequestInterface $request): ResponseInterface =>
                new Response(
                    headers: ['Smithy-Protocol' => 'rpc-v2-cbor'],
                    body: (string) $request->getBody()
                )
        );

        return $http;
    }
}
