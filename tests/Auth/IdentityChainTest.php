<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Auth;

use PHPUnit\Framework\TestCase;
use Smithy\Auth\{
    AnonymousIdentity,
    IdentityChain,
    IdentityNotFoundException,
    OrderingConstraint
};
use Smithy\Tests\Auth\Utils\{
    CallLogFixture,
    CountingNotFoundResolverFixture,
    CountingResolverFixture,
    CountingThrowingResolverFixture,
    EnvReaderProviderFixture,
    NotFoundResolverFixture,
    PropertyReaderProviderFixture,
    PropertyWriterProviderFixture,
    SeenValueFixture,
    SourceConsumerProviderFixture,
    SourceProviderFixture,
    StaticResolverFixture,
    TestIdentityFixture,
    TestProviderFixture
};

final class IdentityChainTest extends TestCase
{
    public function testProvidersAreAssembledInSlotOrder(): void
    {
        $log = new CallLogFixture();
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'after-a',
                    OrderingConstraint::after('slot-a'),
                    $log,
                    resolver: self::staticResolver()
                ),
                new TestProviderFixture(
                    'standard-a',
                    OrderingConstraint::standard('slot-a'),
                    $log,
                    resolver: self::staticResolver()
                ),
                new TestProviderFixture(
                    'before-b',
                    OrderingConstraint::before('slot-b'),
                    $log,
                    resolver: self::staticResolver()
                ),
                new TestProviderFixture(
                    'standard-b',
                    OrderingConstraint::standard('slot-b'),
                    $log,
                    resolver: self::staticResolver()
                )
            ],
            slotOrder: ['slot-a', 'slot-b']
        );

        $this->assertSame(
            ['standard-a', 'after-a', 'before-b', 'standard-b'],
            $log->calls
        );
    }

    public function testTerminalResolverStopsLaterProviderSetup(): void
    {
        $log = new CallLogFixture();

        new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'first',
                    OrderingConstraint::standard('slot-a'),
                    $log,
                    resolver: self::staticResolver(),
                    terminal: true
                ),
                new TestProviderFixture(
                    'later',
                    OrderingConstraint::standard('slot-b'),
                    $log,
                    resolver: self::staticResolver()
                )
            ],
            slotOrder: ['slot-a', 'slot-b']
        );

        $this->assertSame(['first'], $log->calls);
    }

    public function testPropertyBagIsSharedAcrossProviders(): void
    {
        $seen = new SeenValueFixture();
        $log = new CallLogFixture();

        new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new PropertyWriterProviderFixture($log),
                new PropertyReaderProviderFixture($log, $seen)
            ],
            slotOrder: ['slot-a', 'slot-b']
        );

        $this->assertSame(['writer', 'reader'], $log->calls);
        $this->assertSame('test-region', $seen->value);
    }

    public function testResolveIdentityTracksWinningResolverMetadata(): void
    {
        $firstLog = new CallLogFixture();
        $secondLog = new CallLogFixture();
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'first',
                    OrderingConstraint::standard('slot-a'),
                    $firstLog,
                    resolver: new NotFoundResolverFixture('nope')
                ),
                new TestProviderFixture(
                    'second',
                    OrderingConstraint::standard('slot-b'),
                    $secondLog,
                    resolver: self::staticResolver(),
                    featureIds: ['x', 'y']
                )
            ],
            slotOrder: ['slot-a', 'slot-b']
        );

        $identity = $chain->resolveIdentity()->unwrap();

        $this->assertInstanceOf(TestIdentityFixture::class, $identity);
        $metadata = $chain->getLastResolvedMetadata();
        $this->assertNotNull($metadata);
        $this->assertSame('second', $metadata->providerName);
        $this->assertSame(['x', 'y'], $metadata->featureIds);
    }

    public function testResolveIdentityAggregatesFailures(): void
    {
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'one',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture(),
                    resolver: new NotFoundResolverFixture('missing env')
                ),
                new TestProviderFixture(
                    'two',
                    OrderingConstraint::standard('slot-b'),
                    new CallLogFixture(),
                    resolver: new NotFoundResolverFixture('expired token')
                )
            ],
            slotOrder: ['slot-a', 'slot-b']
        );

        $result = $chain->resolveIdentity();

        $this->assertNull($result->identity);
        $this->assertSame(
            'Unable to resolve identity from any provider in the chain. '
                . 'Tried: one: missing env; two: expired token',
            $result->error
        );
        $this->assertSame(['one', 'two'], $chain->getLastProvidersTried());
        $this->assertSame(['one', 'two'], $chain->getAssembledProviders());

        $this->expectException(IdentityNotFoundException::class);
        $result->unwrap();
    }

    public function testTerminalResolverMissReturnsAuthoritativeFailure(): void
    {
        $first = new CountingNotFoundResolverFixture('missing ambient source');
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'ambient',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture(),
                    resolver: $first
                ),
                new TestProviderFixture(
                    'authoritative',
                    OrderingConstraint::standard('slot-b'),
                    new CallLogFixture(),
                    resolver: new NotFoundResolverFixture(
                        'configured source unavailable'
                    ),
                    terminal: true
                )
            ],
            slotOrder: ['slot-a', 'slot-b']
        );

        $result = $chain->resolveIdentity();

        $this->assertNull($result->identity);
        $this->assertSame('configured source unavailable', $result->error);
        $this->assertSame(NotFoundResolverFixture::class, $result->resolver);
        $this->assertSame(1, $first->calls);

        try {
            $result->unwrap();
            $this->fail('Expected the terminal resolver miss to fail.');
        } catch (IdentityNotFoundException $error) {
            $this->assertSame(
                'Unable to resolve an identity: configured source unavailable '
                    . '('
                    . NotFoundResolverFixture::class
                    . ')',
                $error->getMessage()
            );
        }
    }

    public function testResolveIdentityPropagatesUnexpectedFailure(): void
    {
        $throwing = new CountingThrowingResolverFixture('malformed config');
        $later = new CountingResolverFixture(new TestIdentityFixture());
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'throwing',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture(),
                    resolver: $throwing
                ),
                new TestProviderFixture(
                    'later',
                    OrderingConstraint::standard('slot-b'),
                    new CallLogFixture(),
                    resolver: $later
                )
            ],
            slotOrder: ['slot-a', 'slot-b']
        );

        try {
            $chain->resolveIdentity();
            $this->fail('Expected the resolver failure to propagate.');
        } catch (\RuntimeException $error) {
            $this->assertSame('malformed config', $error->getMessage());
        }

        $this->assertSame(1, $throwing->calls);
        $this->assertSame(0, $later->calls);
        $this->assertSame(['throwing'], $chain->getLastProvidersTried());
    }

    public function testMatchingInvalidationRefreshesAndPropagates(): void
    {
        $identity = new TestIdentityFixture();
        $resolver = new CountingResolverFixture($identity);
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'cache',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture(),
                    resolver: $resolver
                )
            ],
            slotOrder: ['slot-a']
        );

        $resolved = $chain->resolveIdentity()->unwrap();
        $this->assertSame(
            'cache',
            $chain->getLastResolvedMetadata()?->providerName
        );

        $chain->invalidate($resolved);

        $this->assertSame(
            'cache',
            $chain->getLastResolvedMetadata()?->providerName
        );
        $this->assertSame([$identity], $resolver->invalidated);
    }

    public function testInvalidateSkipsIdentityOfAnotherType(): void
    {
        $resolver = new CountingResolverFixture(new TestIdentityFixture());
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'typed',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture(),
                    resolver: $resolver
                )
            ],
            slotOrder: ['slot-a']
        );

        $chain->invalidate(AnonymousIdentity::instance());

        $this->assertSame([], $resolver->invalidated);
    }

    public function testResolverOfAnotherIdentityTypeIsRejected(): void
    {
        $chain = new IdentityChain(
            identityType: AnonymousIdentity::class,
            providers: [
                new TestProviderFixture(
                    'wrong-type',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture(),
                    resolver: self::staticResolver()
                )
            ],
            slotOrder: ['slot-a']
        );

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Provider wrong-type resolved');

        $chain->resolveIdentity();
    }

    public function testInvalidationIsSupportedWhenAnyResolverSupportsIt(): void
    {
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'fixed',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture(),
                    resolver: self::staticResolver()
                ),
                new TestProviderFixture(
                    'refreshing',
                    OrderingConstraint::standard('slot-b'),
                    new CallLogFixture(),
                    resolver: new CountingResolverFixture(
                        new TestIdentityFixture(),
                        invalidationSupported: true
                    )
                )
            ],
            slotOrder: ['slot-a', 'slot-b']
        );

        $this->assertTrue($chain->isInvalidationSupported());
    }

    public function testInvalidationIsUnsupportedWhenNoResolverSupportsIt(): void
    {
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'fixed',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture(),
                    resolver: self::staticResolver()
                )
            ],
            slotOrder: ['slot-a']
        );

        $this->assertFalse($chain->isInvalidationSupported());
    }

    public function testProvidersReceiveIdentityTypeAndEnvironment(): void
    {
        $seen = new SeenValueFixture();
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [new EnvReaderProviderFixture($seen)],
            slotOrder: ['slot-a'],
            getenv: static fn(string $name): ?string
                => $name === 'TEST_VALUE' ? 'injected' : null
        );

        $this->assertSame(TestIdentityFixture::class, $chain->identityType());
        $this->assertSame(
            TestIdentityFixture::class . ':injected',
            $seen->value
        );
    }

    public function testSourceProviderIsAvailableByNameWithoutTopLevelResolver(): void
    {
        $seen = new SeenValueFixture();
        $source = new SourceProviderFixture(self::staticResolver());
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                $source,
                new SourceConsumerProviderFixture('NAMED-SOURCE', $seen)
            ],
            slotOrder: ['slot-a', 'slot-b']
        );

        $this->assertSame('found', $seen->value);
        $this->assertSame([TestIdentityFixture::class], $source->requestedTypes);
        $this->assertSame(['consumer'], $chain->getAssembledProviders());
    }

    public function testSourceResolverIsNullForUnknownName(): void
    {
        $seen = new SeenValueFixture();
        new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [new SourceConsumerProviderFixture('missing', $seen)],
            slotOrder: ['slot-a', 'slot-b']
        );

        $this->assertSame('missing', $seen->value);
    }

    public function testDuplicateProviderNamesAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Duplicate provider name registered: dup.'
        );

        new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'dup',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture()
                ),
                new TestProviderFixture(
                    'dup',
                    OrderingConstraint::standard('slot-b'),
                    new CallLogFixture()
                )
            ],
            slotOrder: ['slot-a', 'slot-b']
        );
    }

    public function testDuplicateProviderNamesDifferingInCaseAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Duplicate provider name registered: environment.'
        );

        new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'Environment',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture()
                ),
                new TestProviderFixture(
                    'environment',
                    OrderingConstraint::standard('slot-b'),
                    new CallLogFixture()
                )
            ],
            slotOrder: ['slot-a', 'slot-b']
        );
    }

    public function testResolveIdentityCallsResolversOnEveryRequest(): void
    {
        $resolver = new CountingResolverFixture(new TestIdentityFixture());
        $chain = new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'counted',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture(),
                    resolver: $resolver
                )
            ],
            slotOrder: ['slot-a']
        );

        $chain->resolveIdentity();
        $chain->resolveIdentity();

        $this->assertSame(2, $resolver->calls);
    }

    public function testDuplicateStandardSlotClaimsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Multiple providers claim standard slot slot-a.'
        );

        new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'one',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture()
                ),
                new TestProviderFixture(
                    'two',
                    OrderingConstraint::standard('slot-a'),
                    new CallLogFixture()
                )
            ],
            slotOrder: ['slot-a']
        );
    }

    public function testDuplicateSlotsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Duplicate provider slot registered: slot-a.'
        );

        new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [],
            slotOrder: ['slot-a', 'slot-a']
        );
    }

    public function testUnknownSlotReferencesAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Provider mystery references unknown slot slot-z.'
        );

        new IdentityChain(
            identityType: TestIdentityFixture::class,
            providers: [
                new TestProviderFixture(
                    'mystery',
                    OrderingConstraint::before('slot-z'),
                    new CallLogFixture()
                )
            ],
            slotOrder: ['slot-a']
        );
    }

    /**
     * @return StaticResolverFixture<TestIdentityFixture>
     */
    private static function staticResolver(): StaticResolverFixture
    {
        return new StaticResolverFixture(new TestIdentityFixture());
    }
}
