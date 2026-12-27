# Drizzle Gateway

Self-hosted Drizzle Studio for inspecting and editing the Bayt Al Hikmah database.
The container listens on `127.0.0.1:4983`; the Cloudflare tunnel route
`bayt-al-hikmah-drizzle.cronnest.com` forwards to it. Connections are created from
`DATABASE_URL_<Name>` environment variables on the first boot of the store
volume (the Bayt Al Hikmah connection is named `BaytAlHikmah`).

```bash
cp .env.example .env   # set MASTERPASS and DATABASE_URL_BaytAlHikmah
docker compose -f compose.dev.yml up -d
```

The service shares the existing `seaweed_postgres_default` network so it can
reach the `postgres` container. Override `DRIZZLE_POSTGRES_NETWORK` when the
database runs on a differently named network.

- UI: <http://127.0.0.1:4983> (or the tunnel hostname)
- Health: `curl http://127.0.0.1:4983/health`
- Gateway state (JWT secret, saved connections): Docker volume
  `drizzle_gateway-data` at `/app`

`MASTERPASS` protects the UI after the gateway is exposed through the tunnel.
The server itself listens on all interfaces inside its container, so keep the
Docker port published on `127.0.0.1` only.
