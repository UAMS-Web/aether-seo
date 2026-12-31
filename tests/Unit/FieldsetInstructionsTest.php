<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

/**
 * The help text editors read shows no escaping backslash. A YAML block scalar
 * processes no escapes, so a `\'` written there is shown as two characters.
 *
 * @command  vendor/bin/pest tests/Unit/FieldsetInstructionsTest.php
 */

/**
 * Every `instructions` value in one of the add-on's fieldset files.
 *
 * @param  string  $file  The fieldset file's path.
 * @return list<string> The values, at any depth.
 */
function fieldsetInstructions(string $file): array
{
    // Parse the file and walk it for the key
    $parsed = Yaml::parseFile($file);
    $found = [];
    $walk = function (mixed $node) use (&$walk, &$found): void {
        if (! is_array($node)) {
            return;
        }

        foreach ($node as $key => $value) {
            if ($key === 'instructions' && is_string($value)) {
                $found[] = $value;
            }

            $walk($value);
        }
    };
    $walk($parsed);

    return $found;
}

it('shows no escaping backslash in any fieldset help text', function (): void {
    // Read every help text the add-on's fieldsets declare
    $files = glob(__DIR__.'/../../resources/fieldsets/*.yaml') ?: [];
    $instructions = array_merge([], ...array_map(fieldsetInstructions(...), $files));

    // Some were found, so an empty match below is not an empty search
    expect($instructions)->not->toBeEmpty()
        ->and(array_values(array_filter($instructions, fn (string $text): bool => str_contains($text, "\\'"))))->toBe([]);
});
