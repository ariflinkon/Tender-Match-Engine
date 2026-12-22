<?php

namespace App\Modules\Matching\Engine;

/** Finds kinds of work in a title by phrase. Longer phrases win over the shorter ones inside them. */
final class WorkTypeClassifier
{
    /** @param list<array{phrase: string, type: string, negative: bool}> $phrases */
    public function __construct(private array $phrases)
    {
        usort($this->phrases, fn (array $a, array $b): int => mb_strlen($b['phrase']) <=> mb_strlen($a['phrase']));
    }

    /** @return array<string, string> work type code to the phrase that matched it, longest first */
    public function classify(string $text): array
    {
        $text = ' '.preg_replace('/\s+/u', ' ', mb_strtolower($text)).' ';
        $found = [];
        $blocked = [];
        foreach ($this->phrases as $entry) {
            $phrase = preg_quote(mb_strtolower($entry['phrase']), '/');
            // Bangla words take suffixes, so only their start is anchored. English allows a plural.
            $latin = preg_match('/^[\x20-\x7e]+$/', $entry['phrase']) === 1;
            $pattern = $latin ? "/(?<![a-z0-9])$phrase(?:s|es)?(?![a-z0-9])/u" : "/(?<![\p{L}\p{M}])$phrase/u";
            if (preg_match($pattern, $text) !== 1) {
                continue;
            }
            $text = preg_replace($pattern, ' | ', $text) ?? $text;
            if ($entry['negative']) {
                $blocked[$entry['type']] = true;
            } else {
                $found[$entry['type']] ??= $entry['phrase'];
            }
        }

        return array_diff_key($found, $blocked);
    }
}
