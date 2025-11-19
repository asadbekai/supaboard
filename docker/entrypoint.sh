#!/bin/bash

# Entrypoint script for Sapienta Support Board Docker container
echo "🔧 Setting up Sapienta Support Board..."

# Copy Docker-specific configuration
echo "📝 Applying Docker configuration..."
cp /docker-config/config-docker.php /var/www/html/script/config.php

# Ensure proper permissions
echo "🔐 Setting file permissions..."
chown www-data:www-data /var/www/html/script/config.php
chmod 644 /var/www/html/script/config.php

# Create necessary directories and set permissions
mkdir -p /var/www/html/script/uploads/invoices
mkdir -p /var/www/html/account/backup
mkdir -p /var/www/html/script/config
chown -R www-data:www-data /var/www/html/script/uploads
chown -R www-data:www-data /var/www/html/account/backup
chown -R www-data:www-data /var/www/html/script/config
chmod -R 755 /var/www/html/script/uploads
chmod -R 755 /var/www/html/account/backup
chmod -R 777 /var/www/html/script/config

echo "✅ Setup complete! Starting Apache..."

# Start Apache
exec apache2-foreground