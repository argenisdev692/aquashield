<?php

declare(strict_types=1);

use Modules\SocialMedia\Application\Support\SocialMediaTextSanitizer;

it('strips tags and control characters from social copy', function (): void {
    $sanitizer = new SocialMediaTextSanitizer;

    expect($sanitizer->clean('<script>alert(1)</script> Safe copy'))
        ->toBe('alert(1) Safe copy')
        ->and($sanitizer->clean("  line\x00\ntext  "))
        ->toBe("line\ntext")
        ->and($sanitizer->clean(null))
        ->toBeNull();
});

it('cleans, de-duplicates and drops empty hashtags', function (): void {
    $sanitizer = new SocialMediaTextSanitizer;

    expect($sanitizer->hashtags(['#mold', ' #mold ', '<b>#water</b>', '   ']))
        ->toBe(['#mold', '#water']);
});
