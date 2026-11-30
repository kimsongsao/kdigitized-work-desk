#!/bin/sh
# Update WorkDesk on the server to the latest code on the current branch.
#
#   ./docker/deploy.sh
#
# Pulls the code, rebuilds the images, and restarts the containers. The app container runs any new
# database migrations before it starts serving. Old images are removed afterwards to save disk space.
set -e

cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
    echo "Missing .env. Copy .env.docker.example to .env and fill it in first." >&2
    exit 1
fi

echo "==> Pulling the latest code"
git pull --ff-only

echo "==> Building images"
docker compose build --pull

echo "==> Restarting containers"
docker compose up -d --remove-orphans

echo "==> Removing unused images"
docker image prune -f >/dev/null

docker compose ps
echo "Done. Follow the logs with: docker compose logs -f app queue scheduler"
