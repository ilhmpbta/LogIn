<?php

namespace Tests\Unit\Incidents;

use App\Models\BannedIp;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class BannedIpTest extends TestCase
{
    public function test_an_ip_without_an_expiry_is_active(): void
    {
        $ban = new BannedIp(['expires_at' => null]);

        $this->assertTrue($ban->isActive());
    }

    public function test_an_ip_with_a_future_expiry_is_active(): void
    {
        $ban = new BannedIp(['expires_at' => CarbonImmutable::now()->addHour()]);

        $this->assertTrue($ban->isActive());
    }

    public function test_an_ip_with_a_past_expiry_is_not_active(): void
    {
        $ban = new BannedIp(['expires_at' => CarbonImmutable::now()->subSecond()]);

        $this->assertFalse($ban->isActive());
    }
}
