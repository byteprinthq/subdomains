#!/usr/bin/env bash
# run.sh <panel> <units|providers|panel>: one of the tests, in the panel's container. units and providers use the files of this folder.
set -e -o pipefail; cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1
docker exec "$1-panel-1" sh -c 'rm -rf /tmp/subs-code; mkdir /tmp/subs-code'
tar -cf - php tests | docker exec -i "$1-panel-1" tar -C /tmp/subs-code -xf -
out=$(mktemp); code=0
docker exec "$1-panel-1" timeout 1500 php "/tmp/subs-code/tests/$2.php" /tmp/subs-code | tee "$out" || code=$?
# The panel's own handler prints an exception and still ends with 0, so only the closing line counts.
if grep -q '^WRONG' "$out" || ! grep -qE 'all ([0-9]+ )?right' "$out"; then echo "not all right, or it broke off"; [ $code = 0 ] && code=1; fi
rm -f "$out"; [ $code = 0 ] || exit $code
