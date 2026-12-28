<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Endpoint\Bytecode\Compiler\Utils;

use Smithy\Client\Endpoint\Bytecode\RulesFunctionInterface;

/**
 * Zero-argument rules function that reports the given registry class.
 */
final readonly class RegistryFunctionFixture implements RulesFunctionInterface
{
    public function __construct(
        private string $registry,
        private string $name
    ) {}

    public function getName(): string
    {
        return $this->name;
    }

    public function getRegistryClass(): string
    {
        return $this->registry;
    }

    public function getArgumentCount(): int
    {
        return 0;
    }

    public function apply0(): mixed
    {
        return null;
    }

    public function apply1(mixed $a0): mixed
    {
        return null;
    }

    public function apply2(mixed $a0, mixed $a1): mixed
    {
        return null;
    }

    public function apply3(mixed $a0, mixed $a1, mixed $a2): mixed
    {
        return null;
    }

    /**
     * @param list<mixed> $args
     */
    public function apply(array $args): mixed
    {
        return null;
    }
}
