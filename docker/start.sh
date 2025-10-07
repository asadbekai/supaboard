#!/bin/bash

# Sapienta Support Board - Docker Startup Script
# This script: stops containers, rebuilds, starts them, and updates MinIO URLs

set -e  # Exit on error

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
MINIO_UPLOAD_FILE="$SCRIPT_DIR/../account/minio-upload.php"

echo "🚀 Starting Sapienta Support Board Docker Environment"
echo "=================================================="

# Check if .env file exists
if [ ! -f ".env" ]; then
    echo "❌ .env file not found. Please create it first."
    exit 1
fi

# Check if Docker is running
if ! docker info >/dev/null 2>&1; then
    echo "❌ Docker is not running. Please start Docker and try again."
    exit 1
fi

# Check if docker-compose or docker compose is available
DOCKER_COMPOSE=""
if command -v docker-compose >/dev/null 2>&1; then
    DOCKER_COMPOSE="docker-compose -f docker-compose-demo.yml"
elif docker compose version >/dev/null 2>&1; then
    DOCKER_COMPOSE="docker compose -f docker-compose-demo.yml"
else
    echo "❌ Docker Compose is not installed. Please install Docker Compose and try again."
    exit 1
fi

echo "📦 Using: $DOCKER_COMPOSE (Production/Demo config)"

# Stop existing containers
echo ""
echo "🛑 Stopping existing containers..."
$DOCKER_COMPOSE down

# Build and start services
echo ""
echo "🔨 Building and starting services..."
echo "📝 Note: Docker configuration will be applied automatically via entrypoint script"
$DOCKER_COMPOSE up -d --build

echo ""
echo "⏳ Waiting for services to be ready..."
sleep 15

# Check if services are running
if $DOCKER_COMPOSE ps | grep -q "Up"; then
    echo ""
    echo "✅ Services are running!"
    echo ""
    echo "🌐 Access your application:"
    echo "   Main App:    https://supa-board.sapienta.ai"
    echo "   Local:       http://localhost:8080"
    echo ""
    echo "📊 Service Status:"
    $DOCKER_COMPOSE ps
    echo ""
else
    echo "❌ Some services failed to start. Check logs with:"
    echo "   $DOCKER_COMPOSE logs"
    exit 1
fi

# =====================================================================
# Update MinIO URLs with ngrok tunnels
# =====================================================================

echo ""
echo "================================================"
echo "    Updating MinIO URLs with ngrok tunnels"
echo "================================================"
echo ""

# Check if ngrok container is running
if ! docker ps --format '{{.Names}}' | grep -q '^sapienta_ngrok$'; then
    echo "⚠️  Warning: ngrok container is not running"
    echo "   MinIO URLs will not be updated"
    echo ""
    exit 0
fi

# Give ngrok a bit more time to establish tunnels
echo "⏳ Waiting for ngrok tunnels to establish..."
sleep 10

# Get tunnel URLs from ngrok API
echo "🔍 Fetching ngrok tunnel URLs..."

TUNNEL_API=$(docker exec sapienta_minio curl -s http://ngrok:4040/api/tunnels 2>/dev/null || echo "")

if [ -z "$TUNNEL_API" ]; then
    echo "⚠️  Warning: Could not fetch ngrok tunnel information"
    echo "   Tunnels may need more time to start (wait 30s and run update-minio-url.sh manually)"
    echo ""
    exit 0
fi

# Extract MinIO API URL
MINIO_API_URL=$(echo "$TUNNEL_API" | grep -o '"name":"minio-api"[^}]*"public_url":"[^"]*"' | grep -o 'https://[^"]*' || echo "")

# For the public URL, we need the https version
MINIO_PUBLIC_BASE=$MINIO_API_URL

if [ -z "$MINIO_API_URL" ] || [ -z "$MINIO_PUBLIC_BASE" ]; then
    echo "⚠️  Warning: Could not extract ngrok URLs"
    echo "   Run update-minio-url.sh manually after tunnels are ready"
    echo ""
    exit 0
fi

echo ""
echo "✅ Found ngrok URL:"
echo "   MinIO API (public):    $MINIO_PUBLIC_BASE"
echo ""

# Check if file exists
if [ ! -f "$MINIO_UPLOAD_FILE" ]; then
    echo "⚠️  Warning: minio-upload.php not found at: $MINIO_UPLOAD_FILE"
    echo ""
    exit 0
fi

# Update the ngrok public URL
NGROK_DOMAIN=$(echo "$MINIO_PUBLIC_BASE" | sed 's|https://||' | sed 's|/.*||')
sed -i "s|\$ngrok_url = 'https://[^/]*/|\$ngrok_url = 'https://${NGROK_DOMAIN}/|g" "$MINIO_UPLOAD_FILE"

echo "✅ Updated minio-upload.php:"
echo "   Public ngrok:    https://${NGROK_DOMAIN}/"
echo ""

# Verify the changes
echo "📝 Current configuration in minio-upload.php:"
echo ""
grep "define('MINIO_ENDPOINT'" "$MINIO_UPLOAD_FILE" | head -1
grep "\$ngrok_url = " "$MINIO_UPLOAD_FILE" | head -1
echo ""

echo "================================================"
echo ""
echo "✨ Setup Complete!"
echo ""
echo "📋 Important Information:"
echo ""
echo "1. MinIO API is exposed via ngrok:"
echo "   Public URL: $MINIO_PUBLIC_BASE"
echo ""
echo "2. Make sure the 'images-test' bucket exists and is set to public"
echo ""
echo "3. Your application is ready to upload files!"
echo ""
echo "📝 Useful commands:"
echo "   View logs:       $DOCKER_COMPOSE logs -f"
echo "   Stop services:   $DOCKER_COMPOSE down"
echo "   Restart:         $DOCKER_COMPOSE restart"
echo "   Update URLs:     ./update-minio-url.sh (if ngrok restarts)"
echo ""