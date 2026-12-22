<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\ProtocolTests\RestJson\Shape;

use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Serde\ShapeSerializerInterface;
use Smithy\Core\Shape\Document\DocumentInterface;
use Smithy\Core\Shape\FromMembersTrait;
use Smithy\ProtocolTests\RestJson\Schemas;

final class DocumentTypeInputOutput implements SerializableStructInterface
{
    use FromMembersTrait;

    public const SHAPE_ID = 'aws.protocoltests.restjson#DocumentTypeInputOutput';

    private static Schema $SCHEMA;
    private static Schema $SCHEMA_STRING_VALUE;
    private static Schema $SCHEMA_DOCUMENT_VALUE;

    public function __construct(
        public readonly ?string $stringValue = null,
        public readonly ?DocumentInterface $documentValue = null
    ) {}

    /**
     * Get the shape schema.
     */
    public static function schema(): Schema
    {
        if (isset(self::$SCHEMA)) {
            return self::$SCHEMA;
        }
        $s = Schemas::documentTypeInputOutput();
        $m = $s->getMembersByIndex();
        self::$SCHEMA_STRING_VALUE = $m[0];
        self::$SCHEMA_DOCUMENT_VALUE = $m[1];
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
        if (isset($this->stringValue)) {
            $serializer->serializeString(self::$SCHEMA_STRING_VALUE, $this->stringValue, 0);
        }
        if (isset($this->documentValue)) {
            $serializer->serializeDocument(self::$SCHEMA_DOCUMENT_VALUE, $this->documentValue, 1);
        }
    }

    /**
     * Get a modeled member value.
     */
    public function getMemberValue(Schema $member): mixed
    {
        return match ($member->memberIndex) {
            0 => $this->stringValue,
            1 => $this->documentValue,
            default => null,
        };
    }

    /**
     * Return a copy with one member replaced.
     */
    public function withMemberValue(Schema $member, mixed $value): static
    {
        $members = [
            $this->stringValue,
            $this->documentValue
        ];
        $members[$member->memberIndex] = $value;

        return new self(...$members);
    }

}
