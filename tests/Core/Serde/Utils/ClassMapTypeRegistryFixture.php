<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Core\Serde\Utils;

use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\TypeRegistryDeserializeTrait;
use Smithy\Core\Serde\TypeRegistryInterface;

/**
 * Test registry that maps shape IDs to generated classes.
 */
final readonly class ClassMapTypeRegistryFixture implements TypeRegistryInterface
{
    use TypeRegistryDeserializeTrait;

    /** @param array<string, class-string> $classes */
    public function __construct(private array $classes) {}

    public function schemaFor(string $shapeId): ?Schema
    {
        $class = $this->classes[$shapeId] ?? null;

        return $class !== null && \method_exists($class, 'schema')
            ? $class::schema()
            : null;
    }

    public function classFor(string $shapeId): ?string
    {
        return $this->classes[$shapeId] ?? null;
    }
}
