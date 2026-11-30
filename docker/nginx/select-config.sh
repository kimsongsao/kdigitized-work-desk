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
