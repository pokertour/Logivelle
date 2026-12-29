# Operating Logivelle

## Portable SQLite backup and restore

These commands target the default Compose deployment. Use the same image version and APP_KEY for restore. Keep the environment file, application key, Compose configuration, certificates and mount definitions in a separate secure backup. A snapshot contains sensitive log content and credentials. Protect it like the production database, encrypt it at rest and copy it off the host. Never serve it from a public directory.

Stop the app container during maintenance. Ensure remote archive destinations are readable and there is space for the database and referenced archives combined. Choose a new filename each time.

    docker compose stop app
    docker compose run --rm --no-deps app php artisan logivelle:backup /data/backup-001.sqlite
    docker compose up -d
    docker compose cp app:/data/backup-001.sqlite ./backup-001.sqlite

The command creates a consistent SQLite copy, reads and verifies archived objects, embeds them in the copy and checks database integrity. If any referenced object cannot be read, it fails without publishing a partial snapshot. Unreferenced objects and unrelated files in external storage are excluded. The format is SQLite, not an encrypted envelope.

Restore only trusted backups. Verify a separately recorded checksum before use. To import a backup from another host, place the snapshot on the volume with read access for www-data. The following example restores the snapshot already on the volume.

    docker compose stop app
    docker compose run --rm --no-deps app php artisan logivelle:restore /data/backup-001.sqlite /data/restored-001.sqlite

Restore refuses existing paths. The original database remains untouched. Restore checks the version, application key, SQLite structure and block hashes, clears sessions, password resets and caches, and resets remembered logins. Review restored credentials, API tokens, accounts and notification destinations before bringing traffic back. Restore the original environment secrets and mounts. Historical blocks are now local. New blocks follow the configured storage destination.

To switch the app container to the verified copy, set DB_DATABASE=/data/restored-001.sqlite in the Compose .env file and run docker compose up -d --force-recreate. Confirm instance health and inspect a historical event. Keep the old database and its SQLite sidecars together until validation finishes. To revert before accepting writes, stop the app container, restore the previous DB_DATABASE setting and recreate the app container.

## Administration

**Maintenance** requires an instance administrator. Configure the sender address and SMTP host with required STARTTLS, implicit TLS (SMTPS) or no encryption. STARTTLS never falls back to an unencrypted connection. **None (unencrypted)** disables TLS even when the server offers it, and sends credentials and messages in clear text, so reserve it for a relay on a trusted network, typically on port 25. Credentials are encrypted with APP_KEY. A blank password keeps the existing password for the same host and username. Reset SMTP to return to the environment mailer. The test button sends to the current administrator only.

The scheduler checks GitHub releases daily at 04:17 UTC. The public GitHub API cannot see a private repository. For a private installation, supply LOGIVELLE_GITHUB_TOKEN with read-only Contents permission for pokertour/Logivelle to the app container. Check now runs the same request immediately. A newer stable version appears in the admin sidebar. No image is installed automatically.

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

## Managed delivery and recovery

Upgrade the server to 0.20 or later first, then the managed agents to 0.12 or later. Preserve the agent data volume. A managed retry uses the same delivery ID and body with fresh authentication. The server stores a digest and counts in the same transaction as the events. Identical lines within a batch remain distinct. A conflicting body returns HTTP 409. Investigate the agent spool before intervening.

Receipts are scoped to a route and pruned hourly after seven days. Removing the route removes its receipts. Replays after that window, source re-reads, direct HTTP submissions and legacy clients can still duplicate events. Allow storage for seven days of batch receipts and indexes. Keep the scheduler running.

## Restore drills

CI restores a portable SQLite backup after taking its external archive directory offline and checks that corrupt blocks prevent publication. For PostgreSQL and MariaDB, CI sends a concurrent managed retry, compacts the event, stops the app, restores a native dump into a second database and checks event counts, receipts and the compressed block checksum. The drill uses disposable Compose databases only.

For production, stop writers and snapshot the database and external objects together. Preserve APP_KEY, OAuth key files, mount configuration and any persistent queue state separately. Restore into an isolated environment with outbound notifications disabled. Verify archived event details, membership restrictions and queue contents before restarting workers. Test your own external storage and recovery time regularly. A SQL dump alone excludes external objects.

## Recovery assistant and archive checks

![Maintenance and recovery assistant](images/recovery-fr.png)

Open **Administration → Maintenance → Recovery assistant** as an instance administrator. The generated commands target the standard Compose project, service names, roles and database names. Review them before running them on the Docker host. If you use custom names, adapt them first. Have the current release, secrets and enough disk space available. The backup stops the app, so plan a maintenance window. Keep a second copy of the dump and its checksum on trusted, protected storage. A checksum stored beside a dump alone cannot authenticate its origin.

