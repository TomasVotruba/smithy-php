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

final class OmitsNullSerializesEmptyStringInput implements SerializableStructInterface
{
    use FromMembersTrait;

    public const SHAPE_ID = 'aws.protocoltests.restjson#OmitsNullSerializesEmptyStringInput';

    private static Schema $SCHEMA;
    private static Schema $SCHEMA_NULL_VALUE;
    private static Schema $SCHEMA_EMPTY_STRING;

    public function __construct(
        public readonly ?string $nullValue = null,
        public readonly ?string $emptyString = null
    ) {}

    /**
     * Get the shape schema.
     */
    public static function schema(): Schema
    {
        if (isset(self::$SCHEMA)) {
            return self::$SCHEMA;
        }
        $s = Schemas::omitsNullSerializesEmptyStringInput();
        $m = $s->getMembersByIndex();
        self::$SCHEMA_NULL_VALUE = $m[0];
        self::$SCHEMA_EMPTY_STRING = $m[1];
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
        if (isset($this->nullValue)) {
            $serializer->serializeString(self::$SCHEMA_NULL_VALUE, $this->nullValue, 0);
        }
        if (isset($this->emptyString)) {
            $serializer->serializeString(self::$SCHEMA_EMPTY_STRING, $this->emptyString, 1);
        }
    }

    /**
     * Get a modeled member value.
     */
    public function getMemberValue(Schema $member): mixed
    {
        return match ($member->memberIndex) {
            0 => $this->nullValue,
            1 => $this->emptyString,
            default => null,
        };
    }

    /**
     * Return a copy with one member replaced.
     */
    public function withMemberValue(Schema $member, mixed $value): static
    {
        $members = [
            $this->nullValue,
            $this->emptyString
        ];
        $members[$member->memberIndex] = $value;

        return new self(...$members);
    }

}
