<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Pagination\Generated\Pagination;

use Smithy\Client\AbstractClient;
use Smithy\Client\ClientConfig;
use Smithy\Client\Pagination\ItemPaginator;
use Smithy\Client\Pagination\Paginator;
use Smithy\Client\Plugin\PluginCollection;
use Smithy\Client\RequestOverrideConfig;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Input\ListMapsInput;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Input\ListStringsInput;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Input\ListWithoutPageSizeInput;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Operation\ListMapsOperation;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Operation\ListStringsOperation;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Operation\ListWithoutPageSizeOperation;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Output\ListMapsOutput;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Output\ListStringsOutput;
use Smithy\Tests\Client\Pagination\Generated\Pagination\Output\ListWithoutPageSizeOutput;

/**
 * Client for the Pagination service.
 *
 * Emitted by ClientGenerator. Every operation method is a thin
 * typed wrapper around AbstractClient::executeOperation().
 * the pipeline, retry loop, endpoint resolver, signer, and
 * transport all live on the base class.
 */
final class PaginationClient extends AbstractClient implements PaginationClientInterface
{
    public function __construct(
        ClientConfig $config,
        PluginCollection $plugins = new PluginCollection()
    )
    {
        parent::__construct(
            $config->withService(PaginationService::instance()),
            $plugins
        );
    }

    public function listMaps(?ListMapsInput $input = null, ?RequestOverrideConfig $overrides = null): ListMapsOutput
    {
        /** @var ListMapsOutput */
        return $this->executeOperation(
            ListMapsOperation::instance(),
            $input ?? new ListMapsInput(),
            $overrides
        );
    }

    /**
     * Create a paginator for {@see self::listMaps()}.
     *
     * @return ItemPaginator<ListMapsOutput>
     */
    public function listMapsPaginated(?ListMapsInput $input = null): ItemPaginator
    {
        return $this->createItemPaginator(
            ListMapsOperation::instance(),
            $input ?? new ListMapsInput(),
            ListMapsOutput::class
        );
    }

    public function listStrings(
        ?ListStringsInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): ListStringsOutput
    {
        /** @var ListStringsOutput */
        return $this->executeOperation(
            ListStringsOperation::instance(),
            $input ?? new ListStringsInput(),
            $overrides
        );
    }

    /**
     * Create a paginator for {@see self::listStrings()}.
     *
     * @return ItemPaginator<ListStringsOutput>
     */
    public function listStringsPaginated(?ListStringsInput $input = null): ItemPaginator
    {
        return $this->createItemPaginator(
            ListStringsOperation::instance(),
            $input ?? new ListStringsInput(),
            ListStringsOutput::class
        );
    }

    public function listWithoutPageSize(
        ?ListWithoutPageSizeInput $input = null,
        ?RequestOverrideConfig $overrides = null
    ): ListWithoutPageSizeOutput
    {
        /** @var ListWithoutPageSizeOutput */
        return $this->executeOperation(
            ListWithoutPageSizeOperation::instance(),
            $input ?? new ListWithoutPageSizeInput(),
            $overrides
        );
    }

    /**
     * Create a paginator for {@see self::listWithoutPageSize()}.
     *
     * @return Paginator<ListWithoutPageSizeOutput>
     */
    public function listWithoutPageSizePaginated(?ListWithoutPageSizeInput $input = null): Paginator
    {
        return $this->createPaginator(
            ListWithoutPageSizeOperation::instance(),
            $input ?? new ListWithoutPageSizeInput(),
            ListWithoutPageSizeOutput::class
        );
    }
}
