# Operating Logivelle

## Portable SQLite backup and restore

These commands target the default Compose deployment. Use the same image version and APP_KEY for restore. Keep the environment file, application key, Compose configuration, certificates and mount definitions in a separate secure backup. A snapshot contains sensitive log content and credentials. Protect it like the production database, encrypt it at rest and copy it off the host. Never serve it from a public directory.

Stop both writers during maintenance. Ensure remote archive destinations are readable and there is space for the database and referenced archives combined. Choose a new filename each time.

    docker compose stop app scheduler
    docker compose run --rm --no-deps app php artisan logivelle:backup /data/backup-001.sqlite
    docker compose up -d
    docker compose cp app:/data/backup-001.sqlite ./backup-001.sqlite

The command creates a consistent SQLite copy, reads and verifies archived objects, embeds them in the copy and checks database integrity. If any referenced object cannot be read, it fails without publishing a partial snapshot. Unreferenced objects and unrelated files in external storage are excluded. The format is SQLite, not an encrypted envelope.

Restore only trusted backups. Verify a separately recorded checksum before use. To import a backup from another host, place the snapshot on the volume with read access for www-data. The following example restores the snapshot already on the volume.

    docker compose stop app scheduler
    docker compose run --rm --no-deps app php artisan logivelle:restore /data/backup-001.sqlite /data/restored-001.sqlite

Restore refuses existing paths. The original database remains untouched. Restore checks the version, application key, SQLite structure and block hashes, clears sessions, password resets and caches, and resets remembered logins. Review restored credentials, API tokens, accounts and notification destinations before bringing traffic back. Restore the original environment secrets and mounts. Historical blocks are now local. New blocks follow the configured storage destination.

To switch both services to the verified copy, set DB_DATABASE=/data/restored-001.sqlite in the Compose .env file and run docker compose up -d --force-recreate. Confirm instance health and inspect a historical event. Keep the old database and its SQLite sidecars together until validation finishes. To revert before accepting writes, stop both services, restore the previous DB_DATABASE setting and recreate both services.

## Administration

**Maintenance** requires an instance administrator and recent password confirmation. Configure the sender address and SMTP host with required STARTTLS or implicit TLS. Credentials are encrypted with APP_KEY. A blank password keeps the existing password for the same host and username. Reset SMTP to return to the environment mailer. The test button sends to the current administrator only.

The scheduler checks GitHub releases daily at 04:17 UTC. The public GitHub API cannot see a private repository. For a private installation, supply LOGIVELLE_GITHUB_TOKEN with read-only Contents permission for pokertour/Logivelle to both services. Check now runs the same request immediately. A newer stable version appears in the admin sidebar. No image is installed automatically.

**Users → Manage → Delete account** requires the exact email. Deletion removes identities, memberships, read tokens, subscriptions and sessions. Existing application logs and historical audit records remain. Administrators cannot delete themselves.

## Dashboard, export and read API

**My profile** controls the four metric cards and hourly chart. Choose at least one widget. **Application → Exports and API** supports CSV, JSON arrays and NDJSON filtered by stream and level. The CSV event_json column contains the JSON payload. Unavailable archives are marked archive_unavailable.

Create one 30-day bearer token per permission. Copy it immediately. Only its digest is stored. Read tokens are bound to an application and the issuing user. Suspended accounts and revoked memberships cannot read. Stream keys cannot read data.

| Endpoint | Data |
| --- | --- |
| GET /api/v1/read/metadata | Event ID, stream, UTC receipt time, severity, environment and incident ID |
| GET /api/v1/read/events | Metadata and full stored event including archived payloads |
| GET /api/v1/read/incidents | Group ID, status, severity, stream and last occurrence |

    curl -fsS -H "Authorization: Bearer $LOGIVELLE_READ_TOKEN" "$LOGIVELLE_URL/api/v1/read/metadata?level=error"

Responses contain data and next_before. Pass the cursor as before until null. Pages contain up to 50 rows in descending ID order. Event endpoints accept stream and level filters. The read API allows 60 requests per minute per IP.

## Offline editions

Community includes all existing features. The initial limits are 3, 20 and 100 simultaneous read tokens per user per application for Community, Pro and Enterprise respectively. Expiry returns to Community for new issuance. Existing tokens remain usable until expiry or revocation. No billing service is involved.

The operator configures a trusted issuer. On a separate issuer machine generate a signing key once, store it securely and keep it out of the application, repository and build context.

    umask 077
    openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out /secure/issuer.pem
    openssl pkey -in /secure/issuer.pem -pubout | openssl base64 -A

Set LOGIVELLE_LICENSE_PUBLIC_KEY to that base64 public key in the deployment. Recreate both services. Issue a license using the exact APP_URL and an expiry expressed as Unix seconds. Replace Pro with Enterprise for the higher limit.

    php scripts/issue-license.php /secure/issuer.pem Pro https://logs.example.org 1893456000

Paste the resulting token into Maintenance. Signature, URL and expiration are verified locally. Anyone controlling the deployment can change the trusted key or source code. This is an operator-managed entitlement mechanism.
