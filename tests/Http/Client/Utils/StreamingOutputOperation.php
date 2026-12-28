<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Http\Client\Utils;

use Smithy\Core\Exception\ApiException;
use Smithy\Core\Serde\Schema;
use Smithy\Core\Serde\SerializableStructInterface;
use Smithy\Core\Shape\OperationInterface;
use Smithy\Core\Shape\ShapeType;

/**
 * Operation fixture whose output has an optional streaming blob member.
 */
final readonly class StreamingOutputOperation implements OperationInterface
{
    public function __construct(private bool $streamsOutput) {}

    public function getName(): string
    {
        return 'GetThing';
    }

    public function getId(): string
    {
        return 'smithy.example#GetThing';
    }

    public function getServiceId(): ?string
    {
        return null;
    }

    public function getServiceExceptionClass(): string
    {
        return ApiException::class;
    }

    public function getRuntimeIdentity(): string
    {
        return self::class;
    }

    public function getEffectiveAuthSchemes(): array
    {
        return [];
    }

    public function getSchema(): Schema
    {
        return new Schema(id: $this->getId(), type: ShapeType::Operation);
    }

    public function getInputSchema(): Schema
    {
        throw new \LogicException('Not needed by this test.');
    }

    public function getOutputSchema(): Schema
    {
        throw new \LogicException('Not needed by this test.');
    }

    public function getErrorSchemas(): array
    {
        return [];
    }

    public function createInput(array $members): SerializableStructInterface
    {
        throw new \LogicException('Not needed by this test.');
    }

    public function createOutput(array $members): SerializableStructInterface
    {
        throw new \LogicException('Not needed by this test.');
    }

    public function getRequestTarget(): ?string
    {
        return null;
    }

    public function resolveErrorSchema(string $discriminator): ?Schema
    {
        return null;
    }

    public function getInputStreamMember(): ?Schema
    {
        return null;
    }

    public function getOutputStreamMember(): ?Schema
    {
        return $this->streamsOutput
            ? new Schema(
                id: 'smithy.example#Body',
                type: ShapeType::Blob,
                memberName: 'body'
            )
            : null;
    }
}
