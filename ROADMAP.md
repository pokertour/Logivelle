# Logivelle roadmap

A checked item has an implementation and a repeatable check. Open items do not have a promised release date.

## P0 · Reliability and access control

- [x] Remove activation and edition limits (0.19)
- [x] Persist collector checkpoints and retry managed batches with seven-day receipt retention (0.20, Agent 0.12)
- [x] Exercise application boundaries and SQL restore drills (0.20)
- [x] Simplify single-container SQLite and two-container SQL deployments (0.20.1)
- [ ] Exercise outages spanning upstream rotation and the receipt retention window

## P1 · Performance and operations

- [x] P1.1 · Add 100k and 1M controller benchmarks and a gzip sample (0.23)
- [x] P1.2 · Batch inserts and index severity, HTTP status and reception time (0.23)
- [x] P1.3 · Replay concurrent reconnects with 50 simulated agents and verify deduplication (0.23)
- [x] P1.4 · Guide administrators through backups and isolated restore tests for each Compose engine (0.23)
- [x] P1.5 · Schedule bounded archive verification and expose failures (0.23)
- [x] P1.6 · Notify administrators on new loss and delayed delivery alongside buffer alerts (0.23)
- [x] P1.7 · Measure Octane container memory across worker recycling in CI (0.23)
- [x] P1.8 · Test SQLite schema upgrades from 0.19.0, 0.20.0 and 0.22.0 (0.23)
- [ ] Compare sustained signed ingestion and search under concurrent writes on production-like PostgreSQL, MariaDB and SQLite storage
- [ ] Extend upgrades to full historical containers and non-SQLite engines

## P2 · Everyday workflows

- [x] P2.1 · Field and value suggestions, session history, personal favorites and saved links with live access checks (0.24)
- [x] P2.2 · Application templates, pinned filters and widget drill-down (0.24)
- [x] P2.3 · Collector templates, bulk configuration, source matching rules and Docker discovery alerts (0.25)
- [x] P2.4 · Dashboard, accessibility, mobile and localization review (0.26)

## P3 · Product extensions

- [x] P3.0 · Local GeoIP enrichment, maps, country alerts and read-only MCP tools (0.27)
- [x] P3.1 · Compact mobile dashboards, time and filter sheets (0.28)
- [x] P3.2 · Local log insights, anomaly notices and scoped request correlation (0.29)
- [x] P3.3 · Visual conditions, dynamic thresholds, escalation and maintenance (0.30)
- [x] P3.4 · Dashboard sizing, comparison windows and favorite rotation (0.31)
- [x] P3.5 · SQLite search scaling, batched archive writes and gzip/Zstandard comparison (0.32)
- [x] P3.5.1 · Zstandard archives and optional verified conversion in both directions (0.32.2)
- [x] P3.6 · Security timeline, login signals and watchlists (0.33.0)
- [x] P3.7 · Optional privacy profiles, field exclusions, pseudonyms and protected MCP access (0.33.0)

- [x] P4.0 · Cross-application request, trace, account, IP and optional time correlation (0.35.0)
- [x] P4.1 · On-demand anomaly detection with evidence and priorities (0.35.0)
- [x] P4.2 · Scheduled reports (P8, 0.39.0)
- [ ] Additional read-only MCP analysis tools and parser templates
- [x] Agent update maintenance windows (0.36.0)
- [x] P5 · HTTP range benchmarks, OTLP HTTP JSON logs, stream settings transfer, SQLite recovery and managed agent retry coordination (0.34.0 and agent 0.14.0)
- [x] P9 · Managed waves, source diagnostics, templates, revision attribution and buffer history (0.36.0), standalone Windows event forwarding (Agent 0.15.0)
- [ ] Windows managed enrollment and remote updates
- [x] P7 · Quick search, pins, sign-in dashboard, compact navigation and adaptive Live Tail (0.36.0)
- [x] P10 · Follow-up login signals, local reputation export and filtered MCP timeline (0.37.0)
- [x] P11 · Identity window indexes, three-engine benchmark, optional slow query warnings and archive compaction improvements (0.37.0)
- [ ] Evaluate partitioning on installations with measured retention bottlenecks
- [x] P6 · Incident grouping, unassigned escalation, maintenance calendar, silent streams, rule preview, personal quiet hours and delivery history (0.38.0)
- [x] P8 · Scheduled activity reports, PDF and HTML exports, personal delivery and read-only MCP aggregates (0.39.0)
- [x] P12 · Production checks, browser regression coverage and guided recovery cleanup (0.40.0)
- [ ] Validate an upgrade and rollback on a representative pilot before 1.0.

## Priority 1 · 0.41

- [x] P13 · Central admin route guard and live OAuth permission checks
- [x] P14 · Search measurements at 100k, 1M and 10M events, 100k controller ingestion run
- [x] P15 · SQLite capacity and retry regression, SQL interruption and restart drill in CI
- [x] P16 · Migration and copy rollback checks across 18 SQLite schema versions
- [x] P17 · Responsive EN/FR browser journeys, PWA offline fallback and keyboard checks
- [x] P18 · [Operator checklist](docs/release-readiness.md), troubleshooting and health screenshots
- [ ] Pilot on production-like storage, concurrent HTTP load, physical mobile devices and independent security review
- [x] P26 · Ordered server-side stream routing, preview, copying, version history and per-rule counts (0.42.0)

- [x] P27, P28, P30, P33 · Local routing suggestions, noise filters, historical simulation and event context (0.43.1)

## P19 · Search assistance

- [x] Complete a term at the cursor with scoped, frequency-ranked values and support numeric comparisons.

## P20 · Dashboard editing

- [x] Name and duplicate widgets, choose ranking limits, reorder and resize cards, and save layouts for application members.

## Application intelligence (0.45.0)

- [x] P21 · Compare seven daily windows and identify new and recurring errors.
- [x] P22 · Follow correlation IDs, isolate ID matches and locate the first visible linked error.
- [x] P23 · Detect bursts of distinct denied or missing HTTP paths by origin and environment.

## P31 · Visual workspace (0.46.0)

- [x] Shared appearance controls, dashboard trends and activity calendar, log grouping and JSON inspection.
- [x] Compact navigation, application pins and icons, recent global searches, expanded map and incident timeline.
- [x] Per-application Pulse and optional read-only MCP aggregates.

## P35 and P36 · Agent setup and storage (0.47)

- [x] Suggest application and parser, verify local inputs and flag overlapping aliases before association.
- [x] Rehearse SQLite index queries at 1, 10 and 100 million synthetic rows, consolidate dashboard aggregates, add local disk projections and scoped archive search.
- [ ] Verify sustainable ingestion on a full 512 MiB installation and measure PostgreSQL and MariaDB at production scale.

## P32 and P39 · Investigation and Laravel (0.48)

- [x] Local error groups, release comparison, incident links, indexed field differences and shareable URL folders.
- [x] Opt-in encrypted Laravel jobs, HTTP batches, SQL and failure diagnostics, request IDs and Git deployment markers.
