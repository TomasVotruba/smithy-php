<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Auth\Utils;

use Smithy\Auth\{
    AuthSchemeInterface,
    IdentityResolverInterface,
    IdentityResolversInterface,
    NullSigner,
    SignerInterface
};
use Smithy\Core\Shape\OperationInterface;

/**
 * Auth scheme whose `getIdentityResolver()` returns null.
 */
final readonly class NullResolverSchemeFixture implements AuthSchemeInterface
{
    public function __construct(private string $id) {}

    public function getSchemeId(): string
    {
        return $this->id;
    }

    public function getIdentityProperties(array $context): array
    {
        return [];
    }

    public function getIdentityResolver(
        IdentityResolversInterface $resolvers
    ): ?IdentityResolverInterface
    {
        return null;
    }

    public function getSignerProperties(
        array $context,
        ?OperationInterface $operation = null
    ): array
    {
        return [];
    }

    public function getSigner(): SignerInterface
    {
        return NullSigner::instance();
    }
}
