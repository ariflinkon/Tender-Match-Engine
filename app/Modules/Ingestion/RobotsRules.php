<?php

namespace App\Modules\Ingestion;

/** The part of robots.txt that applies to us: rules for our own name, or else for everyone. */
final class RobotsRules
{
    public static function allows(?string $robots, string $path): bool
    {
        if ($robots === null || trim($robots) === '') {
            return true;
        }
        $groups = [];
        $agents = [];
        $inRules = false;
        foreach (preg_split('/\R/', $robots) ?: [] as $line) {
            $line = trim(preg_replace('/#.*/', '', $line) ?? '');
            if (! preg_match('/^(user-agent|allow|disallow)\s*:\s*(.*)$/i', $line, $part)) {
                continue;
            }
            $field = strtolower($part[1]);
            if ($field === 'user-agent') {
                $agents = $inRules ? [] : $agents;
                $inRules = false;
                $agents[] = strtolower($part[2]);

                continue;
            }
            $inRules = true;
            foreach ($agents as $agent) {
                $groups[$agent][] = [$field === 'allow', $part[2]];
            }
        }
        $rules = $groups['tendermatchengine'] ?? $groups['*'] ?? [];
        $best = [-1, true];
        foreach ($rules as [$allow, $pattern]) {
            $regex = '~^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($pattern, '~')).'~';
            $length = strlen($pattern);
            if ($pattern !== '' && preg_match($regex, $path) === 1 && ($length > $best[0] || ($length === $best[0] && $allow))) {
                $best = [$length, $allow];
            }
        }

        return $best[1];
    }

    /** A page that is not plain text is not a robots file. */
    public static function looksValid(string $body): bool
    {
        return preg_match('/^\s*user-agent\s*:/im', $body) === 1 && ! str_contains($body, '<html');
    }
}
