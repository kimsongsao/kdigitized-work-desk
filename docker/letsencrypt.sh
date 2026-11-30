#!/bin/sh
# Get the first Let's Encrypt certificate for LETSENCRYPT_DOMAIN and switch Nginx to HTTPS.
#
#   ./docker/letsencrypt.sh
#
# Needs LETSENCRYPT_DOMAIN and LETSENCRYPT_EMAIL in .env, plus either CLOUDFLARE_API_TOKEN (DNS check)
# or port 80 reachable from the internet (HTTP check). Afterwards the certbot service renews it automatically.
set -e

cd "$(dirname "$0")/.."

echo "==> Starting Nginx (needed for the HTTP check)"
docker compose up -d web

echo "==> Requesting the certificate"
docker compose --profile letsencrypt run --rm certbot issue

echo "==> Switching Nginx to HTTPS"
docker compose restart web

echo "==> Starting automatic renewal"
docker compose --profile letsencrypt up -d certbot

echo "Done. Add 'letsencrypt' to COMPOSE_PROFILES in .env so renewal keeps running after 'docker compose up -d'."
