# Database Migrations

This directory contains SQL migration files for Support Board database schema updates.

## Running Migrations

### Security System Migration

To add the security system tables to your database:

**Option 1: Command Line (MySQL)**
```bash
mysql -u your_username -p your_database < add_security_system.sql
```

**Option 2: phpMyAdmin**
1. Open phpMyAdmin
2. Select your Support Board database
3. Go to "Import" tab
4. Choose `add_security_system.sql`
5. Click "Go"

**Option 3: MySQL Workbench**
1. Open MySQL Workbench
2. Connect to your database
3. File → Run SQL Script
4. Select `add_security_system.sql`
5. Execute

**Option 4: Direct SQL**
Copy and paste the contents of `add_security_system.sql` into your MySQL client.

### Docker Environment

If using Docker:
```bash
docker exec -i your_mysql_container mysql -uroot -p your_database < migrations/add_security_system.sql
```

## Verification

After running the migration, verify tables were created:

```sql
SHOW TABLES LIKE 'sb_security%';
```

You should see:
- `sb_security_rate_limits`
- `sb_security_violations`
- `sb_security_captcha_challenges`
- `sb_security_blacklist`
- `sb_security_metrics`

Check settings were added:
```sql
SELECT * FROM sb_settings WHERE name LIKE 'security%';
```

## Rollback

To remove security system tables:

```sql
DROP TABLE IF EXISTS sb_security_rate_limits;
DROP TABLE IF EXISTS sb_security_violations;
DROP TABLE IF EXISTS sb_security_captcha_challenges;
DROP TABLE IF EXISTS sb_security_blacklist;
DROP TABLE IF EXISTS sb_security_metrics;
DELETE FROM sb_settings WHERE name LIKE 'security%';
```

## Other Migrations

- `migrate_to_pure_token_system.sql` - Token system migration
- `add_audio_transcription_log.sql` - Audio transcription logging

## Troubleshooting

**Error: Table already exists**
- Tables may have been created already. Safe to ignore or drop and re-run.

**Error: Access denied**
- Ensure your database user has CREATE TABLE privileges.

**Error: Unknown database**
- Verify you're connected to the correct database.

## Support

For issues with migrations, check:
1. Database user permissions
2. MySQL version compatibility (5.7+ recommended)
3. Available disk space
4. Character set/collation support (utf8mb4)
