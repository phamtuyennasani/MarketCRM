<?php

declare(strict_types=1);

namespace Tests\Support;

/** Down/schema-refusal tests may throw before their first DDL statement. */
trait InvalidatesTestSchema
{
    public function setUpInvalidatesTestSchema(): void
    {
        TestSchemaLifecycle::invalidate();
        $this->beforeApplicationDestroyed(static function (): void {
            TestSchemaLifecycle::invalidate();
        });
    }
}
