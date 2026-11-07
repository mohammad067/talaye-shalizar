<?php

namespace App\Services\Analytics;

use Illuminate\Support\Str;

class TrafficClassifier
{
    /** @return array{host: ?string, channel: string, source: ?string} */
    public function classify(?string $referrer): array
    {
        $host = $this->host($referrer);

        if ($host === null || $this->isInternal($host)) {
            return ['host' => $host, 'channel' => 'direct', 'source' => null];
        }

        foreach ($this->sources() as $source => [$channel, $domains]) {
            if ($this->matchesAnyDomain($host, $domains)) {
                return ['host' => $host, 'channel' => $channel, 'source' => $source];
            }
        }

        return ['host' => $host, 'channel' => 'referral', 'source' => $host];
    }

    private function host(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? Str::lower(Str::limit($host, 255, '')) : null;
    }

    private function isInternal(string $host): bool
    {
        $configuredHosts = array_filter([
            parse_url((string) config('app.url'), PHP_URL_HOST),
            ...(array) config('analytics.internal_hosts', []),
        ]);

        return $this->matchesAnyDomain($host, array_map(strval(...), $configuredHosts));
    }

    /** @return array<string, array{string, list<string>}> */
    private function sources(): array
    {
        return [
            'chatgpt' => ['ai', ['chatgpt.com', 'openai.com']],
            'perplexity' => ['ai', ['perplexity.ai']],
            'claude' => ['ai', ['claude.ai']],
            'gemini' => ['ai', ['gemini.google.com']],
            'copilot' => ['ai', ['copilot.microsoft.com']],
            'google' => ['search', ['google.com', 'google.ir']],
            'bing' => ['search', ['bing.com']],
            'yahoo' => ['search', ['search.yahoo.com']],
            'duckduckgo' => ['search', ['duckduckgo.com']],
            'instagram' => ['social', ['instagram.com', 'l.instagram.com']],
            'telegram' => ['social', ['t.me', 'telegram.org']],
            'whatsapp' => ['social', ['whatsapp.com']],
            'linkedin' => ['social', ['linkedin.com']],
            'x' => ['social', ['x.com', 'twitter.com']],
        ];
    }

    /** @param list<string> $domains */
    private function matchesAnyDomain(string $host, array $domains): bool
    {
        foreach ($domains as $domain) {
            $domain = Str::lower($domain);

            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }
}
