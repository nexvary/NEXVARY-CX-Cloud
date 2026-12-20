<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTruncation;

// Committed worker fixtures require a disposable schema. TRUNCATE CASCADE would
// touch the immutable ledger even when truncating an unrelated parent first.
trait RebuildTestDatabase
{
    use DatabaseTruncation;

    protected function truncateTablesForAllConnections(): void
    {
        $this->artisan('migrate:fresh', $this->migrateFreshUsing())->assertSuccessful();
    }
}
