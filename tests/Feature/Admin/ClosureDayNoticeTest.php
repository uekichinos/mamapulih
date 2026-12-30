<?php

use App\Domain\Kitchen\BookingDayGenerator;
use App\Domain\Kitchen\ClosureNoticeMail;
use App\Enums\BookingStatus;
use App\Models\Address;
use App\Models\Booking;
use App\Models\ClosureDay;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

it('shifts an active booking end date by one day and lets admin notify the customer', function () {
    Mail::fake();

    $owner = User::factory()->create();
    $booking = kitchenTestBooking('lunch', 7);
    app(BookingDayGenerator::class)->generateFor($booking);
    $originalEnd = $booking->end_date->copy();
    $closureDate = $booking->start_date->copy()->addDays(2)->toDateString();

    $this->actingAs($owner)->post(route('admin.closure-days.store'), [
        'date' => $closureDate,
        'scope' => 'all',
        'reason' => 'Public holiday',
    ])->assertRedirect();

    $booking->refresh();
    expect($booking->end_date->toDateString())->toBe($originalEnd->copy()->addDay()->toDateString());
    expect($booking->bookingDays()->where('date', $closureDate)->first()->status)->toBe('skipped');

    $closureDay = ClosureDay::query()->where('date', $closureDate)->first();

    $this->actingAs($owner)->post(route('admin.closure-days.notify', $closureDay))->assertRedirect();

    Mail::assertSent(ClosureNoticeMail::class, 1);
});

it('extends the projected period for a booking that has not started yet', function () {
    $owner = User::factory()->create();

    $package = Package::query()->create(['name' => ['en' => 'Standard', 'ms' => 'Standard']]);
    $variant = $package->variants()->create([
        'birth_type' => 'normal', 'duration_days' => 7, 'meal_plan' => 'lunch',
        'meals_per_day' => 1, 'price_sen' => 35000,
    ]);
    $customer = Customer::factory()->create();
    $zone = Zone::query()->create(['name' => 'Zone', 'postcodes' => ['40000']]);
    $address = Address::query()->create([
        'customer_id' => $customer->id, 'zone_id' => $zone->id, 'line1' => 'x', 'postcode' => '40000',
    ]);

    $start = now()->addDays(10)->startOfDay();
    $end = $start->copy()->addDays(6);

    $booking = Booking::query()->create([
        'ref_no' => 'BK-'.uniqid(),
        'customer_id' => $customer->id,
        'variant_id' => $variant->id,
        'address_id' => $address->id,
        'edd' => $start->toDateString(),
        'expected_birth_type' => 'normal',
        'duration_days' => 7,
        'meal_plan' => 'lunch',
        'slots_used' => 1,
        'status' => BookingStatus::Reserved,
        'price_sen' => 35000,
        'daily_rate_sen' => 5000,
        'policy_snapshot' => [],
        'projected_period' => "[{$start->toDateString()},{$end->toDateString()}]",
    ]);

    $this->actingAs($owner)->post(route('admin.closure-days.store'), [
        'date' => $start->copy()->addDays(2)->toDateString(),
        'scope' => 'all',
    ]);

    // The stored period normalizes to an exclusive upper bound of $end+1;
    // shifting by the one new closure day pushes it to $end+2.
    $raw = DB::selectOne('select upper(projected_period) as upper from bookings where id = ?', [$booking->id]);
    expect($raw->upper)->toBe($end->copy()->addDays(2)->toDateString());
});
