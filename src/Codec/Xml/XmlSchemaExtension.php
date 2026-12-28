<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Codec\Xml;

use Smithy\Core\Serde\Schema;
use Smithy\Core\Shape\ShapeType;
use Smithy\Core\Serde\TimestampFormat;

/**
 * Store precomputed XML metadata for a schema.
 *
 * Computed once on first access via schema extensions and cached for the
 * lifetime of the schema.
 *
 * @internal Codec-specific metadata attached to XML schemas. External code
 *           should not rely on this field layout.
 *
 * @phpstan-type XmlChildMember array{0: 0, 1: int, 2: Schema, 3: int, 4?: TimestampFormat}
 *     |array{0: 2, 1: int, 2: Schema, 3: ?Schema}
 *     |array{0: 3, 1: int, 2: Schema, 3: string, 4: string, 5: ?Schema}
 */
final readonly class XmlSchemaExtension
{
    /**
     * Component-type discriminants for {@see $memberComponentTypes}.
     *
     * Encoded as `int` so the serializer can dispatch with a literal-int
     * switch (matching the project-wide {@see Schema::$type} idiom. Opcache
     * emits a packed jump table).
     */
    public const COMPONENT_ELEMENT = 0;
    public const COMPONENT_ATTRIBUTE = 1;
    public const COMPONENT_ELEMENT_WITH_NAMESPACE = 2;

    public function __construct(
        /** Resolved element name for this struct (xmlName ?? shape name) */
        public string $xmlName = '',
        /** @var array{uri: string, prefix?: string}|null Resolved namespace */
        public ?array $xmlNamespace = null,
        /** @var array<int, string> memberIndex -> XML wire name */
        public array $memberWireNames = [],
        /** @var array<string, Schema> attrXmlName -> pre-filtered xmlAttribute member */
        public array $attributeMembers = [],
        /**
         * @var list<array{0: string, 1: int, 2: int, 3?: TimestampFormat}>
         */
        public array $attributeDeserMembers = [],
        /** @var array<string, Schema> elementXmlName -> element member, flattened ones included */
        public array $elementMembers = [],
        /** @var array<string, array{member: Schema, listMember: ?Schema}> keyed by flatName */
        public array $flattenedLists = [],
        /**
         * @var array<string, array{member: Schema, keyName: string, valueName: string, mapValue: ?Schema}>
         *      keyed by flatName
         */
        public array $flattenedMaps = [],
        /**
         * @var array<string, XmlChildMember>
         *     xmlName -> [kind, memberIndex, memberSchema, ...payload]
         *     kind 0 => [0, memberIndex, memberSchema, shapeType,
         *     ?TimestampFormat]
         *     kind 2 => [2, memberIndex, memberSchema, listMemberSchema]
         *     kind 3 => [3, memberIndex, memberSchema, keyName,
         *     valueName, mapValueSchema]
         */
        public array $childMembers = [],
        /**
         * @var list<array{0: string, 1: XmlChildMember}>
         */
        public array $orderedChildMembers = [],
        /** Cached count of `orderedChildMembers`. */
        public int $childMemberCount = 0,

        /**
         * @var array<int, int>
         */
        public array $memberComponentTypes = [],
        /**
         * @var array<int, array{0: string, 1: string, 2: string}>
         */
        public array $nsAttrs = [],
        /** True when the struct has one or more `@xmlAttribute` members. */
        public bool $hasAttributes = false,
        /** True when any element member carries a per-member namespace. */
        public bool $hasElementsWithNamespace = false,
        /**
         * @var array<int, TimestampFormat>
         *     memberIndex -> TimestampFormat enum for timestamp members
         */
        public array $tsFormats = [],
        /** Cached member count for structure and union schemas. */
        public int $memberCount = 0,
        /**
         * @var array<int, null>
         */
        public array $membersTemplate = [],
        /** Whether this member should be written as an XML attribute */
        public bool $isAttribute = false,
        /** Timestamp format for timestamp members, or null otherwise. */
        public ?TimestampFormat $timestampFormat = null,
        /**
         * mediaType trait value for httpPayload content-type resolution.
         */
        public ?string $mediaType = null,
        /** Resolved child element name for list items */
        public ?string $listMemberName = null,
        /** Whether this list is flattened */
        public bool $flattened = false,
        /** List member `ShapeType` stored as its int value. */
        public ?int $listMemberType = null,
        /** List member schema, or null when absent. */
        public ?Schema $listMemberSchema = null,
        /**
         * @var array{uri: string, prefix?: string}|null
         */
        public ?array $listMemberNamespace = null,
        /** Timestamp format for timestamp list members, or null otherwise. */
        public ?TimestampFormat $listMemberTimestampFormat = null,
        /** Nested extension for list members that need recursive reads. */
        public ?XmlSchemaExtension $listMemberExtension = null,
        /**
         * XML wire name to packed union decode metadata.
         *
         * @var array<string, array{0: int, 1: Schema}>
         */
        public array $unionMembersByXmlName = [],
        /**
         * @var array<string, Schema> memberName -> memberSchema for union
         *      variant lookup in serialization
         */
        public array $unionMembersByName = [],
        /**
         * Member index to member schema for indexed union serialization.
         *
         * @var array<int, Schema>
         */
        public array $unionMembersByIndex = [],
        /** Whether the generated union supports indexed construction. */
        public bool $hasIndexedUnionFactory = false,
        /** Resolved key element name */
        public ?string $mapKeyName = null,
        /** Resolved value element name */
        public ?string $mapValueName = null,
        /** Entry wrapper name ("entry" or flattened name) */
        public ?string $mapEntryName = null,
        /**
         * Pre-resolved map value Schema. Saves a `getMapValue()` call on every
         * map-of-X deserialize iteration.
         */
        public ?Schema $mapValueSchema = null,
        /** Timestamp format for timestamp map values, or null otherwise. */
        public ?TimestampFormat $mapValueTimestampFormat = null,
        /** Nested extension for map values that need recursive reads. */
        public ?XmlSchemaExtension $mapValueExtension = null,
        /** @var class-string|null */
        public ?string $resolvedTargetClass = null,
        /** Resolved target schema for recursive member references. */
        public ?Schema $resolvedTargetSchema = null,
    ) {}
}
