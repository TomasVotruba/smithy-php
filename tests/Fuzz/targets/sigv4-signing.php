<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

use Smithy\Auth\Aws\AwsCredentials;
use Smithy\Auth\Aws\SignatureV4;
use Smithy\Tests\Fuzz\Harness\Target;
use Smithy\Http\Message\HttpTransportRequest;
use Smithy\Http\Message\Request;

require __DIR__ . '/../../../vendor/autoload.php';

// Input: "METHOD URL" line, header lines ("Name: value"), an empty line, then
// the body. Starting points are the AWS signature version 4 test suite cases.
// The signer must not fail with a PHP error, and for a request it accepts:
//   - signing twice gives the same signature,
//   - reordering the headers gives the same signature,
//   - the Authorization header carries that signature.
$signer = new SignatureV4('service', 'us-east-1');
$credentials = new AwsCredentials(
    'AKIDEXAMPLE',
    'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY'
);

Target::register(
    get_defined_vars(),
    static function (string $input) use ($signer, $credentials): void {
        $parts = explode("\n\n", $input, 2);
        $lines = explode("\n", $parts[0]);
        $start = explode(' ', array_shift($lines), 2);
        if (count($start) !== 2) {
            return;
        }

        $headers = [];
        foreach ($lines as $line) {
            $pair = explode(':', $line, 2);
            if (count($pair) === 2) {
                // Group by lowercase name: only the order of distinct
                // headers may change; the order of one header's values
                // is part of the request.
                $headers[strtolower(trim($pair[0]))][] = trim($pair[1]);
            }
        }

        $body = $parts[1] ?? '';
        $options = ['timestamp' => 1440938160];
        $sign = static function (array $headers) use (
            $start,
            $body,
            $signer,
            $credentials,
            $options
        ): string {
            $request = new Request($start[0], $start[1], $headers, $body);
            $result = $signer->signRequest($request, $credentials, $options);
            $signed = HttpTransportRequest::expect($result->signedRequest)
                ->request;
            if (preg_match('/^[0-9a-f]{64}$/D', $result->signature) !== 1
                || !str_ends_with(
                    $signed->getHeaderLine('Authorization'),
                    'Signature=' . $result->signature
                )
            ) {
                throw new AssertionError('Malformed signature result.');
            }

            return $result->signature;
        };

        $first = $sign($headers);
        if ($sign($headers) !== $first) {
            throw new AssertionError('Signing is not deterministic.');
        }

        if ($sign(array_reverse($headers, true)) !== $first) {
            throw new AssertionError('Header order changes the signature.');
        }
    },
    [InvalidArgumentException::class],
    maxLen: 1024
);
