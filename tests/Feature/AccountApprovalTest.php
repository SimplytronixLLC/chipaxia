<?php

use App\Models\StockOffer;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

function stockist(string $status = 'approved'): User
{
    $user = User::factory()->create();
    $user->forceFill(['account_type' => 'stockist', 'account_status' => $status, 'company' => 'Acme'])->save();

    return $user;
}

$line = ['part_number' => 'lm317t', 'manufacturer' => 'TI', 'quantity' => 100, 'unit_price' => 0.5];

test('only approved stockists can upload stock', function () use ($line) {
    Mail::fake();

    $this->actingAs(stockist('pending'))->post('/my-stock', $line)->assertForbidden();
    $this->actingAs(stockist('rejected'))->post('/my-stock', $line)->assertForbidden();
    $this->actingAs(stockist())->post('/my-stock', $line)->assertRedirect();
});

test('uploaded stock is not listed until an admin accepts it', function () use ($line) {
    Mail::fake();
    $user = stockist();
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();

    $this->actingAs($user)->post('/my-stock', $line);
    expect(StockOffer::count())->toBe(0);

    $id = $user->stockSubmissions()->value('id');
    $this->actingAs($admin)->patch("/admin/submissions/{$id}", ['status' => 'approved'])->assertRedirect();

    expect(StockOffer::where('is_verified', false)->count())->toBe(1);
});

test('users cannot approve themselves', function () {
    $user = stockist('pending');

    $this->actingAs($user)->patch("/admin/users/{$user->id}", ['account_status' => 'approved'])->assertForbidden();

    expect($user->fresh()->account_status)->toBe('pending');
});
