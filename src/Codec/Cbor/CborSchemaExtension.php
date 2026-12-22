<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Codec\Cbor;

use Smithy\Core\Serde\{
    Schema,
    TimestampFormat
};

/**
 * Store precomputed CBOR metadata for a schema.
 */
final readonly class CborSchemaExtension
{
    public function __construct(
        /** Encoded CBOR member name, or null for non-members. */
        public ?string $memberNameBytes = null,

        /**
         * Member schemas in ascending memberIndex order.
         *
         * @var list<Schema>
         */
        public array $orderedMemberSchemas = [],

        /**
         * Member indices parallel to orderedMemberSchemas.
         *
         * @var list<int>
         */
        public array $orderedMemberIndexes = [],

        /**
         * Member shape types parallel to orderedMemberSchemas.
         *
         * @var list<int>
         */
        public array $orderedMemberTypes = [],

        /**
         * Raw member-name bytes in ascending memberIndex order.
         *
         * @var list<string>
         */
        public array $orderedMemberNameBytes = [],

        /**
         * Name lengths parallel to orderedMemberNameBytes.
         *
         * @var list<int>
         */
        public array $orderedMemberNameLengths = [],

        /**
         * Schema-order slots by raw member-name bytes.
         *
         * @var array<string, int>
         */
        public array $memberSlotByName = [],

        /** Longest raw member-name length, in bytes. */
        public int $maxMemberNameLength = 0,

        /**
         * Packed short-name lookup table for 1-byte names.
         *
         * @var array<int, int>
         */
        public array $orderedMemberLookup1 = [],

        /**
         * Packed short-name lookup table for 2-byte names.
         *
         * @var array<int, int>
         */
        public array $orderedMemberLookup2 = [],

        /**
         * Packed short-name lookup table for 3-byte names.
         *
         * @var array<int, int>
         */
        public array $orderedMemberLookup3 = [],

        /**
         * Packed short-name lookup table for 4-byte names.
         *
         * @var array<int, int>
         */
        public array $orderedMemberLookup4 = [],

        /**
         * Resolved target classes parallel to orderedMemberSchemas.
         *
         * @var list<?string>
         */
        public array $orderedMemberResolvedTargetClasses = [],

        /**
         * Resolved target schemas parallel to orderedMemberSchemas.
         *
         * @var list<?Schema>
         */
        public array $orderedMemberResolvedTargetSchemas = [],

        /**
         * Encoded field names by memberIndex.
         *
         * @var array<int, string>
         */
        public array $fieldNameTable = [],

        /** Cached member count. */
        public int $memberCount = 0,

        /**
         * Null-filled member template.
         *
         * @var array<int, mixed>
         */
        public array $membersTemplate = [],

        /** Cached list-member type. */
        public ?int $listMemberType = null,

        /** Resolved list-member schema. */
        public ?Schema $listMemberSchema = null,

        /** Resolved target class for list members. */
        public ?string $listMemberResolvedTargetClass = null,

        /** Resolved target schema for list members. */
        public ?Schema $listMemberResolvedTargetSchema = null,

        /** Precomputed union metadata for union-typed list members. */
        public ?self $listMemberUnionInfo = null,

        /** Explicit timestamp format for timestamp list members. */
        public ?TimestampFormat $listMemberTimestampFormat = null,

        /** Whether a list or map schema is sparse. */
        public bool $sparse = false,

        /** Resolved map value schema. */
        public ?Schema $mapValueSchema = null,

        /** Cached map-value type. */
        public ?int $mapValueType = null,

        /** Resolved target class for map values. */
        public ?string $mapValueResolvedTargetClass = null,

        /** Resolved target schema for map values. */
        public ?Schema $mapValueResolvedTargetSchema = null,

        /** Precomputed union metadata for union-typed map values. */
        public ?self $mapValueUnionInfo = null,

        /** Explicit timestamp format for timestamp map values. */
        public ?TimestampFormat $mapValueTimestampFormat = null,

        /** Explicit timestamp format for timestamp schemas. */
        public ?TimestampFormat $timestampFormat = null,

        /** Resolved target class for member schemas. */
        public ?string $resolvedTargetClass = null,

        /** Resolved target schema for recursive stub members. */
        public ?Schema $resolvedTargetSchema = null,

        /**
         * Complete union decode entries in member-index order.
         *
         * @var list<array{
         *     0: int,
         *     1: string,
         *     2: int,
         *     3: Schema,
         *     4: ?string,
         *     5: ?Schema
         * }>
         */
        public array $unionDecodeEntries = [],

        /**
         * Complete union encode metadata by member name.
         *
         * @var array<string, array{
         *     0: int,
         *     1: int,
         *     2: Schema,
         *     3: string,
         *     4: ?string,
         *     5: ?Schema
         * }>
         */
        public array $unionEncodeByMemberName = [],

        /**
         * Complete union encode metadata by member index.
         *
         * @var array<int, array{
         *     0: int,
         *     1: int,
         *     2: Schema,
         *     3: string,
         *     4: ?string,
         *     5: ?Schema
         * }>
         */
        public array $unionEncodeByMemberIndex = [],

        /** Whether the generated union supports indexed construction. */
        public bool $hasIndexedUnionFactory = false
    ) {}
}
