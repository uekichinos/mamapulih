<?php

use App\Domain\Delivery\DeliveryListService;
use App\Domain\Kitchen\BookingDayGenerator;
use App\Models\ClosureDay;

it('groups deliveries by run then zone with the documented columns', function () {
    $booking = kitchenTestBooking('lunch_dinner', 7);
    app(BookingDayGenerator::class)->generateFor($booking);

    $runs = app(DeliveryListService::class)->forDate($booking->start_date->copy());

    $zoneName = $booking->address->zone->name;
    $row = $runs['lunch'][$zoneName][0];

    expect($row['name'])->toBe($booking->customer->name);
    expect($row['phone'])->toBe($booking->customer->phone);
    expect($row['one_trip'])->toBeFalse();
    expect($runs)->toHaveKey('dinner');
});

it('skips closure days entirely', function () {
    $booking = kitchenTestBooking('lunch', 7);
    $closureDate = $booking->start_date->copy()->addDays(2);
    ClosureDay::query()->create(['date' => $closureDate->toDateString(), 'scope' => 'all', 'source' => 'manual']);
    app(BookingDayGenerator::class)->generateFor($booking);

    $runs = app(DeliveryListService::class)->forDate($closureDate);

    expect($runs)->toBe([]);
});
