<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Audit;

use Statamic\Entries\Collection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Fields\Value;
use Statamic\Sites\Site;
use Statamic\Stache\Query\EntryQueryBuilder;
use UAMSWeb\Aether\Seo\Tags\AetherSeo;
use UAMSWeb\Aether\Seo\Tags\AetherTitle;

/**
 * Checks the description, title and noindex setting every published page entry ships.
 *
 * It reads entries from the content store and resolves each one's description and
 * title through the tags the head partials render, so it reports what a visitor's
 * page carries. It saves nothing and makes no request.
 */
final class MetadataAudit
{
    /**
     * Audit the published entries with a URL in the given collections and sites.
     *
     * @param  list<string>  $collections  The collection handles to read.
     * @param  list<string>  $sites  The site handles to keep, or an empty list for every site.
     * @return AuditReport How many entries were read, and what was found.
     */
    public function run(array $collections, array $sites): AuditReport
    {
        // Read the published entries that render as a page
        $entries = [];
        $query = EntryFacade::query();
        // The Stache entries driver, which the tests run on, always hands back this builder;
        // another driver's builder finds nothing here (#44).
        // @pest-mutate-ignore: InstanceOfToTrue,RemoveEarlyReturn,IncrementInteger,DecrementInteger
        if (! $query instanceof EntryQueryBuilder) {
            return new AuditReport(0, []);
        }

        $query->whereIn('collection', $collections);
        $found = $query->get();
        foreach (is_iterable($found) ? $found : [] as $entry) {
            // A narrowing guard for static analysis: an entry query returns only entries.
            // @pest-mutate-ignore: InstanceOfToTrue
            if ($entry instanceof Entry && self::isPage($entry) && ($sites === [] || in_array(self::siteHandle($entry), $sites, true))) {
                $entries[] = $entry;
            }
        }

        // Check each entry on its own, keeping its texts for the duplicate check
        $findings = [];
        $descriptions = [];
        $titles = [];
        foreach ($entries as $entry) {
            $context = self::context($entry);
            $description = self::description($context);
            $title = self::title($context);

            foreach ($this->textFindings('description', $description) as [$type, $detail]) {
                $findings[] = self::finding($entry, $type, $description ?? '', $detail);
            }

            foreach ($this->textFindings('title', $title) as [$type, $detail]) {
                $findings[] = self::finding($entry, $type, $title ?? '', $detail);
            }

            if ($this->isNoindex($context)) {
                $findings[] = self::finding($entry, Finding::NOINDEX, '', 'asks search engines not to index the page');
            }

            // Keep a usable text for the duplicate check, keyed by site
            if ($description !== null && ! $this->isPlaceholder($description)) {
                $descriptions[self::siteHandle($entry)][self::key($description)][] = [$entry, $description];
            }

            if ($title !== null && ! $this->isPlaceholder($title)) {
                $titles[self::siteHandle($entry)][self::key($title)][] = [$entry, $title];
            }
        }

        // Report every entry that shares its description or title with another in its site
        $findings = [
            ...$findings,
            ...self::duplicates($descriptions, Finding::DUPLICATE_DESCRIPTION, 'description'),
            ...self::duplicates($titles, Finding::DUPLICATE_TITLE, 'title'),
        ];

        return new AuditReport(count($entries), self::sorted($findings));
    }

    /**
     * Whether the entry renders as a public page: published, and with a URL.
     *
     * @param  Entry  $entry  The entry.
     * @return bool True when a visitor can reach it.
     */
    private static function isPage(Entry $entry): bool
    {
        return $entry->status() === 'published' && self::url($entry) !== '';
    }

    /**
     * The entry's Antlers context, as its page's head partials receive it.
     *
     * @param  Entry  $entry  The entry.
     * @return array<string, mixed> The augmented values, with the entry's site.
     */
    private static function context(Entry $entry): array
    {
        // Augment the entry and add the site the page renders in
        $context = $entry->toAugmentedArray();
        $context = is_array($context) ? $context : [];
        $context['site'] = $entry->site();

        /** @var array<string, mixed> $context */
        return $context;
    }

