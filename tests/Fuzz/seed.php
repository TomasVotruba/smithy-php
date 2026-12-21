<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

use Smithy\Tests\Fuzz\Harness\ClientPair;
use Smithy\Tests\Fuzz\Harness\ProtocolModel;

require __DIR__ . '/../../vendor/autoload.php';

/*
 * Writes seed corpora from the protocol conformance models.
 *
 * Usage: php tests/Fuzz/seed.php
 */
$sources = [
    'cbor-deserializer' => 'rpcv2-cbor',
    'json-deserializer' => 'rest-json',
    'xml-deserializer' => 'rest-xml',
];

foreach ($sources as $target => $modelName) {
    $dir = __DIR__ . "/corpus/{$target}";
    if (!is_dir($dir) && !mkdir($dir, 0777, true)) {
        fwrite(STDERR, "Could not create {$dir}\n");
        exit(1);
    }

    $count = 0;
    foreach (ProtocolModel::named($modelName)->seeds() as $id => $seed) {
        $name = preg_replace('/[^A-Za-z0-9_.-]/', '_', $id);
        file_put_contents("{$dir}/{$name}", $seed);
        ++$count;
    }

    echo "{$target}: {$count} seeds\n";
}

$dir = __DIR__ . '/corpus/dynamic-vs-generated-client';
if (!is_dir($dir) && !mkdir($dir, 0777, true)) {
    fwrite(STDERR, "Could not create {$dir}\n");
    exit(1);
}

$count = 0;
foreach ((new ClientPair())->seeds() as $id => $seed) {
    $name = preg_replace('/[^A-Za-z0-9_.-]/', '_', $id);
    file_put_contents("{$dir}/{$name}", $seed);
    ++$count;
}

echo "dynamic-vs-generated-client: {$count} seeds\n";

/*
 * Hand-written seeds for targets without a conformance model. The signing
 * cases come from the AWS signature version 4 test suite.
 */
$static = [
    'sigv4-signing' => [
        'get-vanilla' => "GET https://example.amazonaws.com/\n"
            . 'Host: example.amazonaws.com',
        'get-vanilla-query-order' => "GET https://example.amazonaws.com/"
            . "?Param2=value2&Param1=value1\nHost: example.amazonaws.com",
        'get-utf8' => "GET https://example.amazonaws.com/%E1%88%B4\n"
            . 'Host: example.amazonaws.com',
        'get-space' => "GET https://example.amazonaws.com/example space/\n"
            . 'Host: example.amazonaws.com',
        'get-relative-relative' => "GET https://example.amazonaws.com"
            . "/example1/example2/../..\nHost: example.amazonaws.com",
        'get-header-value-trim' => "GET https://example.amazonaws.com/\n"
            . "Host: example.amazonaws.com\nMy-Header1:   value1\n"
            . 'My-Header2:   "a   b   c"',
        'get-header-key-duplicate' => "GET https://example.amazonaws.com/\n"
            . "Host: example.amazonaws.com\nMy-Header1: value2\n"
            . 'My-Header1: value2',
        'post-vanilla' => "POST https://example.amazonaws.com/\n"
            . 'Host: example.amazonaws.com',
        'post-x-www-form-urlencoded' => "POST https://example.amazonaws.com/\n"
            . "Host: example.amazonaws.com\n"
            . "Content-Type: application/x-www-form-urlencoded\n\nParam1=value1",
        'post-sts-token' => "POST https://example.amazonaws.com/\n"
            . "Host: example.amazonaws.com\n"
            . 'X-Amz-Security-Token: AQoDYXdzEPT//////////wEXAMPLE',
    ],
    'endpoint-bytecode' => [
        // Each instruction is a selector byte and an argument byte.
        'string-constant' => "\x00\x00\x00" . "\x01\x00",
        'register-equals' => "\x00\x00\x01" . "\x02\x00\x01\x01\x05\x01",
        'parse-url' => "\x00\x00\x05" . "\x01\x07\x04\x03",
        'substring' => "\x00\x00\x00" . "\x01\x03\x06\x0a",
        'host-label' => "\x01\x01\x01" . "\x01\x03\x00\x07\x05\x03",
        'split-get' => "\x00\x00\x00" . "\x01\x03\x01\x0b\x00\x05\x07\x00",
        'property' => "\x00\x00\x00" . "\x00\x0a\x0a\x05",
    ],
    'endpoint-functions' => [
        'substring' => "\x00\x08\x0c" . 'abcdef',
        'substring-reverse' => "\x00\x09\x0c" . 'abcdef',
        'host-label' => "\x01\x00\x00" . 'my-bucket',
        'host-label-dots' => "\x01\x01\x00" . 'my.bucket.name',
        'parse-url' => "\x02\x00\x00" . 'https://example.com:8443/base/path',
        'parse-url-ip' => "\x02\x00\x00" . 'http://[::1]:80/',
        'split' => "\x03\x2e\x00" . 'a.b.c',
        'uri-encode' => "\x04\x00\x00" . 'a b/c~d',
    ],
    'aws-chunked-stream' => [
        'hello' => "\x04\x00\x02" . 'Hello world',
        'single-chunk' => "\xff\x01\xff" . 'abc',
        'empty' => "\x04\x03\x02",
        'one-byte-chunks' => "\x00\x02\x00" . 'abcdef',
    ],
    'http-response-headers' => [
        'ok' => "HTTP/1.1 200 OK\nContent-Type: text/plain\nX-A: b\n",
        'interim' => "HTTP/1.1 100 Continue\n\nHTTP/1.1 200 OK\nX-A: b\n",
        'duplicates' => "HTTP/2 204\nSet-Cookie: a=1\nset-cookie: b=2\n",
        'trailers' => "HTTP/1.1 200 OK\nTrailer: X-T\n\nX-T: v\n",
        'no-colon' => "HTTP/1.1 500\nnot a header\nX: y\n",
        'content-encoding' => "HTTP/1.1 200 OK\nContent-Encoding: gzip\n"
            . "Content-Length: 20\n",
    ],
    'number-timestamp-codecs' => [
        'epoch' => "\x00" . '1398796238.123',
        'epoch-negative' => "\x00" . '-86400',
        'epoch-exponent' => "\x00" . '1.5e9',
        'date-time' => "\x01" . '2014-04-29T18:30:38Z',
        'date-time-fraction' => "\x01" . '2014-04-29T18:30:38.123Z',
        'date-time-offset' => "\x01" . '2014-04-29T18:30:38+01:00',
        'date-time-far-future' => "\x01" . '9999-12-31T23:59:59Z',
        'http-date' => "\x02" . 'Tue, 29 Apr 2014 18:30:38 GMT',
        'http-date-leap' => "\x02" . 'Thu, 29 Feb 2024 00:00:00 GMT',
        'big-integer' => "\x03" . '123456789012345678901234567890',
        'big-decimal' => "\x03" . '-1.5e10',
        'bignum-bytes' => "\x04" . "\x01\x00\x00\x00\x00\x00\x00\x00\x00",
        'bignum-zero' => "\x04" . "\x00",
        'float-bits' => "\x05" . pack('e', 1398796238.123),
    ],
];

foreach ($static as $target => $seeds) {
    $dir = __DIR__ . "/corpus/{$target}";
    if (!is_dir($dir) && !mkdir($dir, 0777, true)) {
        fwrite(STDERR, "Could not create {$dir}\n");
        exit(1);
    }

    foreach ($seeds as $name => $seed) {
        file_put_contents("{$dir}/{$name}", $seed);
    }

    echo "{$target}: " . count($seeds) . " seeds\n";
}
