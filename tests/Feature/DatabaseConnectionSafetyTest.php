<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DatabaseConnectionSafetyTest extends TestCase
{
    public function test_phpunit_uses_the_testing_database(): void
    {
        $this->assertTrue($this->app->environment('testing'));

        $connection = DB::connection();
        $this->assertSame('mysql', $connection->getDriverName());

        $row = $connection->selectOne('SELECT DATABASE() AS database_name', [], false);

        $this->assertSame('testing', $row->database_name ?? null);
    }
}
