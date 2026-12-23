## 1. Hosting requirements
- PHP 8.2 or newer with extensions: `pdo_mysql`, `mbstring`, `fileinfo`, `zip`, `openssl`
- MySQL 8.x (or MariaDB 10.5+)
- Apache 2.4 with `mod_rewrite` and `AllowOverride All` on the webroot (needed for `.htaccess`)
- HTTPS certificate (Let's Encrypt is free)

## 2. Files to upload
Upload the entire `job-matching-platform/` folder to your webroot (e.g. `public_html/`).
**Skip** these local-only items:
- `tools/reseed_hash.php` — delete before or after upload
- Anything in `uploads_private/` — you'll set this up fresh

## 3. Database
1. Create a new database named `job_matching_platform` on the production MySQL.
2. Create a **dedicated MySQL user** (do NOT use root) with full privileges on that database only.
3. Import `database.sql` via phpMyAdmin or the `mysql` CLI:
   ```bash
   mysql -u <user> -p job_matching_platform < database.sql