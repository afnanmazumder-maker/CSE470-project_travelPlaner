<?php

namespace App\Services;

use App\Models\Attraction;
use App\Models\Destination;
use App\Models\Trip;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * R12: weather for every day of a trip and the best months to visit, from the free Open-Meteo API.
 *
 * Days up to 15 days from today get a real forecast. Later days get the typical weather: last year's
 * weather around the same date (3 days either side, averaged). The same last-year data ranks the
 * months, so one request per destination gives both. A day with heavy rain, a storm, snow or
 * extreme heat or cold is flagged, with a few indoor places to swap in. If Open-Meteo cannot be
 * reached the days come back without weather and `unavailable` is true.
 */
class WeatherService
{
    private const FORECAST_DAYS_AHEAD = 15;

    private const MAX_DAYS = 30;

    private const RAIN_MM = 5;

    private const HOT_C = 35;

    private const COLD_C = 0;

    private const COMFORTABLE_C = 22;

    private const DAILY = 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum';

    /** Places that stay open whatever the weather. */
    private const INDOOR_TAGS = ['museum', 'art', 'shopping'];

    /**
     * @return array{days: list<array<string, mixed>>, destinations: list<array<string, mixed>>, unavailable: bool}
     */
    public function forTrip(Trip $trip): array
    {
        $trip->loadMissing('stops.destination');
        $firstStop = $trip->stops->first()?->destination;

        if ($trip->start_date === null || $trip->end_date === null || $firstStop === null) {
            return ['days' => [], 'destinations' => [], 'unavailable' => false];
        }

        $trip->load('itineraryDays.items.attraction');
        $itineraryDays = $trip->itineraryDays->keyBy('day_number');
        $stops = $trip->stops->pluck('destination')->keyBy('id');

        // Each day belongs to the destination of its first stop, else the day before, else the trip's first stop.
        $plan = [];
        $current = $firstStop;

        for ($number = 1; $number <= min($trip->dayCount(), self::MAX_DAYS); $number++) {
            $itineraryDay = $itineraryDays->get($number);
            $firstAttraction = $itineraryDay?->items->first()?->attraction;

            if ($firstAttraction !== null && $stops->has($firstAttraction->destination_id)) {
                $current = $stops->get($firstAttraction->destination_id);
            }

            $plan[] = [
                'day_number' => $number,
                'date' => $trip->start_date->copy()->addDays($number - 1)->toDateString(),
                'destination' => $current,
                'planned_ids' => $itineraryDay?->items->pluck('attraction_id')->all() ?? [],
            ];
        }

        $today = today();
        $lastForecastDay = $today->copy()->addDays(self::FORECAST_DAYS_AHEAD)->toDateString();
        $unavailable = false;
        $weather = [];

        foreach (collect($plan)->groupBy(fn (array $day): int => $day['destination']->id) as $destinationId => $destinationDays) {
            $destination = $destinationDays->first()['destination'];
            $dates = $destinationDays->pluck('date');
            $forecastDates = $dates->filter(fn (string $date): bool => $date >= $today->toDateString() && $date <= $lastForecastDay);

            $forecast = [];
            if ($forecastDates->isNotEmpty()) {
                $forecast = $this->forecast($destination, $forecastDates->min(), $forecastDates->max());
                $unavailable = $unavailable || $forecast === null;
            }

            $lastYear = $this->lastYear($destination);
            $unavailable = $unavailable || $lastYear === null;

            $weather[$destinationId] = ['forecast' => $forecast ?? [], 'last_year' => $lastYear ?? []];
        }

        $indoorPlaces = [];
        $days = [];

        foreach ($plan as $day) {
            $destination = $day['destination'];
            $conditions = $weather[$destination->id]['forecast'][$day['date']] ?? null;
            $source = 'forecast';

            if ($conditions === null) {
                $conditions = $this->typicalFor($day['date'], $weather[$destination->id]['last_year']);
                $source = 'climate';
            }

            $reasons = $conditions === null ? [] : $this->badWeatherReasons($conditions);
            $indoor = [];

            if ($reasons !== []) {
                $indoorPlaces[$destination->id] ??= Attraction::where('destination_id', $destination->id)
                    ->orderByDesc('popularity')
                    ->get(['id', 'name', 'tags']);

                $indoor = $indoorPlaces[$destination->id]
                    ->filter(fn (Attraction $a): bool => array_intersect(self::INDOOR_TAGS, $a->tags ?? []) !== [] && ! in_array($a->id, $day['planned_ids'], true))
                    ->take(3)
                    ->map(fn (Attraction $a): array => ['id' => $a->id, 'name' => $a->name])
                    ->values()
                    ->all();
            }

            $days[] = [
                'day_number' => $day['day_number'],
                'date' => $day['date'],
                'destination' => $destination->name,
                'source' => $conditions === null ? null : $source,
                'summary' => $conditions === null ? null : $this->describe($conditions['weather_code']),
                'temp_max' => $conditions['temp_max'] ?? null,
                'temp_min' => $conditions['temp_min'] ?? null,
                'precipitation_mm' => $conditions['precipitation_mm'] ?? null,
                'bad_weather' => $reasons !== [],
                'reasons' => $reasons,
                'indoor_alternatives' => $indoor,
            ];
        }

        $tripMonth = (int) $trip->start_date->format('n');

        return [
            'days' => $days,
            'destinations' => collect($weather)->map(function (array $data, int $destinationId) use ($stops, $tripMonth): array {
                $best = $this->bestMonths($data['last_year']);

                return [
                    'name' => $stops->get($destinationId)->name,
                    'best_months' => $best,
                    'advice' => $best === [] ? null : $this->advice($best, $tripMonth),
                ];
            })->values()->all(),
            'unavailable' => $unavailable,
        ];
    }

