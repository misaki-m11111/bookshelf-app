<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class DatabaseTestCase extends TestCase
{
    final protected function setUpTraits(): array
    {
        if (! $this->app->environment('testing')) {
            throw new RuntimeException('DBを使用するテストにはAPP_ENV=testingが必要です。');
        }

        $connection = DB::connection();

        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('DBを使用するテストにはMySQL接続が必要です。');
        }

        $row = $connection->selectOne('SELECT DATABASE() AS database_name', [], false);

        if (($row->database_name ?? null) !== 'testing') {
            throw new RuntimeException('実際の接続先がtestingではないため、テストを停止しました。');
        }

        return parent::setUpTraits();
    }
}
