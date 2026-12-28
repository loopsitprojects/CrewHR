<?php

namespace Tests;

use App\Models\Setting;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Performance & Appraisal is off by default. Tests of that section switch it on
     * and put modules_statuses.json back afterwards.
     */
    protected function enablePerformanceModule(): void
    {
        $path = base_path('modules_statuses.json');
        $original = file_get_contents($path);
        $this->beforeApplicationDestroyed(fn () => file_put_contents($path, $original));

        Setting::setPerformanceModuleEnabled(true);
    }

    /**
     * "Sign in with Google" is off by default; tests of the Google flow switch it on.
     */
    protected function enableGoogleLogin(): void
    {
        Setting::set('google_login_enabled', '1');
    }
}
