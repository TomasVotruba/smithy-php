<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Fake;

use Smithy\Auth\{
    AnonymousIdentityResolver,
    AuthSchemeInterface,
    IdentityInterface,
    IdentityResolverInterface,
    IdentityResolversInterface,
    NullSigner,
    SignerInterface
};
use Smithy\Core\Shape\OperationInterface;

/**
 * Auth scheme fixture with a configurable scheme ID.
 */
final readonly class TestAuthSchemeFixture implements AuthSchemeInterface
{
    /**
     * @param IdentityResolverInterface<IdentityInterface>|null $identityResolver
     * @param array<string, mixed> $identityProperties
     * @param array<string, mixed> $signerProperties
     */
    public function __construct(
        private string $id,
        private ?IdentityResolverInterface $identityResolver = null,
        private ?SignerInterface $signer = null,
        private array $identityProperties = [],
        private array $signerProperties = []
    ) {}

    public function getSchemeId(): string
    {
        return $this->id;
    }

    public function getIdentityProperties(array $context): array
    {
        return $this->identityProperties;
    }

    public function getIdentityResolver(
        IdentityResolversInterface $resolvers
    ): IdentityResolverInterface
    {
        return $this->identityResolver
            ?? AnonymousIdentityResolver::instance();
    }

    public function getSignerProperties(
        array $context,
        ?OperationInterface $operation = null
    ): array
    {
        return $this->signerProperties;
    }

    public function getSigner(): SignerInterface
    {
        return $this->signer ?? NullSigner::instance();
    }
}
