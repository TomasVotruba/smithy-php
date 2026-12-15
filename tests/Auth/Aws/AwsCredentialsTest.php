<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Auth\Aws;

use Smithy\Auth\Aws\AwsCredentials;
use Smithy\Auth\Aws\AwsCredentialsIdentityInterface;
use PHPUnit\Framework\TestCase;
use Smithy\Auth\IdentityInterface;

/**
 * Unit tests for {@see AwsCredentials}. Also serve as the contract test
 * for the {@see AwsCredentialsIdentityInterface} interface — the value class is
 * the canonical implementation and consumers depend on the getters
 * returning the exact same values as the readonly properties.
 */
final class AwsCredentialsTest extends TestCase
{
    public function testImplementsIdentityInterfaces(): void
    {
        $creds = new AwsCredentials('AKID', 'SECRET');
        $this->assertInstanceOf(AwsCredentialsIdentityInterface::class, $creds);
        $this->assertInstanceOf(IdentityInterface::class, $creds);
    }

    public function testAccessorsReturnConstructedValues(): void
    {
        $creds = new AwsCredentials('AKID', 'SECRET', 'TOKEN', 1234.5, '123456789012');

        $this->assertSame('AKID', $creds->getAccessKeyId());
        $this->assertSame('SECRET', $creds->getSecretAccessKey());
        $this->assertSame('123456789012', $creds->getAccountId());
        $this->assertSame('TOKEN', $creds->getSessionToken());
        $this->assertSame(1234.5, $creds->getExpirationTime());
    }

    public function testGettersMirrorPublicProperties(): void
    {
        $creds = new AwsCredentials('AKID', 'SECRET', 'TOKEN', 1234.5, '123456789012');

        // Both views must always agree — internal callers may use either.
        $this->assertSame($creds->accessKeyId, $creds->getAccessKeyId());
        $this->assertSame($creds->secretAccessKey, $creds->getSecretAccessKey());
        $this->assertSame($creds->accountId, $creds->getAccountId());
        $this->assertSame($creds->sessionToken, $creds->getSessionToken());
        $this->assertSame($creds->expiration, $creds->getExpirationTime());
    }

    public function testOptionalFieldsDefaultToNull(): void
    {
        $creds = new AwsCredentials('AKID', 'SECRET');

        $this->assertNull($creds->getAccountId());
        $this->assertNull($creds->getSessionToken());
        $this->assertNull($creds->getExpirationTime());
    }

    public function testRedactsDebugOutput(): void
    {
        $creds = new AwsCredentials('AKID', 'SECRET', 'TOKEN', 1234.5, '123456789012');

        $this->assertSame(
            [
                'accessKeyId' => 'AKID',
                'secretAccessKey' => '***REDACTED***',
                'sessionToken' => '***REDACTED***',
                'expiration' => 1234.5,
                'accountId' => '123456789012'
            ],
            $creds->__debugInfo()
        );

        \ob_start();
        \var_dump($creds);
        $dumped = (string) \ob_get_clean();
        foreach ([\print_r($creds, true), $dumped] as $output) {
            $this->assertStringContainsString('***REDACTED***', $output);
            $this->assertStringNotContainsString('SECRET', $output);
            $this->assertStringNotContainsString('TOKEN', $output);
        }
    }

    public function testDebugOutputOmitsMarkerForAbsentSessionToken(): void
    {
        $creds = new AwsCredentials('AKID', 'SECRET');

        $this->assertNull($creds->__debugInfo()['sessionToken']);
    }

    public function testRedactsSerializedRepresentation(): void
    {
        $serialized = \serialize(new AwsCredentials('AKID', 'SECRET', 'TOKEN'));

        $this->assertStringContainsString('***REDACTED***', $serialized);
        $this->assertStringNotContainsString('SECRET', $serialized);
        $this->assertStringNotContainsString('TOKEN', $serialized);
    }

    public function testRejectsSerializedRestoration(): void
    {
        $serialized = \serialize(new AwsCredentials('AKID', 'SECRET'));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('cannot be restored');

        \unserialize($serialized);
    }
}
