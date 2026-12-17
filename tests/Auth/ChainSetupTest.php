<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Auth;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Smithy\Auth\{
    ChainSetup,
    OrderingConstraint
};
use Smithy\Tests\Auth\Utils\{
    CallLogFixture,
    SourceProviderFixture,
    StaticResolverFixture,
    TestIdentityFixture,
    TestProviderFixture
};

#[CoversClass(ChainSetup::class)]
final class ChainSetupTest extends TestCase
{
    public function testStoresNullProperties(): void
    {
        $setup = new ChainSetup(['region' => null]);

        self::assertTrue($setup->hasProperty('region'));
        self::assertNull($setup->getProperty('region', 'fallback'));
        self::assertSame(
            'fallback',
            $setup->getProperty('missing', 'fallback')
        );

        $setup->setProperty('region', 'us-east-1');

        self::assertSame(
            ['region' => 'us-east-1'],
            $setup->properties()
        );
    }

    public function testRegistersProviderMetadataAndDetectedSlots(): void
    {
        $setup = new ChainSetup();
        $provider = new TestProviderFixture(
            'provider',
            OrderingConstraint::standard('slot-a'),
            new CallLogFixture(),
            featureIds: ['provider-feature']
        );

        $setup->setCurrentProvider($provider);
        $setup->addResolver(
            new StaticResolverFixture(new TestIdentityFixture()),
            featureIds: ['resolver-feature']
        );
        $setup->markDetected('slot-a');
        $setup->markDetected('slot-a');
        $setup->markDetected('');

        $registrations = $setup->registrations();
        self::assertCount(1, $registrations);
        self::assertSame(
            'provider',
            $registrations[0]['metadata']->providerName
        );
        self::assertSame(
            ['resolver-feature'],
            $registrations[0]['metadata']->featureIds
        );
        self::assertSame(['slot-a'], $setup->detectedSlots());
    }

    public function testGetenvReadsInjectedLookupAndTreatsEmptyAsUnset(): void
    {
        $env = ['SET' => 'value', 'EMPTY' => ''];
        $setup = new ChainSetup(
            getenv: static fn(string $name): ?string => $env[$name] ?? null
        );

        self::assertSame('value', $setup->getenv('SET'));
        self::assertNull($setup->getenv('EMPTY'));
        self::assertNull($setup->getenv('MISSING'));
    }

    public function testSourceResolverMatchesNamesCaseInsensitively(): void
    {
        $resolver = new StaticResolverFixture(new TestIdentityFixture());
        $source = new SourceProviderFixture($resolver);
        $setup = new ChainSetup(sourceProviders: [$source]);

        self::assertSame(
            $resolver,
            $setup->sourceResolver('NAMED-Source', TestIdentityFixture::class)
        );
        self::assertSame([TestIdentityFixture::class], $source->requestedTypes);
        self::assertNull(
            $setup->sourceResolver('other', TestIdentityFixture::class)
        );
    }

    public function testTerminalResolverPreventsFurtherRegistration(): void
    {
        $setup = new ChainSetup();
        $setup->setCurrentProvider(new TestProviderFixture(
            'provider',
            OrderingConstraint::standard('slot-a'),
            new CallLogFixture()
        ));
        $resolver = new StaticResolverFixture(new TestIdentityFixture());
        $setup->addTerminalResolver($resolver);

        self::assertTrue($setup->isTerminal());

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('terminal resolver');

        $setup->addResolver($resolver);
    }
}
