#!/bin/sh
# Reads saved notices a second way, with text tools only, and compares with the parser.
# Usage: sh tools/compare-notices.sh <folder with fx-notice-<id>.html>
PHP=${PHP:-/opt/alt/php84/usr/bin/php}
cd "$(dirname "$0")/.." || exit 1
same=0; wrong=0
for file in "$1"/fx-notice-*.html; do
    id=$(basename "$file" .html | sed 's/fx-notice-//')
    flat=$(tr -d '\r\n\t' < "$file" | sed 's/<!--[^>]*-->//g; s/  */ /g')
    after() { echo "$flat" | grep -oE "$1[^0-9]{0,80}[0-9]{2}-[A-Z][a-z]{2}-[0-9]{4} [0-9:]{5}" | head -1 | grep -oE '[0-9]{2}-[A-Z][a-z]{2}-[0-9]{4} [0-9:]{5}$'; }
    closing=$(after 'Closing ?<br ?/?>Date and Time')
    utc=$(TZ=UTC date -d "$(echo "$closing" | tr '-' ' ') +0600" '+%Y-%m-%d %H:%M')
    office=$(echo "$flat" | grep -oE 'Procuring Entity Name ?:[^/]*/td> ?<td[^>]*>[^<]*' | head -1 | sed 's/.*>//; s/^ *//; s/ *$//; s/&amp;/\&/g')
    method=$(echo "$flat" | grep -oE 'Method \([A-Z]+\)' | head -1 | tr -d '()' | sed 's/Method //')
    parsed=$($PHP artisan notices:read "$file" | head -1)
    ok=1
    for piece in "\"external_id\":\"$id\"" "\"closes_at\":\"$utc\"" "\"office\":\"$office\"" "\"method\":\"$method\""; do
        case "$parsed" in *"$piece"*) ;; *) ok=0; echo "$id differs: wanted $piece" ;; esac
    done
    security=$(echo "$parsed" | grep -oE '"security_amount":"[0-9.]+' | grep -oE '[0-9.]+$')
    echo "$flat" | grep -qE ">[ ]*$security(\.0+)?[ ]*<" || { ok=0; echo "$id: security $security is not a cell of the page"; }
    [ $ok = 1 ] && same=$((same + 1)) || wrong=$((wrong + 1))
done
echo "$same agree, $wrong differ."
