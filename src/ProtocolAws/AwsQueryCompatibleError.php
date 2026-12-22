<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Protocol\Aws;

use Psr\Http\Message\ResponseInterface;
use Smithy\Core\Exception\ErrorFault;
use Smithy\Core\Shape\ServiceInterface;

/**
 * Read the error code and fault of an `awsQueryCompatible` service response.
 *
 * Query-compatible services send `x-amzn-query-error: Code;Sender` or
 * `x-amzn-query-error: Code;Receiver`. "Sender" is a client fault and
 * "Receiver" is a server fault.
 *
 * @internal Shared by the AWS JSON and RPC v2 error deserializers.
 */
final readonly class AwsQueryCompatibleError
{
    public const SERVICE_TRAIT = 'aws.protocols#awsQueryCompatible';
    public const MODE_HEADER = 'x-amzn-query-mode';
    private const ERROR_HEADER = 'x-amzn-query-error';

    private function __construct(
        public string $code,
        public ?ErrorFault $fault
    ) {}

    /**
     * Return whether `$service` is marked `awsQueryCompatible`.
     */
    public static function appliesTo(ServiceInterface $service): bool
    {
        return $service->getSchema()->hasTraitById(self::SERVICE_TRAIT);
    }

    /**
     * Parse the response header, or return null when it holds no code.
     */
    public static function fromResponse(
        ResponseInterface $response
    ): ?self
    {
        $value = $response->getHeaderLine(self::ERROR_HEADER);
        [$code, $fault] = \array_pad(\explode(';', $value, 2), 2, '');
        $code = \trim($code);
        if ($code === '') {
            return null;
        }

        return new self($code, match (\trim($fault)) {
            'Sender' => ErrorFault::Client,
            'Receiver' => ErrorFault::Server,
            default => null
        });
    }
}
