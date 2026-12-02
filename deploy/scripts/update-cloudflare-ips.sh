#!/usr/bin/env bash
# Regenerates deploy/nginx/cloudflare-real-ip.conf from Cloudflare's published
# ranges. Run it when Cloudflare announces new ranges, then reload nginx.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
out="$root/nginx/cloudflare-real-ip.conf"

{
	echo "# Cloudflare edge ranges, generated from https://www.cloudflare.com/ips-v4"
	echo "# and https://www.cloudflare.com/ips-v6 on $(date -u +%Y-%m-%d)."
	echo "# Refresh with deploy/scripts/update-cloudflare-ips.sh and reload nginx."
	echo "#"
	echo "# Without this, every request looks like it comes from a Cloudflare edge IP and"
	echo "# CrowdSec would ban Cloudflare instead of the abuser."
	curl -fsS https://www.cloudflare.com/ips-v4 | sed 's/^/set_real_ip_from /; s/$/;/'
	curl -fsS https://www.cloudflare.com/ips-v6 | sed 's/^/set_real_ip_from /; s/$/;/'
	echo "# Local health checks and cloudflared when it runs on this host."
	echo "set_real_ip_from 127.0.0.1/32;"
	echo "set_real_ip_from ::1/128;"
	echo
	echo "real_ip_header CF-Connecting-IP;"
	echo "real_ip_recursive on;"
} >"$out"

echo "wrote $out"
