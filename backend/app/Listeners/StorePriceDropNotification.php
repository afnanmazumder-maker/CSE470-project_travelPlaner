<?php

namespace App\Listeners;

use App\Events\FlightPriceDropped;
use App\Services\NotificationService;

/**
 * R18: also puts R9's price-drop alert in the traveler's notification inbox.
 * R9 already emails it (EmailPriceDropAlert), so this stores the in-app copy only.
 */
class StorePriceDropNotification
{
    public function __construct(private NotificationService $notifications) {}

    public function handle(FlightPriceDropped $event): void
    {
        $alert = $event->alert;
        $price = number_format($event->price, 2);
        $was = $event->previousPrice !== null ? ' (was $'.number_format($event->previousPrice, 2).')' : '';
        $when = $alert->depart_date ? ' on '.$alert->depart_date->format('j M Y') : '';

        $this->notifications->notify(
            $alert->user, 'price_drop', "price:{$alert->id}:{$price}",
            "{$alert->origin} → {$alert->destination} fares dropped to \${$price}",
            "The cheapest fare on your watched route{$when} is now \${$price} per passenger{$was}.",
            ['url' => '/flights'],
        );
    }
}
