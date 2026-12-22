<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\ProtocolTests\RestJson\Input;

use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Serde\ShapeSerializerInterface;
use Smithy\Core\Shape\FromMembersTrait;
use Smithy\ProtocolTests\RestJson\Schemas;

final class QueryParamsAsStringListMapInput implements SerializableStructInterface
{
    use FromMembersTrait;

    public const SHAPE_ID = 'aws.protocoltests.restjson#QueryParamsAsStringListMapInput';

    private static Schema $SCHEMA;
    private static Schema $SCHEMA_QUX;
    private static Schema $SCHEMA_FOO;

    /**
     * @param array<string, list<string>>|null $foo
     */
    public function __construct(
        public readonly ?string $qux = null,
        public readonly ?array $foo = null
    ) {}

    /**
     * Get the shape schema.
     */
    public static function schema(): Schema
    {
        if (isset(self::$SCHEMA)) {
            return self::$SCHEMA;
        }
        $s = Schemas::queryParamsAsStringListMapInput();
        $m = $s->getMembersByIndex();
        self::$SCHEMA_QUX = $m[0];
        self::$SCHEMA_FOO = $m[1];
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
        if (isset($this->qux)) {
            $serializer->serializeString(self::$SCHEMA_QUX, $this->qux, 0);
        }
        if (isset($this->foo)) {
            $serializer->serializeMap(self::$SCHEMA_FOO, $this->foo, 1);
        }
    }

    /**
     * Get a modeled member value.
     */
    public function getMemberValue(Schema $member): mixed
    {
        return match ($member->memberIndex) {
            0 => $this->qux,
            1 => $this->foo,
            default => null,
        };
    }

    /**
     * Return a copy with one member replaced.
     */
    public function withMemberValue(Schema $member, mixed $value): static
    {
        $members = [
            $this->qux,
            $this->foo
        ];
        $members[$member->memberIndex] = $value;

        return new self(...$members);
    }

}
