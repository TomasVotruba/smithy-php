<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Codec\Json;

use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\TimestampFormat;

/**
 * Store precomputed JSON metadata for a schema.
 */
final readonly class JsonSchemaExtension
{
    public function __construct(
        /** @var array<int, string> Member indices to wire names. */
        public array $wireNameByMemberIndex,

        /** @var array<int, string> Member indices to raw member names. */
        public array $rawWireNameByMemberIndex,

        /**
         * Packed decode metadata by wire name.
         *
         * @var array<string, array{0: int, 1: int, 2?: mixed}>
         */
        public array $memberDecodeByWireName,

        /**
         * Packed decode metadata by raw member name.
         *
         * @var array<string, array{0: int, 1: int, 2?: mixed}>
         */
        public array $rawMemberDecodeByWireName,

        /**
         * Ordered `[wireName, decodeEntry]` pairs for in-order lookup.
         *
         * @var list<array{0: string, 1: array{0: int, 1: int, 2?: mixed}}>
         */
        public array $orderedMembers,

        /**
         * Ordered raw `[memberName, decodeEntry]` pairs.
         *
         * @var list<array{0: string, 1: array{0: int, 1: int, 2?: mixed}}>
         */
        public array $rawOrderedMembers,

        /** Cached count of ordered members. */
        public int $orderedMemberCount,

        /** @var array<int, TimestampFormat> Timestamp formats by member index. */
        public array $timestampFormats,

        /** Whether this schema graph may emit a big number. */
        public bool $hasBigNumber,

        /** Cached struct or union member count. */
        public int $memberCount = 0,

        /**
         * Prebuilt null-filled member array.
         *
         * @var array<int, null>
         */
        public array $membersTemplate = [],

        /** Cached list member type. */
        public ?int $listMemberType = null,

        /** Resolved list-member timestamp format. */
        public ?TimestampFormat $listMemberTimestampFormat = null,

        /** @var class-string|null Resolved list-member enum target class. */
        public ?string $listMemberResolvedTargetClass = null,

        /** Precomputed union metadata for union-typed list members. */
        public ?self $listMemberUnionInfo = null,

        /** Cached map value type. */
        public ?int $mapValueType = null,

        /** Resolved map-value timestamp format. */
        public ?TimestampFormat $mapValueTimestampFormat = null,

        /** Whether this list or map schema is sparse. */
        public bool $sparse = false,

        /** Resolved timestamp-member format. */
        public ?TimestampFormat $memberTimestampFormat = null,

        /** @var class-string|null Resolved target class for enum, struct, or union members. */
        public ?string $resolvedTargetClass = null,

        /** @var class-string|null Resolved map-value enum target class. */
        public ?string $mapValueResolvedTargetClass = null,

        /** Precomputed union metadata for union-typed map values. */
        public ?self $mapValueUnionInfo = null,

        /** Canonical target schema for union members. */
        public ?Schema $resolvedTargetSchema = null,

        /**
         * Packed union decode metadata by wire name.
         *
         * @var array<string, array{0: int, 1: string, 2: int, 3?: mixed}>
         */
        public array $unionDecodeByWireName = [],

        /**
         * Packed union decode metadata by raw member name.
         *
         * @var array<string, array{0: int, 1: string, 2: int, 3?: mixed}>
         */
        public array $rawUnionDecodeByWireName = [],

        /**
         * Packed union encode metadata by member name.
         *
         * @var array<string, array{0: string, 1: int, 2?: mixed}>
         */
        public array $unionEncodeByMemberName = [],

        /**
         * Packed union encode metadata by member index.
         *
         * @var array<int, array{0: string, 1: int, 2?: mixed}>
         */
        public array $unionEncodeByMemberIndex = [],

        /**
         * Packed union encode metadata by raw member name.
         *
         * @var array<string, array{0: string, 1: int, 2?: mixed}>
         */
        public array $rawUnionEncodeByMemberName = [],

        /**
         * Raw packed union encode metadata by member index.
         *
         * @var array<int, array{0: string, 1: int, 2?: mixed}>
         */
        public array $rawUnionEncodeByMemberIndex = [],

        /** Whether the generated union supports indexed construction. */
        public bool $hasIndexedUnionFactory = false
    ) {}
}
