<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Codec\Json\Fixture;

use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\ShapeSerializerInterface;
use Smithy\Core\Shape\UnionInterface;

/**
 * Test union whose `outer` member holds a struct with big numbers.
 */
final readonly class JsonObjectUnionFixture implements UnionInterface
{
    public function __construct(private object $value) {}

    public function getSchema(): Schema
    {
        return JsonBigNumberStructFixture::schema();
    }

    public function serialize(ShapeSerializerInterface $serializer, int $idx): void {}

    public function getMemberIndex(): int
    {
        return 0;
    }

    public function tag(): string
    {
        return 'outer';
    }

    public function value(): mixed
    {
        return $this->value;
    }
}