    /**
     * The meta description the head partial writes, as plain text.
     *
     * @param  array<string, mixed>  $context  The entry's context.
     * @return string|null The description, or null when the partial writes none.
     */
    private static function description(array $context): ?string
    {
        // Ask the tag the partial uses, which unwraps an augmented value, and drop what the partial drops
        $value = self::tag(new AetherSeo, $context)->description();
        // A narrowing guard for static analysis: the tag's description is always text.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        $text = is_scalar($value) ? self::plain((string) $value) : '';

        return $text === '' ? null : $text;
    }

    /**
     * The `<title>` text the title partial writes, as plain text.
     *
     * @param  array<string, mixed>  $context  The entry's context.
     * @return string|null The title, or null when the entry has none and the page falls back to the site name.
     */
    private static function title(array $context): ?string
    {
        // An entry with no computed or stored title renders the site name
        $titled = array_any(['document_title', 'title'], static function (string $key) use ($context): bool {
            $value = $context[$key] ?? null;
            $value = $value instanceof Value ? $value->value() : $value;

            return ! in_array($value, [null, '', false, []], true);
        });
        if (! $titled) {
            return null;
        }

        // Ask the tag the partial uses, then read it as a visitor does
        $text = self::plain(self::tag(new AetherTitle, $context)->index());

        return $text === '' ? null : $text;
    }

    /**
     * Point a tag at the entry's context, as the partial tag would.
     *
     * @template T of AetherSeo|AetherTitle
     *
     * @param  T  $tag  The tag.
     * @param  array<string, mixed>  $context  The entry's context.
     * @return T The tag, ready to call.
     */
    private static function tag(AetherSeo|AetherTitle $tag, array $context): AetherSeo|AetherTitle
    {
        // Neither tag reads its content, so the text it is given changes nothing.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        $tag->setProperties(['parser' => null, 'content' => '', 'context' => $context, 'params' => []]);

        return $tag;
    }

