<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

use Smithy\Codec\Exception\CodecException;
use Smithy\Codec\Xml\XmlCodec;
use Smithy\Codec\Xml\XmlCodecSettings;
use Smithy\Core\Serde\TimestampFormat;
use Smithy\Tests\Fuzz\Harness\ProtocolModel;
use Smithy\Tests\Fuzz\Harness\Target;
use Smithy\Http\Message\StringRequestStream;

require __DIR__ . '/../../../vendor/autoload.php';

// Input: one selector byte for the response shape, then XML text.
// Differential: the codec accepts a document exactly when ext-dom parses it
// with the same libxml options.
$model = ProtocolModel::named('rest-xml');
$codec = new XmlCodec(
    new XmlCodecSettings(defaultTimestampFormat: TimestampFormat::DateTime)
);

Target::register(
    get_defined_vars(),
    static function (string $input) use ($model, $codec): void {
        if ($input === '') {
            return;
        }

        $payload = substr($input, 1);
        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $parsable = $payload !== '' && $dom->loadXML(
            $payload,
            LIBXML_NOBLANKS | LIBXML_NONET | LIBXML_COMPACT
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        try {
            $deserializer = $codec->createDeserializer(
                new StringRequestStream($payload)
            );
        } catch (CodecException $e) {
            if ($parsable) {
                throw new AssertionError(
                    'Rejected XML that ext-dom accepts: ' . $e->getMessage(),
                    previous: $e
                );
            }

            throw $e;
        }

        if (!$parsable) {
            throw new AssertionError('Accepted XML that ext-dom rejects.');
        }

        $schema = $model->schema(ord($input[0]));
        $members = $codec->createMembersBuffer($schema);
        $deserializer->deserialize($schema, $members);
    },
    [CodecException::class],
    maxLen: 2048
);
