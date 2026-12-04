<?php

use App\Support\BusyNotice;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::forget('olym.busy-notice');
    Cache::forget('olym.busy-cpu-sample');
});
afterEach(fn () => BusyNotice::$cpuReader = null);

function cpuSamples(array $samples): void
{
    BusyNotice::$cpuReader = function () use (&$samples) {
        return array_shift($samples);
    };
}

test('the busy strip is off by default', function () {
    expect(BusyNotice::active())->toBeFalse();
    $this->get('/login')->assertDontSee(__('common.busy_notice'));
});

test('the busy strip shows once CPU use between two samples reaches the threshold', function () {
    config(['olym.busy_cpu' => 90]);
    cpuSamples([[1000, 2000], [1950, 3000]]);

    expect(BusyNotice::active())->toBeFalse();
    Cache::forget('olym.busy-notice');
    $this->get('/login')->assertSee(__('common.busy_notice'));
});

test('the busy strip stays hidden under the threshold and when /proc/stat is unreadable', function () {
    config(['olym.busy_cpu' => 90]);
    cpuSamples([[1000, 2000], [1500, 3000], null]);

    BusyNotice::active();
    Cache::forget('olym.busy-notice');
    expect(BusyNotice::active())->toBeFalse();
    Cache::forget('olym.busy-notice');
    expect(BusyNotice::active())->toBeFalse();
});
