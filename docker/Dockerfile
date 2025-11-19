FROM php:8.1-apache

# Install system dependencies
RUN apt-get update && apt-get install -y \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    libzip-dev \
    libicu-dev \
    libonig-dev \
    libxml2-dev \
    unzip \
    git \
    curl \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        gd \
        mysqli \
        pdo \
        pdo_mysql \
        zip \
        intl \
        mbstring \
        xml \
        soap \
        bcmath \
        exif

# Enable Apache modules
RUN a2enmod rewrite headers ssl proxy proxy_http

# Set working directory
WORKDIR /var/www/html

# Copy application files
COPY . /var/www/html/

# Create directory for Docker configuration
RUN mkdir -p /docker-config

# Copy Docker-specific configuration to a separate location
COPY docker/config-docker.php /docker-config/config-docker.php

# Copy and set up entrypoint script
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Create necessary directories and set permissions
RUN mkdir -p /var/www/html/script/uploads/invoices \
    && mkdir -p /var/www/html/account/backup \
    && mkdir -p /var/www/html/script/config \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html \
    && chmod -R 777 /var/www/html/script/uploads \
    && chmod -R 777 /var/www/html/account/backup \
    && chmod -R 777 /var/www/html/script/config

# Create custom Apache configuration
RUN echo '<VirtualHost *:80>\n\
    DocumentRoot /var/www/html\n\
    ServerName localhost\n\
    <Directory /var/www/html>\n\
        AllowOverride All\n\
        Require all granted\n\
    </Directory>\n\
    \n\
    # Proxy MinIO requests\n\
    ProxyPreserveHost On\n\
    ProxyPass /minio/ http://minio:9000/\n\
    ProxyPassReverse /minio/ http://minio:9000/\n\
    \n\
    ErrorLog ${APACHE_LOG_DIR}/error.log\n\
    CustomLog ${APACHE_LOG_DIR}/access.log combined\n\
</VirtualHost>' > /etc/apache2/sites-available/000-default.conf

# Set PHP configuration for uploads and performance
RUN echo 'upload_max_filesize = 50M\n\
post_max_size = 50M\n\
max_execution_time = 300\n\
memory_limit = 256M\n\
max_input_vars = 3000\n\
error_reporting = E_ALL\n\
display_errors = Off\n\
log_errors = On\n\
error_log = /var/log/apache2/php_errors.log' > /usr/local/etc/php/conf.d/custom.ini

# Expose port 80
EXPOSE 80

# Use entrypoint script
CMD ["/usr/local/bin/entrypoint.sh"]