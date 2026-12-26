<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Webkul\Support\Filament\Contributions\SchemaRegistry;

require_once __DIR__.'/../plugins/webkul/support/tests/Helpers/TestBootstrapHelper.php';

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        SchemaRegistry::flush();

        if (! $this->app) {
            $this->refreshApplication();
        }

        \TestBootstrapHelper::ensureERPInstalled();

        parent::setUp();
    }
}