The restore test creates a separate database named `logivelle_drill` for PostgreSQL or MariaDB, or a new directory under `/data` for SQLite. It never switches the live database. Preserve volumes and external archives separately. Protect test copies like the original and retire them when no longer needed. Move the previous backup and checksum to secure storage before repeating the procedure. Use a clean drill destination for SQL.

The scheduler checks up to 20 referenced blocks every five minutes, prioritizing unchecked blocks and revisiting blocks older than a day as capacity allows. It verifies storage access, SHA-256, gzip or Zstandard decoding, JSON and the presence of referenced event payloads. External reads can incur costs. Failures are recorded by block ID in server logs and counted on Maintenance. A failed read can also mean temporary storage unavailability. Correct the cause before restoring. For an additional pass over the oldest blocks run:

    php artisan logivelle:verify-archives --limit=100

Use `--due` for scheduled behavior. The maximum is 1,000 per invocation. A nonzero exit indicates at least one failure or a command error. Verification never repairs or deletes the payloads.

Instance administrators with monitor notifications enabled on an associated application receive host-wide alerts when the reported drop counter increases, and when queued data is at least five minutes old according to the agent clock. Keep clocks synchronized. Offline and buffer pressure alerts take priority over delay. At first check existing positive counters can produce an initial alert. Application users retain only their authorized route diagnostics.

For mixed-format backups, follow the [codec installation and downgrade checklist](pipeline.md#archive-compression).

## Data transfer

Instance administrators can open **Administration → Data transfer**. Each action checks the current administrator role.

![Stream settings and SQLite restore](images/transfer.png)

### Copy stream settings

Select the source stream, click **Export settings** and copy the JSON. Select an existing destination, paste the document, review the old and new values and confirm. The versioned document contains only a built-in parser preset, GeoIP input path and retention in hours. Null clears an override. Shortening retention can permanently remove events during the next cleanup. Use the parser library for custom parser definitions. Credentials, members, privacy policies, destinations, native mappings and agent configuration are excluded. This is a settings transfer, not a full instance backup.

### SQLite snapshots

1. Allow space for the database, external archive contents and temporary copies. Pause writers and archive maintenance for a consistent recovery point. For large databases use the command line to avoid web timeouts.
2. Click **Create snapshot**. The server stores a SQLite file and a matching HMAC sidecar under `/data/snapshots` in Docker or `storage/app/private/snapshots` locally. The snapshot contains sensitive information in cleartext. Encrypt both files for off-host storage, protect APP_KEY separately and manage retention manually.
3. On the same release with the same APP_KEY, put both files in that private directory with their original filenames and appropriate service account permissions. Reload the page. Choose **Restore copy**. The signature, database integrity and archived block checksums are verified. Sessions and bearer sessions are invalidated in the restored copy.
4. Check the displayed restored file separately. Stop all application processes before any manual switchover and keep the previous database for rollback. Back up external secrets, application volumes and host configuration separately.

PostgreSQL and MariaDB use the native recovery commands under **Maintenance → Recovery assistant**. The web application does not issue administrative database commands or replace live data.

## Production checks and release rehearsal

Run as the application user after deployment. Allow up to two minutes for the first scheduler tick.

```bash
docker compose exec -T -u www-data app php artisan logivelle:doctor
```

Exit code 0 means every requested check passed. Exit code 1 indicates a failed check. Add `--json` for named booleans. The command checks production mode, debug settings, key round trip, database connectivity, migration history, writable runtime paths, session encryption and recorded archive failures. It also checks for an active administrator and a scheduler heartbeat within 180 seconds. Use `--bootstrap` only during installation to skip those last two checks. Test remote storage, queues and notification delivery separately.

Before upgrading, record the running image digest and protect an offline backup with its matching key and configuration. Rehearse on an isolated copy using the original version. Check event counts and read sample archived events. Upgrade that copy, run the checks above and send a synthetic event. If verification fails, stop writes and return to the original image, matching database, archives and configuration. Reconcile any intervening writes before reopening ingestion.

### Restored access and pending work

Starting in 0.40.0, SQLite restore and the final SQL step of the PostgreSQL and MariaDB admin recovery guide clear sessions, remembered logins, caches in the database, reset links, invitations, read tokens, OAuth codes and tokens, pending deliveries, monitor notices and database jobs. Pending escalation deadlines are removed. Queued and running agent commands are marked failed. Reissue required grants after reviewing membership. Raw SQL imports alone do not perform this cleanup.

Keep the copy disconnected from production networks, agents, outbound notification channels and shared queues. Use empty isolated Redis storage. Stream and agent credentials, integrations, subscriptions and recurring schedules remain in the database. Review or rotate them before enabling workers, traffic or scheduled tasks. Never start a drill copy after an incomplete restore.
