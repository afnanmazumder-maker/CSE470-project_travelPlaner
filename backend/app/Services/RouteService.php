<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * R11: distance and travel time between the stops of a day, from OpenRouteService.
 *
 * Without an API key, or if OpenRouteService cannot be reached, the straight-line distance (a bit
 * longer for real streets) and an average speed give an estimate, so the map always has times.
 */
class RouteService
{
    /** @var array<string, string> Travel mode => OpenRouteService profile. */
    public const PROFILES = ['walking' => 'foot-walking', 'cycling' => 'cycling-regular', 'driving' => 'driving-car'];

    /** Average speed in km/h, used for estimates. */
    private const SPEED_KMH = ['walking' => 5, 'cycling' => 15, 'driving' => 30];

    /** Streets are longer than a straight line. */
    private const DETOUR = 1.3;

    /**
     * One leg for every pair of neighbouring points.
     *
     * @param  list<array{lat: float, lng: float}>  $points
     * @return array{legs: list<array{distance_km: float, minutes: int}>, source: string}
     */
    public function legs(array $points, string $mode): array
    {
        if (count($points) < 2) {
            return ['legs' => [], 'source' => 'none'];
        }

        $legs = config('services.openrouteservice.key') ? $this->fromOpenRouteService($points, $mode) : null;

        return $legs !== null
            ? ['legs' => $legs, 'source' => 'openrouteservice']
            : ['legs' => $this->estimate($points, $mode), 'source' => 'estimate'];
    }

    /**
     * @param  list<array{lat: float, lng: float}>  $points
     * @return list<array{distance_km: float, minutes: int}>
     */
    public function estimate(array $points, string $mode): array
    {
        $legs = [];

        for ($i = 1; $i < count($points); $i++) {
            $km = $this->distanceKm($points[$i - 1], $points[$i]) * self::DETOUR;

            $legs[] = [
                'distance_km' => round($km, 1),
                'minutes' => (int) max(1, round($km / self::SPEED_KMH[$mode] * 60)),
            ];
        }

        return $legs;
    }

    /**
     * Straight-line distance in km (haversine).
     *
     * @param  array{lat: float, lng: float}  $a
     * @param  array{lat: float, lng: float}  $b
     */
    public function distanceKm(array $a, array $b): float
    {
        $earthRadiusKm = 6371;
        $latDelta = deg2rad($b['lat'] - $a['lat']);
        $lngDelta = deg2rad($b['lng'] - $a['lng']);

        $h = sin($latDelta / 2) ** 2
            + cos(deg2rad($a['lat'])) * cos(deg2rad($b['lat'])) * sin($lngDelta / 2) ** 2;

        return 2 * $earthRadiusKm * asin(sqrt($h));
    }

    /**
     * @param  list<array{lat: float, lng: float}>  $points
     * @return list<array{distance_km: float, minutes: int}>|null
     */
    private function fromOpenRouteService(array $points, string $mode): ?array
    {
        $coordinates = array_map(fn (array $point): array => [$point['lng'], $point['lat']], $points);
        $cacheKey = 'ors:'.$mode.':'.md5(json_encode($coordinates));

        return Cache::remember($cacheKey, now()->addDay(), function () use ($coordinates, $mode): ?array {
            try {
                $response = Http::timeout(config('services.openrouteservice.timeout'))
                    ->withHeaders(['Authorization' => config('services.openrouteservice.key')])
                    ->acceptJson()
                    ->post(
                        rtrim(config('services.openrouteservice.url'), '/').'/v2/directions/'.self::PROFILES[$mode],
                        ['coordinates' => $coordinates],
                    );
            } catch (ConnectionException) {
                return null;
            }

            $segments = $response->successful() ? $response->json('routes.0.segments') : null;

            if (! is_array($segments) || count($segments) !== count($coordinates) - 1) {
                return null;
            }

            return array_map(fn (array $segment): array => [
                'distance_km' => round($segment['distance'] / 1000, 1),
                'minutes' => (int) max(1, round($segment['duration'] / 60)),
            ], $segments);
        });
    }
}
