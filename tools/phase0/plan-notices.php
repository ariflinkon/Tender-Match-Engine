<?php
/**
 * Builds plan-5-fixture-notices.json from saved list pages. Sends no requests.
 * Usage: php plan-notices.php <out-dir> <limit>
 */
$ids = [];
foreach (glob("$argv[1]/fx-list-*.html") as $file) {
    preg_match_all('/name="id" value="(\d+)"/', file_get_contents($file), $found);
    $ids = array_merge($ids, $found[1]);
}
$ids = array_slice(array_values(array_unique($ids)), 0, (int) $argv[2]);
echo json_encode(array_map(fn (string $id): array => [
    'name' => "fx-notice-$id",
    'url' => "https://www.eprocure.gov.bd/resources/common/ViewTender.jsp?id=$id&h=t",
], $ids), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
fwrite(STDERR, count($ids) . " notices planned\n");