    /**
     * Why a day counts as bad weather (empty when it does not).
     *
     * @param  array{temp_max: float, temp_min: float, precipitation_mm: float, weather_code: int|null}  $day
     * @return list<string>
     */
    public function badWeatherReasons(array $day): array
    {
        $reasons = [];
        $code = $day['weather_code'] ?? null;

        if ($code !== null && $code >= 95) {
            $reasons[] = 'Thunderstorms';
        }

        if ($day['precipitation_mm'] >= self::RAIN_MM) {
            $reasons[] = 'Rain ('.round($day['precipitation_mm']).' mm)';
        }

        if ($code !== null && (($code >= 71 && $code <= 77) || $code === 85 || $code === 86)) {
            $reasons[] = 'Snow';
        }

        if ($day['temp_max'] >= self::HOT_C) {
            $reasons[] = 'Very hot ('.round($day['temp_max']).'°C)';
        }

        if ($day['temp_max'] <= self::COLD_C) {
            $reasons[] = 'Freezing ('.round($day['temp_max']).'°C)';
        }

        return $reasons;
    }

    /**
     * A short description of an Open-Meteo (WMO) weather code.
     */
    public function describe(?int $code): string
    {
        return match (true) {
            $code === null => 'Typical weather',
            $code === 0 => 'Clear sky',
            $code <= 3 => 'Partly cloudy',
            $code <= 48 => 'Fog',
            $code <= 57 => 'Drizzle',
            $code <= 67 => 'Rain',
            $code <= 77 => 'Snow',
            $code <= 82 => 'Rain showers',
            $code <= 86 => 'Snow showers',
            default => 'Thunderstorms',
        };
    }

