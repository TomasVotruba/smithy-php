<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Dynamic\Utils;

use Smithy\Core\Serde\{
    Schema,
    SerializableStructInterface,
    ShapeSerializerInterface
};

/**
 * Schema-backed typed structure used by document-factory tests.
 */
final readonly class SerializableStructFixture implements SerializableStructInterface
{
    /** @param array<int, mixed> $members Positional member values. */
    public function __construct(
        private Schema $schema,
        private array $members
    ) {}

    public function getSchema(): Schema
    {
        return $this->schema;
    }

    public function serialize(
        ShapeSerializerInterface $serializer,
        int $idx
    ): void
    {
    }

    public function serializeMembers(
        ShapeSerializerInterface $serializer
    ): void
    {
    }

    public function getMemberValue(Schema $member): mixed
    {
        return $this->members[$member->memberIndex ?? -1] ?? null;
    }

    public function withMemberValue(Schema $member, mixed $value): static
    {
        $members = $this->members;
        $members[$member->memberIndex ?? -1] = $value;

        return new self($this->schema, $members);
    }
}
