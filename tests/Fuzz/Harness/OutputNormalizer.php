<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Fuzz\Harness;

use Psr\Http\Message\StreamInterface;
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Shape\Document\{
    AbstractDocument,
    BooleanDocument,
    FloatDocument,
    IntegerDocument,
    ListDocument,
    MapDocument,
    StringDocument
};
use Smithy\Core\Shape\EnumInterface;
use Smithy\Core\Shape\Utils\ArrayShapeSerializer;

/**
 * Reduces a deserialized output to plain arrays and scalars.
 *
 * Generated and runtime-loaded clients return different object types for the
 * same value. The reduced form is equal for equal values.
 */
final class OutputNormalizer
{
    private function __construct() {}

    /**
     * Reduce a value to arrays, scalars and null.
     */
    public static function normalize(mixed $value): mixed
    {
        if ($value instanceof StreamInterface) {
            return (string) $value;
        }

        if ($value instanceof \DateTimeInterface) {
            $timestamp = (float) $value->format('U.u');

            return $timestamp == (int) $timestamp
                ? (int) $timestamp
                : $timestamp;
        }

        if ($value instanceof AbstractDocument) {
            return self::unwrapDocument($value);
        }

        if ($value instanceof EnumInterface) {
            return $value->getValue();
        }

        if (is_float($value)) {
            return match (true) {
                is_nan($value) => 'NaN',
                is_infinite($value) && $value > 0 => 'Infinity',
                is_infinite($value) => '-Infinity',
                default => $value
            };
        }

        if ($value instanceof SerializableStructInterface) {
            $value = ArrayShapeSerializer::toArray($value);
        } elseif (is_object($value)
            && method_exists($value, 'tag')
            && method_exists($value, 'value')
        ) {
            return [$value->tag() => self::normalize($value->value())];
        }

        if (is_array($value)) {
            foreach ($value as $key => $member) {
                $value[$key] = self::normalize($member);
            }
        }

        return $value;
    }

    private static function unwrapDocument(AbstractDocument $document): mixed
    {
        return match (true) {
            $document instanceof MapDocument => array_map(
                static fn(?AbstractDocument $value): mixed =>
                    $value === null ? null : self::unwrapDocument($value),
                $document->entries
            ),
            $document instanceof ListDocument => array_map(
                static fn(?AbstractDocument $value): mixed =>
                    $value === null ? null : self::unwrapDocument($value),
                $document->items
            ),
            $document instanceof StringDocument,
            $document instanceof BooleanDocument,
            $document instanceof IntegerDocument,
            $document instanceof FloatDocument => $document->value,
            default => $document
        };
    }
}
