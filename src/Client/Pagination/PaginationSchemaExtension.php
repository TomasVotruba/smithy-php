<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Client\Pagination;

/**
 * Store modeled pagination metadata for an operation.
 *
 * @internal
 */
final readonly class PaginationSchemaExtension
{
    /**
     * Create modeled pagination metadata.
     */
    public function __construct(
        public string $inputToken,
        public string $outputToken,
        public ?string $items = null,
        public ?string $pageSize = null
    ) {}
}
