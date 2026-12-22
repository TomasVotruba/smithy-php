<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Pagination\Generated\Pagination;

use Smithy\Client\ClientInterface;
use Smithy\Client\Pagination\ItemPaginator;
use Smithy\Client\Pagination\Paginator;
use Smithy\Client\RequestOverrideConfig;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Input\ListMapsInput;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Input\ListStringsInput;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Input\ListWithoutPageSizeInput;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Output\ListMapsOutput;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Output\ListStringsOutput;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Output\ListWithoutPageSizeOutput;

/**
 * Public contract for the Pagination service client.
 */
interface PaginationClientInterface extends ClientInterface
{
    public function listMaps(?ListMapsInput $input = null, ?RequestOverrideConfig $overrides = null): ListMapsOutput;

    /**
     * Create a paginator for {@see self::listMaps()}.
     *
     * @return ItemPaginator<ListMapsOutput>
     */
    public function listMapsPaginated(?ListMapsInput $input = null): ItemPaginator;

    public function listStrings(
        ?ListStringsInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): ListStringsOutput;

    /**
     * Create a paginator for {@see self::listStrings()}.
     *
     * @return ItemPaginator<ListStringsOutput>
     */
    public function listStringsPaginated(?ListStringsInput $input = null): ItemPaginator;

    public function listWithoutPageSize(
        ?ListWithoutPageSizeInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): ListWithoutPageSizeOutput;

    /**
     * Create a paginator for {@see self::listWithoutPageSize()}.
     *
     * @return Paginator<ListWithoutPageSizeOutput>
     */
    public function listWithoutPageSizePaginated(?ListWithoutPageSizeInput $input = null): Paginator;
}
