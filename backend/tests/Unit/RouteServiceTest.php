<?php

namespace Tests\Unit;

use App\Services\RouteService;
use PHPUnit\Framework\TestCase;

class RouteServiceTest extends TestCase
{
    private RouteService $service;

    private array $louvre = ['lat' => 48.8606, 'lng' => 2.3376];

    private array $eiffel = ['lat' => 48.8584, 'lng' => 2.2945];

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new RouteService;
    }

    public function test_distance_is_the_straight_line_in_km(): void
    {
        $km = $this->service->distanceKm($this->louvre, $this->eiffel);

        $this->assertGreaterThan(3.0, $km);
        $this->assertLessThan(3.4, $km);
        $this->assertEqualsWithDelta(0.0, $this->service->distanceKm($this->louvre, $this->louvre), 0.0001);
    }

    public function test_estimate_gives_one_leg_for_each_pair_of_points(): void
    {
        $legs = $this->service->estimate([$this->louvre, $this->eiffel, $this->louvre], 'walking');

        $this->assertCount(2, $legs);
        $this->assertSame([], $this->service->estimate([$this->louvre], 'walking'));
    }

    public function test_walking_takes_longer_than_cycling_and_driving(): void
    {
        $points = [$this->louvre, $this->eiffel];

        $walking = $this->service->estimate($points, 'walking')[0]['minutes'];
        $cycling = $this->service->estimate($points, 'cycling')[0]['minutes'];
        $driving = $this->service->estimate($points, 'driving')[0]['minutes'];

        $this->assertGreaterThan($cycling, $walking);
        $this->assertGreaterThan($driving, $cycling);
    }

    public function test_a_walk_of_about_four_km_takes_about_fifty_minutes(): void
    {
        $leg = $this->service->estimate([$this->louvre, $this->eiffel], 'walking')[0];

        $this->assertGreaterThan(3.5, $leg['distance_km']);
        $this->assertLessThan(4.5, $leg['distance_km']);
        $this->assertGreaterThan(44, $leg['minutes']);
        $this->assertLessThan(56, $leg['minutes']);
    }

    public function test_two_stops_in_the_same_place_still_take_a_minute(): void
    {
        $leg = $this->service->estimate([$this->louvre, $this->louvre], 'driving')[0];

        $this->assertSame(0.0, $leg['distance_km']);
        $this->assertSame(1, $leg['minutes']);
    }
}
