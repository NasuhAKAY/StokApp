<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    // Her test migration'ları stokapp_test üzerinde yeniden kurar;
    // ana veritabanına (stokapp) test yazılmaz.
    use RefreshDatabase;
}
