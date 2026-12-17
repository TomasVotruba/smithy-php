<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Auth\Utils;

use Smithy\Auth\{
    ChainIdentityProviderInterface,
    ChainSetup,
    OrderingConstraint
};

/**
 * Test provider named `consumer` that requests a named source resolver,
 * records `found` or `missing`, and registers the source resolver.
 */
final class SourceConsumerProviderFixture implements
    ChainIdentityProviderInterface
{
    public function __construct(
        private readonly string $sourceName,
        private readonly SeenValueFixture $seen
    ) {}

    public function name(): string
    {
        return 'consumer';
    }

    public function ordering(): OrderingConstraint
    {
        return OrderingConstraint::standard('slot-b');
    }

    public function featureIds(): array
    {
        return [];
    }

    public function setup(string $identityType, ChainSetup $setup): void
    {
        $resolver = $setup->sourceResolver($this->sourceName, $identityType);
        $this->seen->value = $resolver === null ? 'missing' : 'found';
        if ($resolver !== null) {
            $setup->addTerminalResolver($resolver);
        }
    }
}
