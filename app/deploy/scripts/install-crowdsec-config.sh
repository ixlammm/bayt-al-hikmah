#!/usr/bin/env bash
# Copies the nginx acquisition and the custom rate-limit scenario into the
# running CrowdSec container's config volume, then restarts it.
#
# The config volume is owned by CrowdSec, so copying is safer than bind-mounting
# files under /etc/crowdsec (the image chowns that tree on first boot).
set -euo pipefail

cd "$(dirname "$0")/.."

docker compose cp crowdsec/acquis.d/nginx.yaml crowdsec:/etc/crowdsec/acquis.d/nginx.yaml
docker compose cp crowdsec/scenarios/bayt-al-hikmah-rate-limit-abuse.yaml crowdsec:/etc/crowdsec/scenarios/bayt-al-hikmah-rate-limit-abuse.yaml
docker compose cp crowdsec/acquis.d/appsec.yaml crowdsec:/etc/crowdsec/acquis.d/appsec.yaml
docker compose cp crowdsec/appsec-configs/bayt-al-hikmah-appsec-overlay.yaml crowdsec:/etc/crowdsec/appsec-configs/bayt-al-hikmah-appsec-overlay.yaml
docker compose restart crowdsec

echo "CrowdSec config installed. Check with:"
echo "  docker compose exec crowdsec cscli metrics"
echo "  docker compose exec crowdsec cscli scenarios list | grep bayt-al-hikmah"
