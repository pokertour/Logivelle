<p align="center"><img src="public/logivelle.png" width="88" alt="Logivelle logo"></p>
<h1 align="center">Logivelle</h1>
<p align="center">Self-hosted log collection and error tracking for teams running multiple applications.</p>
<p align="center"><a href="#quick-start-with-docker">Quick start</a> · <a href="#create-the-first-administrator">First login</a> · <a href="#screenshots">Screenshots</a> · <a href="#send-your-first-event">Send an event</a> · <a href="#operations">Operations</a></p>
[Release checklist](docs/release-readiness.md) · [Roadmap](ROADMAP.md) · [Performance tests](docs/performance.md) · [Recovery assistant](docs/maintenance.md#recovery-assistant-and-archive-checks)
**[Suggest routes and reprocess history](docs/routing.md#suggest-routes-from-retained-events)** · Analyze local samples, filter noisy input and simulate historical changes. [Inspect neighboring events](docs/navigation.md#explore-surrounding-events) in the drawer.

[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)

**[Stream routing](docs/routing.md)** · Split one container into scheduler, error and application streams using ordered rules and a live preview.


Logivelle receives JSON events, groups repeated errors and lets each team investigate its own applications. The default installation uses **SQLite, PHP and a scheduled command**. It runs without a separate queue worker or Redis.

**[Check an agent source](docs/fleet-operations.md#check-a-discovered-source)** · Review parser suggestions and metadata before association. [Search compressed payloads](docs/pipeline.md#search-compressed-payloads) or inspect the [local disk forecast](docs/performance.md#047-measurements).

**[Visual workspace and Pulse](docs/appearance.md)** · Watch live throughput, explore 12 weeks of activity, inspect incidents and customize your interface.

![Application dashboard showing event volume, severity and grouped errors](docs/images/english.png)
**[Scheduled reports](docs/reports.md)** · Compare closed days, weeks and months, download PDF or HTML and schedule personal summaries.

**[Resolve incidents in bulk](docs/monitors.md#resolve-incidents-in-bulk)** · Review counts for all filtered pages or the entire application before resolving active incidents.

**[Alert controls](docs/monitors.md#incident-notifications-and-maintenance)** · Simulate event rules, detect silent streams, group incidents and review personal deliveries.

**[Security investigation](docs/investigation.md)** · Review risky sign-ins and local IP reputation. [Compare identity searches](docs/performance.md#identity-windows) across SQLite, PostgreSQL and MariaDB.

**[Fleet operations](docs/fleet-operations.md)** · Stage updates and inspect buffers. **[Quick search](docs/navigation.md)** · Press Ctrl K or Cmd K and pin your most useful destinations.

**[Application intelligence](docs/intelligence.md)** · Follow correlation IDs across authorized applications, locate the first linked error and investigate repeated errors, silent streams, geographic changes and weekly traffic patterns.
**[OpenTelemetry logs](integrations/README.md#opentelemetry-logs)** · Receive OTLP/HTTP JSON from a collector. **[Data transfer](docs/maintenance.md#data-transfer)** · Copy stream settings and restore SQLite snapshots to a separate file.
**[Privacy controls](docs/privacy.md)** · Set application and stream policies before ingestion, preview pseudonyms and restrict what AI clients can read. **[Security investigation](docs/investigation.md)** · Review login failures, travel signals and watchlist matches.

**[Archive compression](docs/pipeline.md#archive-compression)** · Docker defaults to Zstandard 3. Existing gzip blocks stay readable. Instance administrators can change the codec and optionally convert older blocks per application. Back up before upgrading and migrate all hosts together.

## Screenshots

These screenshots use fictional data. Switch between English and French in the header. [French dashboard](docs/images/dashboard.png)

| Investigate an exception | Manage streams, members and retention |
| --- | --- |
| [![Error details and stack trace](docs/images/erreur.png)](docs/images/erreur.png) | [![Application settings](docs/images/reglages.png)](docs/images/reglages.png) |

[Sign-in screen](docs/images/connexion.png) · [Mobile dashboard](docs/images/mobile.png)

On a trusted device, select **Remember me for 30 days** at password sign-in. Complete two-factor authentication if prompted. With the default idle policy, a valid remember cookie survives inactivity, including an open polling dashboard. Idle expiry clears recent password confirmation. A shorter administrator timeout than SESSION_LIFETIME still enforces logout on an idle session. Explicit sign-out, enforced idle logout and session revocation invalidate remembered logins across devices. Other active sessions have their own lifetime.

| Personal inbox | Ingestion diagnostics | Instance health |
| --- | --- | --- |
| [![Inbox](docs/images/inbox.png)](docs/images/inbox.png) | [![Diagnostics](docs/images/diagnostics.png)](docs/images/diagnostics.png) | [![Health](docs/images/health.png)](docs/images/health.png) |

[View storage volumes and compression by stream](docs/images/volumes.png)

## AI log analysis with MCP

Connect a trusted MCP client to **https://your-logivelle-host/mcp**. Register the exact OAuth callback under **Administration → Security**, then authorize from your own account. The eight read-only tools use your current permissions. See the [OAuth setup, tool reference and example prompt](docs/mcp.md).

## GeoIP and maps

**[Dashboard guide](docs/dashboards.md)** — resize widgets, compare two periods, share an application view and rotate your favorites in TV mode.

**[Advanced monitors](docs/monitors.md)** combine visual AND/OR conditions, adaptive thresholds, scheduled maintenance and one-time escalation. Review the most recent decisions in each monitor’s history.

**[Log insights](docs/insights.md)** groups recent errors, compares deployments, correlates request IDs across accessible applications and flags unusual traffic or authentication failures in your inbox. No external AI service is required.

[Enable local GeoLite2 enrichment](docs/geo.md) for selected streams, explore world maps, clusters and heatmaps, and create country-based alerts. No extra container is required. [Dashboard preview](docs/images/geo-fr.png)

## Log explorer and dashboards

On Overview, selecting an application narrows the stream list. Changing applications clears an incompatible stream. Mobile filters take effect when you choose **Apply**.

Press Tab to reach **Skip to content**. In the activity chart, move between time intervals with Left and Right, then press Enter or Space to zoom. You can also drag across several intervals. Press Escape to close the mobile menu or exit the full-screen dashboard.

[Mobile dashboard (French UI)](docs/images/dashboard-mobile-fr.png)

[![Log explorer with stream and severity widgets](docs/images/explorer.png)](docs/images/explorer.png)

**On mobile**, tap the period to change the time window or **Filters** to edit a draft. Use **Add to query** for a country code, ASN or custom field. Tap **Apply** to update results, or swipe the sheet header down to discard edits. The three-dot menu opens dashboard tools. Language and theme are in the sidebar. [Mobile overview](docs/images/dashboard-mobile-fr.png) · [Filter sheet](docs/images/filters-mobile-fr.png)

Start in **Overview** or open an application. Type in the search bar or select **Query guide** to try an example. Unpinned widgets, the main chart and results use the same event filters. Drag across the histogram to zoom, or focus a bucket and press Enter. Open a row to include (+) or exclude (−) a field. **Nearby events** shows up to three events on either side in ingestion order from that stream, ignoring the current filters.
**Suggestions** sample the latest 60 accessible events for the selected application and stream, independently of the current time window and search. Type `level:` or start a field name. Edit any term in place. Use the arrow keys and Enter or Tab to accept a highlighted suggestion. Up to 48 sampled fields plus aliases offer up to ten values each, ranked by frequency in that sample. A missing suggestion does not mean the field is absent. The colored tokens show the current expression. An invalid expression returns no matches.

**Recent searches** keeps up to ten valid expressions confirmed with Enter or a value suggestion, separately for each user and application in the current session. Clear the list at any time. To keep filters across sessions, save a named view and use the star to move it to the top of your own list. Personal favorites never change the order for teammates.

**Templates** adds four widgets for Laravel, Docker, SSH, Nginx or Apache. Widgets can be empty if the sender or parser does not populate that field. Choose **Widget → Keep current filters and period** to compare independent searches. A relative range continues to roll. A custom UTC range stays fixed. Click the pinned query to inspect it, click a value to include it or use the minus sign to exclude it. Save the view to persist layout changes. **Copy saved link** points to the last saved shared view, so save changes before sending it. Recipients need current application access.

[Mobile dashboard](docs/images/explorer-mobile.png)


| Query | Match |
| --- | --- |
| `"connection refused" OR timeout` | Either phrase in the message |
| `level:error AND status:>=500 -env:local` | HTTP server errors outside local |
| `context.duration_ms>500 tags.method:POST` | Slow POST requests |
| `stream:"Backend API" NOT context.client.region:west` | The named stream, including events with no region |
| `message~"100%" request_id:checkout-101` | A literal percent sign and an exact request ID |

Use uppercase AND (also implied by spaces), OR and NOT. AND binds before OR. Use double quotes for spaces. Parentheses are not supported. Use `:` or `=` for exact field matches, `~` for substring matches, and `!=` or a leading minus to exclude. Numeric comparisons accept >, >=, < and <=. Queries are limited to 500 characters and 48 tokens. Built-in fields include id, level, env, request_id, release, stream, status (HTTP), state (incident), ip, user, category, parse_state, bytes and message.

**Widget** adds a bar chart, table or count of events with a field. Type a field path or choose a suggestion from the current page. Click a value to narrow results. Drag a heading or use the arrows to reorder. Pick a width from 25% to 100%. Open **Edit widget** to set a title, duplicate the applied settings or choose a result limit for bars and tables. **Save view** stores the query, filters, period and up to eight widgets. Change the name to create a copy. Personal views are private. Application admins can share a view with that application's members. Copy the saved link from the chain icon. Never save credentials or confidential search terms. Shared queries are visible to all members.

### Searchable JSON fields

After masking, up to 32 short scalar fields per event from tags, context and exception are kept in SQL alongside the compressed payload. This uses additional local space and keeps those values searchable even when archives are offloaded. Raw lines and exception traces are excluded. Values are limited to 255 bytes. Paths allow up to six segments after the root, using letters, digits, underscores and hyphens, with a total of 100 characters. Dot-separated keys can collide with nested fields. Search does not decompress archives at query time.

Existing logs retain their normal search fields. To populate JSON fields for earlier events, run the following command repeatedly until it reports zero indexed rows. Remote archive reads may incur costs. Unavailable blocks are reported as failures and can be retried.

```bash
docker compose exec -u www-data app php artisan logivelle:index-fields --limit=10000
```

## Ingestion security

Optional [hybrid signatures](docs/ingestion-security.md#hybrid-signatures) require Ed25519 and ML-DSA-65 on each batch. Use Agent 0.6+ and OpenSSL 3.5+ on both hosts. Enroll with Hybrid selected before enforcing it per stream. Existing modes remain unchanged.

[Configure signed ingestion, IP restrictions and mutual TLS](docs/ingestion-security.md). Upgrade the server first. Existing streams default to standard authentication. Enroll each upgraded agent before enforcing signed requests. A server-observed authentication label in the event drawer distinguishes signed events from bearer submissions.

## Managed agents

![Agent inventory, route permissions and queue status](docs/images/agents.png)

Register each host in **Administration → Agents**. Save the one-time agent key securely and follow the [Linux or Docker installation guide](https://github.com/pokertour/Logivelle-Agent#managed-installation). Use Logivelle Agent 0.2.0 or later for YAML, Docker labels and persistent queues.

For Linux, install python3-yaml and python3-cryptography, then [download install.sh](https://raw.githubusercontent.com/pokertour/Logivelle-Agent/v0.16.1/install.sh) into a private directory. Run `sh install.sh --prepare https://logs.example.org` with your own URL, save the agent key in agent.key (0600), then run `sudo sh install.sh`. The installer fetches and verifies its dependencies. The logivelle-agent account needs system journal read access for journald. See [journal permissions and troubleshooting](https://github.com/pokertour/Logivelle-Agent#reading-ssh-logs-from-journald).

To remove an old systemd installation, run **sudo sh install.sh --cleanup** with installer v0.3.2 or newer. This stops collection while preserving the configuration, keys and queued logs. [Cleanup and reinstall](https://github.com/pokertour/Logivelle-Agent#clean-up-a-previous-linux-installation).

### Fleet automation

Open **Administration → Agents → Fleet automation** as an instance administrator. Select up to 50 hosts, choose an action and preview the changes before confirming. If a configuration changes during review, refresh the preview. All actions are opt-in.

- **Reuse settings.** Save a template from one agent's desired settings. It excludes credentials, routes and update policies. Compare changes per host before applying. Each host keeps its own revision history and rollback. Templates cannot grant filesystem or Docker access.
- **Route discovered sources.** Choose a type, a case-sensitive pattern and one destination stream. For example, route Docker names matching `shop-*` to the shop application. For files try `/var/log/nginx/*.log`, or for journald try `ssh*.service`. The wildcard never crosses a directory boundary. The preview covers current inventory. Future matching sources will also send logs, so use narrow patterns on trusted hosts.
- **Watch Docker.** The current inventory becomes the baseline. Newly discovered containers appear in the instance administrators' inbox. Watching alone does not collect logs.

The scheduler checks recently connected hosts every minute and creates up to 100 routes per host per pass. It skips ignored, already assigned and ambiguous sources. Deleting a rule leaves existing routes in place. Removing an automated route ignores its source to prevent immediate reassignment. Restore it from the ignored list to make it eligible again.

[Preview a Docker rule (French UI)](docs/images/automation-fr.png)

### Managed source inventory

![Collector settings with Docker access guidance and file discovery](docs/images/collector-fr.png)

With Agent 0.13+ in central mode, open **Administration → Agents → Collector settings**. Enable **Files** and enter one path per line, for example `/var/log/*.log` or `/var/log/nginx/access.log`. Use a specific directory for each pattern. Only directories authorized by the host are available. See [file permissions and Docker mounts](https://github.com/pokertour/Logivelle-Agent#file-discovery).

Enable **Docker** to discover containers. If unavailable, check the [Docker CLI and private proxy](https://github.com/pokertour/Logivelle-Agent#docker-access). Apply the revision, check the reported matches after sync, then associate individual sources with streams. Only instance administrators can configure discovery.

#### Docker with systemd

For a native Linux installation, check that the Docker CLI is installed on the agent host. Prefer a private, restricted Docker API proxy. If you already have one, set `DOCKER_HOST` to its actual endpoint and grant access to that endpoint only.

For direct access to a **rootful Docker daemon**, verify the socket and its group first:

```bash
command -v docker
stat -c '%A %U:%G %n' /var/run/docker.sock
sudo systemctl edit logivelle-agent.service
```

Only use the following override on a trusted host where the socket belongs to the docker group. This grants the service root-equivalent Docker access. It does not add the account to the group for other sessions. Paste the block above the editor's discard marker, replacing any previous Docker endpoint:

```ini
[Service]
Environment=DOCKER_HOST=unix:///var/run/docker.sock
SupplementaryGroups=docker
```

Save the override and reload the service:

```bash
sudo systemctl daemon-reload
sudo systemctl restart logivelle-agent
sudo systemctl is-active logivelle-agent
sudo journalctl -u logivelle-agent -n 30 --no-pager
```

In **Administration → Agents → Collector settings**, enable Docker, apply the revision and wait for sync. Associate each required container with a stream. Only running containers start readers. If Docker remains unavailable, check the CLI, socket ownership and service logs. For rootless Docker use the actual user socket and its permissions. Compose installations use the private proxy override instead of this systemd configuration.

#### Browse discovered sources

![Discovered sources on a host with 122 entries](docs/images/discovery-fr.png)

Use **Available sources** or **Ignored sources** to browse unassigned inputs. Filter by type, combine search terms across names, aliases, projects and images, or jump to a page. Choose 8, 16 or 32 rows per page. Assigned sources appear below the inventory.

[View the association dialog](docs/images/catalog-fr.png)

Upgrade Logivelle first, then [install Agent 0.9.0 or later](https://github.com/pokertour/Logivelle-Agent#docker-discovery). Use the private proxy override for Docker or enable local inventory for approved inputs. Existing label-based entries remain supported. No CPU, RAM or host metrics are collected.

Open **Administration → Agents**, expand a machine, search by Compose project, name or image and choose **Associate**. Select an existing stream or create an agent-only stream with a parser and optional retention. Docker can follow stdout, stderr or both and optionally read the last 5 minutes, hour or day on first attachment. New events only is the default. Ignore and restore choices persist across syncs. A missing mapped source keeps its association. Reusing the same Compose project, service and replica number, or standalone container name, reuses the authorization.

Refresh the page after the first heartbeat. Search by machine, routed source or application and expand the matching row. Map a detected alias such as Infrastructure/redis to a destination stream. The agent polls for rules every 15 seconds. Only an instance administrator can grant routes. A heartbeat older than 90 seconds is shown as offline. The page displays a snapshot, including queued and discarded counts. A detected source only confirms discovery.

Source selection stays local. The server controls routing and pause state. Pausing holds queued logs and stops collection. Removing a route discards its pending logs when the agent syncs. Rotate a key by replacing the local secret and restarting the service. Agent keys authorize only their own routes and are independent of stream keys. Revoke the agent or remove the route to stop that access. Application ingestion pauses apply to both. Existing single-stream clients remain supported.

### Central collector settings

Upgrade Logivelle to 0.15.0 first, then upgrade the managed agent to 0.9.0 or later. Open **Administration → Agents**, expand a host and open **Collector settings**. Only instance administrators can change these settings. Save and wait for the agent to acknowledge the revision. Offline agents catch up on their next sync. The list compares the reported and desired revision. Each changed configuration increments the server version. Restore any of the previous 20 revisions as a new version. Offline reports are historical.

- Set the sync interval (10–30 seconds), batch size (1–50 events), default environment for sources without an explicit value and queue budget (10–100% of local capacity).
- Disable collection by type (Docker, journald, files or syslog). Queued events continue to drain. Reducing the budget preserves queued events but new entries may be dropped while full.
- For a new host, copy the systemd or Docker Compose command from the registration panel and enter the key at the hidden prompt. Enable inputs in Logivelle. For file patterns use Agent 0.13+ as described above. Existing sources-based installations stay in legacy mode until explicitly migrated. Only locally approved paths and permitted services are accessible. Associate discovered sources with streams separately.

Remote settings apply live and persist in the queue database without editing config.yml. Credentials, TLS, directory grants, units, permissions and listening ports stay local. Invalid changes are rejected and the last valid settings remain in effect.

[Panel screenshot](docs/images/agent-settings-fr.png) · [Local configuration](https://github.com/pokertour/Logivelle-Agent#central-collector-settings)

Managed Agent 0.10+ [resumes files, Docker streams and journald](https://github.com/pokertour/Logivelle-Agent#rotation-and-container-replacement) using local SQLite checkpoints. Keep the queue volume across upgrades. Source retention limits replay and lost HTTP acknowledgements can still cause duplicates.

### Collector diagnostics

For managed retry protection, upgrade the server to 0.20+ first and the agent to 0.12+ next. Keep the spool volume. See [delivery guarantees and restore drills](docs/maintenance.md#managed-delivery-and-recovery).

Use [Agent 0.11+](https://github.com/pokertour/Logivelle-Agent#offline-diagnostics-and-recovery) with Logivelle 0.16+. Open **Administration → Agents** for the last 100 diagnostic transitions per host, buffer usage, estimated time to full, oldest queued log and losses since the last acknowledged sync. Each assigned source retains 30 events. Project administrators and developers can inspect their own sources and request a diagnostic under **Application → Agents**.

Enable monitor alerts on your personal channels. The scheduler checks every minute. Source incidents and offline hosts are reported after five minutes. Host connectivity and queue warnings at 75% and 90% go only to instance administrators subscribed to a linked project. Critical-only subscriptions skip the 75% warning. Recovery notifications follow state changes. A disconnected host cannot send its queue measurements until the next successful sync. Keep the scheduler running.

![Agent diagnostic timeline](docs/images/agent-diagnostics-fr.png)

### Application-level agent controls

![Scoped application agents](docs/images/project-agents.png)

Open **Application → Agents** to see only associated collectors. A shared host does not expose inventory or queue counts for other applications. Data is sampled at sync time, so refresh after a heartbeat. The diagnostic request triggers a local permission and reader check. The next sync reports its result, queue size and last acknowledged delivery. The status of an offline agent is historical.

| Role | Additional controls |
| --- | --- |
| Reader | See assigned agents, connectivity, source names and versions |
| Developer | Inspect route health, request diagnostics and restart individual collectors |
| Application administrator | Restart a dedicated worker, in addition to developer controls |
| Instance administrator | Register and revoke agents, grant, pause and reroute sources, explicitly dedicate hosts and manage deployments |

Shared is the default even when only one application uses an agent. To permit a worker restart, select **Dedicated to** in Administration → Agents. All routes must belong to that application. Changing the destination moves queued and future events. An individual restart does not restart readers for other routes.

### Agent deployment policies

Upgrade each host once to [Agent 0.5.0 or later](https://github.com/pokertour/Logivelle-Agent#signed-collector-updates). On an existing systemd host download install.sh into a new private directory and run sudo sh install.sh without --prepare. Keep your configuration and queue. Rotate the agent credential after upgrading to switch from legacy bearer to signed enrollment. For Docker recreate the container with the new image and existing volume. Remove the old updates override. The agent validates GitHub Artifact Attestations offline using the bundled verifier. No signing secret or public key setup is needed. The scheduler checks GitHub hourly. Use **Check now** to refresh immediately. Only signed collector bundles can be installed remotely.

- Manual is the default. Select one or more eligible agents and confirm the batch. Offline agents pick up pending manual jobs at the next sync.
- Automatic offers a newer stable collector on the next sync after discovery.
- Scheduled offers it during the chosen weekday and UTC hour only. An offline host waits until the next window.

Confirm results in deployment history and the instance administrator inbox. A trial requires two successful control syncs within 90 seconds. Otherwise the previous collector is restored. The server marks an unacknowledged job timed out after ten minutes. Retry failed versions manually. This updates the Python worker only. Update the supervisor, operating system and container image separately.

## Operations and data access

[Logivelle Agent](https://github.com/pokertour/Logivelle-Agent) forwards new lines from files, systemd units, Docker containers, stdin and UDP syslog. Use a dedicated agent key for managed mode or a stream key for legacy clients.

Read the [operations guide](docs/maintenance.md) for portable SQLite backups, restoration, SMTP with or without TLS, release checks, dashboard preferences, account deletion, exports and scoped read tokens.

| Maintenance | Exports and API | Dashboard widgets |
| --- | --- | --- |
| [![Instance tools](docs/images/maintenance.png)](docs/images/maintenance.png) | [![Exports](docs/images/exports.png)](docs/images/exports.png) | [![Profile widgets](docs/images/widgets.png)](docs/images/widgets.png) |

## Releases

The sidebar shows the installed version and links to its [English release notes](https://github.com/pokertour/Logivelle/releases). CI-built images also display the short commit ID so you can identify changes between releases. Each Compose file pins the matching release directly. [Browse GHCR images](https://github.com/users/pokertour/packages/container/package/logivelle).

## Quick start with Docker

> [!IMPORTANT]
> **Logivelle has no default account or password.** After the containers start, [create the first administrator](#create-the-first-administrator) before signing in.

The **Linux amd64** image runs PHP 8.4 on Alpine with FrankenPHP and Laravel Octane. Install Docker with Compose v2 and OpenSSL. For a private package, sign in with `docker login ghcr.io` using a token with `read:packages`.

For a **new installation**, download the Compose file and [setup.sh](setup.sh) from the same release into an empty directory. Choose `sqlite`, `postgres` or `mariadb` and supply the public origin. This PostgreSQL example requires Docker Compose 2.23.1 or later.

```bash
base=https://raw.githubusercontent.com/pokertour/Logivelle/v0.51.2
wget "$base/setup.sh" "$base/compose.postgres.yaml"
sh setup.sh postgres https://logs.example.org
docker compose up -d --wait --wait-timeout 180
```

For SQLite download `compose.yaml` and run `sh setup.sh sqlite https://logs.example.org`. For MariaDB use `compose.mariadb.yaml` and `sh setup.sh mariadb https://logs.example.org`. A checkout already includes all three files.

The helper writes a private .env once with COMPOSE_FILE, APP_URL, APP_KEY and two independent SQL passwords when needed. It refuses to overwrite an existing .env. Keep a secure backup. Terminate TLS at your reverse proxy and preserve the Host header. Manual templates remain available for [SQLite](.env.production.example) and [SQL](.env.sql.example).

**Existing installation** — Keep your .env, Compose project name, database and volumes. Back up first. Replace only the matching Compose file, retaining any custom mounts and networks. If you use a named file, put its actual name in .env (for example `COMPOSE_FILE=compose.postgres.yaml`). Remove obsolete LOGIVELLE_IMAGE entries. Check `docker compose config --images` and run `docker compose pull app && docker compose up -d --wait`. The image now starts all app services by default. Explicit `web` starts the web process alone.

### Create the first administrator

For SQLite, PostgreSQL and MariaDB, run this once from the directory containing your Compose file, after the app is healthy.

```bash
docker compose exec -u www-data app php artisan logivelle:user --admin
```

If you manage the stack outside Compose, use the running app container name from `docker ps` in place of `logivelle-app-1` below. Run only one of these commands.

```bash
docker exec -it -u www-data logivelle-app-1 php artisan logivelle:user --admin
```

1. Enter your email address and choose a password. The terminal hides the password as you type.
2. Wait for `Compte créé.` (account created).
3. Open the URL configured in `APP_URL`, sign in with those credentials and pair an authenticator app. On a fresh installation administrators must confirm a six-digit code. Save the recovery codes offline.

The account persists in the database across restarts and upgrades. Run the [production checks](docs/maintenance.md#production-checks-and-release-rehearsal) once the scheduler has started.

### Container layout

| Compose file | Containers | Default cache and jobs |
| --- | ---: | --- |
| [compose.yaml](compose.yaml) | 1 | SQLite |
| [compose.postgres.yaml](compose.postgres.yaml) | 2 | PostgreSQL 17 |
| [compose.mariadb.yaml](compose.mariadb.yaml) | 2 | MariaDB 11.8 |

The app container runs FrankenPHP, the scheduler and a queue worker as unprivileged processes supervised by s6-overlay. A failed process restarts independently. Migrations run before startup. The [health check](http://localhost:8080/api/v1/health) is available on port 8080 on loopback. The Docker health check also verifies supervised services. The SQLite stack keeps its existing **logivelle-data** volume. [compose.standalone.yaml](compose.standalone.yaml) remains an identical compatibility alias.

A [CI smoke test](https://github.com/pokertour/Logivelle/actions/runs/50821331077) measured about 175 MiB for SQLite, 210 MiB for PostgreSQL and 288 MiB for MariaDB across all containers with Redis disabled. These are single samples after startup and basic HTTP checks. Allow extra memory for traffic, queues, archives and database growth.

**Redis is optional.** With `REDIS_ENABLED=false` (default), no Redis server starts. Set `REDIS_ENABLED=true` in .env and run `docker compose up -d --wait` to use the embedded Redis for cache and jobs. Redis uses a private Unix socket, no TCP listener and append-only storage on the queue volume. Sessions stay in SQL for session revocation. Drain outstanding jobs before changing backends. Switching the flag does not move jobs or cache entries.

### Upgrading from a split deployment

Back up the database, data and queue volumes, any external archives, and .env. Keep the existing APP_KEY, volume names and Compose project name. Stop incoming traffic and let jobs drain. Use the **old** Compose file to run `docker compose down` without `-v`. Replace the file with the new one for the same database. Remove any older LOGIVELLE_IMAGE pin. For v0.17 SQL deployments, set `REDIS_ENABLED=true` to reuse the existing queue volume. The old Redis password is no longer needed. Run `docker compose pull && docker compose up -d --wait` and check `docker compose ps`. Do not run a second scheduler or mount the same Redis data in two servers. Keep a backup before opening a Redis 7 volume with the newer bundled Redis.

**Upgrading from Apache** — Back up SQLite and any local archives, stop the old container and remove the old host cron entry. Reuse its APP_KEY and logivelle-data volume. Copy any archives stored inside the old container into /data/archives with the same relative paths and grant the new www-data user access. The internal HTTP port is now 8000.

### PostgreSQL or MariaDB with optional Redis

For a **new installation**, choose one self-contained file. [PostgreSQL 17](compose.postgres.yaml) and [MariaDB 11.8](compose.mariadb.yaml) each run the app and one private database service. Use Docker Compose v2.23.1 or later. Each stack has its own persistent volumes and Compose project name. The default HTTP port is 8080 on loopback. The database has no published port.

Use the [quick start](#quick-start-with-docker) to generate credentials. To diagnose an older image, run `docker compose config --images` and `docker compose run --rm --no-deps --entrypoint php app -m`. PostgreSQL requires pdo_pgsql and MariaDB requires pdo_mysql.

Database credentials are initialized on first boot. Editing .env alone does not rotate existing SQL passwords.

**Switching files does not copy an existing SQLite installation.** Back up the SQL database using pg_dump or mariadb-dump, the data volume (OAuth keys and local archives), any external archives, the queue volume and .env. Stop writers for a consistent backup. Test restores separately. Never use `down -v` on a live deployment. The built-in SQLite snapshot is specific to SQLite.

### First application

From the overview, create an application and choose **Add stream**. Application administrators can set the source, authentication, text parser and retention together. Leave retention blank to inherit the application policy. **Create and integrate** opens the sender guide. Choose **Create key** for direct senders and copy it immediately. For managed agents, ask an instance administrator to associate the source. Return to **Streams and settings → Edit** to change the policy.

Existing streams keep their previous permissions. Selecting **Managed agents only** revokes any direct key. Detach all agent routes before switching to **API only**. Native JSON events skip text parsing.

![Stream editor](docs/images/stream-editor.png)

![First application setup](docs/images/setup.png)

## Send your first event

Use [Intelligence](docs/intelligence.md#investigate-a-change) to compare event fields, investigate possible regressions and share up to ten pinned events. The [Laravel SDK](https://github.com/pokertour/Logivelle-Laravel) supports deferred or queued delivery, per-stream HTTP batches, opt-in SQL and job diagnostics, request IDs and deployment markers.

For Laravel 13, run `composer require logivelle/laravel`. For standalone PHP 8.2+, run `composer require logivelle/php`. The [Laravel package](https://packagist.org/packages/logivelle/laravel) includes the [PHP client](https://packagist.org/packages/logivelle/php). Follow the [stream setup guide](integrations/README.md#composer-packages) and disable duplicate forwarding.

Open **Streams and settings → Integrations** beside the default stream. Use as many custom streams as needed. The example names are optional. [Add a billing stream](integrations/README.md#add-another-destination) or select additional destinations to generate a [multi-stream configuration](integrations/README.md#route-to-several-streams), a secret-free coding prompt and per-stream tests. Choose [Laravel, PHP, Node.js, Python or cURL](integrations/README.md) to copy the setup and verify delivery. [Preview the integration screen](docs/images/integrations.png).

Run the following from the Docker host. Keep ingestion keys on trusted servers. Each key selects one stream and its parent application. Rotating or revoking a key immediately invalidates the old value.

```bash
read -rsp 'Stream key: ' LOGIVELLE_KEY
curl -i http://localhost:8080/api/v1/events \
  -H "Authorization: Bearer $LOGIVELLE_KEY" \
  -H 'Content-Type: application/json' \
  -d '{
    "message": "Payment declined",
    "level": "error",
    "environment": "production",
    "release": "1.0.0",
    "tags": {"service": "checkout"},
    "context": {"order": 42},
    "exception": {
      "class": "PaymentException",
      "file": "Payment.php",
      "line": 82,
      "trace": ["Checkout::pay"]
    }
  }'
unset LOGIVELLE_KEY
```

Expect HTTP 201 and `{"accepted":1}`. Open **Logs** to see individual events or **Incidents** to investigate recurring problems. The dashboard refreshes every 30 seconds. Select an event to open the inspector without leaving the results. Use the up and down buttons to move through visible logs and Escape to close. **Raw** shows the retained, masked source or the stored native JSON when no parser ran. See [retention details](docs/pipeline.md#raw-inspection).

Under **Parsing & storage**, select a stream and expand **Native JSON rules** to map searchable fields, mask values and set severity conditions. [See the settings](docs/images/native.png).

![Log inspector and masked source](docs/images/inspector.png)

### API reference

| Method | Path | Payload | Success |
| --- | --- | --- | --- |
| GET | `/api/v1/health` | Public liveness check | 200 |
| POST | `/api/v1/events` | One JSON event | 201 |
| POST | `/api/v1/events/batch` | `{"events":[...]}` with 1–50 events in one transaction | 201 |
| POST | `/api/v1/heartbeat` | Empty body, records the latest stream signal | 204 |
| POST | `/api/v1/checkins` | Named job result (ok or failed) | 204 |
| POST | `/api/v1/deployments` | Release and environment | 201 |

All writes require a Bearer token. An event must contain a message of up to 4,000 characters and a level chosen from `debug`, `info`, `notice`, `warning`, `error`, `critical`, `alert` or `emergency`. Other fields in the example are optional. The default environment is `production`. Logivelle records receipt time in UTC and counts retries as new occurrences.

Requests are limited to 512 KiB and 300 writes per IP per minute. Each application starts with a configurable quota of 1,000 events per minute. Rejected attempts may consume quota. Handle 401 (invalid key), 413 (too large), 415 (content type), 422 (validation) and 429 (rate limit). Honor the Retry-After header.

## Parsing and storage

Open **Streams and settings → Edit** to select a built-in or custom parser and set per-stream expiry. Use **Parsing & storage** to test custom parsers, configure native JSON rules and compare JSON and compressed volumes. Only instance administrators can register or switch destinations under **Administration → Archive storage**. [Read the operational guide](docs/pipeline.md) for examples and storage setup.

| New route | Input |
| --- | --- |
| POST /api/v1/logs | Plain text, one line per event or a multiline record |
| POST /api/v1/logs/batch | JSON object with a logs array of strings |
| POST /api/v1/logs/ndjson | One JSON record per line |

[Stream settings](docs/pipeline.md#stream-settings) · Choose **Test parser** on a stream, search retained logs, test the last 100 text events and create a parser directly on that stream. Verify the highlighted captures on multiple lines before saving.

[View the live parser and storage dashboard](docs/images/pipeline.png)

## Live Tail, monitors and releases

Open **Live Tail · Operations** in an application for saved searches, request correlation, heartbeat and cron rules, release tracking and storage projections. [Setup and API examples](docs/operations.md) · [Live Tail preview](docs/images/live-tail.png)

## Incidents and external tickets

Use **Logs** for all events and **Incidents** for grouped problems at or above the configured severity. Assign owners, comment, mute, resolve on deployment or open a GitHub issue, GitLab issue, GLPI ticket, iTop incident or webhook request. [Configuration and screenshots](docs/incidents.md)

## Understanding the dashboard

- **Overview** includes all applications you can access. Select an application to manage its groups and streams.
- The default window is the last 24 hours. Choose a rolling window (5 minutes to 90 days), today, yesterday, all time or exact UTC boundaries. Arrows step through adjacent ranges. The chart divides the range into 24 buckets. Hover or focus a bar for counts. Information includes debug, info and notice. Errors include error and higher severities.
- Filters apply to rows, occurrences, counters and the chart. **More filters** includes parsing status, HTTP code and release. **Reset filters** restores the last 24 hours. Live Tail shows up to 60 results in its chosen window.
- Groups match the stream, environment, severity, exact message, exception class, file and line. Put changing IDs in context to keep groups stable.
- **Resolve** marks a group resolved. A recurrence reopens it. **Ignore** mutes it temporarily or indefinitely.

### Access control

Open **Administration → Users** as an instance administrator. Invite a user by email. The recipient chooses their name and password using a single-use link valid for 48 hours. Reissuing an invitation invalidates the previous link. Pending invitations can be revoked.

Set APP_URL to the public origin before inviting anyone. Configure SMTP for delivery. With the default log mailer, the private link appears once in the admin panel for secure manual delivery. Avoid logging invitation URLs at the proxy.

[User directory](docs/images/users.png) · [Account access](docs/images/access.png) · [Applications](docs/images/applications.png) · [Storage administration](docs/images/storage.png) · [My profile](docs/images/profile.png)

An invitation can grant one application role on acceptance. Leave the application blank to start without access. Use **Users → Manage** to rename an account, inspect its last recorded login and 2FA status, change roles, end sessions or suspend access. Removing application membership also clears that application's subscriptions and incident assignments.

Instance administrators have access to all applications. Demoting one restores the scope of their explicit memberships. Administrators cannot suspend or demote themselves. Suspension blocks local and SSO login and personal alert delivery. Reactivation preserves memberships and requires a fresh login.

**Administration → Applications** lists stream counts, explicit members, retention and quotas. You can rename an application or pause all ingestion endpoints for its keys (HTTP 403). Existing logs remain available. Retention and monitors keep running, so missed heartbeats can still trigger alerts. Resume to accept data with the same valid keys.

| Role | Scope |
| --- | --- |
| Reader · Lecteur | View assigned applications and their logs |
| Developer · Développeur | Reader access plus stream creation and issue management |
| Application administrator · Administrateur | Developer access plus members, keys, alerts, quotas and deletion |
| Instance administrator | All applications, invitations, application creation, SSO and archive destinations |

### Permanent deletion

- In [Streams and settings](docs/images/stream-settings.png), application and instance administrators can choose **Delete stream** and [type its exact name](docs/images/delete-stream.png). This revokes the key and removes the stream’s events, archives, incidents, monitors and deployments. Other streams remain intact.
- In [Administration → Applications](docs/images/applications.png), only instance administrators can choose **Delete application** and type the application name. This removes every stream, application setting and membership. User accounts and tickets already created in external tools remain intact.

Both operations are irreversible and recorded in the security log. If archive storage is unreachable, the entry remains marked **Archive cleanup pending** with ingestion disabled. Restore the original storage connection and keep the scheduler running. The five-minute pruning job retries cleanup. To stop incoming data without deleting history, revoke a key or pause ingestion instead.

## Language and navigation

[Watch the sidebar and page transitions](docs/images/navigation.gif)

Choose **EN** or **FR** at sign-in or in the header. Select your name at the bottom of the sidebar for your profile, password, security and notification settings. A change made while signed in is saved on the account. The charcoal theme is the default. The sun and moon controls switch themes. Internal page links use Livewire Navigate. The active sidebar route has a leading rail and a striped marker, and transitions follow the operating system’s reduced motion preference.

## Security and SSO

Open **Administration → Security** to manage the instance with your authenticated admin session. [View the security center](docs/images/security-center.png).

- New production installations with no users require administrator 2FA. Existing installations retain optional enrollment until an administrator enables enforcement. Enroll at least two administrators and store recovery codes offline. Enforced accounts cannot disable a confirmed second factor while the policy is active.
- Password length applies to new accounts and password changes. A password change removes other database sessions and resets password confirmation. The idle timeout is capped by SESSION_LIFETIME (120 minutes by default). The session panel shows the latest 100 other active database sessions and lets an administrator end a session.
- The stream key lifetime applies at creation or rotation. Zero keeps keys valid until revoked. To expire older keys, rotate them and update the sending servers. Expiration uses UTC and applies to all ingestion routes including heartbeats.
- Add comma-separated structured field names such as phone or customer_id to mask incoming data across applications. Names match case-insensitively at any nesting depth. Existing archives are unchanged. Scrub free text at the source. Automatic redaction cannot guarantee removal of every secret.
- The audit panel shows the last 100 recorded events with UTC timestamps, actor IDs when available, IP addresses and action codes. The scheduler removes entries older than 90 days daily. Protect database backups and apply the same privacy policy to them.

**Upgrade notes.** Back up APP_KEY, SQLite and archives. Session encryption now defaults to enabled. Remove any explicit SESSION_ENCRYPT=false override to enable it. Users may need to sign in again. For legacy plain FTP destinations, read the [storage migration notes](docs/pipeline.md#register-a-destination) before deploying.

**Deployment controls.** Use HTTPS and set APP_URL correctly. Laravel sends anti-framing, MIME, referrer and no-store headers and a CSP restricting frames, base URLs and objects. This is a partial CSP compatible with Livewire. Configure static asset headers and TLS at the proxy. The Docker workflow audits locked dependencies and scans the runtime image with Trivy before publication. High and critical findings with available fixes block publication. Review unfixed findings in the workflow logs.

Open **My profile → Security** and confirm your local password. Keep a working local administrator account and back up APP_KEY. Provider secrets, TOTP secrets, recovery codes and personal channel settings are encrypted with that key.

**Two-factor authentication.** Select **Set up 2FA**, scan the QR code with a TOTP app and enter the six-digit code. Save the recovery codes offline. Each works once. Regenerating replaces the entire set. Once confirmed, a second factor is required for password and SSO sign-ins.

[Desktop sign-in challenge](docs/images/2fa-fr.png) · [Mobile sign-in challenge](docs/images/2fa-mobile-fr.png)

**Instance administration.** Set APP_URL to the exact public HTTPS origin before registering a provider. **Administration → SSO** shows the exact callback to register. Enter the client ID and secret in the admin section and select **Save and enable**.

| Provider | Callback path | Requirements |
| --- | --- | --- |
| GitHub OAuth App | `/sso/github/callback` | Authorization code, read:user scope |
| OpenID Connect | `/sso/oidc/callback` | HTTPS issuer URL, discovery, authorization code with S256 PKCE, RS256 ID tokens and JWKS |

In **Administration → SSO → OpenID Connect**, enter space-separated additional scopes such as `profile email groups`. Enable them for the client at your identity provider first. Logivelle always requests `openid` exactly once. Clear the field to request only `openid`. Scope changes preserve linked accounts. Requesting `groups` does not synchronize memberships or assign permissions. Manage access in **Administration → Users**.

This version supports one GitHub application and one OIDC issuer. The issuer must resolve to a public IPv4 address on port 443. Its discovery document must list authorization, token and JWKS endpoints on that same origin. PHP cURL is required. Private network issuers and split-domain discovery are unsupported.

**Linking.** Each member signs in locally and selects **Link account** in Security. Complete the provider flow, then use the provider button on the sign-in page. Logivelle matches the linked provider subject. It never grants access by matching email or creates accounts on first sign-in. Disabling a provider preserves links. Changing the issuer or client ID removes links and requires members to link again. Local passwords are still needed to manage security.

[Personal security settings](docs/images/security.png)

## Installable app and Web Push

Serve the instance over HTTPS, set APP_URL to its public HTTPS origin and keep the scheduler running. The service worker needs /sw.js at the site root. Allow the manifest, icons and worker through your reverse proxy without a login redirect. The offline screen has a retry link. Private pages, API responses and logs are never stored by the worker.

1. Open **My profile → Notifications**. Install from the browser menu or the **Install Logivelle** button when available. On iOS/iPadOS 16.4+ use **Share → Add to Home Screen** and open the installed app first.
2. Select an application, name the device, choose the severity and optionally include monitor transitions. Press **Enable or update push** and grant permission. Repeat for other applications or devices.
3. Under **My channels**, use **Send test**. Acceptance by a push service does not guarantee OS delivery. Check notification permissions and Focus settings. Use **Remove** to stop delivery for an application and device before sharing it. Signing out leaves alerts active.

The instance creates VAPID keys automatically. Preserve the database and APP_KEY across upgrades. The server needs outbound HTTPS to the browser provider (FCM, Mozilla, Apple or Windows). Up to ten devices can subscribe per user and application. The encrypted notification contains the alert type and routing information. It excludes application names, monitor names and logs. A tap opens the application or its monitors after normal authentication. Expired endpoints are removed on HTTP 404 or 410.

![Web Push preferences](docs/images/web-push.png)

## Personal notifications

Select **My profile → Notifications**. Choose an application, a minimum severity and a channel. Save it, then use **Send test**. Saving the same application and channel again replaces its configuration.

| Channel | Setup |
| --- | --- |
| Email | Configure SMTP on the instance. Mail goes to the account address. The log-only mailer cannot deliver personal email. |
| Telegram | Start the bot in the target chat. Enter its bot token and numeric chat ID. |
| ntfy.sh | Use a restricted topic, grant the token publish access and subscribe in your ntfy client. A token alone does not make a publicly readable topic private. |

The scheduler checks pending alerts every minute, processing up to 50 at a time. Each new or reopened group at or above the selected level can trigger an alert. Pending incident alerts are combined per subscription. The default five-minute cooldown can be replaced by a grouping interval. Unassigned incident escalation can advance delivery. Use Inbox → Delivery history to retry failed attempts. Membership is checked again before sending. Error alerts include the application name and link. Opt-in monitor alerts also include the monitor name and follow their own transition schedule. Do not send sensitive project names to untrusted services.

[Personal notification settings](docs/images/notifications.png)

## Install from source

Use PHP 8.3+ with Laravel extensions, zlib, FTP and PDO SQLite, Composer 2, Node.js 22.12+ and npm. The application uses Laravel 13, Livewire 4, Flux, Fortify and Tailwind CSS 4.

```bash
git clone https://github.com/pokertour/Logivelle.git
cd Logivelle
cp .env.example .env
touch database/database.sqlite
composer install --no-dev --optimize-autoloader
php artisan key:generate
npm ci
npm run build
php artisan logivelle:install
php artisan serve
```

The installer migrates the database and prompts for the first administrator. Open [localhost:8000](http://localhost:8000) and adjust the example API port accordingly. Schedule `php artisan schedule:run` every minute in the application directory. For development, run `composer install` with dev dependencies and then `php artisan test`. Tests use in-memory SQLite.

## Operations

### Working without page reloads

Administration, application agents, API keys and personal preferences refresh in place. Livewire updates the active panel after protected writes, keeping the surrounding workspace open. Authentication challenges, downloads and external sign-in still use browser navigation. Check the confirmation toast before retrying an action on a slow connection.

### Inbox and diagnostics

Expand an application in the sidebar for incidents, live events, monitors, deployments, storage and ingestion diagnostics. The **Inbox** refreshes every 30 seconds while visible. Use All or Unread, then select an application or instance agents. The bulk read action respects this source filter. Use the envelope to mark one alert as read or unread. It shows new incidents, regressions, reopenings, assignments to you and monitor state changes. Read status is personal. Losing access hides the application's notifications. Scheduled cleanup removes entries after 30 days and deleting an incident removes its entries immediately.

**Administration → Instance health** shows database latency, scheduler heartbeat, disk space, host load, memory, pending deliveries, archive failures and requests without an identified stream. Keep the scheduler and web service on a shared cache. Missing cgroup metrics appear as a dash.

**Ingestion diagnostics** counts requests by status over 24 hourly buckets including the current hour. Compression and parsing counts cover retained events. A batch counts as one request. A proxy rejection before Laravel never appears here.

Run the included Python 3 check from the sending server. The first command checks DNS, TLS and the public JSON response. The second prompts for a stream key unless LOGIVELLE_KEY is set, then submits one real info event. Search for the returned request ID to verify receipt.

    export LOGIVELLE_URL=https://logs.example.org
    python3 integrations/diagnose.py
    python3 integrations/diagnose.py --send

The check refuses redirects and requires HTTPS except on loopback. A login page or unexpected 401 can indicate a reverse proxy access policy. Check the proxy logs before rotating keys.


**Deployment.** Set APP_URL to the external URL, keep APP_DEBUG=false, configure HTTPS and secure cookies, and only expose the public directory. Set a 512 KiB request body limit at the proxy. For source installations, grant PHP write access to storage, bootstrap/cache and the SQLite file and directory. Back up the database and APP_KEY securely. The Docker volume stores SQLite under /data.

**Data handling.** Remove credentials and personal information before sending events. Built-in masking covers selected sensitive keys and some bearer tokens. Free text and stack traces can still contain secrets.

**Retention.** The default is 30 days, adjustable per application from 1 to 3,650 days. Every five minutes the scheduler deletes expired records in batches of 500 and removes empty groups. Run `php artisan logivelle:prune` to apply the policy immediately. Shortening retention can permanently delete history at the next run. The manual purge clears the entire selected application history immediately.

**Application-wide email.** Set MAIL_MAILER=smtp and configure MAIL_* values, then enter an alert recipient for each application. The default mailer logs locally. New or reopened incidents at the configured threshold trigger at most one email per application every five minutes. Other alerts in that window are suppressed. Delivery is synchronous after storage and has no automatic retry.

**Updates.** Back up first. Run `docker compose pull && docker compose up -d --wait` using the same volume and environment file. Avoid `docker compose down -v`, which deletes the data volume. Inspect the deployment with `docker compose logs --tail=100`. For source installs, reinstall locked dependencies, rebuild assets, run `php artisan migrate --force` and clear caches with `php artisan optimize:clear`.

**Publishing.** The [GitHub Actions workflow](.github/workflows/docker.yml) builds the image and checks Compose startup, the scheduled compactor, health and language isolation between sessions. Pull requests only build and test. Pushes to main publish `latest` and `sha-<full commit SHA>`. For a release, update `VERSION` to X.Y.Z, add English highlights in `docs/releases/vX.Y.Z.md` and push the matching `vX.Y.Z` tag. After publishing the versioned image, a separate job creates the GitHub release with linked commits since the previous tag, the GHCR package and the exact pull command.

**Current scope.** SQLite is the default database. PostgreSQL and MariaDB are available through alternative Compose files. Large event histories can make grouping and search expensive. Benchmark your workload before sizing the host. SDKs, missed-heartbeat alerting and Sentry protocol compatibility are future work.

## License

The original code and documentation are available under the [MIT License](LICENSE). Keep the copyright and permission notice with copies or substantial portions of the software. Third-party components retain their own licenses. In particular, livewire/flux declares a proprietary license. Review its terms when distributing builds. See the [Logivelle name and logo policy](https://github.com/pokertour/Logivelle/blob/main/TRADEMARKS.md).

## Manage application access

Instance administrators can open **Administration → Users** and select several applications when inviting someone. One role applies to the whole selection. Leave the selection empty for an account without application access. A new invitation for the same address replaces the previous link and selection. Invitations expire after 48 hours.

Under **Access groups**, choose **New group** or open an existing group. Search members and applications separately. To create a group, enter a group name, select existing users and choose a role for each application. For example, give Support reader access to Checkout and developer access to Helpdesk. The highest role from direct membership and all groups applies separately to each application. Application administrator rights never confer instance administrator rights. Removing a grant preserves any remaining grants. Review direct access before removing a group.

In **Streams and settings → Members**, type at least three characters of an email address. Instance administrators can find active accounts across the instance. Application administrators see suggestions for accounts in shared applications and can enter a known address in full.

![Manage access groups and invitations](docs/images/groups.png)

Invitations, email alerts, reports and SMTP checks include responsive HTML and plain text. Set APP_URL to the public origin for working links. Test delivery in **Administration → Maintenance**.
