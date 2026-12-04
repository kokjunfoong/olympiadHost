<?php

use App\Support\BusyNotice;
use Illuminate\Support\Facades\Cache;

beforeEach(fn () => Cache::forget('olym.busy-notice'));
afterEach(fn () => BusyNotice::$loadReader = null);

test('the busy strip is off by default and with a zero threshold', function () {
    expect(BusyNotice::active())->toBeFalse();
    $this->get('/login')->assertDontSee(__('common.busy_notice'));
});

test('the busy strip shows on the login page while the load reaches the threshold', function () {
    config(['olym.busy_load' => 3.0]);
    BusyNotice::$loadReader = fn () => [3.5, 1.0, 1.0];

    $this->get('/login')->assertSee(__('common.busy_notice'));
});

test('the busy strip stays hidden while the load is under the threshold', function () {
    config(['olym.busy_load' => 3.0]);
    BusyNotice::$loadReader = fn () => [2.9, 4.0, 4.0];

    expect(BusyNotice::active())->toBeFalse();
});
