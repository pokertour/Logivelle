"""SQLite search projection. Synthetic rows only, no files or application connection."""
import argparse
import sqlite3
import statistics
import time

parser = argparse.ArgumentParser()
parser.add_argument('--millions', type=int, choices=[1, 10, 100], default=1)
args = parser.parse_args()
db = sqlite3.connect(':memory:')
db.executescript("""
pragma page_size=8192;
pragma journal_mode=off;
pragma hard_heap_limit=6900000000;
create table events(id integer primary key, issue_id integer, level text, http_status integer, received integer);
create index events_status_window on events(level,http_status,received,issue_id);
create table seq(n integer primary key);
with recursive t(n) as (values(1) union all select n+1 from t where n<10000)
insert into seq select n from t;
""")
print('SQLite', sqlite3.sqlite_version, flush=True)
levels = "('debug','info','notice','warning','error','critical','alert','emergency')"
started = time.perf_counter()
for batch in range(1, args.millions * 100 + 1):
    db.execute("""insert into events
        select i, i%97+1, case when i%100=0 then 'error' when i%10=0 then 'warning' else 'info' end,
        case when i%100=0 then 500 when i%10=0 then 429 else 200 end, i
        from (select n+? as i from seq)""", ((batch-1)*10000,))
    if batch not in (100, 1000, 10000):
        continue
    size = batch * 10000
    print(size, 'rows', db.execute('pragma page_count').fetchone()[0]*8192,
          'bytes', round(time.perf_counter()-started, 1), 'elapsed s', flush=True)
    for name, predicate, condition in [('status','=',''), ('levels','=',' and level in '+levels), ('range','>=',''), ('range_levels','>=',' and level in '+levels)]:
        sql = 'select count(*) from events where http_status'+predicate+'500 and received>?'+condition
        params = (size-100000,)
        print(db.execute('explain query plan '+sql, params).fetchall(), flush=True)
        times = []
        for trial in range(4):
            start = time.perf_counter_ns()
            hits = db.execute(sql, params).fetchone()[0]
            times.append((time.perf_counter_ns()-start)/1e6)
            if hits != 1000:
                raise RuntimeError('Unexpected count')
        print(name, hits, 'hits', round(statistics.median(times[1:]), 3), 'ms', flush=True)
