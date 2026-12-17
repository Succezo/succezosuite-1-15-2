#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")"
command -v docker >/dev/null || { echo 'Install Docker and the Docker Compose plugin first.' >&2; exit 1; }
docker compose version >/dev/null
if [[ ! -f .env ]]; then
    cp .env.example .env
    echo 'Created .env. Set DB_PASS and DB_ROOT_PASS, then run this script again.'
    exit 0
fi
docker compose config --quiet
docker compose up -d --build
echo 'Open http://localhost:8080/install/ (or your configured APP_PORT) to create the first administrator.'