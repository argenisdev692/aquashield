<?php

declare(strict_types=1);

namespace Modules\Post\Tests\Unit;

use Modules\Post\Infrastructure\Ai\DomPostContentSanitizer;
use PHPUnit\Framework\TestCase;

class DomPostContentSanitizerTest extends TestCase
{
    public function test_removes_scripts_unknown_tags_and_unsafe_links(): void
    {
        $html = '<div onclick="evil()"><script>alert(1)</script><p>Safe <strong>text</strong></p>'
            .'<a href="javascript:alert(1)" style="color:red">bad</a>'
            .'<a href="https://example.com">good</a></div>';

        $output = (new DomPostContentSanitizer)->sanitize($html);

        $this->assertStringNotContainsString('<script', $output);
        $this->assertStringNotContainsString('javascript:', $output);
        $this->assertStringNotContainsString('onclick', $output);
        $this->assertStringNotContainsString('style=', $output);
        $this->assertStringContainsString('<p>Safe <strong>text</strong></p>', $output);
        $this->assertStringContainsString('href="https://example.com"', $output);
    }

    public function test_unwraps_unknown_containers_without_losing_safe_children(): void
    {
        $output = (new DomPostContentSanitizer)->sanitize('<section><h2>Heading</h2><p>Body</p></section>');

        $this->assertStringContainsString('<h2>Heading</h2>', $output);
        $this->assertStringContainsString('<p>Body</p>', $output);
        $this->assertStringNotContainsString('<section', $output);
    }

    public function test_sanitizes_the_sibling_after_a_dropped_or_unwrapped_node(): void
    {
        $sanitizer = new DomPostContentSanitizer;

        $dropped = $sanitizer->sanitize('<script>alert(1)</script><p onclick="evil()">Safe?</p>');
        $this->assertStringNotContainsString('onclick', $dropped);
        $this->assertStringContainsString('<p>Safe?</p>', $dropped);

        $iframe = $sanitizer->sanitize('<iframe src="x"></iframe><p onmouseover="evil()">Text</p>');
        $this->assertStringNotContainsString('onmouseover', $iframe);
        $this->assertStringContainsString('<p>Text</p>', $iframe);

        $unwrapped = $sanitizer->sanitize('<section><p>First</p></section><p style="color:red">Second</p>');
        $this->assertStringNotContainsString('style=', $unwrapped);
        $this->assertStringContainsString('<p>Second</p>', $unwrapped);
    }

    public function test_rejects_protocol_relative_and_backslash_links(): void
    {
        $output = (new DomPostContentSanitizer)->sanitize(
            '<a href="/\evil.example">slash-backslash</a>'
            .'<a href="\\evil.example">backslash</a>'
            .'<a href="java&#x73;cript:alert(1)">encoded</a>',
        );

        $this->assertStringNotContainsString('evil.example', $output);
        $this->assertStringNotContainsString('javascript', strtolower($output));
    }
}
