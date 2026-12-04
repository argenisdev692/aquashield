<?php

declare(strict_types=1);

use Shared\Domain\Services\UsPhoneNormalizer;

it('normalizes US numbers and keeps anything else trimmed', function (string $raw, string $expected): void {
    expect(UsPhoneNormalizer::normalize($raw))->toBe($expected);
})->with([
    'ten digits' => ['(713) 555-0199', '+17135550199'],
    'eleven digits with country code' => ['1 713 555 0199', '+17135550199'],
    'international' => [' +44 20 7946 0958 ', '+44 20 7946 0958'],
    'too short' => ['555-0199', '555-0199'],
]);
