<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;

/** The flash the browser receives, as `HandleInertiaRequests` shares it. */
$sharedFlash = function (): array {
    $request = Request::create('/');
    $request->setLaravelSession(app('session.store'));

    return app(HandleInertiaRequests::class)->share($request)['flash'];
};

it('shares a success flash as the status the screen reads', function () use ($sharedFlash) {
    session()->flash('success', 'Campaign updated.');

    expect($sharedFlash())->toBe(['status' => 'Campaign updated.', 'error' => null]);
});

it('keeps a status flash and an error flash apart', function () use ($sharedFlash) {
    session()->flash('status', 'Post deleted.');
    session()->flash('error', 'Nope.');

    expect($sharedFlash())->toBe(['status' => 'Post deleted.', 'error' => 'Nope.']);
});
