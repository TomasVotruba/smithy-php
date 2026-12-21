<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

use Smithy\Codec\Cbor\CborCodec;
use Smithy\Codec\Cbor\CborCodecSettings;
use Smithy\Codec\Exception\CodecException;
use Smithy\Core\Serde\TimestampFormat;
use Smithy\Tests\Fuzz\Harness\ProtocolModel;
use Smithy\Tests\Fuzz\Harness\Target;
use Smithy\Http\Message\StringRequestStream;

require __DIR__ . '/../../../vendor/autoload.php';

// Input: one selector byte for the response shape, then CBOR bytes.
$model = ProtocolModel::named('rpcv2-cbor');
$codec = new CborCodec(new CborCodecSettings(
    defaultTimestampFormat: TimestampFormat::EpochSeconds,
    honorTimestampFormatTrait: false
));

Target::register(
    get_defined_vars(),
    static function (string $input) use ($model, $codec): void {
        if ($input === '') {
            return;
        }

        $schema = $model->schema(ord($input[0]));
        $members = $codec->createMembersBuffer($schema);
        $codec->createDeserializer(new StringRequestStream(substr($input, 1)))
            ->deserialize($schema, $members);
    },
    [CodecException::class],
    maxLen: 1024
);
