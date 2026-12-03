<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Event\Test\ConsideredRisky;
use PHPUnit\Event\Test\ConsideredRiskySubscriber;
use PHPUnit\Event\Test\Errored;
use PHPUnit\Event\Test\ErroredSubscriber;
use PHPUnit\Event\Test\Failed;
use PHPUnit\Event\Test\FailedSubscriber;
use PHPUnit\Event\Test\MarkedIncomplete;
use PHPUnit\Event\Test\MarkedIncompleteSubscriber;
use PHPUnit\Event\Test\Passed;
use PHPUnit\Event\Test\PassedSubscriber;
use PHPUnit\Event\Test\PreparationErrored;
use PHPUnit\Event\Test\PreparationErroredSubscriber;
use PHPUnit\Event\Test\PreparationFailed;
use PHPUnit\Event\Test\PreparationFailedSubscriber;
use PHPUnit\Event\Test\Skipped;
use PHPUnit\Event\Test\SkippedSubscriber;
use PHPUnit\Runner\Extension\Facade;

final class TestProgressOutcomeSubscribers
{
    public static function register(Facade $facade, TestExtension $progress): void
    {
        $facade->registerSubscribers(
            new class($progress) implements PassedSubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(Passed $event): void
                {
                    $this->progress->outcome($event->test(), 'PASSED');
                }
            },
            new class($progress) implements FailedSubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(Failed $event): void
                {
                    $this->progress->outcome($event->test(), 'FAILED');
                }
            },
            new class($progress) implements ErroredSubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(Errored $event): void
                {
                    $this->progress->outcome($event->test(), 'ERRORED');
                }
            },
            new class($progress) implements SkippedSubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(Skipped $event): void
                {
                    $this->progress->outcome($event->test(), 'SKIPPED');
                }
            },
            new class($progress) implements MarkedIncompleteSubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(MarkedIncomplete $event): void
                {
                    $this->progress->outcome($event->test(), 'INCOMPLETE');
                }
            },
            new class($progress) implements ConsideredRiskySubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(ConsideredRisky $event): void
                {
                    $this->progress->outcome($event->test(), 'RISKY');
                }
            },
            new class($progress) implements PreparationFailedSubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(PreparationFailed $event): void
                {
                    $this->progress->preparationFailed($event->test(), 'FAILED');
                }
            },
            new class($progress) implements PreparationErroredSubscriber
            {
                public function __construct(private TestExtension $progress) {}

                public function notify(PreparationErrored $event): void
                {
                    $this->progress->preparationFailed($event->test(), 'ERRORED');
                }
            },
        );
    }
}
