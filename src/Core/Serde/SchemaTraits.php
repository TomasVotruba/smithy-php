<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Core\Serde;

/**
 * Lists the model traits that schemas retain.
 *
 * Generated schemas and schemas loaded from a model by
 * {@see SchemaConverter} both read these lists, so a trait present on one
 * is present on the other. Service schemas retain every trait of the
 * service shape. Traits registered through `CodegenSettings` (generated)
 * or {@see SchemaTraitRegistry::register()} (loaded) extend the lists.
 *
 * @internal
 */
final class SchemaTraits
{
    /**
     * Trait shape IDs mapped to their dense `Schema::T_*` keys, kept on
     * every shape and member.
     */
    public const INDEX_BY_ID = [
        'smithy.api#xmlName' => Schema::T_XML_NAME,
        'smithy.api#xmlNamespace' => Schema::T_XML_NAMESPACE,
        'smithy.api#xmlAttribute' => Schema::T_XML_ATTRIBUTE,
        'smithy.api#xmlFlattened' => Schema::T_XML_FLATTENED,
        'smithy.api#timestampFormat' => Schema::T_TIMESTAMP_FORMAT,
        'smithy.api#httpHeader' => Schema::T_HTTP_HEADER,
        'smithy.api#httpLabel' => Schema::T_HTTP_LABEL,
        'smithy.api#httpPayload' => Schema::T_HTTP_PAYLOAD,
        'smithy.api#httpPrefixHeaders' => Schema::T_HTTP_PREFIX_HEADERS,
        'smithy.api#httpQuery' => Schema::T_HTTP_QUERY,
        'smithy.api#httpQueryParams' => Schema::T_HTTP_QUERY_PARAMS,
        'smithy.api#httpResponseCode' => Schema::T_HTTP_RESPONSE_CODE,
        'smithy.api#jsonName' => Schema::T_JSON_NAME,
        'smithy.api#mediaType' => Schema::T_MEDIA_TYPE,
        'smithy.api#required' => Schema::T_REQUIRED,
        'smithy.api#sparse' => Schema::T_SPARSE,
        'smithy.api#streaming' => Schema::T_STREAMING,
        'smithy.api#idempotencyToken' => Schema::T_IDEMPOTENCY_TOKEN,
        'smithy.api#sensitive' => Schema::T_SENSITIVE,
        'smithy.api#error' => Schema::T_ERROR,
        'smithy.api#readonly' => Schema::T_READ_ONLY,
        'smithy.api#idempotent' => Schema::T_IDEMPOTENT,
        'smithy.api#retryable' => Schema::T_RETRYABLE
    ];

    /**
     * Trait shape IDs mapped to their dense keys, kept on operations only.
     */
    public const OPERATION_INDEX_BY_ID = [
        'smithy.api#http' => Schema::T_HTTP,
        'smithy.api#errors' => Schema::T_ERRORS,
        'smithy.api#httpChecksumRequired' =>
            Schema::T_HTTP_CHECKSUM_REQUIRED,
        'smithy.api#requestCompression' => Schema::T_REQUEST_COMPRESSION,
        'smithy.api#paginated' => Schema::T_PAGINATED,
        'smithy.waiters#waitable' => Schema::T_WAITABLE
    ];

    /**
     * Every dense trait key by shape ID.
     */
    public const KEY_BY_ID = self::INDEX_BY_ID + self::OPERATION_INDEX_BY_ID;

    /**
     * Traits kept on a structure's own schema.
     */
    public const STRUCTURE_ROOT_BY_ID = [
        'smithy.api#xmlName',
        'smithy.api#xmlNamespace',
        'smithy.api#error',
        'smithy.api#retryable',
        'smithy.api#sensitive'
    ];

    /**
     * Traits kept on a union's own schema.
     */
    public const UNION_ROOT_BY_ID = ['smithy.api#sensitive'];

    /**
     * Traits kept on an enum's or intEnum's own schema.
     */
    public const ENUM_ROOT_BY_ID = [
        'smithy.api#xmlName',
        'smithy.api#xmlNamespace'
    ];

    /**
     * Traits that a member takes from its target shape when it does not
     * set them itself.
     */
    public const PROPAGATE_BY_ID = [
        'smithy.api#timestampFormat',
        'smithy.api#xmlNamespace',
        'smithy.api#xmlAttribute',
        'smithy.api#streaming',
        // The HTTP binding reads @mediaType off the member to detect base64
        // encoding on @httpHeader members.
        'smithy.api#mediaType',
        // @sparse lives on the list or map shape, and the serializer only
        // sees the member schema.
        'smithy.api#sparse',
        // Redaction checks read @sensitive off the member without
        // resolving its target.
        'smithy.api#sensitive'
    ];

    /**
     * Traits read by shape ID from the member's own declaration.
     */
    public const DIRECT_MEMBER_BY_ID = [
        'smithy.rules#contextParam' => true
    ];

    /**
     * Traits read by shape ID from the operation's own declaration.
     */
    public const DIRECT_OPERATION_BY_ID = [
        'smithy.api#endpoint' => true,
        'smithy.rules#operationContextParams' => true,
        'smithy.rules#staticContextParams' => true
    ];

    /**
     * Traits that only loaded schemas retain. The dynamic client reads
     * them to apply member defaults and unsigned payloads; generated
     * schemas leave them out.
     */
    public const DYNAMIC_ONLY_BY_ID = [
        'smithy.api#default' => true,
        'smithy.api#clientOptional' => true,
        'smithy.api#input' => true,
        'aws.auth#unsignedPayload' => true
    ];

    private function __construct() {}
}
