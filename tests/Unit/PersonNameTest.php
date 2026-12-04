<?php

declare(strict_types=1);

use Shared\Application\Rules\PersonName;

$failures = function (string $value): array {
    $messages = [];
    (new PersonName)->validate('first_name', $value, function (string $message) use (&$messages): void {
        $messages[] = $message;
    });

    return $messages;
};

it('capitalizes each word and keeps deliberate mixed case', function (string $typed, string $stored) {
    expect(PersonName::normalize($typed))->toBe($stored);
})->with([
    ['  carlos   manuel ', 'Carlos Manuel'],
    ['PEREZ', 'Perez'],
    ['ángel núñez', 'Ángel Núñez'],
    ['McDonald', 'McDonald'],
    ["o'connor", "O'Connor"],
    ['D’ANGELO', "D'Angelo"],
    ['mary-jane', 'Mary-Jane'],
    ["ka'iulani", "Ka'iulani"],
]);

it('accepts real names', function (string $name) use ($failures) {
    expect($failures($name))->toBe([]);
})->with(['Carlos Manuel', 'Ángel', 'Aaron Lee', 'Harriett', "O'Connor", 'Mary-Jane']);

it('refuses what is not a name', function (string $name) use ($failures) {
    expect($failures($name))->not->toBe([]);
})->with([
    'digits' => ['Carlos2'],
    'symbols' => ['Carlos!'],
    'a trailing hyphen' => ['Mary-'],
    'a leading apostrophe' => ["'Ana"],
    'doubled separators' => ['Mary--Jane'],
    'a stretched letter' => ['Carlosss'],
    'a stretched letter in another case' => ['Aaaron'],
    'too long' => [str_repeat('ab', 26)],
]);
