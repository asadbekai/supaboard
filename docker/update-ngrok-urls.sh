#!/bin/bash

# =========================================================
# NGROK URL UPDATE SCRIPT
# =========================================================
# Updates all hardcoded URLs to use the current ngrok tunnel
# Run with: ./update-ngrok-urls.sh [ngrok_url]
# If no URL provided, will auto-detect from ngrok API
# =========================================================

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$SCRIPT_DIR/.."

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

echo -e "${BLUE}=========================================${NC}"
echo -e "${BLUE}   Ngrok URL Update Script${NC}"
echo -e "${BLUE}=========================================${NC}"
echo ""

# Check if URL provided as argument
if [ -n "$1" ]; then
    NGROK_URL="$1"
    echo -e "${GREEN}✓${NC} Using provided URL: $NGROK_URL"
else
    echo -e "${YELLOW}⏳${NC} Auto-detecting ngrok URL..."
    
    # First check if current configured domain is working
    CURRENT_DOMAIN=$(grep -o "https://[^'\"]*sapienta\.ai" "$PROJECT_ROOT/account/test-widget.html" 2>/dev/null | head -1 | sed 's|https://||')
    if [ -z "$CURRENT_DOMAIN" ]; then
        CURRENT_DOMAIN=$(grep -o "supa-board\.sapienta\.ai" "$PROJECT_ROOT/account/test-widget.html" 2>/dev/null | head -1)
    fi
    
    if [ -n "$CURRENT_DOMAIN" ]; then
        echo -e "${YELLOW}⏳${NC} Checking current domain: $CURRENT_DOMAIN"
        HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" "https://$CURRENT_DOMAIN" 2>/dev/null || echo "000")
        if [ "$HTTP_CODE" = "200" ]; then
            echo -e "${GREEN}✓${NC} Current domain is working: https://$CURRENT_DOMAIN"
            NGROK_URL="https://$CURRENT_DOMAIN"
            DOMAIN_WORKING=true
        else
            echo -e "${YELLOW}⚠${NC}  Current domain not responding (HTTP $HTTP_CODE), searching for new ngrok tunnel..."
            DOMAIN_WORKING=false
        fi
    fi
    
    # If domain is working, skip main URL detection but continue to check MinIO
    if [ "$DOMAIN_WORKING" = "true" ]; then
        echo -e "${GREEN}✓${NC} Main app URL already configured correctly"
        echo ""
    fi
    
    # If domain not working, detect new ngrok URL
    if [ "$DOMAIN_WORKING" != "true" ]; then
        # Try to get from host ngrok
        NGROK_JSON=$(curl -s http://localhost:4040/api/tunnels 2>/dev/null || echo "")
        
        # If not found on host, try from traefik container (if it exists)
        if [ -z "$NGROK_JSON" ] && docker ps --format '{{.Names}}' | grep -q '^traefik$'; then
            echo -e "${YELLOW}⏳${NC} Checking from traefik container..."
            NGROK_JSON=$(docker exec traefik curl -s http://host.docker.internal:4040/api/tunnels 2>/dev/null || echo "")
        fi
        
        # If still not found, try other common ports
        if [ -z "$NGROK_JSON" ]; then
            for port in 4041 4042 4043; do
                echo -e "${YELLOW}⏳${NC} Trying port $port..."
                NGROK_JSON=$(curl -s http://localhost:$port/api/tunnels 2>/dev/null || echo "")
                if [ -n "$NGROK_JSON" ] && echo "$NGROK_JSON" | grep -q "public_url"; then
                    break
                fi
            done
        fi
        
        if [ -z "$NGROK_JSON" ] || ! echo "$NGROK_JSON" | grep -q "public_url"; then
            echo -e "${RED}✗${NC} Could not find ngrok. Please provide URL manually:"
            echo -e "   ${YELLOW}Usage:${NC} $0 https://xxxx.ngrok-free.app"
            echo ""
            echo -e "${YELLOW}To start ngrok:${NC}"
            echo "   ngrok http 80 --domain=supa-board.sapienta.ai"
            echo "   OR"
            echo "   ngrok http 80"
            exit 1
        fi
        
        # Extract HTTPS URL
        NGROK_URL=$(echo "$NGROK_JSON" | grep -o '"public_url":"https://[^"]*"' | head -1 | cut -d'"' -f4)
        
        if [ -z "$NGROK_URL" ]; then
            echo -e "${RED}✗${NC} Could not parse ngrok URL from API"
            exit 1
        fi
        
        echo -e "${GREEN}✓${NC} Found ngrok URL: $NGROK_URL"
    fi
fi

# Remove https:// and trailing slash
NGROK_DOMAIN=$(echo "$NGROK_URL" | sed 's|https://||' | sed 's|http://||' | sed 's|/$||')

# Check for MinIO ngrok tunnel
echo ""
echo -e "${YELLOW}⏳${NC} Checking for MinIO ngrok tunnel..."
MINIO_NGROK_URL=""

# Always fetch ngrok API data to check for MinIO tunnel
if [ -z "$NGROK_JSON" ]; then
    NGROK_JSON=$(curl -s http://localhost:4040/api/tunnels 2>/dev/null || echo "")
fi

# Try to get MinIO tunnel from ngrok API
if [ -n "$NGROK_JSON" ]; then
    MINIO_NGROK_URL=$(echo "$NGROK_JSON" | grep -o '"name":"minio[^}]*"public_url":"https://[^"]*"' | grep -o 'https://[^"]*' || echo "")
fi

# If not found, try ngrok container (for docker-compose-demo.yml setup)
if [ -z "$MINIO_NGROK_URL" ] && docker ps --format '{{.Names}}' | grep -q '^sapienta_ngrok$'; then
    echo -e "${YELLOW}⏳${NC} Checking ngrok container..."
    NGROK_CONTAINER_JSON=$(docker exec sapienta_minio curl -s http://ngrok:4040/api/tunnels 2>/dev/null || echo "")
    if [ -n "$NGROK_CONTAINER_JSON" ]; then
        MINIO_NGROK_URL=$(echo "$NGROK_CONTAINER_JSON" | grep -o '"name":"minio-api[^}]*"public_url":"https://[^"]*"' | grep -o 'https://[^"]*' || echo "")
    fi
fi

# If still not found, try direct API call to specific tunnel name
if [ -z "$MINIO_NGROK_URL" ]; then
    MINIO_API_JSON=$(curl -s http://localhost:4040/api/tunnels/minio-api 2>/dev/null || echo "")
    if [ -n "$MINIO_API_JSON" ] && echo "$MINIO_API_JSON" | grep -q "public_url"; then
        MINIO_NGROK_URL=$(echo "$MINIO_API_JSON" | grep -o '"public_url":"https://[^"]*"' | head -1 | cut -d'"' -f4)
    fi
fi

if [ -n "$MINIO_NGROK_URL" ]; then
    echo -e "${GREEN}✓${NC} Found MinIO ngrok URL: $MINIO_NGROK_URL"
    MINIO_DOMAIN=$(echo "$MINIO_NGROK_URL" | sed 's|https://||' | sed 's|http://||' | sed 's|/$||')
else
    echo -e "${YELLOW}⚠${NC}  MinIO ngrok tunnel not found - will skip MinIO URL updates"
fi

echo ""
echo -e "${BLUE}=========================================${NC}"
echo -e "${BLUE}   Updating Files${NC}"
echo -e "${BLUE}=========================================${NC}"
echo ""

# Files to update
FILES_TO_UPDATE=(
    "$PROJECT_ROOT/account/test-widget.html"
    "$PROJECT_ROOT/account/company_example.html"
    "$PROJECT_ROOT/script/apps/dialogflow/functions.php"
)

# MinIO upload file
MINIO_UPLOAD_FILE="$PROJECT_ROOT/account/minio-upload.php"

# Only update main app URLs if domain wasn't already working
if [ "$DOMAIN_WORKING" != "true" ]; then
    # Backup and update each file
    for FILE in "${FILES_TO_UPDATE[@]}"; do
        if [ ! -f "$FILE" ]; then
            echo -e "${YELLOW}⚠${NC}  Skipping (not found): $(basename $FILE)"
            continue
        fi
        
        # Create backup
        cp "$FILE" "$FILE.bak"
        
        # Replace supa-board.sapienta.ai with ngrok domain
        sed -i "s|https://supa-board\.sapienta\.ai|https://$NGROK_DOMAIN|g" "$FILE"
        sed -i "s|http://supa-board\.sapienta\.ai|https://$NGROK_DOMAIN|g" "$FILE"
        sed -i "s|supa-board\.sapienta\.ai|$NGROK_DOMAIN|g" "$FILE"
        
        echo -e "${GREEN}✓${NC} Updated: $(basename $FILE)"
    done
    
    echo ""
    
    # Update config if exists
    CONFIG_FILES=(
        "$SCRIPT_DIR/config-docker.php"
        "$PROJECT_ROOT/script/config.php"
    )
    
    for CONFIG in "${CONFIG_FILES[@]}"; do
        if [ -f "$CONFIG" ]; then
            cp "$CONFIG" "$CONFIG.bak"
            sed -i "s|'https://supa-board\.sapienta\.ai'|'https://$NGROK_DOMAIN'|g" "$CONFIG"
            sed -i "s|\"https://supa-board\.sapienta\.ai\"|\"https://$NGROK_DOMAIN\"|g" "$CONFIG"
            sed -i "s|getenv('APP_URL') ?: 'https://supa-board\.sapienta\.ai'|getenv('APP_URL') ?: 'https://$NGROK_DOMAIN'|g" "$CONFIG"
            echo -e "${GREEN}✓${NC} Updated: $(basename $CONFIG)"
        fi
    done
    
    echo ""
else
    echo -e "${GREEN}✓${NC} Skipping main app URL updates (already configured correctly)"
    echo ""
fi

# Update MinIO ngrok URL if found
if [ -n "$MINIO_NGROK_URL" ] && [ -f "$MINIO_UPLOAD_FILE" ]; then
    echo -e "${BLUE}Updating MinIO ngrok URL...${NC}"
    echo ""
    
    cp "$MINIO_UPLOAD_FILE" "$MINIO_UPLOAD_FILE.bak"
    
    # Update the ngrok public URL (used by AI services to access images)
    sed -i "s|\$ngrok_url = 'https://[^/']*/|\$ngrok_url = 'https://${MINIO_DOMAIN}/|g" "$MINIO_UPLOAD_FILE"
    
    echo -e "${GREEN}✓${NC} Updated MinIO ngrok URL: https://${MINIO_DOMAIN}/"
    echo ""
fi

echo ""
echo -e "${BLUE}=========================================${NC}"
echo -e "${BLUE}   Summary${NC}"
echo -e "${BLUE}=========================================${NC}"
echo ""
echo -e "${GREEN}✓${NC} All URLs updated to: ${GREEN}https://$NGROK_DOMAIN${NC}"

if [ -n "$MINIO_NGROK_URL" ]; then
    echo -e "${GREEN}✓${NC} MinIO URL updated to: ${GREEN}https://$MINIO_DOMAIN${NC}"
    echo -e "${GREEN}✓${NC} AI services can now access images via MinIO ngrok tunnel"
fi

echo ""
echo -e "${YELLOW}📋 Next Steps:${NC}"
echo "   1. Restart Docker containers:"
echo "      cd $SCRIPT_DIR && docker compose restart web"
echo ""
echo "   2. Test the widget:"
echo "      https://$NGROK_DOMAIN/account/test-widget.html"
echo ""

if [ -n "$MINIO_NGROK_URL" ]; then
    echo "   3. Test MinIO image access (for AI services):"
    echo "      Upload an image and check logs for MinIO ngrok URL usage"
    echo ""
fi

echo -e "${YELLOW}💾 Backups:${NC}"
echo "   Backup files created with .bak extension"
echo "   To restore: for f in *.bak; do mv \$f \${f%.bak}; done"
echo ""

