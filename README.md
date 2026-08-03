# Friction

A trivia game built with Laravel and Livewire.

## Quick Start (Docker)

Just want to play? Run with Docker:

```bash
docker compose up -d --build
```

The app will be available at http://localhost:8888

Migrations run automatically on first start.

```bash
# To stop
docker compose down
```

## TrueNAS SCALE Deployment

Follow these instructions to install Friction as a Custom App on TrueNAS SCALE:

### Image Configuration
- **Application Name:** `friction`
- **Image Repository:** `ghcr.io/rileyosborne/friction`
- **Image Tag:** `latest`
- **Pull Policy:** `Always pull an image even if it is present on the host`

### Port Forwarding / Network
- **HTTP Web Interface:**
  - **Host Port:** `8888`
  - **Container Port:** `80` (Protocol: `TCP`)
- **Reverb / WebSockets:**
  - **Host Port:** `8787`
  - **Container Port:** `8989` (Protocol: `TCP`)

### Environment Variables
- `APP_URL`: `http://<YOUR_TRUENAS_IP>:8888`
- `REVERB_HOST`: `<YOUR_TRUENAS_IP>`
- `VITE_REVERB_HOST`: `<YOUR_TRUENAS_IP>`
- `REVERB_PORT`: `8989`
- `VITE_REVERB_PORT`: `8787`

### Storage Configuration
- **Type:** `Host Path (Path that already exists on the system)`
- **Mount Path:** `/friction`
- **Host Path:** `/mnt/Applications/Friction` (or user's preferred dataset path)

## Development Setup

For active development with hot reloading:

### Requirements

- PHP 8.2+
- Composer
- Node.js 18+
- SQLite

### Installation

```bash
# Install dependencies
composer install
npm install

# Set up environment
cp .env.example .env
php artisan key:generate

# Create database and run migrations
touch database/database.sqlite
php artisan migrate
```

### Running

Start both servers (in separate terminals):

```bash
php artisan serve --port=8888   # http://localhost:8888
npm run dev                     # Vite hot reloading
```

## Tech Stack

- Laravel 12
- Livewire 3 / Volt
- Vite
- SQLite