    /**
     * Markup and entities removed, and whitespace collapsed.
     *
     * @param  string  $value  The text as stored or rendered.
     * @return string The text a visitor reads.
     */
    private static function plain(string $value): string
    {
        $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Text that is not valid UTF-8 fails the replacement and reads as empty
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * The findings about one text on its own: missing, placeholder, or length.
     *
     * @param  'description'|'title'  $kind  Which text this is.
     * @param  string|null  $text  The text, or null when there is none.
     * @return list<array{0: string, 1: string}> Each finding's type and detail.
     */
    private function textFindings(string $kind, ?string $text): array
    {
        // A missing text, or a placeholder, says all there is to say
        if ($text === null) {
            return [[$kind === 'description' ? Finding::MISSING_DESCRIPTION : Finding::MISSING_TITLE, 'no '.$kind]];
        }

        if ($this->isPlaceholder($text)) {
            return [[$kind === 'description' ? Finding::PLACEHOLDER_DESCRIPTION : Finding::PLACEHOLDER_TITLE, 'a placeholder '.$kind]];
        }

        // Compare the length with the configured bounds
        [$min, $max] = self::bounds('aether-seo.audit.'.$kind.'_length');
        $length = mb_strlen($text);
        if ($min !== null && $length < $min) {
            return [[$kind === 'description' ? Finding::DESCRIPTION_TOO_SHORT : Finding::TITLE_TOO_SHORT, $length.' characters, under '.$min]];
        }

        if ($max !== null && $length > $max) {
            return [[$kind === 'description' ? Finding::DESCRIPTION_TOO_LONG : Finding::TITLE_TOO_LONG, $length.' characters, over '.$max]];
        }

        return [];
    }

    /**
     * Whether the text is one of the configured placeholders, ignoring case and spacing.
     *
     * @param  string  $text  The text.
     * @return bool True when it matches a placeholder.
     */
    private function isPlaceholder(string $text): bool
    {
        // Compare against each configured placeholder the way duplicates are compared
        $placeholders = config('aether-seo.audit.placeholders');

        return array_any(is_array($placeholders) ? $placeholders : [], fn ($placeholder): bool => is_string($placeholder) && self::key(self::plain($placeholder)) === self::key($text));
    }

    /**
     * Whether the entry's noindex field is on.
     *
     * @param  array<string, mixed>  $context  The entry's context.
     * @return bool True when the page asks not to be indexed.
     */
    private function isNoindex(array $context): bool
    {
        // Read the configured field, unwrapping an augmented value
        $field = config('aether-seo.audit.noindex_field');
        if (! is_string($field)) {
            return false;
        }

        $value = $context[$field] ?? null;
        $value = $value instanceof Value ? $value->value() : $value;

        return in_array($value, [true, 1, '1', 'true'], true);
    }

    /**
     * The configured minimum and maximum, each null when unset.
     *
     * @param  string  $key  The config key holding `min` and `max`.
     * @return array{0: int|null, 1: int|null} The bounds.
     */
    private static function bounds(string $key): array
    {
        $bounds = config($key);
        $bounds = is_array($bounds) ? $bounds : [];

        return [
            is_int($bounds['min'] ?? null) ? $bounds['min'] : null,
            is_int($bounds['max'] ?? null) ? $bounds['max'] : null,
        ];
    }

    /**
     * The form two texts are compared in: lower case.
     *
     * @param  string  $text  Plain text.
     * @return string The comparison key.
     */
    private static function key(string $text): string
    {
        return mb_strtolower($text);
    }

    /**
     * One finding per entry that shares its text with another entry in its site.
     *
     * @param  array<string, array<string, list<array{0: Entry, 1: string}>>>  $groups  The entries and their texts, by site and comparison key.
     * @param  string  $type  The finding type.
     * @param  string  $kind  The text's name, for the detail.
     * @return list<Finding> The duplicate findings.
     */
    private static function duplicates(array $groups, string $type, string $kind): array
    {
        // Report each member of every group of two or more, naming the others' URLs
        $findings = [];
        foreach ($groups as $byText) {
            foreach ($byText as $members) {
                if (count($members) < 2) {
                    continue;
                }

                foreach ($members as $index => [$entry, $text]) {
                    $urls = [];
                    foreach ($members as $otherIndex => [$other]) {
                        if ($otherIndex !== $index) {
                            $urls[] = self::url($other);
                        }
                    }

                    $findings[] = self::finding($entry, $type, $text, 'same '.$kind.' as '.implode(', ', $urls));
                }
            }
        }

        return $findings;
    }

    /**
     * A finding about the entry.
     *
     * @param  Entry  $entry  The entry.
     * @param  string  $type  The finding type.
     * @param  string  $value  The text it is about.
     * @param  string  $detail  What is wrong.
     * @return Finding The finding.
     */
    private static function finding(Entry $entry, string $type, string $value, string $detail): Finding
    {
        $collection = $entry->collection();
        // A narrowing guard for static analysis: an audited entry always has its collection.
        // @pest-mutate-ignore: InstanceOfToTrue
        $handle = $collection instanceof Collection ? $collection->handle() : null;
        $id = $entry->id();

        return new Finding(
            $type,
            self::siteHandle($entry),
            // A narrowing guard for static analysis: a collection handle is always a string.
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            is_string($handle) ? $handle : '',
            // A narrowing guard for static analysis: a saved entry's id is always a string.
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            is_string($id) ? $id : '',
            self::url($entry),
            $value,
            $detail,
        );
    }

    /**
     * The entry's site handle.
     *
     * @param  Entry  $entry  The entry.
     * @return string The handle, or an empty string when the entry has no site.
     */
    private static function siteHandle(Entry $entry): string
    {
        $site = $entry->site();
        // A narrowing guard for static analysis: an entry always resolves a site.
        // @pest-mutate-ignore: InstanceOfToTrue
        $handle = $site instanceof Site ? $site->handle() : null;

        // A narrowing guard for static analysis: a site handle is always a string.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return is_string($handle) ? $handle : '';
    }

    /**
     * The entry's URL.
     *
     * @param  Entry  $entry  The entry.
     * @return string The URL, or an empty string when its collection has no route.
     */
    private static function url(Entry $entry): string
    {
        $url = $entry->url();

        return is_string($url) ? $url : '';
    }

    /**
     * The findings sorted by site, collection, URL and type order.
     *
     * @param  list<Finding>  $findings  The findings.
     * @return list<Finding> The same findings, sorted.
     */
    private static function sorted(array $findings): array
    {
        $order = array_flip(Finding::TYPES);
        usort($findings, static fn (Finding $a, Finding $b): int => [$a->site, $a->collection, $a->url, $order[$a->type]]
            <=> [$b->site, $b->collection, $b->url, $order[$b->type]]);

        return $findings;
    }
}
