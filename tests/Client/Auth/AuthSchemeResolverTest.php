<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Auth;

use PHPUnit\Framework\Attributes\{
    CoversClass,
    DataProvider
};
use PHPUnit\Framework\TestCase;
use Smithy\Auth\{
    AuthSchemeInterface,
    AuthSchemeOption,
    IdentityResolverInterface,
    NoAuthScheme,
    ResolvedAuthScheme,
    SignerInterface
};
use Smithy\Client\Auth\{
    AuthSchemeResolver,
    StaticAuthSchemeResolver
};
use Smithy\Client\{
    ClientConfig,
    ClientPipeline
};
use Smithy\Client\Endpoint\StaticEndpointResolver;
use Smithy\Core\Endpoint\{
    Endpoint,
    EndpointAuthScheme
};
use Smithy\Core\Shape\OperationInterface;
use Smithy\Tests\Client\Fake\{
    FakeInput,
    FakeOperation,
    FakeProtocol,
    TestAuthSchemeFixture
};
use Smithy\Tests\Client\Auth\Utils\{
    ContextTokenSchemeFixture,
    NullResolverSchemeFixture,
    OperationNameSchemeFixture
};
use Smithy\Tests\Utils\Http\MockHttpClient;

#[CoversClass(AuthSchemeResolver::class)]
#[CoversClass(ResolvedAuthScheme::class)]
final class AuthSchemeResolverTest extends TestCase
{
    private const BEARER = 'smithy.api#httpBearerAuth';
    private const NO_AUTH = NoAuthScheme::ID;
    private const SIGV4 = 'aws.auth#sigv4';

    /**
     * @param list<string> $runtimeSupport
     * @param list<string> $modeledSchemes
     * @param list<string> $preference
     */
    #[DataProvider('resolutionCases')]
    public function testResolvesAuthScheme(
        array $runtimeSupport,
        array $modeledSchemes,
        array $preference,
        ?string $expected
    ): void
    {
        $config = $this->config($runtimeSupport);
        $operation = $this->operation($modeledSchemes);

        if ($expected === null) {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('auth scheme');
        }

        $resolved = $config->authSchemeResolver->resolveAuthScheme(
            $operation,
            $config,
            $preference
        );

        $this->assertSame($expected, $resolved->scheme->getSchemeId());
    }

