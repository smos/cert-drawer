<?php

namespace Tests\Unit;

use App\Support\AppAgent;
use Tests\TestCase;

class AppAgentTest extends TestCase
{
    public function test_formats_iso_build_date_as_yyyy_mm_dd(): void
    {
        config(['app.build_date' => '2026-12-28T10:15:30Z']);
        $this->assertSame('CertDrawer/2026-12-28', AppAgent::userAgent());
    }

    public function test_formats_date_only_build_date(): void
    {
        config(['app.build_date' => '2026-12-28']);
        $this->assertSame('CertDrawer/2026-12-28', AppAgent::userAgent());
    }

    public function test_falls_back_to_dev_for_unknown_empty_or_invalid_build_date(): void
    {
        foreach (['unknown', 'Unknown', '', '   ', '2026-13-45', 'not-a-date'] as $value) {
            config(['app.build_date' => $value]);
            $this->assertSame('CertDrawer/dev', AppAgent::userAgent(), "Failed for build_date: '{$value}'");
        }
    }
}
