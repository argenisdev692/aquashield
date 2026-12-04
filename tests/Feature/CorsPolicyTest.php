<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;

function corsPreflight(string $origin): TestResponse
{
    return test()->call('OPTIONS', '/api/contact-supports', server: [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);
}

it('allows a configured origin', function (): void {
    $origin = config('cors.allowed_origins')[0];

    corsPreflight($origin)->assertHeader('Access-Control-Allow-Origin', $origin);
});

it('never allows an unlisted origin or a wildcard', function (): void {
    $allowed = corsPreflight('https://unrelated.example')->headers->get('Access-Control-Allow-Origin');

    expect(config('cors.allowed_origins'))->not->toBeEmpty()->not->toContain('*')
        ->and($allowed)->not->toBe('*')
        ->and($allowed)->not->toBe('https://unrelated.example');
});
