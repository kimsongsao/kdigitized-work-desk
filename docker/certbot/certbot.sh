#!/bin/sh
# Runs inside the certbot container.
#
#   certbot.sh issue   – request the first certificate for LETSENCRYPT_DOMAIN
#   certbot.sh renew   – keep renewing: checks twice a day, renews 30 days before expiry (the default)
#
# With CLOUDFLARE_API_TOKEN set, Let's Encrypt checks the domain through a temporary DNS record (works without
# a public IP, and with Cloudflare's proxy on). Without it, Let's Encrypt fetches a file over HTTP on port 80.
set -e

domain="${LETSENCRYPT_DOMAIN:?Set LETSENCRYPT_DOMAIN in .env}"
hook=/opt/workdesk/install-certificate.sh
credentials=/etc/letsencrypt/cloudflare.ini

if [ -n "$CLOUDFLARE_API_TOKEN" ]; then
    # Certbot stores this path in the renewal settings, so it must stay in the letsencrypt volume.
    umask 077
    printf 'dns_cloudflare_api_token = %s\n' "$CLOUDFLARE_API_TOKEN" > "$credentials"
    challenge="--dns-cloudflare --dns-cloudflare-credentials $credentials --dns-cloudflare-propagation-seconds 30"
else
    challenge="--webroot --webroot-path /var/www/certbot"
fi

case "${1:-renew}" in
    issue)
        email="${LETSENCRYPT_EMAIL:?Set LETSENCRYPT_EMAIL in .env (Let's Encrypt sends expiry warnings there)}"
        staging=""
        [ "$LETSENCRYPT_STAGING" = "1" ] && staging="--staging"

        # shellcheck disable=SC2086
        certbot certonly --non-interactive --agree-tos --email "$email" $staging \
            $challenge --cert-name "$domain" -d "$domain" \
            --keep-until-expiring --deploy-hook "$hook"
        ;;
    renew)
        trap 'exit 0' TERM INT
        while :; do
            certbot renew --quiet --deploy-hook "$hook" || echo "certbot renew failed; retrying in 12 hours" >&2
            sleep 12h &
            wait $!
        done
        ;;
    *)
        echo "Usage: certbot.sh issue|renew" >&2
        exit 1
        ;;
esac
