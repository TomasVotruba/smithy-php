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
 * Test provider that records the `region` property during setup.
 */
final readonly class PropertyReaderProviderFixture implements
    ChainIdentityProviderInterface
{
    public function __construct(
        private CallLogFixture $log,
        private SeenValueFixture $seen
    ) {}

    public function name(): string
    {
        return 'reader';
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
        $this->log->calls[] = 'reader';
        $this->seen->value = $setup->getProperty('region');
    }
}
