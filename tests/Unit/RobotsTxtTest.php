<?php

declare(strict_types=1);

use UAMSWeb\Aether\Seo\Robots\RobotsTxt;

/**
 * The robots.txt body: stored rules, a blank line, then one `Sitemap:` line.
 */
it('puts the rules first, then a blank line and the Sitemap line', function (): void {
    // Compose a body from two rules and a sitemap URL
    $body = RobotsTxt::body("User-agent: *\nDisallow:", 'https://example.test/sitemaps.xml');

    // Expect the rules, a blank line and the sitemap line
    expect($body)->toBe("User-agent: *\nDisallow:\n\nSitemap: https://example.test/sitemaps.xml\n");
});

it('trims the stored rules', function (): void {
    // Compose a body from rules padded with whitespace and newlines
    $body = RobotsTxt::body("\n  User-agent: *\nDisallow: /cp  \n\n", 'https://example.test/sitemaps.xml');

    // Expect no padding around the rules
    expect($body)->toBe("User-agent: *\nDisallow: /cp\n\nSitemap: https://example.test/sitemaps.xml\n");
});

it('is only the Sitemap line when no rules are stored', function (string $rules): void {
    // Compose a body from blank rules
    $body = RobotsTxt::body($rules, 'https://example.test/sitemaps.xml');

    // Expect the sitemap line alone
    expect($body)->toBe("Sitemap: https://example.test/sitemaps.xml\n");
})->with(['empty' => [''], 'whitespace' => ["  \n\t "]]);

it('leaves the Sitemap line out when there is no sitemap URL', function (): void {
    // Compose bodies with and without rules and no sitemap URL
    $withRules = RobotsTxt::body(" User-agent: *\nDisallow: \n", null);
    $withoutRules = RobotsTxt::body('  ', null);

    // Expect the trimmed rules, and an empty body
    expect($withRules)->toBe("User-agent: *\nDisallow:\n")
        ->and($withoutRules)->toBe('');
});
