<?php
// Synthetic identity index comparison. All tables are local to the connection.
$driver = getenv('BENCH_DRIVER') ?: 'sqlite';
$db = new PDO(match ($driver) {
    'sqlite' => 'sqlite::memory:',
    'pgsql' => 'pgsql:host='.getenv('DB_HOST').';port='.getenv('DB_PORT').';dbname='.getenv('DB_DATABASE'),
    'mariadb' => 'mysql:unix_socket='.getenv('DB_SOCKET').';dbname='.getenv('DB_DATABASE'),
}, getenv('DB_USERNAME') ?: null, getenv('DB_PASSWORD') ?: null);
echo $driver."\n";
if ($driver === 'sqlite') {
    $db->exec('PRAGMA temp_store=MEMORY');
}
$db->exec('CREATE TEMPORARY TABLE sample_identity (id bigint primary key, field_ip varchar(255), field_user varchar(255), received bigint)');
$db->exec('CREATE TEMPORARY TABLE digit (n integer)');
$db->exec('INSERT INTO digit VALUES (0),(1),(2),(3),(4),(5),(6),(7),(8),(9)');
$seq = 'SELECT a.n+b.n*10+c.n*100+d.n*1000+e.n*10000+f.n*100000+g.n*1000000 AS i FROM digit a CROSS JOIN digit b CROSS JOIN digit c CROSS JOIN digit d CROSS JOIN digit e CROSS JOIN digit f CROSS JOIN digit g WHERE g.n<2';
$cast = $driver === 'mariadb' ? 'char' : 'text';
$db->exec("INSERT INTO sample_identity SELECT i,cast(i%100 as $cast),cast(i%200 as $cast),i FROM ($seq) ids");
foreach (['single','compound'] as $mode) {
    foreach (['field_ip','field_user'] as $field) {
        $suffix = '';
        if ($mode === 'compound') {
            $db->exec("DROP INDEX old_$field".($driver === 'mariadb' ? ' ON sample_identity' : ''));
            $suffix = ',received,id';
        }
        $db->exec("CREATE INDEX old_$field ON sample_identity ($field$suffix)");
        if ($driver !== 'mariadb') {
            $db->exec('ANALYZE sample_identity');
        }
        $times = [];
        for ($i=0; $i<6; $i++) {
            $start = hrtime(true);
            $ids = $db->query("SELECT id FROM sample_identity WHERE $field='1' AND received BETWEEN 1000000 AND 1800000 ORDER BY received DESC,id DESC LIMIT 2001")->fetchAll(PDO::FETCH_COLUMN);
            $elapsed = (hrtime(true)-$start)/1e6;
            if (array_map('intval',$ids) !== array_slice(range($field==='field_ip'?1799901:1799801,1000001,$field==='field_ip'?-100:-200),0,2001)) {
                throw new RuntimeException('Unexpected result');
            }
            if ($i) $times[] = $elapsed;
        }
        sort($times);
        printf("%s %s %.3f ms\n",$mode,$field,$times[2]);
    }
}
