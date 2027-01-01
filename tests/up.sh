#!/usr/bin/env bash
# up.sh <panel>: starts the pretended providers (dns.py) beside a test panel and lets the panel take them for the real ones.
# down.sh <panel> undoes all of it. Only for a test panel: afterwards it cannot reach the real providers.
set -e; cd "$(dirname "$0")"; export MSYS_NO_PATHCONV=1
panel=$1-panel-1; hosts="api.cloudflare.com desec.io api.hetzner.cloud api.digitalocean.com api.porkbun.com eu.api.ovh.com api.bunny.net"
docker rm -f "$1-dns" >/dev/null 2>&1 || true
docker exec "$panel" sh -c "mkdir -p /tmp/subs-dns && cd /tmp/subs-dns && [ -f ca.pem ] && grep -q api.bunny.net names || { cd /tmp/subs-dns && openssl req -x509 -newkey rsa:2048 -nodes -days 30 -subj '/CN=Bloxent test' -keyout ca.key -out ca.pem &&
  openssl req -newkey rsa:2048 -nodes -subj '/CN=providers.test' -keyout key.pem -out ask.pem && echo 'subjectAltName=$(echo $hosts | sed 's/[^ ]*/DNS:&/g; s/ /,/g'),DNS:providers.test' > names &&
  openssl x509 -req -in ask.pem -CA ca.pem -CAkey ca.key -CAcreateserial -days 30 -extfile names -out cert.pem; } 2>/dev/null
  [ -f all.crt ] || cp /etc/ssl/certs/ca-certificates.crt all.crt; cat all.crt ca.pem > /etc/ssl/certs/ca-certificates.crt"
docker create --name "$1-dns" --network "$1_default" --entrypoint python byteprint-game:1 -u /dns.py /cert.pem /key.pem >/dev/null
for file in cert key; do docker exec "$panel" cat /tmp/subs-dns/$file.pem | docker cp - "$1-dns:/" 2>/dev/null || { docker exec "$panel" cat /tmp/subs-dns/$file.pem > ".$file.pem"; docker cp ".$file.pem" "$1-dns:/$file.pem"; rm ".$file.pem"; }; done
docker cp dns.py "$1-dns:/dns.py"; docker start "$1-dns" >/dev/null
at=$(docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}' "$1-dns")
docker exec "$panel" sh -c "[ -f /tmp/subs-dns/hosts ] || cp /etc/hosts /tmp/subs-dns/hosts; { cat /tmp/subs-dns/hosts; echo '$at $hosts providers.test'; } > /etc/hosts"
echo "$at"
