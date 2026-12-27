# Performance and recovery measurements

These are synthetic observations, not production capacity limits. Use a disposable checkout with PHP 8.4, PDO SQLite and Composer dependencies. Run from the repository root with a local testing key and no cached configuration.

## Controller ingestion

    export APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array QUEUE_CONNECTION=sync
    php -d memory_limit=512M benchmarks/ingest.php 1000000
    php benchmarks/ingest.php 10000 --compact

The first command reports both checkpoints. It uses authenticated direct JSON batches of 50, 100 recurring messages, 10% warnings and a numeric context field. Each response and row count is checked. It includes request construction, validation and database work. It excludes HTTP middleware, TLS, disk persistence, managed signatures and scheduled compression. The two runs overlapped on a shared two-CPU Linux environment with PHP 8.4.28. Treat throughput differences as directional.

| Checkpoint | Version | Events/s | SQLite pages (MiB) | Peak process RSS (MiB) |
| --- | --- | ---: | ---: | ---: |
| 100,000 | 0.22 | 869 | 36.4 | 104.6 |
| 100,000 | 0.23 | 994 | 40.4 | 110.9 |
| 1,000,000 | 0.22 | 941 | 361.3 | 522.2 |
| 1,000,000 | 0.23 | 1,204 | 401.9 | 584.8 |

RSS includes the entire in-memory database. It cannot predict the memory usage of a disk-backed Octane worker. In a separate 10,000-event run, 880,900 JSON bytes became 61,748 gzip bytes (93% reduction). This intentionally repetitive sample excludes SQL indexes and metadata.

## Query comparison

    php benchmarks/search.php

Use the same exports as above. This fixture inserts one million rows directly over 30 days, runs ANALYZE, measures counts, removes the composite index from the disposable database and repeats. Each result is checked. Times are medians of three executions after one warm-up. No rendering, pagination or concurrent writes are involved.

| Filter | Matches | Without index | With index |
| --- | ---: | ---: | ---: |
| level:warning AND status:429 | 100,000 | 255.4 ms | 11.9 ms |
| level:warning AND context.duration_ms>950 | 4,000 | 391.8 ms | 384.6 ms |
| context.duration_ms>950 | 49,000 | 1,698.6 ms | 1,640.2 ms |
| message~checkout | 1,000,000 | 560.1 ms | 518.8 ms |

The index helps selective severity and HTTP filters. Arbitrary JSON comparisons and substring searches still scan candidates. Limit time ranges and application scope before searching large datasets. Choose PostgreSQL when measured write contention or latency warrants it. This experiment establishes no universal migration threshold.

## Concurrent retries and memory

    python3 benchmarks/reconnect.py

The Linux harness creates a temporary SQLite database and a loopback PHP development server. Fifty simulated clients synchronize, submit distinct 50-line batches, then resend each with its original delivery ID. Legacy bearer fixtures isolate the delivery path from enrollment and signature costs. The original run hit SQLite lock errors. Immediate write transactions on PHP 8.4 and a bounded busy timeout allowed all 2,500 distinct events to persist.

