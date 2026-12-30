<?php

use App\Domain\Kitchen\BookingDayGenerator;
use App\Models\ClosureDay;

it('generates one booking_day with two deliveries per day for lunch_dinner', function () {
    $booking = kitchenTestBooking('lunch_dinner', 7);

    app(BookingDayGenerator::class)->generateFor($booking);

    expect($booking->bookingDays()->count())->toBe(7);
    $day = $booking->bookingDays()->first();
    expect($day->status)->toBe('scheduled');
    expect($day->deliveries()->pluck('run')->sort()->values()->all())->toBe(['dinner', 'lunch']);
});

it('generates only a lunch delivery for lunch-only meal plans', function () {
    $booking = kitchenTestBooking('lunch', 7);

    app(BookingDayGenerator::class)->generateFor($booking);

    $day = $booking->bookingDays()->first();
    expect($day->deliveries()->pluck('run')->all())->toBe(['lunch']);
});

it('marks a closure date inside the window as skipped with no deliveries', function () {
    $booking = kitchenTestBooking('lunch', 7);
    $closureDate = $booking->start_date->copy()->addDays(2)->toDateString();
    ClosureDay::query()->create(['date' => $closureDate, 'scope' => 'all', 'source' => 'manual']);

    app(BookingDayGenerator::class)->generateFor($booking);

    $closed = $booking->bookingDays()->where('date', $closureDate)->first();
    expect($closed->status)->toBe('skipped');
    expect($closed->deliveries()->count())->toBe(0);
});

it('extends the tail with new scheduled days without duplicating existing ones', function () {
    $booking = kitchenTestBooking('lunch', 7);
    app(BookingDayGenerator::class)->generateFor($booking);

    app(BookingDayGenerator::class)->extendTail($booking, $booking->start_date->copy()->addDays(7), $booking->start_date->copy()->addDays(8));

    expect($booking->bookingDays()->count())->toBe(9);
});
