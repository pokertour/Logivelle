# Operating a release candidate

Use this checklist on a disposable installation before upgrading a live instance. It covers the 0.41 release line. See [installation and first login](../README.md), [maintenance](maintenance.md), [benchmarks](performance.md) and [incident response](incidents.md).

## Architecture and access boundaries

| Path | Processing | Operator responsibility |
| --- | --- | --- |
| Integrations → HTTPS → stream | Laravel authenticates the stream, applies its ingestion policy and records events and issues. | Use separate keys per stream. Verify [signatures and rotation](ingestion-security.md). |
| Agent → outbound HTTPS → assigned route | Local buffering and retry. A delivery receipt lets the server recognize a repeated batch. | Persist agent state and monitor queue capacity. Keep source discovery and deployment under instance control. See [fleet operations](fleet-operations.md). |
| Browser → Octane → database | Session, MFA policy and project membership control access. The admin namespace requires an instance administrator. | Use HTTPS, limit proxy trust, test member removal and keep recovery codes offline. |
| AI client → OAuth → MCP | Read-only tools apply current user permissions and [privacy policy](privacy.md). | Review consent and revoke unused grants. See [MCP tool reference](mcp.md). |
| Scheduler and workers → storage and destinations | Background processing, compaction, retention, alerts and scheduled reports. | Monitor the scheduler heartbeat. Preserve database, external archives, secrets and persistent mounts together. |

SQLite uses the application container alone. PostgreSQL and MariaDB add a database container. Redis is optional. No monitoring sidecar is required. Keep APP_KEY and OAuth private keys outside source control and separate from backups. Restrict access to environment files. Never send real logs or credentials to a public issue.

## Rehearse a deployment

1. Record the current image digest, Compose project name, configuration, migration state, queue depth, event counts and a known archived event. Define acceptable downtime and data loss before proceeding.
2. Pause ingestion at the source or verify that agent buffers cover the maintenance window. Stop writers and scheduled work. Take a consistent backup as described in [maintenance](maintenance.md). Record the checksum separately.
3. Restore a copy under the matching release and keys. Use isolated volumes, networks and queue storage. Block outbound mail, notifications, updates and access to live storage. Validate the archived event before changing versions.
4. Switch only the rehearsal project to the candidate image. Start the stack and run the commands below. Allow two minutes for a scheduler heartbeat.
5. Confirm the operator can sign in with MFA, a member sees only assigned applications and a revoked grant no longer works. Send a uniquely named test event and find it in the explorer. Check a report, the mobile menu and offline behavior. Record timings and any unexpected errors.
6. Stop the rehearsal stack. Bring back the previous image with a separate copy of its original database, configuration and objects. Verify the original marker is present and the candidate-only marker is absent. Reconcile all writes made since the snapshot before resuming production. Never point an older application at a newer schema without validating compatibility.

```sh
docker compose ps
docker compose exec -T -u www-data app php artisan logivelle:doctor --json
docker compose exec -T -u www-data app php artisan migrate:status
```

## Troubleshooting

| Symptom | First checks | Recovery |
| --- | --- | --- |
| No recent heartbeat | Check the scheduler process and cache settings across workers. | Restore the shared cache and scheduler. Wait two ticks and repeat the doctor check. |
| API unavailable while the health URL responds | Check database connectivity and application logs. The liveness route alone cannot verify persistence. | Restore the database, restart affected workers and let agents retry with their original delivery IDs. |
| Storage full | Check available bytes, inodes, archive credentials and agent buffer headroom. | Expand storage or move unrelated files safely. Avoid manual deletion of database blocks. Check backlog and duplicates after recovery. |
| Login loop after upgrade | Verify APP_URL, proxy HTTPS forwarding, cookie domain, APP_KEY and session storage. | Restore the original key and correct proxy settings. Guided restores require a fresh sign-in. |
| PWA offline | Verify HTTPS, installed scope and service worker registration. | Reconnect and retry. Private log pages are never cached for offline reading. |

![Instance health with a missing scheduler heartbeat on a disposable installation](images/health-check.png)

## Automated evidence and limits

- The feature suite covers permissions, OAuth consent and revocation, agent route isolation, session handling, privacy and a constrained SQLite database. The storage test verifies rollback, then retries the same batch twice.
- The browser journey uses a disposable account and checks English and French screens at 320, 390 and 1440 pixels, keyboard focus, the PWA fallback and logout. Run with built assets, Composer dependencies, Chrome and `npm ci --prefix .github/browser`, then `bash .github/browser/check.sh`. Set CHROME_BIN for alternative Chromium paths.
- The upgrade script builds historical SQLite schemas using current dependencies, migrates them and verifies a pre-upgrade copy after a candidate-only write. The SQL container drill stops the database, restores service, restarts the app, retries a receipt and checks a restored archive. These scripts are for isolated test environments.
- Before 1.0, record the pilot image digests, database engine, elapsed restore time, recovered event counts, duplicate count and operator sign-off. Real devices, production traffic, assistive technology and an independent security assessment require separate evidence.
