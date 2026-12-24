<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Audit;

use JsonSerializable;

/**
 * One problem the metadata audit found on one entry.
 */
final readonly class Finding implements JsonSerializable
{
    /**
     * The description is empty, or the head partial would leave it out.
     */
    public const string MISSING_DESCRIPTION = 'missing_description';

    /**
     * The description is one of the configured placeholders.
     */
    public const string PLACEHOLDER_DESCRIPTION = 'placeholder_description';

    /**
     * Another entry in the same site has the same description.
     */
    public const string DUPLICATE_DESCRIPTION = 'duplicate_description';

    /**
     * The description is shorter than the configured minimum.
     */
    public const string DESCRIPTION_TOO_SHORT = 'description_too_short';

    /**
     * The description is longer than the configured maximum.
     */
    public const string DESCRIPTION_TOO_LONG = 'description_too_long';

    /**
     * The entry has no title, so the page falls back to the site name.
     */
    public const string MISSING_TITLE = 'missing_title';

    /**
     * The title is one of the configured placeholders.
     */
    public const string PLACEHOLDER_TITLE = 'placeholder_title';

    /**
     * Another entry in the same site has the same title.
     */
    public const string DUPLICATE_TITLE = 'duplicate_title';

    /**
     * The title is shorter than the configured minimum.
     */
    public const string TITLE_TOO_SHORT = 'title_too_short';

    /**
     * The title is longer than the configured maximum.
     */
    public const string TITLE_TOO_LONG = 'title_too_long';

    /**
     * The entry asks search engines not to index it.
     */
    public const string NOINDEX = 'noindex';

    /**
     * Every finding type, in the order the summary lists them.
     *
     * @var list<string>
     */
    public const array TYPES = [
        self::MISSING_DESCRIPTION,
        self::PLACEHOLDER_DESCRIPTION,
        self::DUPLICATE_DESCRIPTION,
        self::DESCRIPTION_TOO_SHORT,
        self::DESCRIPTION_TOO_LONG,
        self::MISSING_TITLE,
        self::PLACEHOLDER_TITLE,
        self::DUPLICATE_TITLE,
        self::TITLE_TOO_SHORT,
        self::TITLE_TOO_LONG,
        self::NOINDEX,
    ];

    /**
     * Record a finding.
     *
     * @param  string  $type  One of the `Finding::TYPES`.
     * @param  string  $site  The entry's site handle.
     * @param  string  $collection  The entry's collection handle.
     * @param  string  $id  The entry id.
     * @param  string  $url  The entry's URL.
     * @param  string  $value  The description or title the finding is about, as a visitor reads it, or an empty string.
     * @param  string  $detail  What is wrong, in a few words.
     */
    public function __construct(
        public string $type,
        public string $site,
        public string $collection,
        public string $id,
        public string $url,
        public string $value,
        public string $detail,
    ) {}

    /**
     * The finding as one row, keyed by column, for the table, JSON and CSV output alike.
     *
     * @return array{type: string, site: string, collection: string, id: string, url: string, value: string, detail: string}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'site' => $this->site,
            'collection' => $this->collection,
            'id' => $this->id,
            'url' => $this->url,
            'value' => $this->value,
            'detail' => $this->detail,
        ];
    }

    /**
     * The finding as JSON writes it: the same row as `toArray()`.
     *
     * @return array{type: string, site: string, collection: string, id: string, url: string, value: string, detail: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
