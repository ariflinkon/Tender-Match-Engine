<?php

namespace App\Modules\Ingestion;

use App\Modules\Ingestion\Models\RawPage;
use App\Modules\Ingestion\Models\SourceState;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The only way the app reads the portal. One request at a time, spaced, counted, honest about who it is,
 * and it stops at the first refusal.
 */
final class PortalClient
{
    public function __construct(private CircuitBreaker $circuit) {}

    /** @param array<string, string>|null $form */
    public function fetch(string $source, string $url, string $kind, string $ref, ?array $form = null): RawPage
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (! str_starts_with($url, 'https://') || ! in_array($host, config('collector.allowed_hosts'), true) || Str::contains($path, config('collector.forbidden_paths'), ignoreCase: true)) {
            throw new InvalidArgumentException("The collector may not read $url");
        }

        return Cache::lock("collector:$source", 90)->block(60, function () use ($source, $url, $path, $kind, $ref, $form): RawPage {
            $state = $this->circuit->assertRunning($source);
            if (! RobotsRules::allows($state->robots_rules, $path)) {
                $this->circuit->open($source, "robots.txt disallows $path");
            }
            $this->checkTurn($state);

            try {
                $request = Http::withUserAgent(config('collector.user_agent'))
                    ->withOptions(['allow_redirects' => false])->connectTimeout(15)->timeout(config('collector.timeout'));
                $response = $form === null ? $request->get($url) : $request->asForm()->post($url, $form);
            } catch (ConnectionException) {
                $this->backOff($state, 'connection failed');
            }

            $status = $response->status();
            if (in_array($status, [401, 403, 429], true)) {
                $this->circuit->open($source, "HTTP $status at $path");
            }
            if ($response->redirect()) {
                $this->circuit->open($source, 'redirect to '.mb_substr($response->header('Location'), 0, 120)." at $path");
            }
            if ($status !== 200) {
                $this->backOff($state, "HTTP $status");
            }
            $body = $response->body();
            if (CaptchaDetector::found($body)) {
                $this->circuit->open($source, "CAPTCHA marker at $path");
            }
            $state->update(['failures' => 0, 'retry_at' => null, 'last_success_at' => now()]);

            return RawPage::query()->create(['source' => $source, 'kind' => $kind, 'ref' => $ref, 'body' => base64_encode((string) gzencode($body, 9)), 'created_at' => now()]);
        });
    }

    /** Reads robots.txt. A 401 or 404 there only means there is no valid file; see docs/DECISIONS.md. */
    public function refreshRobots(string $source, string $url): void
    {
        $state = $this->circuit->assertRunning($source);
        $this->checkTurn($state);
        try {
            $response = Http::withUserAgent(config('collector.user_agent'))->withOptions(['allow_redirects' => false])->timeout(15)->get($url);
        } catch (ConnectionException) {
            return;
        }
        $valid = $response->status() === 200 && RobotsRules::looksValid($response->body());
        $state->update(['robots_checked_at' => now(), 'robots_rules' => $valid ? mb_substr($response->body(), 0, 60000) : null]);
    }

    private function checkTurn(SourceState $state): void
    {
        if ($state->retry_at?->isFuture()) {
            throw new CollectorWaiting("Backing off until {$state->retry_at}");
        }
        $today = now('Asia/Dhaka')->toDateString();
        $count = $state->count_date?->toDateString() === $today ? $state->count_today : 0;
        if ($count >= config('collector.daily_cap')) {
            throw new CollectorWaiting('The daily request cap is used');
        }
        if ($state->last_request_at) {
            $ready = $state->last_request_at->addSeconds(config('collector.delay_seconds') + 1)->addMilliseconds(random_int(0, config('collector.jitter_ms')));
            if ($ready->isFuture()) {
                Sleep::until($ready);
            }
        }
        $state->update(['last_request_at' => now(), 'count_date' => $today, 'count_today' => $count + 1]);
    }

    private function backOff(SourceState $state, string $reason): never
    {
        $steps = config('collector.backoff_minutes');
        $failures = $state->failures + 1;
        $state->update(['failures' => $failures, 'retry_at' => now()->addMinutes($steps[min($failures, count($steps)) - 1])]);

        throw new CollectorWaiting($failures > count($steps) ? "Giving up on this run: $reason" : $reason, $failures);
    }
}
