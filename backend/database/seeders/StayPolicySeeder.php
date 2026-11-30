<?php

namespace Database\Seeders;

use App\Models\Accommodation;
use App\Models\StayPolicy;
use Illuminate\Database\Seeder;

/**
 * R10: a policy for every demo stay, starting from its property type's typical values
 * (config/stays.php) with some variation: about one stay in five is non-refundable.
 * Run after AccommodationSeeder: php artisan db:seed --class=StayPolicySeeder
 */
class StayPolicySeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(1010);

        Accommodation::query()->orderBy('id')->each(function (Accommodation $stay): void {
            $policy = StayPolicy::defaultsFor($stay->property_type);

            if (mt_rand(1, 5) === 1) {
                $policy['free_cancellation_days'] = null;
            } elseif ($policy['free_cancellation_days'] !== null) {
                $policy['free_cancellation_days'] = max(1, $policy['free_cancellation_days'] + mt_rand(-1, 2));
            }

            $policy['tax_percent'] = max(0, $policy['tax_percent'] + mt_rand(-2, 2));
            $policy['total_rooms'] = max(2, (int) round($policy['total_rooms'] * mt_rand(70, 130) / 100));

            if ($stay->property_type === 'apartment') {
                $policy['cleaning_fee'] = 5 * mt_rand(5, 9);
            }

            StayPolicy::updateOrCreate(['accommodation_id' => $stay->id], $policy);
        });
    }
}
