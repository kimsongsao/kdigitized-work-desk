#!/bin/sh
# Pick the HTTPS server when a certificate is mounted, otherwise plain HTTP.
set -e

export SERVER_NAME="${SERVER_NAME:-_}"

if [ -f /etc/nginx/certs/server.crt ] && [ -f /etc/nginx/certs/server.key ]; then
    template=/etc/nginx/workdesk/https.conf
    echo "workdesk: certificate found, serving HTTPS"
else
    template=/etc/nginx/workdesk/http.conf
    echo "workdesk: no certificate in /etc/nginx/certs, serving plain HTTP"
fi

envsubst '${SERVER_NAME}' < "$template" > /etc/nginx/conf.d/workdesk.conf

# Cloudflare Authenticated Origin Pulls: only accept HTTPS connections that present Cloudflare's client certificate.
if [ "$template" = /etc/nginx/workdesk/https.conf ] && [ -f /etc/nginx/certs/origin-pull-ca.pem ]; then
    sed -i 's|#ORIGIN_PULL#|ssl_client_certificate /etc/nginx/certs/origin-pull-ca.pem;\n    ssl_verify_client on;|' /etc/nginx/conf.d/workdesk.conf
    echo "workdesk: Cloudflare Authenticated Origin Pulls on, HTTPS only accepts Cloudflare"
fi

# Pick up renewed certificates (e.g. from Let's Encrypt) without a restart: reload every 6 hours.
# Reloading is graceful; open connections are not dropped.
( while sleep 21600; do nginx -s reload >/dev/null 2>&1 || true; done ) &
