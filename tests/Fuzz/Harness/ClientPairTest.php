<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Fuzz\Harness;

use PHPUnit\Framework\TestCase;
use Smithy\Fuzz\Harness\ClientPair;

/**
 * Cover the generated versus runtime-loaded client comparison.
 */
final class ClientPairTest extends TestCase
{
    public function testListsOperationsBothClientsCanRun(): void
    {
        $operations = (new ClientPair())->operations();

        self::assertNotSame([], $operations);
        self::assertContains('JsonMaps', $operations);
    }

    public function testConformanceSeedsGiveTheSameResultOnBothClients(): void
    {
        $pair = new ClientPair();
        $count = 0;
        foreach ($pair->seeds() as $seed) {
            $pair->compare($seed);
            ++$count;
        }

        self::assertGreaterThan(0, $count);
    }

    public function testShortInputIsIgnored(): void
    {
        (new ClientPair())->compare('x');

        $this->expectNotToPerformAssertions();
    }
}
