#!/bin/sh
# Looks at the live site from outside the app. Changes nothing.  Usage: sh deploy/check.sh
U=${1:-https://geckox.net/tender}
WEB=$(cd "$(dirname "$0")/../.." && pwd)/public_html/tender
bad=0
expect() { # path, wanted status, wanted type
    got=$(curl -s -m 15 -o /dev/null -w '%{http_code} %{content_type}' "$U$1")
    case "$got" in "$2 "*"$3"*) echo "ok    $1  $got" ;; *) echo "WRONG $1  $got, wanted $2 $3"; bad=1 ;; esac
}
expect / 200 text/html
expect /login 200 text/html
expect /register 200 text/html
expect /demo 200 text/html
expect /page/privacy 200 text/html
expect /up 200 json
expect /dashboard 302
expect /admin 302
expect /no-such-page 404
expect /.env 403
expect /.tender-match-engine 403
expect /ocr/missing.js 404
page=$(curl -s -m 15 "$U/login")
for file in $(echo "$page" | grep -oE "$U/build/[^\"' ]+" | sort -u); do expect "${file#"$U"}" 200; done
for file in $(cd "$WEB" && find build ocr pdf -type f \( -name '*.mjs' -o -name '*.wasm' -o -name '*.gz' -o -name '*.traineddata' -o -name '*worker*' \) | head -20); do
    case "$file" in *.mjs | *.js) kind=javascript ;; *.wasm) kind=wasm ;; *) kind= ;; esac
    expect "/$file" 200 "$kind"
done
echo '--- headers'
curl -s -m 15 -D - -o /dev/null "$U/login" | grep -iE '^(HTTP|content-security|x-|strict|referrer|cache|set-cookie)' | sed -E 's/(tme_session|XSRF-TOKEN)=[^;]*/\1=.../' | cut -c1-330
echo '--- parent site'
curl -s -m 15 -o /dev/null -w '%{http_code}\n' "$(echo "$U" | sed 's#/tender$##')/"
echo '--- a form reaches the app and its database: wants 422 for a made-up account'
jar=$(mktemp)
curl -s -m 15 -c "$jar" -o /dev/null "$U/login"
token=$(awk '$6 == "XSRF-TOKEN" { print $7 }' "$jar" | sed 's/%3D/=/g')
code=$(curl -s -m 15 -b "$jar" -H "X-XSRF-TOKEN: $token" -H 'Accept: application/json' -d 'email=nobody@example.com&password=not-a-real-one' -o /dev/null -w '%{http_code}' "$U/login")
rm -f "$jar"
echo "$code"; [ "$code" = 422 ] || bad=1
echo '--- the app must see each visitor, not the CDN: these two should differ'
for v in 4 6; do
    curl -$v -s -m 15 -o /dev/null "$U/login"
    (cd "$(dirname "$0")/.." && /opt/alt/php84/usr/bin/php artisan app:status | grep 'latest visitor')
    sleep 1
done
[ $bad = 0 ] && echo 'All as expected.'
exit $bad
