<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Pagination\Generated\Pagination\Input;

use Smithy\Client\Pagination\PageSizePaginatedRequestInterface;
use Smithy\Client\Pagination\PaginatedRequestInterface;
use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Serde\ShapeSerializerInterface;
use Smithy\Core\Shape\FromMembersTrait;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Schemas;

final class ListMapsInput implements
    SerializableStructInterface,
    PaginatedRequestInterface,
    PageSizePaginatedRequestInterface
{
    use FromMembersTrait;

    public const SHAPE_ID = 'smithy.pagination#ListMapsInput';

    private static Schema $SCHEMA;
    private static Schema $SCHEMA_EXCLUSIVE_START_KEY;
    private static Schema $SCHEMA_LIMIT;

    /**
     * @param array<string, string>|null $exclusiveStartKey
     */
    public function __construct(
        public readonly ?array $exclusiveStartKey = null,
        public readonly ?int $limit = null
    ) {}

    /**
     * Get the shape schema.
     */
    public static function schema(): Schema
    {
        if (isset(self::$SCHEMA)) {
            return self::$SCHEMA;
        }
        $s = Schemas::listMapsInput();
        $m = $s->getMembersByIndex();
        self::$SCHEMA_EXCLUSIVE_START_KEY = $m[0];
        self::$SCHEMA_LIMIT = $m[1];
        return self::$SCHEMA = $s;
    }

    /**
     * Get the shape schema for this instance.
     */
    public function getSchema(): Schema
    {
        return self::schema();
    }

    /**
     * Get the pagination token.
     *
     * @return array<string, string>|null
     */
    public function getPaginationToken(): ?array
    {
        return $this->exclusiveStartKey;
    }

    /**
     * Create a copy with a pagination token.
     *
     * @param string|array<array-key, mixed>|null $token Token of type `array<string, string>|null`.
     */
    public function withPaginationToken(string|array|null $token): self
    {
        self::schema();

        return $this->withMemberValue(self::$SCHEMA_EXCLUSIVE_START_KEY, $token);
    }

    /**
     * Get the pagination page size.
     */
    public function getPaginationPageSize(): ?int
    {
        return $this->limit;
    }

    /**
     * Create a copy with a pagination page size.
     */
    public function withPaginationPageSize(int $pageSize): self
    {
        self::schema();

        return $this->withMemberValue(self::$SCHEMA_LIMIT, $pageSize);
    }

    /**
     * Serialize the shape to the desired wire format.
     */
    public function serialize(ShapeSerializerInterface $serializer, int $idx): void
    {
        $serializer->serializeStruct(self::schema(), $this, $idx);
    }

    /**
     * Serialize the shape members to the desired wire format.
     */
    public function serializeMembers(ShapeSerializerInterface $serializer): void
    {
        if (isset($this->exclusiveStartKey)) {
            $serializer->serializeMap(self::$SCHEMA_EXCLUSIVE_START_KEY, $this->exclusiveStartKey, 0);
        }
        if (isset($this->limit)) {
            $serializer->serializeInteger(self::$SCHEMA_LIMIT, $this->limit, 1);
        }
    }

    /**
     * Get a modeled member value.
     */
    public function getMemberValue(Schema $member): mixed
    {
        return match ($member->memberIndex) {
            0 => $this->exclusiveStartKey,
            1 => $this->limit,
            default => null,
        };
    }

    /**
     * Return a copy with one member replaced.
     */
    public function withMemberValue(Schema $member, mixed $value): static
    {
        $members = [
            $this->exclusiveStartKey,
            $this->limit
        ];
        $members[$member->memberIndex] = $value;

        return new self(...$members);
    }

}
