<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\ProtocolTests\RestJson\Exception;

use Smithy\Core\Exception\ErrorFault;
use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Serde\ShapeSerializerInterface;
use Smithy\Core\Shape\FromMembersTrait;
use Smithy\ProtocolTests\RestJson\Schemas;
use Smithy\ProtocolTests\RestJson\Shape\ComplexNestedErrorData;

/**
 * This error is thrown when a request is invalid.
 */
final class ComplexErrorException extends RestJsonException implements SerializableStructInterface
{
    use FromMembersTrait;

    public const SHAPE_ID = 'aws.protocoltests.restjson#ComplexError';

    private static Schema $SCHEMA;
    private static Schema $SCHEMA_HEADER;
    private static Schema $SCHEMA_TOP_LEVEL;
    private static Schema $SCHEMA_NESTED;

    public function __construct(
        public readonly ?string $header = null,
        public readonly ?string $topLevel = null,
        public readonly ?ComplexNestedErrorData $nested = null
    ) {
        parent::__construct('', ErrorFault::Client);
    }

    /**
     * Get the shape schema.
     */
    public static function schema(): Schema
    {
        if (isset(self::$SCHEMA)) {
            return self::$SCHEMA;
        }
        $s = Schemas::complexErrorException();
        $m = $s->getMembersByIndex();
        self::$SCHEMA_HEADER = $m[0];
        self::$SCHEMA_TOP_LEVEL = $m[1];
        self::$SCHEMA_NESTED = $m[2];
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
        if (isset($this->header)) {
            $serializer->serializeString(self::$SCHEMA_HEADER, $this->header, 0);
        }
        if (isset($this->topLevel)) {
            $serializer->serializeString(self::$SCHEMA_TOP_LEVEL, $this->topLevel, 1);
        }
        if (isset($this->nested)) {
            $serializer->serializeStruct(self::$SCHEMA_NESTED, $this->nested, 2);
        }
    }

    /**
     * Get a modeled member value.
     */
    public function getMemberValue(Schema $member): mixed
    {
        return match ($member->memberIndex) {
            0 => $this->header,
            1 => $this->topLevel,
            2 => $this->nested,
            default => null,
        };
    }

    /**
     * Return a copy with one member replaced.
     */
    public function withMemberValue(Schema $member, mixed $value): static
    {
        $members = [
            $this->header,
            $this->topLevel,
            $this->nested
        ];
        $members[$member->memberIndex] = $value;

        return new self(...$members);
    }

}
