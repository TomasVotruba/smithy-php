<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

use Smithy\Tests\Fuzz\Harness\Target;
use Smithy\Http\Client\Curl\CurlResponseState;
use Smithy\Http\Message\HttpMessageValidator;

require __DIR__ . '/../../../vendor/autoload.php';

// Input: header lines separated by "\n", as curl's header callback delivers
// them (each line ends with CRLF). The parser is fed every line. After the
// final header block:
//   - every header name is lowercase and a valid header name,
//   - every header value is a list of valid header values.
// A bad header is recorded in `headerError` instead of being thrown.
Target::register(
    get_defined_vars(),
    static function (string $input): void {
        $state = new CurlResponseState(null);
        foreach (explode("\n", $input) as $line) {
            $state->consumeHeader($line . "\r\n");
        }

        if (!$state->headersComplete || $state->headerError !== null) {
            return;
        }

        foreach ($state->headers as $key => [$name, $values]) {
            // PHP turns numeric string keys such as "2" into integers.
            if ((string) $key !== strtolower($name)) {
                throw new AssertionError("Header key {$key} is not lowercase.");
            }

            HttpMessageValidator::validateHeaderName($name);
            foreach ($values as $value) {
                HttpMessageValidator::validateHeaderValue($value);
            }
        }
    },
    [],
    maxLen: 512
);
