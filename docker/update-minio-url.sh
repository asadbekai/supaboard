#!/bin/bash

# =====================================================================
# Script to update minio-upload.php with current ngrok tunnel URLs
# =====================================================================

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
MINIO_UPLOAD_FILE="$SCRIPT_DIR/../account/minio-upload.php"

echo "================================================"
echo "    Update MinIO Upload PHP with ngrok URLs"
echo "================================================"
echo ""

# Detect docker-compose command
DOCKER_COMPOSE=""
if command -v docker-compose >/dev/null 2>&1; then
    DOCKER_COMPOSE="docker-compose"
elif docker compose version >/dev/null 2>&1; then
    DOCKER_COMPOSE="docker compose"
else
    DOCKER_COMPOSE="docker compose"
fi

# Check if ngrok container is running
if ! docker ps --format '{{.Names}}' | grep -q '^sapienta_ngrok$'; then
    echo "❌ Error: ngrok container is not running"
    echo ""
    echo "Start services with:"
    echo "  cd /opt/sapienta-support-board/supa-board/docker"
    echo "  $DOCKER_COMPOSE -f docker-compose-demo.yml up -d"
    exit 1
fi

# Get tunnel URLs from ngrok API
echo "🔍 Fetching ngrok tunnel URLs..."
sleep 2  # Give ngrok a moment to stabilize

TUNNEL_API=$(docker exec sapienta_minio curl -s http://ngrok:4040/api/tunnels 2>/dev/null)

if [ -z "$TUNNEL_API" ]; then
    echo "⏳ Tunnels not ready yet. Please wait 10-30 seconds and try again."
    echo ""
    echo "Check status with:"
    echo "  docker exec sapienta_minio curl -s http://ngrok:4040/api/tunnels"
    exit 1
fi

# Extract URLs using grep (|| true prevents exit on no match)
MINIO_API_URL=$(echo "$TUNNEL_API" | grep -o '"name":"minio-api"[^}]*"public_url":"[^"]*"' | grep -o 'https://[^"]*' || true)
MINIO_CONSOLE_URL=$(echo "$TUNNEL_API" | grep -o '"name":"minio-console"[^}]*"public_url":"[^"]*"' | grep -o 'https://[^"]*' || true)

# For the public URL, we need the https version
MINIO_PUBLIC_BASE=$MINIO_API_URL

if [ -z "$MINIO_API_URL" ] || [ -z "$MINIO_PUBLIC_BASE" ]; then
    echo "❌ Could not extract ngrok URLs from logs"
    echo ""
    echo "Debug info:"
    docker logs sapienta_ngrok --tail=20
    exit 1
fi

echo ""
echo "✅ Found ngrok URLs:"
echo "   API (internal):  $MINIO_API_URL"
echo "   API (public):    $MINIO_PUBLIC_BASE"
echo "   Console:         $MINIO_CONSOLE_URL"
echo ""

# Check if file exists
if [ ! -f "$MINIO_UPLOAD_FILE" ]; then
    echo "❌ Error: minio-upload.php not found at: $MINIO_UPLOAD_FILE"
    exit 1
fi

# Skip updating MINIO_ENDPOINT - user wants to keep it as-is
# sed -i "s|define('MINIO_ENDPOINT', '[^']*');|define('MINIO_ENDPOINT', 'http://minio:9000');|g" "$MINIO_UPLOAD_FILE"

# Update the ngrok public URL (line 120)
# Extract just the domain part for the public URL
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
echo "📋 Next Steps:"
echo ""
echo "1. Access MinIO Console:"
echo "   URL: $MINIO_CONSOLE_URL"
echo "   Username: SapientaMinio"
echo "   Password: (see MINIO_ROOT_PASSWORD in .env)"
echo ""
echo "2. Create the 'images-test' bucket in MinIO console if it doesn't exist"
echo ""
echo "3. Set bucket policy to public (for public read access):"
echo "   - Go to Buckets → images-test → Manage → Access Policy"
echo "   - Set to 'public' or use custom policy"
echo ""
echo "4. Test file upload through your application"
echo ""
echo "💡 Tip: Run this script again after ngrok restarts to update URLs"
echo ""

