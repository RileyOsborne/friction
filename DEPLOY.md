# Self-Hosting Friction

Friction is designed to be easily self-hosted using Docker. The image is automatically built and pushed to the GitHub Container Registry (GHCR).

WebSockets (Laravel Reverb) are proxied internally through Nginx on the **same HTTP port** (`/app`), so only **one port** needs to be exposed — and clients automatically connect back to whichever hostname, IP, port, or HTTPS domain they loaded the page from (LAN, Tailscale, EC2 port forwarding, or a reverse proxy).

## Quick Start

```yaml
services:
  app:
    image: ghcr.io/rileyosborne/friction:latest
    container_name: friction
    restart: unless-stopped
    ports:
      - "8888:80"
    volumes:
      - friction-data:/friction
    environment:
      - APP_NAME=Friction
      - APP_ENV=production
      - APP_DEBUG=false

volumes:
  friction-data:
```

## TrueNAS / Custom App Setup

When setting up a Custom App in TrueNAS (or any other container manager), use these settings:

### Container Settings
- **Image:** `ghcr.io/rileyosborne/friction:latest`
- **Container Port 80:** Maps to your preferred web port (e.g., `8888`)
- *(No separate WebSocket/Reverb port is needed — `/app` is proxied over port 80.)*

### Environment Variables
| Variable | Value | Description |
|----------|-------|-------------|
| `APP_ENV` | `production` | Recommended for hosted deployments |
| `APP_DEBUG` | `false` | Recommended for hosted deployments |
| `APP_KEY` | *(Optional)* | If omitted, one is generated and saved to `/friction/.env` on first boot |
| `REVERB_APP_KEY` | *(Optional)* | Defaults to `friction-app-key` |
| `REVERB_APP_SECRET` | *(Optional)* | Defaults to `friction-app-secret` |

*(Old `REVERB_HOST` and `VITE_REVERB_HOST` env vars are no longer needed and can be safely removed.)*

### Storage (Volumes)
Map a persistent volume to:
- **Mount Path:** `/friction`
- Your `.env`, SQLite database (`database/database.sqlite`), and `storage/` persist across container restarts and image upgrades, while application code and compiled assets refresh automatically when you pull a newer image.

## First Run & Upgrades
On startup, the container automatically:
1. Populates or refreshes application code and compiled assets while preserving `.env`, `database/database.sqlite`, and `storage/`
2. Generates an `APP_KEY` (if not provided)
3. Runs all database migrations and refreshes Laravel caches
4. Starts Nginx (HTTP + `/app` WebSocket proxy), PHP-FPM, the Queue worker, and internal Reverb (`127.0.0.1:8989`)
