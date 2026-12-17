<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

use Smithy\Codec\Exception\CodecException;
use Smithy\Core\Exception\ApiException;
use Smithy\Tests\Fuzz\Harness\ClientPair;
use Smithy\Tests\Fuzz\Harness\Target;

require __DIR__ . '/../../../vendor/autoload.php';

// Input: operation byte, status byte, response body. The generated and the
// runtime-loaded restJson1 clients must reach the same output or error.
$pair = new ClientPair();

Target::register(
    get_defined_vars(),
    static function (string $input) use ($pair): void {
        $pair->compare($input);
    },
    [CodecException::class, ApiException::class],
    maxLen: 2048
);
