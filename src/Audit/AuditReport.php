<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Audit;

/**
 * What one run of the metadata audit read and found.
 */
final readonly class AuditReport
{
    /**
     * Record a run.
     *
     * @param  int  $scanned  How many entries were read.
     * @param  list<Finding>  $findings  What was found, sorted by site, collection, URL and type.
     */
    public function __construct(
        public int $scanned,
        public array $findings,
    ) {}

    /**
     * How many findings of each type, every type listed.
     *
     * @return array<string, int> The count per finding type, in `Finding::TYPES` order.
     */
    public function counts(): array
    {
        // Start every type at zero, then count the findings
        $counts = array_fill_keys(Finding::TYPES, 0);
        foreach ($this->findings as $finding) {
            $counts[$finding->type]++;
        }

        return $counts;
    }
}
