# Sapienta Support Board - Docker Setup

This Docker setup provides a complete development environment for the Sapienta Support Board application with PHP, Apache, MySQL, and phpMyAdmin.

## Quick Start

1. **Copy environment configuration:**
   ```bash
   cp environment.conf .env
   ```

2. **Build and start services:**
   ```bash
   docker-compose up -d --build
   ```

3. **Access the application:**
   - Main application: http://localhost:8080
   - phpMyAdmin: http://localhost:8081
   - MailHog (Email testing): http://localhost:8025
   - Database: localhost:3306

4. **Default admin credentials:**
   - Email: `admin@localhost`
   - Password: `password`

## Services Included

- **Web Server**: PHP 8.1 with Apache
- **Database**: MySQL 8.0 with automatic initialization
- **Database Management**: phpMyAdmin for easy database access
- **Email Testing**: MailHog for capturing and viewing emails
- **Volumes**: Persistent storage for database, uploads, and backups

## Configuration

### Docker Configuration Override

When running in Docker, the application automatically uses `docker/config-docker.php` instead of `script/config.php`. This Docker-specific configuration:

- Reads values from environment variables
- Provides secure credential management
- Allows easy environment switching
- Maintains the same configuration structure as the original

The original `script/config.php` file remains unchanged, so you can still run the application normally outside Docker.

### Environment Variables

The application uses environment variables defined in the `.env` file. Key variables:

- `DB_NAME`: Database name (default: sapienta_chat)
- `DB_USER`: Database user
- `DB_PASSWORD`: Database password
- `DB_ROOT_PASSWORD`: MySQL root password
- `APP_URL`: Application URL (default: http://localhost:8080)

### Database Initialization

The MySQL container automatically initializes with the `sb_cloud.sql` file on first startup.

## File Structure

```
docker/
├── Dockerfile              # PHP application container
├── docker-compose.yml      # Service orchestration
├── .dockerignore           # Files to exclude from build
├── environment.conf        # Environment variables template
├── config-docker.php       # Docker-specific PHP configuration
├── entrypoint.sh           # Container startup script
└── README.md               # This file
```

## Development Workflow

1. **Start services:**
   ```bash
   docker-compose up -d
   ```

2. **View logs:**
   ```bash
   docker-compose logs -f web
   docker-compose logs -f db
   ```

3. **Access containers:**
   ```bash
   docker-compose exec web bash
   docker-compose exec db mysql -u root -p
   ```

4. **Stop services:**
   ```bash
   docker-compose down
   ```

5. **Reset everything (including data):**
   ```bash
   docker-compose down -v
   docker-compose up -d --build
   ```

6. **Verify Docker configuration is applied:**
   ```bash
   docker-compose exec web cat /var/www/html/script/config.php | head -20
   # Should show Docker configuration with localhost URLs
   ```

## Database Access

### Via phpMyAdmin
- URL: http://localhost:8081
- Username: `_Csc5387r` (or value from .env)
- Password: `Y85nz8p@9` (or value from .env)

### Via Command Line
```bash
docker-compose exec db mysql -u root -p
# Enter password: rootpassword123 (or DB_ROOT_PASSWORD from .env)
```

## Email Testing with MailHog

MailHog captures all emails sent by the application for testing:

- **Web Interface**: http://localhost:8025
- **SMTP Server**: mailhog:1025 (internal Docker network)

All emails sent by the application will appear in the MailHog web interface, allowing you to:
- View email content and formatting
- Test email functionality without sending real emails
- Debug email-related features

## Application Configuration

The application uses a Docker-specific configuration file (`config-docker.php`) that reads from environment variables. This allows for:

- Easy environment switching
- Secure credential management
- Container-specific settings

## Volumes

- `db_data`: MySQL database files (persistent)
- `web_uploads`: Application upload directory
- `web_backups`: Application backup directory

## Ports

- `8080`: Web application
- `8081`: phpMyAdmin
- `8025`: MailHog Web UI (email testing)
- `1025`: MailHog SMTP (internal)
- `3306`: MySQL database

## Troubleshooting

### Database Connection Issues
1. Ensure the database container is healthy:
   ```bash
   docker-compose ps
   ```

2. Check database logs:
   ```bash
   docker-compose logs db
   ```

### Application Issues
1. Check web server logs:
   ```bash
   docker-compose logs web
   ```

2. Verify file permissions:
   ```bash
   docker-compose exec web ls -la /var/www/html/script/uploads/
   ```

### Reset Database
```bash
docker-compose down -v
docker-compose up -d
```

## Configuration Files Explained

- **`script/config.php`** - Original configuration (untouched)
- **`docker/config-docker.php`** - Docker version with environment variables
- **`docker/.env`** - Environment variables for Docker
- **`docker/environment.conf`** - Template for environment variables
- **`docker/entrypoint.sh`** - Startup script that applies Docker configuration

The Docker setup uses an entrypoint script that copies `docker/config-docker.php` to `script/config.php` when the container starts, ensuring the Docker configuration is always used.

## Fixed Issues

### Redirect to chat.sapienta.ai
This Docker setup fixes the redirect issue by:
- Defining both `SB_DB_*` and `CLOUD_DB_*` constants properly
- Setting correct database host (`db` for Docker network)
- Configuring localhost-specific URLs and branding
- Providing proper admin credentials for local development

### Configuration File Override
The setup uses an entrypoint script (`entrypoint.sh`) that:
- Copies the Docker configuration when the container starts
- Ensures proper file permissions
- Works correctly with volume mounts

## Production Considerations

For production deployment:

1. Change default passwords in `.env`
2. Use proper SSL certificates
3. Set up proper backup strategies
4. Configure monitoring and logging
5. Use secrets management for sensitive data
6. Review and update API keys

## Security Notes

- The current configuration includes example API keys and passwords
- Update all credentials before production use
- Consider using Docker secrets for sensitive data
- Regularly update base images for security patches