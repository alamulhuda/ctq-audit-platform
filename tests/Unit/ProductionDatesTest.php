<?php

namespace Tests\Unit;

use App\Support\Tqc\ProductionDates;
use PHPUnit\Framework\TestCase;

class ProductionDatesTest extends TestCase
{
    public function test_weekdays_inside_period_are_generated(): void
    {
        $dates = ProductionDates::between('2026-01-05', '2026-01-09', [1, 2, 3, 4, 5]);

        $this->assertSame([
            '2026-01-05',
            '2026-01-06',
            '2026-01-07',
            '2026-01-08',
            '2026-01-09',
        ], $dates);
    }

    public function test_saturday_and_sunday_are_excluded_by_default(): void
    {
        $dates = ProductionDates::between('2026-01-02', '2026-01-05', [1, 2, 3, 4, 5]);

        $this->assertSame(['2026-01-02', '2026-01-05'], $dates);
    }

    public function test_custom_workdays_are_respected(): void
    {
        $dates = ProductionDates::between('2026-01-05', '2026-01-11', [6]);

        $this->assertSame(['2026-01-10'], $dates);
    }

    public function test_rows_carry_the_default_hours(): void
    {
        $rows = ProductionDates::rows('2026-01-05', '2026-01-06', [1, 2, 3, 4, 5], 6);

        $this->assertSame([
            ['date' => '2026-01-05', 'hours' => 6],
            ['date' => '2026-01-06', 'hours' => 6],
        ], $rows);
    }

    public function test_rows_clamp_hours_to_a_sane_range(): void
    {
        $rows = ProductionDates::rows('2026-01-05', '2026-01-05', [1], 40);

        $this->assertSame(24, $rows[0]['hours']);
    }

    public function test_reversed_period_returns_nothing(): void
    {
        $this->assertSame([], ProductionDates::between('2026-01-09', '2026-01-05', [1, 2, 3, 4, 5]));
    }
}
