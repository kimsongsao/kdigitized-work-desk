#!/bin/sh
# Certbot deploy hook: copy a new or renewed certificate to where Nginx reads it.
# Certbot sets RENEWED_LINEAGE to the certificate's folder, e.g. /etc/letsencrypt/live/helpdesk.example.com.
set -e

lineage="${RENEWED_LINEAGE:?RENEWED_LINEAGE is not set; run this from certbot --deploy-hook}"

cp "$lineage/fullchain.pem" /etc/nginx/certs/server.crt.new
cp "$lineage/privkey.pem" /etc/nginx/certs/server.key.new
chmod 644 /etc/nginx/certs/server.crt.new
chmod 600 /etc/nginx/certs/server.key.new
mv /etc/nginx/certs/server.crt.new /etc/nginx/certs/server.crt
mv /etc/nginx/certs/server.key.new /etc/nginx/certs/server.key

echo "Installed the certificate for $(basename "$lineage"). Nginx picks it up on its next reload (within 6 hours, or run: docker compose restart web)."
