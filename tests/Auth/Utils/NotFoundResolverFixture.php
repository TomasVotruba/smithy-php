<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Auth\Utils;

use Smithy\Auth\{
    IdentityInterface,
    IdentityResolverInterface,
    IdentityResult
};

/**
 * Test resolver that always reports an expected identity miss.
 *
 * @implements IdentityResolverInterface<never>
 */
final readonly class NotFoundResolverFixture implements IdentityResolverInterface
{
    public function __construct(private string $message) {}

    public function resolveIdentity(array $properties = []): IdentityResult
    {
        return IdentityResult::notFound(self::class, $this->message);
    }

    public function invalidate(IdentityInterface $rejectedIdentity): void {}

    public function isInvalidationSupported(): bool
    {
        return false;
    }
}
