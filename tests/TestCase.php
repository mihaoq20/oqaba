<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;

abstract class TestCase extends BaseTestCase
{
    /**
     * Ensure every test starts from a cold cache.
     *
     * `RefreshDatabase` only rolls back the database. Under the `array`
     * cache driver (CI + local test environment) the in-memory store is
     * shared across the whole PHPUnit process, so a value remembered by an
     * earlier test (e.g. `Setting::allCached()` with its 1-hour TTL) is
     * still visible to the next test even after the DB transaction rolled
     * back. Flushing here turns that order-dependent state leak into a
     * deterministic, isolated starting state for every test.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }
}