    /**
     * The three most comfortable months of last year's weather (about 22°C and the fewest rainy days),
     * in calendar order.
     *
     * @param  array<string, array{temp_max: float, temp_min: float, precipitation_mm: float}>  $lastYear  Keyed by date.
     * @return list<array{month: int, name: string, avg_temp: float, rainy_days: int}>
     */
    public function bestMonths(array $lastYear): array
    {
        $months = [];

        foreach ($lastYear as $date => $row) {
            $month = (int) substr($date, 5, 2);
            $months[$month]['temps'][] = ($row['temp_max'] + $row['temp_min']) / 2;
            $months[$month]['rainy'] = ($months[$month]['rainy'] ?? 0) + ($row['precipitation_mm'] >= 1 ? 1 : 0);
        }

        $ranked = [];

        foreach ($months as $month => $data) {
            if (count($data['temps']) < 20) {
                continue;
            }

            $avgTemp = array_sum($data['temps']) / count($data['temps']);

            $ranked[] = [
                'month' => $month,
                'name' => date('F', mktime(0, 0, 0, $month, 1)),
                'avg_temp' => round($avgTemp, 1),
                'rainy_days' => $data['rainy'],
                'score' => -abs($avgTemp - self::COMFORTABLE_C) - 0.5 * $data['rainy'],
            ];
        }

        usort($ranked, fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        $best = array_slice($ranked, 0, 3);
        usort($best, fn (array $a, array $b): int => $a['month'] <=> $b['month']);

        return array_map(fn (array $month): array => array_diff_key($month, ['score' => true]), $best);
    }

    /**
     * @param  list<array{month: int, name: string}>  $best
     */
    public function advice(array $best, int $tripMonth): string
    {
        $names = array_column($best, 'name');

        if (in_array($tripMonth, array_column($best, 'month'), true)) {
            return 'Good timing: your trip falls in one of the best months to visit ('.implode(', ', $names).').';
        }

        return 'The best months to visit are '.implode(', ', $names).'. Your trip is in '.date('F', mktime(0, 0, 0, $tripMonth, 1)).'.';
    }

    /**
     * Typical weather for a date: last year's weather for the 7 days around the same date, averaged.
     *
     * @param  array<string, array{temp_max: float, temp_min: float, precipitation_mm: float}>  $lastYear  Keyed by date.
     * @return array{temp_max: float, temp_min: float, precipitation_mm: float, weather_code: null}|null
     */
    public function typicalFor(string $date, array $lastYear): ?array
    {
        $byMonthAndDay = [];
        foreach ($lastYear as $day => $row) {
            $byMonthAndDay[substr($day, 5)] = $row;
        }

        $rows = [];

        foreach (range(-3, 3) as $offset) {
            $key = (new DateTimeImmutable($date))->modify("{$offset} days")->format('m-d');

            if (isset($byMonthAndDay[$key])) {
                $rows[] = $byMonthAndDay[$key];
            }
        }

        if ($rows === []) {
            return null;
        }

        return [
            'temp_max' => round(array_sum(array_column($rows, 'temp_max')) / count($rows), 1),
            'temp_min' => round(array_sum(array_column($rows, 'temp_min')) / count($rows), 1),
            'precipitation_mm' => round(array_sum(array_column($rows, 'precipitation_mm')) / count($rows), 1),
            'weather_code' => null,
        ];
    }

    /**
     * Turn Open-Meteo's "daily" lists into one row per date.
     *
     * @param  array<string, list<mixed>>  $daily
     * @return array<string, array{temp_max: float, temp_min: float, precipitation_mm: float, weather_code: int|null}>
     */
    public function rows(array $daily): array
    {
        $rows = [];

        foreach ($daily['time'] ?? [] as $index => $date) {
            $max = $daily['temperature_2m_max'][$index] ?? null;
            $min = $daily['temperature_2m_min'][$index] ?? null;

            if ($max === null || $min === null) {
                continue;
            }

            $rows[$date] = [
                'temp_max' => (float) $max,
                'temp_min' => (float) $min,
                'precipitation_mm' => (float) ($daily['precipitation_sum'][$index] ?? 0),
                'weather_code' => isset($daily['weather_code'][$index]) ? (int) $daily['weather_code'][$index] : null,
            ];
        }

        return $rows;
    }

    /** @return array<string, array<string, mixed>>|null */
    private function forecast(Destination $destination, string $from, string $to): ?array
    {
        return $this->fetch(config('services.open_meteo.forecast_url'), $destination, [
            'start_date' => $from,
            'end_date' => $to,
        ], now()->addHour());
    }

    /** @return array<string, array<string, mixed>>|null */
    private function lastYear(Destination $destination): ?array
    {
        $year = now()->year - 1;

        return $this->fetch(config('services.open_meteo.archive_url'), $destination, [
            'start_date' => "{$year}-01-01",
            'end_date' => "{$year}-12-31",
        ], now()->addDays(30));
    }

    /**
     * @param  array<string, string>  $dates
     * @return array<string, array<string, mixed>>|null
     */
    private function fetch(string $url, Destination $destination, array $dates, \DateTimeInterface $keepUntil): ?array
    {
        $params = $dates + [
            'latitude' => $destination->latitude,
            'longitude' => $destination->longitude,
            'daily' => self::DAILY,
            'timezone' => 'auto',
        ];
        $cacheKey = 'open-meteo:'.md5($url.json_encode($params));

        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        try {
            $response = Http::timeout(config('services.open_meteo.timeout'))->acceptJson()->get($url, $params);
        } catch (ConnectionException $e) {
            Log::warning('Open-Meteo unreachable', ['error' => $e->getMessage()]);

            return null;
        }

        $daily = $response->successful() ? $response->json('daily') : null;

        if (! is_array($daily)) {
            return null;
        }

        $rows = $this->rows($daily);
        Cache::put($cacheKey, $rows, $keepUntil);

        return $rows;
    }
}
