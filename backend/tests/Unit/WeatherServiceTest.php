<?php

namespace Tests\Unit;

use App\Services\WeatherService;
use PHPUnit\Framework\TestCase;

class WeatherServiceTest extends TestCase
{
    private WeatherService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new WeatherService;
    }

    private function day(array $overrides = []): array
    {
        return array_merge(['temp_max' => 22.0, 'temp_min' => 14.0, 'precipitation_mm' => 0.0, 'weather_code' => 1], $overrides);
    }

    /** One row for every day of 2026. A month's weather comes from the $months map, the rest is cold and wet. */
    private function year(array $months): array
    {
        $rows = [];

        for ($i = 0; $i < 365; $i++) {
            $date = date('Y-m-d', strtotime("2026-01-01 +{$i} days"));
            $month = (int) substr($date, 5, 2);
            $rows[$date] = $months[$month] ?? $this->day(['temp_max' => 5.0, 'temp_min' => 0.0, 'precipitation_mm' => 3.0]);
        }

        return $rows;
    }

    public function test_a_calm_day_is_not_bad_weather(): void
    {
        $this->assertSame([], $this->service->badWeatherReasons($this->day()));
    }

    public function test_rain_storms_snow_heat_and_frost_are_flagged(): void
    {
        $this->assertSame(['Rain (12 mm)'], $this->service->badWeatherReasons($this->day(['precipitation_mm' => 12.0])));
        $this->assertSame(['Thunderstorms'], $this->service->badWeatherReasons($this->day(['weather_code' => 95])));
        $this->assertSame(['Snow'], $this->service->badWeatherReasons($this->day(['weather_code' => 73, 'temp_max' => 3.0])));
        $this->assertSame(['Very hot (37°C)'], $this->service->badWeatherReasons($this->day(['temp_max' => 37.0])));
        $this->assertSame(['Freezing (-2°C)'], $this->service->badWeatherReasons($this->day(['temp_max' => -2.0, 'temp_min' => -8.0])));
    }

    public function test_light_rain_is_not_flagged_and_typical_days_have_no_code(): void
    {
        $this->assertSame([], $this->service->badWeatherReasons($this->day(['precipitation_mm' => 2.0])));
        $this->assertSame([], $this->service->badWeatherReasons($this->day(['weather_code' => null])));
    }

    public function test_weather_codes_are_described_in_words(): void
    {
        $this->assertSame('Typical weather', $this->service->describe(null));
        $this->assertSame('Clear sky', $this->service->describe(0));
        $this->assertSame('Rain', $this->service->describe(61));
        $this->assertSame('Snow', $this->service->describe(73));
        $this->assertSame('Thunderstorms', $this->service->describe(95));
    }

    public function test_rows_are_keyed_by_date_and_skip_days_without_temperatures(): void
    {
        $rows = $this->service->rows([
            'time' => ['2027-05-01', '2027-05-02'],
            'temperature_2m_max' => [20.5, null],
            'temperature_2m_min' => [12.0, null],
            'precipitation_sum' => [null, 1.0],
            'weather_code' => [3, 3],
        ]);

        $this->assertSame(['2027-05-01'], array_keys($rows));
        $this->assertSame(['temp_max' => 20.5, 'temp_min' => 12.0, 'precipitation_mm' => 0.0, 'weather_code' => 3], $rows['2027-05-01']);
    }

    public function test_best_months_are_the_mild_dry_ones_in_calendar_order(): void
    {
        $mild = $this->day(['temp_max' => 25.0, 'temp_min' => 17.0]);
        $best = $this->service->bestMonths($this->year([9 => $mild, 5 => $mild, 6 => $mild]));

        $this->assertSame([5, 6, 9], array_column($best, 'month'));
        $this->assertSame('May', $best[0]['name']);
        $this->assertSame(21.0, $best[0]['avg_temp']);
        $this->assertSame(0, $best[0]['rainy_days']);
    }

    public function test_a_hot_dry_month_loses_to_a_mild_one(): void
    {
        $mild = $this->day(['temp_max' => 25.0, 'temp_min' => 17.0]);
        $scorching = $this->day(['temp_max' => 42.0, 'temp_min' => 30.0]);

        $best = $this->service->bestMonths($this->year([4 => $mild, 5 => $mild, 6 => $mild, 7 => $scorching]));

        $this->assertSame([4, 5, 6], array_column($best, 'month'));
    }

    public function test_months_with_too_little_data_are_not_ranked(): void
    {
        $this->assertSame([], $this->service->bestMonths([
            '2026-05-01' => $this->day(), '2026-05-02' => $this->day(),
        ]));
    }

    public function test_advice_says_whether_the_trip_is_in_a_best_month(): void
    {
        $best = [['month' => 5, 'name' => 'May'], ['month' => 6, 'name' => 'June']];

        $this->assertStringContainsString('Good timing', $this->service->advice($best, 5));
        $this->assertStringContainsString('The best months to visit are May, June', $this->service->advice($best, 12));
        $this->assertStringContainsString('Your trip is in December', $this->service->advice($best, 12));
    }

    public function test_typical_weather_averages_last_year_around_the_same_date(): void
    {
        $lastYear = [];
        foreach (range(11, 17) as $day) {
            $lastYear[sprintf('2026-07-%02d', $day)] = $this->day(['temp_max' => (float) ($day + 9), 'temp_min' => 10.0, 'precipitation_mm' => 2.0]);
        }

        $typical = $this->service->typicalFor('2027-07-14', $lastYear);

        $this->assertSame(23.0, $typical['temp_max']);
        $this->assertSame(10.0, $typical['temp_min']);
        $this->assertSame(2.0, $typical['precipitation_mm']);
        $this->assertNull($typical['weather_code']);
    }

    public function test_typical_weather_works_for_a_trip_years_after_the_data(): void
    {
        $lastYear = ['2025-03-01' => $this->day(['temp_max' => 12.0]), '2025-03-02' => $this->day(['temp_max' => 14.0])];

        $this->assertSame(13.0, $this->service->typicalFor('2028-03-01', $lastYear)['temp_max']);
    }

    public function test_typical_weather_is_missing_when_there_is_no_data(): void
    {
        $this->assertNull($this->service->typicalFor('2027-07-14', []));
        $this->assertNull($this->service->typicalFor('2027-07-14', ['2026-01-01' => $this->day()]));
    }
}