The [Octane CI run](https://github.com/pokertour/Logivelle/actions/runs/50852019425) repeated the workload in the default Compose deployment. It checked 50 receipts and 2,500 distinct issues and events. Client completion times including sync and replay were 2.01 s median, 2.09 s p95 and 2.10 s maximum. Across the next 1,200 health requests the container cgroup sampled 180.6–192.0 MiB. CI flags sustained growth above 64 MiB after warm-up. This short recycling check does not cover long-term mixed traffic or upstream rotation.

## 0.32 · Exact HTTP status and archived storage

The following measurements use synthetic input in a shared Linux environment (two CPU quota, 8 GiB memory). Wall-clock timings vary with concurrent work. Counts use one warm-up and the median of three measured runs. No customer data or network requests are involved.

### SQLite scale experiment

    python3 benchmarks/scale.py --millions 100

Use 1 or 10 for smaller machines. The 100 million run needs several GiB of free RAM. Each checkpoint grows the same in-memory SQLite table. It contains an integer time key, issue ID, level, HTTP status, primary key and the existing status index shape. This projection omits payloads, other indexes and application joins. It is not a storage forecast or a UI benchmark.

The query counts HTTP 500 in the last 100,000 time keys. Both variants must return exactly 1,000 matches at every checkpoint. The baseline uses only status and time. Specifying all eight supported levels lets SQLite seek the leading column of the composite index. The test deliberately runs without ANALYZE. Statistics may allow SQLite to select a different plan on other installations.

| Rows | SQLite pages in bytes | Baseline scan | Covering index |
| ---: | ---: | ---: | ---: |
| 1,000,000 | 47,800,320 | 52.914 ms | 0.042 ms |
| 10,000,000 | 473,505,792 | 451.235 ms | 0.029 ms |
| 100,000,000 | 4,962,222,080 | 4,254.843 ms | 0.031 ms |

SQLite 3.53.1 reported a full scan for the baseline and a covering index search for the optimized form. The number of entries visited through the index stays small because the time window stays fixed.

### Full Laravel schema

With the testing exports above, run `php -d memory_limit=1024M benchmarks/search.php`. The first four lines compare the original HTTP predicate and the explorer expression on one million events, with the application and stream joins, before ANALYZE. The two counts must agree. These timings were collected separately after the scale experiment finished.

| HTTP 429 window | Matches | Baseline | Explorer |
| --- | ---: | ---: | ---: |
| 24 hours | 3,334 | 8.10 ms | 0.49 ms |
| 30 days | 100,000 | 234.40 ms | 20.30 ms |

The optimization targets exact HTTP status searches on SQLite. Free text and numeric JSON comparisons still scan candidates. PostgreSQL and MariaDB do not get the extra level condition.

### Archive codec comparison

    python3 benchmarks/codecs.py --blocks 2000

Python 3.9+ and system libzstd are only needed for this experiment. Each synthetic block uses 500 JSON payload strings keyed by event ID, mirroring archive serialization. The generator mixes four event types with variable identifiers, durations, users and IPs. Each codec receives identical bytes and every result is decoded and compared byte for byte. Timings include library wrapper costs and exclude data generation, storage and SQL. The run covered 1,000,000 events (237,298,414 uncompressed bytes) with zlib 1.3.2 and Zstandard 1.5.7.

| Codec | Bytes | Encode total | Decode total |
| --- | ---: | ---: | ---: |
| gzip 6 | 37,040,659 | 12.19 s | 2.43 s |
| Zstandard 3 | 33,887,272 | 2.88 s | 0.96 s |
| Zstandard 6 | 35,391,697 | 9.00 s | 0.88 s |

Zstandard 3 used 8.5% fewer bytes than gzip 6 on this fixture. Level 6 was larger than level 3 here. Results depend on the corpus. Starting with 0.32.2, the Docker image defaults to Zstandard 3. The benchmark excludes CLI startup and verification overhead. See [archive compression](pipeline.md#archive-compression).

The existing scheduler compacts pending events every five minutes. The payload-clearing step now uses one guarded update per block instead of one per event. Byte counts are measured before clearing the text. If any row was already compacted or removed, the transaction rolls back. Indexed fields and issue summaries remain searchable without unpacking raw blocks.

## P5 · Selective HTTP ranges

Run `python3 benchmarks/scale.py --millions 100` on a disposable machine with 7 GiB of free RAM. SQLite 3.53.1, two shared CPUs, in-memory projection as described above. Each run checked 1,000 matches for HTTP status at least 500 among the last 100,000 time keys. Values are median milliseconds after one warm-up.

| Rows | Table scan | Existing index with explicit severity set |
|---:|---:|---:|
| 1,000,000 | 32.064 | 0.453 |
| 10,000,000 | 340.804 | 3.609 |
| 100,000,000 | 3,620.958 | 41.535 |

The SQLite explorer supplies the eight valid severity values for upper-tail status comparisons starting at 499. This lets SQLite seek the level and status columns. The time bound still requires checking indexed candidates. The gain depends on error frequency. No additional index or storage is required. These measurements exclude real payloads, joins, network, ingestion and rendering.

## Identity windows

Version 0.37 replaces the single-column IP and account indexes with indexes on the identity, receipt time and event ID. SQLite and PostgreSQL omit null identities. MariaDB indexes all rows. Plan free disk space and a maintenance window for the migration. Index creation can block writes. Each new index is built before removing its predecessor. Back up the database first.

Run `php benchmarks/identity.php` with PDO SQLite, or set `BENCH_DRIVER=pgsql` or `BENCH_DRIVER=mariadb` and export DB_DATABASE, DB_USERNAME and DB_PASSWORD plus DB_HOST and DB_PORT for PostgreSQL or DB_SOCKET for MariaDB. Use a disposable database with permission to create temporary tables. The benchmark inserts two million rows into a temporary table with 100 IP and 200 account keys. It checks every returned ID, selecting the newest 2,001 matches within an 800,001-unit window. Median of five measured runs after warm-up, in milliseconds.

| Database | IP before | IP after | Account before | Account after |
|---|---:|---:|---:|---:|
| SQLite in memory | 5.014 | 0.334 | 3.225 | 0.528 |
| PostgreSQL 17.12 | 6.592 | 1.250 | 3.558 | 1.191 |
| MariaDB 11.8.9 | 37.484 | 1.079 | 78.560 | 1.588 |

These shared-host runs used memory-backed storage and synthetic numeric times. Compare within each row. The timings exclude joins, full payloads, rendering, concurrent ingestion and archive I/O. They cannot predict dashboard latency. Automatic partitioning remains disabled. The benchmark does not establish a safe partition threshold for mixed per-stream retention or justify changing foreign keys.

Set `LOGIVELLE_SLOW_QUERY_MS=250` to log individual slow Laravel database queries. Restart long-running processes after changing it. The default 0 disables monitoring. The warning records driver, milliseconds and a short hash of the SQL template. It omits SQL text and bound values. Aggregate by fingerprint in your log destination. Avoid feeding these warnings recursively into the same instance.

Archive compaction skips project lookups for idle streams and avoids rewriting existing issue summaries. Existing five-minute expiry buckets, codecs and retention settings remain unchanged.

## 0.41 search rehearsal

Run in a disposable checkout with sufficient RAM for the SQLite database and indexes. This command uses the application migrations and explorer query builder.

    APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array QUEUE_CONNECTION=sync php benchmarks/readiness.php

| Retained events | SQLite pages (MiB) | Level + HTTP status | Message substring |
| ---: | ---: | ---: | ---: |
| 100,000 | 24.7 | 1.62 ms | 34.54 ms |
| 1,000,000 | 241.4 | 17.64 ms | 364.53 ms |
| 10,000,000 | 2450.3 | 140.59 ms | 3478.01 ms |

One synthetic issue, short messages and empty payloads. Direct bulk SQL seeding bypasses ingestion. Each count is checked four times. The table shows the median of the final three warm runs. The indexed expression matches 10% of rows and the substring matches all rows. Latency includes the count query only. Narrow the time window and add indexed filters before broad text searches. Measure disk persistence, concurrent users, archive work and network overhead separately on representative hardware.

A separate controller ingestion run with `php -d memory_limit=512M benchmarks/ingest.php 100000` accepted 100,000 events in 107.17 s (933 events/s, 38.6 MiB SQLite pages, 109.7 MiB peak RSS). Browser tests shared the host during part of the run. The million and ten-million checkpoints above measure search only.

## 0.47 measurements

Run the following on an isolated Linux test machine. Choose an available CPU for taskset.

    APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array QUEUE_CONNECTION=sync taskset -c 0 php -d memory_limit=128M benchmarks/readiness.php --small

The reduced run limits SQLite heap to 350 MB and stops at one million rows. PHP's own memory limit is separate. With the migrated schema and one CPU, one million synthetic rows occupied 241.4 MiB of SQLite pages. The process peaked at 379.5 MiB RSS. The warning plus 429 count took 21.96 ms and the full message substring count took 671.66 ms. This excludes the HTTP server, background jobs and concurrent ingestion. It does not certify a 512 MiB deployment.

For the larger index experiment use a machine with at least 8 GiB of RAM.

    python3 benchmarks/scale.py --millions 100

SQLite 3.53.1 in memory, five columns, integer times, one composite index. The last 100,000 rows contained 1,000 matches at each checkpoint. Times are medians after a warm-up. The indexed form supplies the full list of levels to use the leading index column.

| Rows | Table and index bytes | HTTP 500 scan | HTTP 500 indexed | HTTP ≥500 indexed |
| ---: | ---: | ---: | ---: | ---: |
| 1,000,000 | 47,800,320 | 66.916 ms | 0.034 ms | 0.451 ms |
| 10,000,000 | 473,505,792 | 526.441 ms | 0.035 ms | 6.829 ms |
| 100,000,000 | 4,962,222,080 | 5,501.852 ms | 0.065 ms | 94.928 ms |

These numbers do not include full payloads, network access, joins or UI rendering. Dashboard charts now share a single grouped SQL query for severity and incident trends. Volume reporting calculates seven-day input in the per-stream aggregation. Both changes use portable SQL. PostgreSQL and MariaDB timings require a separate workload.

**Administration → Instance health** estimates days to local disk exhaustion from net free-space change over the last one to seven days. The scheduler records hourly observations in cache. It needs 24 hours of history on the same host and filesystem and a decrease in free space. A flat or increasing trend shows no estimate. SQLite uses its database directory. Other installations measure the application storage directory. External archives and remote database volumes require independent monitoring.
