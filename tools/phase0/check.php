<?php
/**
 * Phase 0 access check. CLI only. Reads public pages, one at a time.
 *
 * Usage: php check.php <plan.json> <output-dir> <request-cap>
 *
 * plan.json is a list of {"name", "url", "post"?: {field: value}, "referer"?, "xhr"?: bool}.
 * Each response body is saved to <output-dir>/<name>.html and one line is added
 * to <output-dir>/log.jsonl. The cap counts every line already in that log, so
 * repeated runs share one budget. Follows section 4 of the build prompt: honest
 * User-Agent, one connection, a delay between requests, and a hard stop on 401,
 * 403, 429, a CAPTCHA marker or a login redirect. The stop is a STOPPED-<host>
 * file that only a person may clear. Each site stops on its own (approved by the
 * owner on 22 Dec 2026).
 */

if (PHP_SAPI !== 'cli' || $argc < 4) {
    exit("Usage: php check.php <plan.json> <output-dir> <request-cap>\n");
}

require __DIR__ . '/captcha.php';

const USER_AGENT = 'TenderMatchEngine/0.1 (feasibility check; +https://geckox.net; support@geckox.net)';
const ALLOWED_HOSTS = ['www.eprocure.gov.bd', 'www.bppa.gov.bd', 'bppa.gov.bd'];
const FORBIDDEN_PATHS = ['/LotPckDocs.jsp'];
const MIN_DELAY_SECONDS = 5;
const TIMEOUT_SECONDS = 60;

[, $planFile, $outDir, $cap] = $argv;
$plan = json_decode(file_get_contents($planFile), true, 512, JSON_THROW_ON_ERROR);
if (!is_dir($outDir)) {
    mkdir($outDir, 0700, true);
}

$lock = fopen("$outDir/lock", 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    exit("Another run is active.\n");
}

$logFile = "$outDir/log.jsonl";
$used = is_file($logFile) ? count(file($logFile)) : 0;
$timeouts = 0;

foreach ($plan as $request) {
    if ($used >= (int) $cap) {
        exit("Request cap of $cap reached.\n");
    }
    $host = parse_url($request['url'], PHP_URL_HOST);
    $path = parse_url($request['url'], PHP_URL_PATH);
    if (!in_array($host, ALLOWED_HOSTS, true) || in_array($path, FORBIDDEN_PATHS, true)) {
        exit("Refused by allow-list: {$request['url']}\n");
    }
    if (file_exists("$outDir/STOPPED-$host")) {
        exit("$host stopped earlier: " . file_get_contents("$outDir/STOPPED-$host") . "\n");
    }

    // Before every request, including the first, so separate runs are spaced too.
    usleep((MIN_DELAY_SECONDS * 1000 + random_int(0, 1500)) * 1000);

    $headers = ['Accept: text/html,application/xhtml+xml,*/*;q=0.8', 'Accept-Language: en'];
    if (!empty($request['xhr'])) {
        $headers[] = 'X-Requested-With: XMLHttpRequest';
    }
    $curl = curl_init($request['url']);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => false,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_TIMEOUT => TIMEOUT_SECONDS,
        CURLOPT_USERAGENT => USER_AGENT,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_ENCODING => '',
        CURLOPT_REFERER => $request['referer'] ?? '',
    ]);
    if (isset($request['post'])) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($request['post']));
    }
    $body = curl_exec($curl);
    $info = curl_getinfo($curl);
    $error = curl_error($curl);
    $used++;

    $body = $body === false ? '' : $body;
    file_put_contents("$outDir/{$request['name']}.html", $body);

    $status = (int) $info['http_code'];
    $location = (string) ($info['redirect_url'] ?? '');
    $stop = null;
    if (in_array($status, [401, 403, 429], true)) {
        $stop = "HTTP $status";
    } elseif (preg_match('/login|index\.jsp|sessiontimedout/i', $location)) {
        $stop = "redirect to $location";
    } elseif (showsCaptcha($body)) {
        $stop = 'CAPTCHA marker in page';
    }

    file_put_contents($logFile, json_encode([
        'at' => gmdate('Y-m-d\TH:i:s\Z'),
        'name' => $request['name'],
        'method' => isset($request['post']) ? 'POST' : 'GET',
        'url' => $request['url'],
        'status' => $status,
        'seconds' => round($info['total_time'], 2),
        'bytes' => strlen($body),
        'type' => $info['content_type'],
        'location' => $location,
        'error' => $error,
        'stop' => $stop,
    ], JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);

    if ($stop !== null) {
        file_put_contents("$outDir/STOPPED-$host", "{$request['name']}: $stop");
        exit("STOPPED at {$request['name']}: $stop\n");
    }
    // Two failures in a row end the run. A person decides when to try again.
    $timeouts = ($status === 0 || $status >= 500) ? $timeouts + 1 : 0;
    if ($timeouts >= 2) {
        exit("Two failures in a row, run ended.\n");
    }
}
echo "Done. $used requests used.\n";
