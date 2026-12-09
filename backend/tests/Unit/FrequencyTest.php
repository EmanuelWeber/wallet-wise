<?php

namespace Tests\Unit;

use App\Enums\Frequency;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class FrequencyTest extends TestCase
{
    public function test_monthly_does_not_overflow_and_keeps_original_day(): void
    {
        $start = CarbonImmutable::parse('2026-01-31');

        $this->assertSame('2026-02-28', Frequency::Monthly->occurrence($start, 1)->toDateString());
        $this->assertSame('2026-03-31', Frequency::Monthly->occurrence($start, 2)->toDateString());
    }

    public function test_weekly_and_yearly(): void
    {
        $start = CarbonImmutable::parse('2024-02-29');

        $this->assertSame('2024-03-07', Frequency::Weekly->occurrence($start, 1)->toDateString());
        $this->assertSame('2025-02-28', Frequency::Yearly->occurrence($start, 1)->toDateString());
    }
}
