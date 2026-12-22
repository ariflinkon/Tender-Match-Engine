<?php

namespace App\Modules\Site;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * geckox.net, where the account, the packages and the payments are. Calls between the two servers are signed.
 * The contract is docs/online-tools.md in the GeckoX-Business-Hub repository.
 */
final class MainSite
{
    private const WINDOW = 60;

    public static function url(string $path = ''): string
    {
        return rtrim((string) config('tender.site.url'), '/').'/'.ltrim($path, '/');
    }

    /** A page or call of the main site that belongs to this tool. */
    public static function tool(string $path): string
    {
        return 'tools/'.config('tender.site.tool').'/'.$path;
    }

    public function ready(): bool
    {
        return filled(config('tender.site.secret'));
    }

    /** Where a visitor signs in. They come back to /sso with a one-time code and this state. */
    public function signInUrl(string $state, string $area): string
    {
        return self::url(self::tool('open')).'?'.http_build_query(['state' => $state, 'area' => $area]);
    }

    /** Ends the main site's session too, so one sign-out is enough on a shared computer. */
    public function signOutUrl(int $userId): string
    {
        $time = (string) time();

        return self::url(self::tool('close')).'?'.http_build_query(['time' => $time, 'signature' => $this->sign('tool-to-site', "close/$userId", $time, '')]);
    }

    /**
     * Swaps the one-time code for the account and what it may use.
     *
     * @return array{area: string, user: array<string, mixed>, access: array<string, mixed>|null}|null null when the code is not valid
     */
    public function account(string $code): ?array
    {
        return $this->call('session', ['code' => $code]);
    }

    /** @return array{exists: bool, admin: bool, access: array<string, mixed>|null} */
    public function access(int $userId): array
    {
        return $this->call('access', ['user' => $userId]) ?? throw new RuntimeException('The main site refused the access question.');
    }

    /** A signed call from the main site to this app. The path leaves out the folder the app lives in. */
    public function sent(Request $request): bool
    {
        $time = (string) $request->header('X-GX-Timestamp');
        $path = '/'.ltrim(Str::after('/'.$request->path(), rtrim('/'.config('tender.base_path'), '/')), '/');

        return $this->ready() && ctype_digit($time) && abs(time() - (int) $time) <= self::WINDOW
            && hash_equals($this->sign('site-to-tool', $path, $time, $request->getContent()), strtolower((string) $request->header('X-GX-Signature')));
    }

    public function sign(string $direction, string $path, string $time, string $body): string
    {
        return hash_hmac('sha256', implode("\n", [$direction, $path, $time, hash('sha256', $body)]), (string) config('tender.site.secret'));
    }

    /** @param array<string, mixed> $data */
    private function call(string $name, array $data): ?array
    {
        $path = '/api/'.self::tool($name);
        $body = json_encode($data, JSON_THROW_ON_ERROR);
        $time = (string) time();
        $response = Http::timeout(6)->connectTimeout(3)->acceptJson()
            ->withHeaders(['X-GX-Timestamp' => $time, 'X-GX-Signature' => $this->sign('tool-to-site', $path, $time, $body)])
            ->withBody($body, 'application/json')->post(self::url($path));
        if ($response->status() === 422) {
            return null;
        }
        $answer = $response->throw()->json();

        return is_array($answer) && ($answer['ok'] ?? false) === true ? $answer : throw new RuntimeException('The main site gave an unreadable answer.');
    }
}
