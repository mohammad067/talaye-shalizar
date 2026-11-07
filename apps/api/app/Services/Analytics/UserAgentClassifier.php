<?php

namespace App\Services\Analytics;

use Illuminate\Support\Str;

class UserAgentClassifier
{
    /** @return array{device: string, browser: string, os: string, is_bot: bool} */
    public function classify(?string $userAgent): array
    {
        $userAgent = Str::lower(Str::limit($userAgent ?? '', 1000, ''));

        return [
            'device' => $this->device($userAgent),
            'browser' => $this->browser($userAgent),
            'os' => $this->operatingSystem($userAgent),
            'is_bot' => preg_match('/bot|crawler|spider|slurp|headless|lighthouse|facebookexternalhit|preview/i', $userAgent) === 1,
        ];
    }

    private function device(string $userAgent): string
    {
        if (preg_match('/ipad|tablet|kindle|playbook/', $userAgent) === 1) {
            return 'tablet';
        }

        if (preg_match('/mobile|iphone|ipod|android/', $userAgent) === 1) {
            return 'mobile';
        }

        return 'desktop';
    }

    private function browser(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'edg/') => 'Edge',
            str_contains($userAgent, 'opr/') => 'Opera',
            str_contains($userAgent, 'firefox/') => 'Firefox',
            str_contains($userAgent, 'chrome/') => 'Chrome',
            str_contains($userAgent, 'safari/') => 'Safari',
            default => 'Other',
        };
    }

    private function operatingSystem(string $userAgent): string
    {
        return match (true) {
            str_contains($userAgent, 'windows') => 'Windows',
            str_contains($userAgent, 'android') => 'Android',
            str_contains($userAgent, 'iphone'), str_contains($userAgent, 'ipad') => 'iOS',
            str_contains($userAgent, 'mac os') => 'macOS',
            str_contains($userAgent, 'linux') => 'Linux',
            default => 'Other',
        };
    }
}
