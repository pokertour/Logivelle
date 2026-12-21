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
