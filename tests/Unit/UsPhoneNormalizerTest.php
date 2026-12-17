<?php

declare(strict_types=1);

use Shared\Domain\Services\UsPhoneNormalizer;

it('keeps the country code of a `+` number and reads a bare ten digit one as US', function (string $raw, string $expected): void {
    expect(UsPhoneNormalizer::normalize($raw))->toBe($expected);
})->with([
    'ten digits' => ['(713) 555-0199', '+17135550199'],
    'eleven digits with country code' => ['1 713 555 0199', '+17135550199'],
    'plus and the US code' => ['+1 (713) 555-0199', '+17135550199'],
    'ten digits abroad' => ['+45 12 34 56 78', '+4512345678'],
    'international' => [' +44 20 7946 0958 ', '+442079460958'],
    'domestic trunk zero' => ['+44 (0)20 7946 0958', '+442079460958'],
    'extension left for validation' => ['+44 20 7946 0958 ext 5', '+44 20 7946 0958 ext 5'],
    'incomplete North American number' => ['+1 555-0199', '+1 555-0199'],
    'too short' => ['555-0199', '555-0199'],
]);
