<?php

namespace BeyondCode\Vouchers\Tests;

use Event;
use Vouchers;
use BeyondCode\Vouchers\Tests\Models\Item;
use BeyondCode\Vouchers\Tests\Models\User;
use BeyondCode\Vouchers\Events\VoucherRedeemed;
use BeyondCode\Vouchers\Exceptions\VoucherExpired;
use BeyondCode\Vouchers\Exceptions\VoucherIsInvalid;
use BeyondCode\Vouchers\Exceptions\VoucherAlreadyRedeemed;
use BeyondCode\Vouchers\Exceptions\VoucherRedemptionLimitReached;

class CanRedeemVouchersTest extends TestCase
{
    /** @test */
    public function it_throws_an_invalid_voucher_exception_for_invalid_codes()
    {
        $this->expectException(VoucherIsInvalid::class);

        $user = User::first();

        $user->redeemCode('invalid');
    }

    /** @test */
    public function it_attaches_users_when_they_redeem_a_code()
    {
        $user = User::find(1);
        $item = Item::create(['name' => 'Foo']);

        $vouchers = Vouchers::create($item);
        $voucher = $vouchers[0];

        $user->redeemCode($voucher->code);

        $this->assertCount(1, $user->vouchers);

        $userVouchers = $user->vouchers()->first();
        $this->assertNotNull($userVouchers->pivot->redeemed_at);
    }

    /** @test */
    public function users_can_not_redeem_the_same_voucher_twice()
    {
        $this->expectException(VoucherAlreadyRedeemed::class);

        $user = User::find(1);
        $item = Item::create(['name' => 'Foo']);

        $vouchers = Vouchers::create($item);
        $voucher = $vouchers[0];

        $user->redeemCode($voucher->code);
        $user->redeemCode($voucher->code);
    }

    /** @test */
    public function users_can_not_redeem_expired_vouchers()
    {
        $this->expectException(VoucherExpired::class);

        $user = User::find(1);
        $item = Item::create(['name' => 'Foo']);

        $vouchers = Vouchers::create($item, 1, [], today()->subDay());
        $voucher = $vouchers[0];

        $user->redeemCode($voucher->code);
    }

    /** @test */
    public function users_can_redeem_voucher_models()
    {
        $this->expectException(VoucherAlreadyRedeemed::class);

        $user = User::find(1);
        $item = Item::create(['name' => 'Foo']);

        $vouchers = Vouchers::create($item);
        $voucher = $vouchers[0];

        $user->redeemVoucher($voucher);
        $user->redeemVoucher($voucher);
    }

    /** @test */
    public function redeeming_vouchers_fires_an_event()
    {
        Event::fake();

        $user = User::find(1);
        $item = Item::create(['name' => 'Foo']);

        $vouchers = Vouchers::create($item);
        $voucher = $vouchers[0];

        $user->redeemVoucher($voucher);

        Event::assertDispatched(VoucherRedeemed::class, function ($e) use ($user, $voucher) {
            return $e->user->id === $user->id && $e->voucher->id === $voucher->id;
        });
    }

    public function test_is_valid_code()
    {
        $this->assertFalse(Vouchers::isValidCode('invalid'));

        $item = Item::create(['name' => 'Foo']);

        $voucher = $item->createVoucher();

        $this->assertTrue(Vouchers::isValidCode($voucher->code));
    }

    public function test_is_valid_voucher()
    {
        $item = Item::create(['name' => 'Foo']);
        $voucher = $item->createVoucher([], today()->subDay());

        $this->assertFalse(Vouchers::isValidVoucher($voucher));

        $item = Item::create(['name' => 'Foo']);
        $voucher = $item->createVoucher();

        $this->assertTrue(Vouchers::isValidVoucher($voucher));
    }

    /** @test */
    public function vouchers_can_have_a_redemption_limit()
    {
        $item = Item::create(['name' => 'Foo']);
        $voucher = $item->createVoucher([], null, 2);

        $first = User::find(1);
        $second = User::forceCreate([
            'name' => 'Second',
            'email' => 'second@email.com',
            'password' => 'test',
        ]);
        $third = User::forceCreate([
            'name' => 'Third',
            'email' => 'third@email.com',
            'password' => 'test',
        ]);

        $this->assertSame(2, $voucher->remainingRedemptions());
        $this->assertTrue(Vouchers::isValidCode($voucher->code));

        $first->redeemCode($voucher->code);
        $this->assertSame(1, $voucher->remainingRedemptions());

        $second->redeemCode($voucher->code);
        $this->assertSame(0, $voucher->remainingRedemptions());
        $this->assertTrue($voucher->hasReachedRedemptionLimit());
        $this->assertFalse(Vouchers::isValidCode($voucher->code));

        $this->expectException(VoucherRedemptionLimitReached::class);
        $third->redeemCode($voucher->code);
    }

    /** @test */
    public function vouchers_without_a_limit_can_be_redeemed_by_many_users()
    {
        $item = Item::create(['name' => 'Foo']);
        $voucher = $item->createVoucher();

        $this->assertNull($voucher->remainingRedemptions());
        $this->assertFalse($voucher->hasReachedRedemptionLimit());

        User::find(1)->redeemCode($voucher->code);
        User::forceCreate([
            'name' => 'Second',
            'email' => 'second@email.com',
            'password' => 'test',
        ])->redeemCode($voucher->code);

        $this->assertSame(2, $voucher->redemptionsCount());
        $this->assertTrue(Vouchers::isValidCode($voucher->code));
    }
}
