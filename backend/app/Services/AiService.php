<?php

namespace App\Services;

use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Http;

class AiService
{
    public function recommend(
        array $weights,
        array $attractions,
        int $limit,
        ?string $budgetBand = null,
        ?string $pace = null,
    ): ?array {
        return $this->post('/recommendations', [
            'interest_weights' => (object) $weights,
            'attractions' => $attractions,
            'limit' => $limit,
            'budget_band' => $budgetBand,
            'pace' => $pace,
        ]);
    }

    public function updateWeights(array $weights, array $tags, string $action): ?array
    {
        return $this->post('/weights/update', [
            'interest_weights' => (object) $weights,
            'tags' => $tags,
            'action' => $action,
        ]);
    }

    /**
     * R5: group attractions into days, order each day and split it into morning, afternoon and evening.
     *
     * @param  list<array{id: int, name: string, latitude: float, longitude: float}>  $attractions
     */
    public function itinerary(array $attractions, int $numDays, ?int $maxPerDay = null): ?array
    {
        return $this->post('/itinerary', array_filter([
            'attractions' => $attractions,
            'num_days' => $numDays,
            'max_per_day' => $maxPerDay,
        ], fn ($value): bool => $value !== null));
    }

    private function post(string $path, array $payload): ?array
    {
        try {
            return Http::baseUrl(config('services.ai.url'))
                ->timeout(5)
                ->acceptJson()
                ->post($path, $payload)
                ->throw()
                ->json();
        } catch (HttpClientException) {
            return null;
        }
    }
}