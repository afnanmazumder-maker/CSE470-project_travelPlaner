<?php

namespace App\Services;

use App\Models\Trip;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Public holidays that fall on a trip, from the free Nager.Date API (https://date.nager.at).
 *
 * One request per country and year, kept for 30 days. If Nager.Date cannot be reached the trip
 * page still works: the answer is flagged "unavailable" and the failure is remembered for a few
 * minutes so a slow API does not slow every page load.
 */
class HolidayService
{
    private const CACHE_DAYS = 30;

    private const RETRY_AFTER_MINUTES = 10;

    /**
     * @return array{holidays: list<array<string, mixed>>, unavailable: bool}
     */
    public function forTrip(Trip $trip): array
    {
        if ($trip->start_date === null || $trip->end_date === null) {
            return ['holidays' => [], 'unavailable' => false];
        }

        $trip->loadMissing('stops.destination');

        // One entry per country, even when the trip visits two cities there.
        $countries = [];
        foreach ($trip->stops as $stop) {
            if ($stop->destination->country_code) {
                $countries[$stop->destination->country_code] = $stop->destination->country;
            }
        }

        $holidays = [];
        $unavailable = false;

        foreach ($countries as $code => $countryName) {
            foreach (range($trip->start_date->year, $trip->end_date->year) as $year) {
                $list = $this->publicHolidays($code, $year);

                if ($list === null) {
                    $unavailable = true;

                    continue;
                }

                foreach ($list as $holiday) {
                    $date = Carbon::parse($holiday['date']);

                    if ($date->lt($trip->start_date) || $date->gt($trip->end_date)) {
                        continue;
                    }

                    if (! in_array('Public', $holiday['types'] ?? ['Public'], true)) {
                        continue;
                    }

                    $holidays[] = [
                        'date' => $date->toDateString(),
                        'day_number' => (int) $trip->start_date->diffInDays($date) + 1,
                        'name' => $holiday['name'] ?? $holiday['localName'],
                        'local_name' => $holiday['localName'] ?? null,
                        'country' => $countryName,
                        'country_code' => $code,
                        'nationwide' => (bool) ($holiday['global'] ?? true),
                    ];
                }
            }
        }

        usort($holidays, fn (array $a, array $b): int => [$a['date'], $a['country']] <=> [$b['date'], $b['country']]);

        return ['holidays' => $holidays, 'unavailable' => $unavailable];
    }

    /**
     * All holidays of a country for a year, or null when Nager.Date could not be reached.
     *
     * @return list<array<string, mixed>>|null
     */
    private function publicHolidays(string $countryCode, int $year): ?array
    {
        $key = "nager:{$year}:{$countryCode}";
        $failKey = "nager:failed:{$year}:{$countryCode}";

        $cached = Cache::get($key);
        if ($cached !== null) {
            return $cached;
        }

        if (Cache::has($failKey)) {
            return null;
        }

        try {
            $response = Http::timeout(config('services.nager.timeout'))
                ->acceptJson()
                ->get(rtrim(config('services.nager.url'), '/')."/PublicHolidays/{$year}/{$countryCode}");
        } catch (ConnectionException $e) {
            Log::warning('Nager.Date unreachable', ['country' => $countryCode, 'error' => $e->getMessage()]);
            Cache::put($failKey, true, now()->addMinutes(self::RETRY_AFTER_MINUTES));

            return null;
        }

        // Nager.Date answers 404 (or 204) for a country it has no calendar for: that is "no holidays", not a failure.
        if (in_array($response->status(), [204, 404], true)) {
            Cache::put($key, [], now()->addDays(self::CACHE_DAYS));

            return [];
        }

        if (! $response->successful() || ! is_array($response->json())) {
            Cache::put($failKey, true, now()->addMinutes(self::RETRY_AFTER_MINUTES));

            return null;
        }

        Cache::put($key, $response->json(), now()->addDays(self::CACHE_DAYS));

        return $response->json();
    }
}
