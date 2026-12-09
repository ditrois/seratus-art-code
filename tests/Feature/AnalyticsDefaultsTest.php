<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AnalyticsDefaultsTest extends TestCase
{
    public static function omittedAnalytics(): array
    {
        return [
            ['production', false, 'G-SYNTHETIC01'],
            ['production', true, null],
            ['production', true, ''],
            ['production', true, 'invalid identifier'],
            ['production', true, ['not-a-string']],
            ['local', true, 'G-SYNTHETIC01'],
            ['staging', true, 'G-SYNTHETIC01'],
            ['testing', true, 'G-SYNTHETIC01'],
        ];
    }

    #[DataProvider('omittedAnalytics')]
    public function test_analytics_is_absent_without_all_explicit_requirements(string $environment, bool $enabled, mixed $id): void
    {
        $this->withoutVite();
        $this->app['env'] = $environment;
        config(['seratus.analytics.enabled' => $enabled, 'seratus.analytics.measurement_id' => $id]);
        $body = $this->get('/login')->assertOk()->getContent();
        $this->assertStringNotContainsString('googletagmanager.com', $body);
        $this->assertStringNotContainsString('fonts.googleapis.com', $body);
        $this->assertStringNotContainsString('fonts.gstatic.com', $body);
    }

    public function test_production_only_can_opt_in_with_a_valid_identifier_without_making_requests(): void
    {
        $this->withoutVite();
        $this->app['env'] = 'production';
        config(['seratus.analytics.enabled' => true, 'seratus.analytics.measurement_id' => 'G-SYNTHETIC01']);
        $body = $this->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('https://www.googletagmanager.com/gtag/js?id=G-SYNTHETIC01', $body);
        $this->assertStringNotContainsString('fonts.googleapis.com', $body);
        // PHP rendering only: no browser is launched and no telemetry is sent.
    }

    public function test_repository_config_has_opt_out_defaults_and_no_example_identifier(): void
    {
        $this->assertFalse(config('seratus.analytics.enabled'));
        // CI explicitly supplies an empty value; an unset local env returns null.
        // Neither is a configured destination, and analytics stays disabled.
        $this->assertContains(config('seratus.analytics.measurement_id'), [null, '']);
        $example = file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString("SERATUS_ANALYTICS_ENABLED=false\n", $example);
        $this->assertStringContainsString("SERATUS_ANALYTICS_MEASUREMENT_ID=\n", $example);
    }
}
