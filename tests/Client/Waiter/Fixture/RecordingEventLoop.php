<?php

/*
 * Copyright Amazon.com, Inc. or its affiliates. All Rights Reserved.
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Smithy\Tests\Client\Waiter\Fixture;

use Smithy\Async\EventLoopInterface;
final class RecordingEventLoop implements EventLoopInterface
{
    /** @var list<float> */
    public array $delays = [];
    private int $nextCallbackId = 0;

    /**
     * @param bool $sleeps Block until each delay has elapsed on the
     *                     monotonic clock, as a real timer does.
     */
    public function __construct(private readonly bool $sleeps = false) {}

    public function run(array $callbacks): array
    {
        $results = [];
        foreach ($callbacks as $callback) {
            $results[] = $callback();
        }

        return $results;
    }

    public function suspend(\Closure $onSuspend): mixed
    {
        throw new \LogicException(
            'RecordingEventLoop cannot suspend a fiber.'
        );
    }

    public function delay(float $seconds): void
    {
        $this->delays[] = $seconds;
        if (!$this->sleeps) {
            return;
        }

        $until = \hrtime(true) + (int) \ceil($seconds * 1_000_000_000);
        while (\hrtime(true) < $until) {
            \usleep(1_000);
        }
    }

    public function schedule(
        float $seconds,
        callable $callback
    ): string
    {
        $this->delays[] = $seconds;

        return (string) ++$this->nextCallbackId;
    }

    public function cancel(string $callbackId): void {}

    public function defer(callable $callback): void
    {
        $callback();
    }
}
