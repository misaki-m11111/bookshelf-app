<?php

namespace Tests\Feature;

use Tests\DatabaseTestCase;

final class DatabaseTestCaseGuardTest extends DatabaseTestCase
{
    public function test_reaches_the_test_body_after_the_database_guard(): void
    {
        $this->assertTrue($this->app->environment('testing'));
    }
}
