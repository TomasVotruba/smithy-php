<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Auth\Aws;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Smithy\Auth\Aws\{
    AwsCredentials,
    StaticCredentialProvider
};

#[CoversClass(StaticCredentialProvider::class)]
final class StaticCredentialProviderTest extends TestCase
{
    public function testReturnsConfiguredCredentials(): void
    {
        $credentials = new AwsCredentials('AKID', 'SECRET');
        $provider = new StaticCredentialProvider($credentials);

        self::assertSame($credentials, $provider->resolveIdentity()->unwrap());
    }

    public function testInvalidationKeepsCredentialsAndIsUnsupported(): void
    {
        $credentials = new AwsCredentials('AKID', 'SECRET');
        $provider = new StaticCredentialProvider($credentials);

        $provider->invalidate($credentials);

        self::assertSame($credentials, $provider->resolveIdentity()->unwrap());
        self::assertFalse($provider->isInvalidationSupported());
    }
}
