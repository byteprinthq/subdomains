#!/usr/bin/env bash
# down.sh <panel>: takes away what up.sh did.
export MSYS_NO_PATHCONV=1
docker rm -f "$1-dns" >/dev/null
docker exec "$1-panel-1" sh -c '[ -f /tmp/subs-dns/hosts ] && cat /tmp/subs-dns/hosts > /etc/hosts; [ -f /tmp/subs-dns/all.crt ] && cat /tmp/subs-dns/all.crt > /etc/ssl/certs/ca-certificates.crt; rm -rf /tmp/subs-dns'
