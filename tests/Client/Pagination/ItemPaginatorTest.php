<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Pagination;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smithy\Client\Pagination\ItemPaginator;
use Smithy\Client\Pagination\Paginator;
use Smithy\Core\Shape\OperationInterface;
use Smithy\Tests\Client\Pagination\Fixture\{
    MockClient,
    PaginationInput,
    PaginationOperation,
    PaginationOperationWithoutItems,
    PaginationOperationWithoutPageSize,
    PaginationOutput,
    PaginationResult
};

final class ItemPaginatorTest extends TestCase
{
    public function testIsAPaginator(): void
    {
        $paginator = new ItemPaginator(
            new MockClient([]),
            PaginationOperation::instance(),
            new PaginationInput()
        );

        $this->assertInstanceOf(Paginator::class, $paginator);
    }

    /**
     * @return iterable<string, array{OperationInterface, string}>
     */
    public static function unsupportedOperations(): iterable
    {
        yield 'without items' => [
            new PaginationOperationWithoutItems(),
            'Operation smithy.tests#PaginateWithoutItems does not model '
                . 'pagination items.'
        ];
        yield 'without page size' => [
            new PaginationOperationWithoutPageSize(),
            'Operation smithy.tests#PaginateWithoutPageSize does not model '
                . 'a pagination page size.'
        ];
    }

    #[DataProvider('unsupportedOperations')]
    public function testCreationRequiresModeledItemsAndPageSize(
        OperationInterface $operation,
        string $message
    ): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage($message);

        new ItemPaginator(
            new MockClient([]),
            $operation,
            new PaginationInput()
        );
    }

    public function testDisabledStopOnSameTokenStillHonorsMaxItems(): void
    {
        $client = new MockClient([
            new PaginationOutput(
                'first',
                new PaginationResult('same', ['a', 'b'])
            ),
            new PaginationOutput(
                'second',
                new PaginationResult('same', ['c', 'd'])
            ),
            new PaginationOutput(
                'unused',
                new PaginationResult('same', ['e', 'f'])
            )
        ]);
        $paginator = (new ItemPaginator(
            $client,
            PaginationOperation::instance(),
            new PaginationInput(pageSize: 2)
        ))->withStopOnSameToken(false)->withMaxItems(4);

        $pages = \iterator_to_array($paginator, false);

        $this->assertCount(2, $pages);
        $this->assertSame([2, 2], $client->pageSizes);
    }

    public function testMaxItemsShrinksFinalRequestAndStops(): void
    {
        $client = new MockClient([
            new PaginationOutput(
                'first',
                new PaginationResult('one', ['a', 'b', 'c', 'd'])
            ),
            new PaginationOutput(
                'second',
                new PaginationResult('two', ['e', 'f', 'g', 'h'])
            ),
            new PaginationOutput(
                'third',
                new PaginationResult('unused', ['i', 'j'])
            ),
            new PaginationOutput(
                'base',
                new PaginationResult(null, ['k'])
            )
        ]);
        $paginator = new ItemPaginator(
            $client,
            PaginationOperation::instance(),
            new PaginationInput(pageSize: 4)
        );

        $limited = $paginator->withMaxItems(10);

        $this->assertNotSame($paginator, $limited);
        $this->assertCount(
            3,
            \iterator_to_array($limited, false)
        );
        $this->assertSame([4, 4, 2], $client->pageSizes);

        $this->assertCount(
            1,
            \iterator_to_array($paginator, false)
        );
        $this->assertSame([4, 4, 2, 4], $client->pageSizes);
    }

    public function testMaxItemsContinuesAfterFilteredEmptyPage(): void
    {
        $client = new MockClient([
            new PaginationOutput(
                'empty',
                new PaginationResult('one', [])
            ),
            new PaginationOutput(
                'second',
                new PaginationResult('two', ['a', 'b'])
            ),
            new PaginationOutput(
                'third',
                new PaginationResult('unused', ['c'])
            )
        ]);
        $paginator = new ItemPaginator(
            $client,
            PaginationOperation::instance(),
            new PaginationInput(pageSize: 2)
        );

        $pages = \iterator_to_array(
            $paginator->withMaxItems(3),
            false
        );

        $this->assertCount(3, $pages);
        $this->assertSame([2, 2, 1], $client->pageSizes);
    }

    public function testMaxItemsUsesRemainingWhenPageSizeIsUnset(): void
    {
        $client = new MockClient([
            new PaginationOutput(
                'only',
                new PaginationResult('unused', ['a', 'b', 'c'])
            )
        ]);
        $paginator = new ItemPaginator(
            $client,
            PaginationOperation::instance(),
            new PaginationInput()
        );

        \iterator_to_array($paginator->withMaxItems(3), false);

        $this->assertSame([3], $client->pageSizes);
    }

    public function testMaxItemsMustBePositive(): void
    {
        $paginator = new ItemPaginator(
            new MockClient([]),
            PaginationOperation::instance(),
            new PaginationInput()
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Paginator max items must be greater than zero.'
        );

        $paginator->withMaxItems(0);
    }

    public function testConfigurationCopiesKeepMaxItems(): void
    {
        $client = new MockClient([
            new PaginationOutput(
                'only',
                new PaginationResult('next', ['a', 'b', 'c'])
            )
        ]);
        $paginator = (new ItemPaginator(
            $client,
            PaginationOperation::instance(),
            new PaginationInput(pageSize: 5)
        ))->withMaxItems(3)->withStopOnSameToken(false);

        $this->assertInstanceOf(ItemPaginator::class, $paginator);
        $this->assertCount(1, \iterator_to_array($paginator, false));
        $this->assertSame([3], $client->pageSizes);
    }
}
