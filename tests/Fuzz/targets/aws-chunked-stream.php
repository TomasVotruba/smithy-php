<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

use Smithy\Auth\Aws\AwsChunkedRequestStream;
use Smithy\Core\Checksum\ChecksumAlgorithm;
use Smithy\Tests\Fuzz\Harness\Target;
use Smithy\Http\Message\StringRequestStream;

require __DIR__ . '/../../../vendor/autoload.php';

// Input: chunk size byte, algorithm byte, read size byte, then the body. The
// aws-chunked encoder is checked against an independent decoder:
//   - the decoded chunks are the body,
//   - the trailer carries the base64 checksum of the body,
//   - length() equals the encoded size,
//   - reading in small pieces gives the same bytes as getContents().
// The frame format has no parser in this package, so the decoder here is the
// reference. Response header parsing is covered by the
// http-response-headers target; curl owns the wire parsing of chunked
// response bodies.
Target::register(
    get_defined_vars(),
    static function (string $input): void {
        if (strlen($input) < 3) {
            return;
        }

        $algorithms = ChecksumAlgorithm::supported();
        $algorithm = $algorithms[ord($input[1]) % count($algorithms)];
        $chunkSize = ord($input[0]) + 1;
        $readSize = ord($input[2]) + 1;
        $body = substr($input, 3);

        $encoded = (new AwsChunkedRequestStream(
            new StringRequestStream($body),
            $algorithm,
            $chunkSize
        ))->getContents();

        $stream = new AwsChunkedRequestStream(
            new StringRequestStream($body),
            $algorithm,
            $chunkSize
        );
        $pieces = '';
        while (!$stream->eof()) {
            $pieces .= $stream->read($readSize);
        }

        if ($pieces !== $encoded) {
            throw new AssertionError('Piecewise reads change the bytes.');
        }

        if ($stream->length() !== strlen($encoded)) {
            throw new AssertionError('length() differs from the encoded size.');
        }

        $offset = 0;
        $decoded = '';
        while (true) {
            $end = strpos($encoded, "\r\n", $offset);
            if ($end === false) {
                throw new AssertionError('Missing chunk size line.');
            }

            $size = (int) hexdec(substr($encoded, $offset, $end - $offset));
            $offset = $end + 2;
            if ($size === 0) {
                break;
            }

            if ($size > $chunkSize
                || substr($encoded, $offset + $size, 2) !== "\r\n"
            ) {
                throw new AssertionError('Malformed chunk.');
            }

            $decoded .= substr($encoded, $offset, $size);
            $offset += $size + 2;
        }

        $hash = $algorithm->create();
        $hash->update($body);
        $expectedTrailer = 'x-amz-checksum-' . strtolower($algorithm->value)
            . ':' . base64_encode($hash->digest()) . "\r\n\r\n";
        if ($decoded !== $body
            || substr($encoded, $offset) !== $expectedTrailer
        ) {
            throw new AssertionError('Decoded body or trailer is wrong.');
        }
    },
    [],
    maxLen: 1024
);
