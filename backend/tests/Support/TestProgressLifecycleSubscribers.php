<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\FinishedSubscriber;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use PHPUnit\Event\TestRunner\ExecutionStarted;
use PHPUnit\Event\TestRunner\ExecutionStartedSubscriber;
use PHPUnit\Runner\Extension\Facade;

final class TestProgressLifecycleSubscribers
{
    public static function register(Facade $facade, TestExtension $progress): void
    {
        $facade->registerSubscribers(
            new class($progress) implements PreparationStartedSubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(PreparationStarted $event): void
                {
                    $this->progress->started($event->test());
                }
            },
            new class($progress) implements FinishedSubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(Finished $event): void
                {
                    $this->progress->finished($event->test());
                }
            },
            new class($progress) implements ExecutionStartedSubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(ExecutionStarted $event): void
                {
                    $this->progress->run('run.started', 'RUNNING');
                }
            },
            new class($progress) implements ExecutionFinishedSubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(ExecutionFinished $event): void
                {
                    $this->progress->run('run.finished', 'FINISHED');
                }
            },
        );
    }
}
