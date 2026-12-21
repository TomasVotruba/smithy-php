<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

use Smithy\Client\Endpoint\Bytecode\Evaluator;
use Smithy\Client\Endpoint\Bytecode\StdFunctions;
use Smithy\Tests\Fuzz\Harness\Target;

require __DIR__ . '/../../../vendor/autoload.php';

// Input: one selector byte, two parameter bytes, then the text argument.
//   0 substring       compared with substr() on the ASCII range
//   1 isValidHostLabel  compared with a character-by-character check
//   2 parseURL        a parsed URL must parse again to the same parts
//   3 split           joining the parts restores the text
//   4 uriEncode       compared with rawurlencode()
// parseArn belongs to the AWS endpoint library and is not part of this
// package.
Target::register(
    get_defined_vars(),
    static function (string $input): void {
        if (strlen($input) < 3) {
            return;
        }

        $selector = ord($input[0]) % 5;
        $first = ord($input[1]);
        $second = ord($input[2]);
        $text = substr($input, 3);
        $length = strlen($text);

        switch ($selector) {
            case 0:
                $start = $first - 8;
                $end = $second - 8;
                $reverse = ($first & 1) === 1;
                $actual = Evaluator::substring($text, $start, $end, $reverse);
                $ascii = preg_match('/[\x80-\xff]/', $text) !== 1;
                $inRange = $start < $end && $end <= $length;
                if (($actual !== null) !== ($ascii && $inRange)) {
                    throw new AssertionError('substring null-ness is wrong.');
                }

                if ($actual !== null) {
                    $expected = $reverse
                        ? substr($text, $length - $end, $end - $start)
                        : substr($text, $start, $end - $start);
                    if ($actual !== $expected) {
                        throw new AssertionError('substring slice is wrong.');
                    }
                }

                return;

            case 1:
                $allowDots = ($first & 1) === 1;
                $expected = true;
                $labels = $allowDots ? explode('.', $text) : [$text];
                foreach ($labels as $label) {
                    $expected = $expected && isHostLabel($label);
                }

                if (Evaluator::isValidHostLabel($text, $allowDots) !== $expected) {
                    throw new AssertionError('isValidHostLabel disagrees.');
                }

                return;

            case 2:
                $parts = Evaluator::parseUrl($text);
                if ($parts === null) {
                    return;
                }

                $again = Evaluator::parseUrl(
                    $parts['scheme'] . '://' . $parts['authority']
                        . $parts['path']
                );
                if ($again !== $parts) {
                    throw new AssertionError('parseURL is not stable.');
                }

                return;

            case 3:
                $delimiter = chr($first);
                $parts = Evaluator::split($text, $delimiter, 0);
                if ($parts === null
                    || implode($delimiter, $parts) !== $text
                ) {
                    throw new AssertionError('split does not round trip.');
                }

                return;

            default:
                $encoded = StdFunctions::get('uriEncode')->apply1($text);
                if ($encoded !== rawurlencode($text)) {
                    throw new AssertionError('uriEncode disagrees.');
                }
        }
    },
    [],
    maxLen: 256
);

function isHostLabel(string $label): bool
{
    $length = strlen($label);
    if ($length < 1 || $length > 63) {
        return false;
    }

    for ($i = 0; $i < $length; ++$i) {
        $char = $label[$i];
        $edge = $i === 0 || $i === $length - 1;
        $alphanumeric = ($char >= 'a' && $char <= 'z')
            || ($char >= 'A' && $char <= 'Z')
            || ($char >= '0' && $char <= '9');
        if (!$alphanumeric && ($edge || $char !== '-')) {
            return false;
        }
    }

    return true;
}
