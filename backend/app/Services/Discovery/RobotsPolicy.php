<?php

namespace App\Services\Discovery;

final class RobotsPolicy
{
    public function allows(string $text, string $url): bool
    {
        $groups = [];
        $agents = [];
        $rules = [];
        foreach (preg_split('/\r\n|\n|\r/', $text) as $line) {
            $line = trim(explode('#', $line, 2)[0]);
            if ($line === '' || ! str_contains($line, ':')) continue;
            [$key, $value] = array_map('trim', explode(':', $line, 2));
            $key = strtolower($key);
            if ($key === 'user-agent') {
                if ($rules) { $groups[] = ['agents' => $agents, 'rules' => $rules]; $agents = []; $rules = []; }
                $agents[] = strtolower($value);
            } elseif ($agents && in_array($key, ['allow', 'disallow'], true)) {
                $rules[] = [$key, $value];
            }
        }
        if ($agents) $groups[] = ['agents' => $agents, 'rules' => $rules];
        $specific = array_values(array_filter($groups, fn ($group) => in_array('leadovabot', $group['agents'], true)));
        $selected = $specific ?: array_values(array_filter($groups, fn ($group) => in_array('*', $group['agents'], true)));
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $query = parse_url($url, PHP_URL_QUERY);
        if ($query) $path .= '?'.$query;
        $bestLength = -1;
        $allowed = true;
        foreach ($selected as $group) foreach ($group['rules'] as [$kind, $pattern]) {
            if ($pattern === '') continue;
            $anchored = str_ends_with($pattern, '$');
            $pattern = rtrim($pattern, '$');
            $regex = '~^'.str_replace('\\*', '.*', preg_quote($pattern, '~')).($anchored ? '$' : '').'~u';
            if (! preg_match($regex, $path)) continue;
            $length = strlen(str_replace('*', '', $pattern));
            if ($length > $bestLength || ($length === $bestLength && $kind === 'allow')) {
                $bestLength = $length;
                $allowed = $kind === 'allow';
            }
        }
        return $allowed;
    }
}
