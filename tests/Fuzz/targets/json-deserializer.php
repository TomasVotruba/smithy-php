<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

use Smithy\Codec\Exception\CodecException;
use Smithy\Codec\Json\JsonCodec;
use Smithy\Tests\Fuzz\Harness\ProtocolModel;
use Smithy\Tests\Fuzz\Harness\Target;
use Smithy\Http\Message\StringRequestStream;

require __DIR__ . '/../../../vendor/autoload.php';

// Input: one selector byte for the response shape, then JSON text.
// Differential: the deserializer accepts a payload exactly when json_decode
// accepts it.
$model = ProtocolModel::named('rest-json');
$codec = new JsonCodec();

Target::register(
    get_defined_vars(),
    static function (string $input) use ($model, $codec): void {
        if ($input === '') {
            return;
        }

        $payload = substr($input, 1);
        $decodable = json_decode($payload, true, 512, JSON_BIGINT_AS_STRING)
            !== null || json_last_error() === JSON_ERROR_NONE;

        try {
            $deserializer = $codec->createDeserializer(
                new StringRequestStream($payload)
            );
        } catch (CodecException $e) {
            if ($decodable) {
                throw new AssertionError(
                    'Rejected JSON that json_decode accepts: '
                        . $e->getMessage(),
                    previous: $e
                );
            }

            throw $e;
        }

        if (!$decodable) {
            throw new AssertionError('Accepted JSON that json_decode rejects.');
        }

        $schema = $model->schema(ord($input[0]));
        $members = $codec->createMembersBuffer($schema);
        $deserializer->deserialize($schema, $members);
    },
    [CodecException::class],
    maxLen: 2048
);
