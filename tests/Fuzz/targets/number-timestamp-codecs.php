<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

use Smithy\Codec\Cbor\CborBigNumber;
use Smithy\Core\Serde\TimestampFormat;
use Smithy\Core\Shape\BigDecimal;
use Smithy\Core\Shape\BigInteger;
use Smithy\Core\Shape\Exception\InvalidShapeValueException;
use Smithy\Tests\Fuzz\Harness\Target;

require __DIR__ . '/../../../vendor/autoload.php';

const MAX_EPOCH = 253402300799;

// Input: one selector byte, then the value to parse.
//   0..2  TimestampFormat::parse (epoch-seconds, date-time, http-date)
//   3     BigInteger and BigDecimal constructors
//   4     CborBigNumber bytes <-> decimal conversion, checked against gmp
//   5     TimestampFormat::format -> parse round trip for a float
Target::register(
    get_defined_vars(),
    static function (string $input): void {
        if ($input === '') {
            return;
        }

        $selector = ord($input[0]) % 6;
        $value = substr($input, 1);
        switch ($selector) {
            case 0:
            case 1:
            case 2:
                $format = TimestampFormat::from($selector);
                $parsed = $format->parse($value);
                $expected = referenceTimestamp($format, $value);
                if ($expected !== null && abs($parsed - $expected) > 1e-6) {
                    throw new AssertionError(
                        "{$format->name} '{$value}' parsed to {$parsed},"
                            . " expected {$expected}."
                    );
                }

                return;

            case 3:
                $integer = preg_match('/^-?\d+$/D', $value) === 1;
                try {
                    new BigInteger($value);
                    $accepted = true;
                } catch (InvalidShapeValueException) {
                    $accepted = false;
                }

                if ($accepted !== $integer) {
                    throw new AssertionError("BigInteger '{$value}' mismatch.");
                }

                new BigDecimal($value);

                return;

            case 4:
                checkBigNumber($value);

                return;

            default:
                checkFormatRoundTrip($value);
        }
    },
    [
        InvalidArgumentException::class,
        InvalidShapeValueException::class,
        LengthException::class,
    ],
    maxLen: 256
);

/**
 * Return the timestamp a strict reference parser reads from `$value`, or null
 * when `$value` is not in the canonical shape of `$format`.
 */
function referenceTimestamp(TimestampFormat $format, string $value): ?float
{
    if ($format === TimestampFormat::EpochSeconds) {
        return is_numeric($value) ? (float) $value : null;
    }

    if ($format === TimestampFormat::DateTime) {
        $matched = preg_match(
            '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(\.\d{1,6})?Z$/D',
            $value,
            $m
        );
        if ($matched !== 1) {
            return null;
        }

        $year = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];
        $weekday = null;
    } else {
        $matched = preg_match(
            '/^(Mon|Tue|Wed|Thu|Fri|Sat|Sun), (\d{2}) '
                . '(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) (\d{4}) '
                . '(\d{2}):(\d{2}):(\d{2}) GMT$/D',
            $value,
            $m
        );
        if ($matched !== 1) {
            return null;
        }

        $weekday = $m[1];
        $day = (int) $m[2];
        $month = (int) date_parse($m[3] . ' 2000')['month'];
        $year = (int) $m[4];
        // Shift the groups to the date-time layout: hour, minute, second.
        $m = [0, '', '', '', $m[5], $m[6], $m[7]];
    }

    if (!checkdate($month, $day, $year)
        || (int) $m[4] > 23
        || (int) $m[5] > 59
        || (int) $m[6] > 59
    ) {
        return null;
    }

    // PHP moves a date with a wrong weekday to the next matching one, so
    // only a consistent weekday has a reference value.
    if ($weekday !== null) {
        $midnight = gmmktime(0, 0, 0, $month, $day, $year);
        if ($midnight === false || gmdate('D', $midnight) !== $weekday) {
            return null;
        }
    }

    $date = new DateTimeImmutable($value);

    return (float) $date->format('U.u');
}

function checkBigNumber(string $bytes): void
{
    // The reference conversion needs gmp, which is optional.
    if (!extension_loaded('gmp')) {
        return;
    }

    $digits = CborBigNumber::fromUnsignedBytes($bytes);
    $expected = $bytes === ''
        ? '0'
        : gmp_strval(gmp_import($bytes, 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN));
    if ($digits !== $expected) {
        throw new AssertionError(
            'fromUnsignedBytes gave ' . $digits . ', expected ' . $expected
        );
    }

    $stripped = ltrim($bytes, "\0");
    if (CborBigNumber::toUnsignedBytes($digits) !== $stripped
        && !($stripped === '' && CborBigNumber::toUnsignedBytes($digits) === "\0")
    ) {
        throw new AssertionError("toUnsignedBytes does not invert {$digits}.");
    }

    $next = gmp_strval(gmp_add($expected, 1));
    if (CborBigNumber::increment($digits) !== $next) {
        throw new AssertionError("increment({$digits}) gave a wrong result.");
    }

    if ($digits !== '0'
        && CborBigNumber::decrement($digits) !== gmp_strval(gmp_sub($expected, 1))
    ) {
        throw new AssertionError("decrement({$digits}) gave a wrong result.");
    }
}

function checkFormatRoundTrip(string $bytes): void
{
    if (strlen($bytes) < 8) {
        return;
    }

    /** @var array{1: float} $unpacked */
    $unpacked = unpack('e', $bytes);
    $seconds = $unpacked[1];
    if (!is_finite($seconds)) {
        return;
    }

    $epoch = TimestampFormat::EpochSeconds;
    // format() prints 14 significant digits, so allow that much error.
    $epochRound = $epoch->parse($epoch->format($seconds));
    if (abs($epochRound - $seconds) > abs($seconds) * 1e-13) {
        throw new AssertionError(
            "Epoch round trip changed {$seconds}."
        );
    }

    if ($seconds < 0 || $seconds > MAX_EPOCH) {
        return;
    }

    foreach ([TimestampFormat::DateTime, TimestampFormat::HttpDate] as $format) {
        $round = $format->parse($format->format($seconds));
        if ($round !== (float) (int) $seconds) {
            throw new AssertionError(
                "{$format->name} round trip changed {$seconds} to {$round}."
            );
        }
    }
}
