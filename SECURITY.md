# Security Deployment Checklist

## Credentials and Secrets
- Configure DB credentials using environment variables: DB_HOST, DB_NAME, DB_USER, DB_PSWD.
- Do not commit real credentials to source control.
- Use the CLI reset script to set admin password:
  - `php scripts/reset_admin_password.php admin <strong_password>`

## Session Security
- Keep HTTPS enabled in production.
- Verify session cookies are HttpOnly, Secure (on HTTPS), and SameSite=Lax.

## Authentication
- Legacy MD5 logins are auto-migrated on successful login.
- Rotate all legacy user passwords after first deployment.

## CSRF
- All state-changing routes should remain POST-only with CSRF token validation.
- Do not add new delete/update routes using GET.

## XSS and Output Encoding
- Escape all dynamic HTML output using `e(...)`.
- Validate outbound URLs before rendering in links.

## Database Safety
- Use prepared statements for SQL that includes external input.
- Avoid direct string concatenation in queries.

## Operations
- Set file permissions to least privilege.
- Keep PHP and MySQL versions patched.
- Restrict database user privileges to only what the app needs.