    public function testResolvesSeparateSchemeProperties(): void
    {
        $scheme = new TestAuthSchemeFixture(
            self::SIGV4,
            identityProperties: ['identity' => 'default'],
            signerProperties: ['signer' => 'default']
        );
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$scheme]
        );

        $resolved = $config->authSchemeResolver->resolveAuthScheme(
            $this->operation([self::SIGV4]),
            $config
        );

        $this->assertSame(
            ['identity' => 'default'],
            $resolved->identityProperties
        );
        $this->assertSame(
            ['signer' => 'default'],
            $resolved->signerProperties
        );
    }

    public function testPassesOperationToSchemeSignerProperties(): void
    {
        $scheme = new OperationNameSchemeFixture();
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$scheme]
        );

        $resolved = $config->authSchemeResolver->resolveAuthScheme(
            $this->operation([self::SIGV4]),
            $config
        );

        $this->assertSame(
            ['operation' => 'TestOperation'],
            $resolved->signerProperties
        );
    }

    public function testPassesClientContextToSchemeProperties(): void
    {
        $scheme = new ContextTokenSchemeFixture();
        $config = (new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$scheme]
        ))->withContext('token', 'from-context');

        $resolved = $config->authSchemeResolver->resolveAuthScheme(
            $this->operation([self::SIGV4]),
            $config
        );

        $this->assertSame(
            ['identityContext' => 'from-context'],
            $resolved->identityProperties
        );
        $this->assertSame(
            ['signerContext' => 'from-context'],
            $resolved->signerProperties
        );
    }

    public function testMergesAuthSchemeOptionOverrides(): void
    {
        $scheme = new TestAuthSchemeFixture(
            self::SIGV4,
            identityProperties: [
                'identity' => 'default',
                'shared' => 'default'
            ],
            signerProperties: [
                'signer' => 'default',
                'scope' => 'default'
            ]
        );
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$scheme]
        );
        $resolver = new StaticAuthSchemeResolver([
            new AuthSchemeOption(
                self::SIGV4,
                [
                    'shared' => 'option',
                    'identityOption' => true
                ],
                [
                    'scope' => 'option',
                    'signerOption' => true
                ]
            )
        ]);

        $resolved = $resolver->resolveAuthScheme(
            $this->operation([self::SIGV4]),
            $config
        );

        $this->assertSame(
            [
                'identity' => 'default',
                'shared' => 'option',
                'identityOption' => true
            ],
            $resolved->identityProperties
        );
        $this->assertSame(
            [
                'signer' => 'default',
                'scope' => 'option',
                'signerOption' => true
            ],
            $resolved->signerProperties
        );
    }

    public function testSkipsUnsupportedAuthSchemeOptions(): void
    {
        $scheme = new TestAuthSchemeFixture(
            self::SIGV4,
            identityProperties: ['identity' => 'default']
        );
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$scheme]
        );
        $resolver = new StaticAuthSchemeResolver([
            new AuthSchemeOption(
                'smithy.test#unsupported',
                ['identity' => 'unsupported']
            ),
            new AuthSchemeOption(
                self::SIGV4,
                ['identity' => 'supported']
            )
        ]);

        $resolved = $resolver->resolveAuthScheme(
            $this->operation([self::SIGV4]),
            $config
        );

        $this->assertSame($scheme, $resolved->scheme);
        $this->assertSame(
            ['identity' => 'supported'],
            $resolved->identityProperties
        );
    }

    public function testSkipsOptionWhoseSchemeHasNoIdentityResolver(): void
    {
        $nullScheme = $this->nullResolverScheme(self::BEARER);
        $usableScheme = new TestAuthSchemeFixture(self::SIGV4);
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$nullScheme, $usableScheme]
        );
        $resolver = new StaticAuthSchemeResolver([
            self::BEARER,
            self::SIGV4
        ]);

        $resolved = $resolver->resolveAuthScheme(
            $this->operation([self::BEARER, self::SIGV4]),
            $config
        );

        $this->assertSame($usableScheme, $resolved->scheme);
    }

    public function testCarriesResolvedIdentityResolver(): void
    {
        $tokenProvider = new \Smithy\Auth\StaticTokenProvider('t');
        $scheme = new TestAuthSchemeFixture(self::SIGV4, $tokenProvider);
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$scheme]
        );

        $resolved = $config->authSchemeResolver->resolveAuthScheme(
            $this->operation([self::SIGV4]),
            $config
        );

        $this->assertSame($tokenProvider, $resolved->identityResolver);
    }

    public function testFailsWhenEveryOptionHasNoIdentityResolver(): void
    {
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [
                $this->nullResolverScheme(self::SIGV4),
                $this->nullResolverScheme(self::BEARER)
            ]
        );
        $resolver = new StaticAuthSchemeResolver([
            self::SIGV4,
            self::BEARER
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('auth scheme');

        $resolver->resolveAuthScheme(
            $this->operation([self::SIGV4, self::BEARER]),
            $config
        );
    }

    public function testPreferenceReordersOptionsWithTheirOverrides(): void
    {
        $sigV4 = new TestAuthSchemeFixture(self::SIGV4);
        $bearer = new TestAuthSchemeFixture(self::BEARER);
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$sigV4, $bearer]
        );
        $resolver = new StaticAuthSchemeResolver([
            new AuthSchemeOption(
                self::SIGV4,
                signerPropertyOverrides: ['selected' => 'sigv4']
            ),
            new AuthSchemeOption(
                self::BEARER,
                signerPropertyOverrides: ['selected' => 'bearer']
            )
        ]);

        $resolved = $resolver->resolveAuthScheme(
            $this->operation([self::SIGV4, self::BEARER]),
            $config,
            ['httpBearerAuth']
        );

        $this->assertSame($bearer, $resolved->scheme);
        $this->assertSame(
            ['selected' => 'bearer'],
            $resolved->signerProperties
        );
    }

    public function testEndpointPropertiesOverrideOnlySignerProperties(): void
    {
        $scheme = new TestAuthSchemeFixture(
            self::SIGV4,
            identityProperties: [
                'identity' => 'default',
                'shared' => 'identity'
            ],
            signerProperties: [
                'signer' => 'default',
                'scope' => 'default'
            ]
        );
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$scheme]
        );
        $operation = $this->operation([self::SIGV4]);
        $resolved = $config->authSchemeResolver->resolveAuthScheme(
            $operation,
            $config
        );

        $endpointResolved = $config
            ->authSchemeResolver
            ->resolveEndpointAuthScheme(
                $resolved,
                $operation,
                $config,
                [
                    new EndpointAuthScheme(
                        self::SIGV4,
                        ['scope' => 'endpoint']
                    )
                ]
            );

        $this->assertSame($scheme, $endpointResolved->scheme);
        $this->assertSame(
            [
                'identity' => 'default',
                'shared' => 'identity'
            ],
            $endpointResolved->identityProperties
        );
        $this->assertSame(
            [
                'signer' => 'default',
                'scope' => 'endpoint'
            ],
            $endpointResolved->signerProperties
        );
    }

    public function testEndpointReplacementLoadsSchemeDefaults(): void
    {
        $modeledScheme = new TestAuthSchemeFixture(
            self::SIGV4,
            identityProperties: ['identity' => 'modeled'],
            signerProperties: ['signer' => 'modeled']
        );
        $endpointScheme = new TestAuthSchemeFixture(
            self::BEARER,
            identityProperties: ['identity' => 'endpoint'],
            signerProperties: [
                'signer' => 'endpoint',
                'scope' => 'default'
            ]
        );
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$modeledScheme, $endpointScheme]
        );
        $operation = $this->operation([self::SIGV4]);
        $resolved = $config->authSchemeResolver->resolveAuthScheme(
            $operation,
            $config
        );

        $endpointResolved = $config
            ->authSchemeResolver
            ->resolveEndpointAuthScheme(
                $resolved,
                $operation,
                $config,
                [
                    new EndpointAuthScheme(self::SIGV4),
                    new EndpointAuthScheme(
                        self::BEARER,
                        ['scope' => 'endpoint']
                    )
                ],
                ['httpBearerAuth']
            );

        $this->assertSame($endpointScheme, $endpointResolved->scheme);
        $this->assertSame(
            ['identity' => 'endpoint'],
            $endpointResolved->identityProperties
        );
        $this->assertSame(
            [
                'signer' => 'endpoint',
                'scope' => 'endpoint'
            ],
            $endpointResolved->signerProperties
        );
    }

    /**
     * @return iterable<string, array{list<EndpointAuthScheme>}>
     */
    public static function endpointAuthSchemesForNoAuth(): iterable
    {
        yield 'a supported signing scheme' => [[
            new EndpointAuthScheme(self::SIGV4, ['scope' => 'endpoint'])
        ]];
        yield 'an unsupported scheme' => [[
            new EndpointAuthScheme('smithy.test#unsupported')
        ]];
        yield 'an unsupported and a supported scheme' => [[
            new EndpointAuthScheme('smithy.test#unsupported'),
            new EndpointAuthScheme(self::SIGV4)
        ]];
    }

    /**
     * @param list<EndpointAuthScheme> $endpointAuthSchemes
     */
    #[DataProvider('endpointAuthSchemesForNoAuth')]
    public function testEndpointAuthKeepsResolvedNoAuthScheme(
        array $endpointAuthSchemes
    ): void
    {
        $sigV4 = $this->createMock(AuthSchemeInterface::class);
        $sigV4->method('getSchemeId')->willReturn(self::SIGV4);
        $sigV4->expects($this->never())->method('getIdentityResolver');
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$sigV4]
        );
        $operation = $this->operation([self::NO_AUTH]);
        $resolved = $config->authSchemeResolver->resolveAuthScheme(
            $operation,
            $config
        );

        $endpointResolved = $config
            ->authSchemeResolver
            ->resolveEndpointAuthScheme(
                $resolved,
                $operation,
                $config,
                $endpointAuthSchemes,
                ['sigv4']
            );

        $this->assertSame(NoAuthScheme::instance(), $resolved->scheme);
        $this->assertSame($resolved, $endpointResolved);
    }

    public function testEndpointAuthKeepsACustomSchemeWithTheNoAuthId(): void
    {
        $noAuth = new TestAuthSchemeFixture(self::NO_AUTH);
        $sigV4 = $this->createMock(AuthSchemeInterface::class);
        $sigV4->method('getSchemeId')->willReturn(self::SIGV4);
        $sigV4->expects($this->never())->method('getIdentityResolver');
        $config = new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: [$noAuth, $sigV4]
        );
        $operation = $this->operation([self::NO_AUTH]);
        $resolved = $config->authSchemeResolver->resolveAuthScheme(
            $operation,
            $config
        );

        $endpointResolved = $config
            ->authSchemeResolver
            ->resolveEndpointAuthScheme(
                $resolved,
                $operation,
                $config,
                [new EndpointAuthScheme(self::SIGV4)]
            );

        $this->assertSame($noAuth, $resolved->scheme);
        $this->assertNotInstanceOf(NoAuthScheme::class, $resolved->scheme);
        $this->assertSame($resolved, $endpointResolved);
    }

    public function testEndpointWithNoSupportedSchemeFailsForSignedAuth(): void
    {
        $config = $this->config([self::SIGV4]);
        $operation = $this->operation([self::SIGV4]);
        $resolved = $config->authSchemeResolver->resolveAuthScheme(
            $operation,
            $config
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            'Endpoint resolution requested unsupported auth schemes '
            . '[smithy.test#unsupported] for operation TestOperation.'
        );

        $config->authSchemeResolver->resolveEndpointAuthScheme(
            $resolved,
            $operation,
            $config,
            [new EndpointAuthScheme('smithy.test#unsupported')]
        );
    }

    public function testNoAuthOperationIsSentUnsignedDespiteEndpointAuth(): void
    {
        $identityResolver = $this->createMock(
            IdentityResolverInterface::class
        );
        $identityResolver->expects($this->never())->method('resolveIdentity');
        $signer = $this->createMock(SignerInterface::class);
        $signer->expects($this->never())->method('sign');
        $http = (new MockHttpClient())->willReturn('body');
        $pipeline = new ClientPipeline(new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                $http
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint(
                    'https://example.test',
                    authSchemes: [new EndpointAuthScheme(self::SIGV4)]
                )
            ),
            supportedAuthSchemes: [
                new TestAuthSchemeFixture(
                    self::SIGV4,
                    $identityResolver,
                    $signer
                )
            ]
        ));

        $pipeline->execute(FakeOperation::instance(), new FakeInput());

        $this->assertSame(
            [NoAuthScheme::ID],
            FakeOperation::instance()->getEffectiveAuthSchemes()
        );
        $this->assertSame(1, $http->sendCallCount);
        $request = $http->getLastRequest();
        $this->assertNotNull($request);
        $this->assertFalse($request->hasHeader('Authorization'));
    }

    /**
     * @return array<string, array{
     *     list<string>,
     *     list<string>,
     *     list<string>,
     *     string|null
     * }>
     */
    public static function resolutionCases(): array
    {
        return [
            'modeled order selects sigv4' => [
                [self::SIGV4, self::BEARER],
                [self::SIGV4, self::BEARER],
                [],
                self::SIGV4
            ],
            'modeled order selects bearer' => [
                [self::SIGV4, self::BEARER],
                [self::BEARER, self::SIGV4],
                [],
                self::BEARER
            ],
            'unsupported leading scheme is skipped' => [
                [self::SIGV4],
                [self::BEARER, self::SIGV4],
                [],
                self::SIGV4
            ],
            'no auth remains available' => [
                [self::SIGV4],
                [self::NO_AUTH],
                [],
                self::NO_AUTH
            ],
            'no supported modeled scheme fails' => [
                [self::SIGV4],
                [self::BEARER],
                [],
                null
            ],
            'preference reorders modeled auth' => [
                [self::SIGV4, self::BEARER],
                [self::SIGV4, self::BEARER],
                ['httpBearerAuth'],
                self::BEARER
            ],
            'preference cannot add modeled auth' => [
                [self::SIGV4, self::BEARER],
                [self::SIGV4],
                ['httpBearerAuth'],
                self::SIGV4
            ],
            'unknown preference preserves modeled order' => [
                [self::SIGV4, self::BEARER],
                [self::SIGV4, self::BEARER],
                ['sigv3'],
                self::SIGV4
            ]
        ];
    }

    /**
     * @param list<string> $supportedSchemeIds
     */
    private function config(array $supportedSchemeIds): ClientConfig
    {
        $schemes = [];
        foreach ($supportedSchemeIds as $schemeId) {
            $schemes[] = new TestAuthSchemeFixture($schemeId);
        }

        return new ClientConfig(
            protocol: new FakeProtocol(),
            transport: new \Smithy\Http\Client\HttpClientTransport(
                new MockHttpClient()
            ),
            endpointResolver: new StaticEndpointResolver(
                new Endpoint('https://example.test')
            ),
            supportedAuthSchemes: $schemes
        );
    }

    /**
     * @param list<string> $effectiveAuthSchemes
     */
    private function operation(array $effectiveAuthSchemes): OperationInterface
    {
        $operation = $this->createStub(OperationInterface::class);
        $operation->method('getName')->willReturn('TestOperation');
        $operation
            ->method('getEffectiveAuthSchemes')
            ->willReturn($effectiveAuthSchemes);

        return $operation;
    }

    /**
     * An auth scheme whose `getIdentityResolver()` returns null.
     */
    private function nullResolverScheme(
        string $schemeId
    ): NullResolverSchemeFixture
    {
        return new NullResolverSchemeFixture($schemeId);
    }
}
