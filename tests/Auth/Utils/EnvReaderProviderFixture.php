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
 * Test provider that records the identity type and the `TEST_VALUE`
 * environment variable it sees during setup.
 */
final class EnvReaderProviderFixture implements ChainIdentityProviderInterface
{
    public function __construct(private readonly SeenValueFixture $seen) {}

    public function name(): string
    {
        return 'env-reader';
    }

    public function ordering(): OrderingConstraint
    {
        return OrderingConstraint::standard('slot-a');
    }

    public function featureIds(): array
    {
        return [];
    }

    public function setup(string $identityType, ChainSetup $setup): void
    {
        $this->seen->value = $identityType
            . ':'
            . ($setup->getenv('TEST_VALUE') ?? 'unset');
    }
}
