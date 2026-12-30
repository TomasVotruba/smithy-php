<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Core\Serde;

use PHPUnit\Framework\TestCase;
use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\SchemaExtensionKey;
use Smithy\Core\Serde\SchemaExtensionProviderInterface;
use Smithy\Core\Shape\ShapeType;
use Smithy\Tests\Core\Serde\Utils\CountingExtensionProviderFixture;

final class SchemaExtensionTest extends TestCase
{
    public function testExtensionKeyAssignsUniqueIds(): void
    {
        $provider1 = $this->createStub(SchemaExtensionProviderInterface::class);
        $provider2 = $this->createStub(SchemaExtensionProviderInterface::class);
        $key1 = new SchemaExtensionKey($provider1);
        $key2 = new SchemaExtensionKey($provider2);
        $this->assertNotEquals($key1->id, $key2->id);
    }

    public function testGetExtensionCachesNullResults(): void
    {
        $provider = new CountingExtensionProviderFixture();
        $key = new SchemaExtensionKey($provider);
        $schema = new Schema(id: 'test#Foo', type: ShapeType::Structure);

        $this->assertNull($schema->getExtension($key));
        $this->assertNull($schema->getExtension($key));
        $this->assertSame(1, $provider->calls);
    }

    public function testGetExtensionComputesOnceAndCaches(): void
    {
        $provider = new CountingExtensionProviderFixture('computed_');

        $key = new SchemaExtensionKey($provider);
        $schema = new Schema(id: 'test#Bar', type: ShapeType::Structure);

        // First call computes
        $result1 = $schema->getExtension($key);
        $this->assertEquals('computed_test#Bar', $result1);
        $this->assertSame(1, $provider->calls);

        // Second call returns cached
        $result2 = $schema->getExtension($key);
        $this->assertEquals('computed_test#Bar', $result2);
        $this->assertSame(1, $provider->calls); // NOT incremented
    }

    public function testProviderCanReturnNull(): void
    {
        $provider = new CountingExtensionProviderFixture();
        $key = new SchemaExtensionKey($provider);

        $schema = new Schema(id: 'test#Baz', type: ShapeType::String_);
        $this->assertNull($schema->getExtension($key));
    }

}
