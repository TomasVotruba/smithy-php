<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Core\Serde;

/**
 * Materialize runtime traits for schemas.
 */
final class SchemaTraitRegistry
{
    private const DEFAULT_KEYS = SchemaTraits::KEY_BY_ID;

    /**
     * @var array<string, array{
     *     key: int|null,
     *     materializer: \Closure(mixed): mixed
     * }>
     */
    private array $definitions = [];

    /**
     * Register the built-in trait definitions.
     */
    public function __construct()
    {
        foreach (self::DEFAULT_KEYS as $traitId => $traitKey) {
            $this->register(
                $traitId,
                $traitKey,
                self::materializeKnownTrait(...)
            );
        }
    }

    /**
     * Return true when a materializer is registered for a trait shape ID.
     *
     * @internal
     */
    public function isRegistered(string $traitId): bool
    {
        return isset($this->definitions[$traitId]);
    }

    /**
     * Return the built-in dense key for a trait shape ID.
     */
    public static function getDefaultKey(string $traitId): ?int
    {
        return self::DEFAULT_KEYS[$traitId] ?? null;
    }

    /**
     * Return the built-in shape ID for a dense trait key.
     */
    public static function getDefaultId(int $traitKey): ?string
    {
        $traitId = \array_search(
            $traitKey,
            self::DEFAULT_KEYS,
            true
        );

        return $traitId === false ? null : $traitId;
    }

    /**
     * Register a trait materializer.
     *
     * @param \Closure(mixed): mixed|null $materializer Value materializer.
     */
    public function register(
        string $traitId,
        ?int $traitKey = null,
        ?\Closure $materializer = null
    ): void
    {
        $traitKey ??= $this->definitions[$traitId]['key'] ?? null;
        $this->definitions[$traitId] = [
            'key' => $traitKey,
            'materializer' => $materializer
                ?? static fn(mixed $value): mixed => $value
        ];
    }

    /**
     * Materialize modeled traits.
     *
     * @param array<string, mixed> $traits Trait shape ID to raw value.
     *
     * @return array{
     *     dense: array<int, mixed>,
     *     byId: array<string, mixed>
     * } Materialized trait views.
     */
    public function materialize(array $traits): array
    {
        $dense = [];
        $byId = [];

        foreach ($traits as $traitId => $rawValue) {
            $definition = $this->definitions[$traitId] ?? null;
            if ($definition === null) {
                $byId[$traitId] = $rawValue;
                continue;
            }

            $value = ($definition['materializer'])($rawValue);
            $byId[$traitId] = $value;
            if ($definition['key'] !== null) {
                $dense[$definition['key']] = $value;
            }
        }

        return ['dense' => $dense, 'byId' => $byId];
    }

    /**
     * Normalize a built-in trait value.
     */
    private static function materializeKnownTrait(mixed $value): mixed
    {
        return $value === [] || $value === null ? true : $value;
    }
}
