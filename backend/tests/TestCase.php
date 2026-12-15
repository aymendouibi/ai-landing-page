<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Keep the suite offline: AI model selection reads this instead of
        // fetching OpenRouter's model list.
        Cache::put('ai.free_models', [[
            'id' => 'test/model:free', 'name' => 'Test Model', 'score' => 1.0,
            'max_output' => null, 'json' => true, 'reasoning' => null,
        ]], 3600);
    }
}
