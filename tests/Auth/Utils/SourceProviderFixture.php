<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Auth\Utils;

use Smithy\Auth\{
    ChainSetup,
    IdentityInterface,
    IdentityResolverInterface,
    OrderingConstraint,
    SourceIdentityProviderInterface
};

/**
 * Test source provider named `named-source` that registers no top-level
 * resolver and records each identity type it is asked to create.
 */
final class SourceProviderFixture implements SourceIdentityProviderInterface
{
    /** @var list<string> */
    public array $requestedTypes = [];

    /**
     * @param IdentityResolverInterface<IdentityInterface> $resolver
     */
    public function __construct(
        private readonly IdentityResolverInterface $resolver
    ) {}

    public function name(): string
    {
        return 'named-source';
    }

    public function ordering(): OrderingConstraint
    {
        return OrderingConstraint::standard('slot-a');
    }

    public function featureIds(): array
    {
        return [];
    }

    public function setup(string $identityType, ChainSetup $setup): void {}

    public function createResolver(
        string $identityType,
        ChainSetup $setup
    ): IdentityResolverInterface
    {
        $this->requestedTypes[] = $identityType;

        return $this->resolver;
    }
}
