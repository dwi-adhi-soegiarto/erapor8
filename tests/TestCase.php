<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if ($this->app->configurationIsCached()) {
            throw new \RuntimeException(
                'Config cache aktif (bootstrap/cache/config.php) sehingga phpunit.xml diabaikan. Jalankan "php artisan config:clear" sebelum menjalankan test.'
            );
        }
    }
}
