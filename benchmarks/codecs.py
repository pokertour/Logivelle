"""Compare verified archive blocks in memory with Python zlib and system libzstd."""
import argparse
import ctypes as c
import ctypes.util
import gzip
import json
import random
import time
import zlib

parser = argparse.ArgumentParser()
parser.add_argument('--blocks', type=int, default=200)
args = parser.parse_args()
lib = c.CDLL(ctypes.util.find_library('zstd') or 'libzstd.so.1')
size = c.c_size_t
lib.ZSTD_compressBound.argtypes = [size]
lib.ZSTD_compressBound.restype = size
lib.ZSTD_isError.argtypes = [size]
lib.ZSTD_versionString.restype = c.c_char_p
for func, extra in [(lib.ZSTD_compress, [c.c_int]), (lib.ZSTD_decompress, [])]:
    func.argtypes = [c.c_void_p, size, c.c_void_p, size] + extra
    func.restype = size


def transform(func, data, capacity, *options):
    buf = c.create_string_buffer(capacity)
    written = func(buf, capacity, data, len(data), *options)
    if lib.ZSTD_isError(written):
        raise RuntimeError('Zstandard failure')
    return buf.raw[:written]


def encode(data, level):
    return transform(lib.ZSTD_compress, data, lib.ZSTD_compressBound(len(data)), level)


def pack(value):
    return json.dumps(value, separators=(',', ':'), ensure_ascii=False)


print('zlib', zlib.ZLIB_RUNTIME_VERSION, 'zstd', lib.ZSTD_versionString().decode())
rng = random.Random(31)
totals = {name: [0, 0, 0] for name in ['gzip-6', 'zstd-3', 'zstd-6']}
raw = 0
for block in range(args.blocks):
    rows = {}
    for i in range(block*500+1, block*500+501):
        rows[i] = pack(dict(message=['Payment received', 'Failed login', 'GET /api/orders', 'Timeout'][i%4],
                            level=['info', 'warning', 'info', 'error'][i%4], environment='production',
                            request_id=rng.randbytes(16).hex(), http_status=[201, 401, 200, 504][i%4],
                            context=dict(duration_ms=rng.randrange(2000), user=rng.randrange(100000),
                                         ip=f'192.0.2.{rng.randrange(1,255)}')))
    data = pack(rows).encode()
    raw += len(data)
    for name, acc in totals.items():
        start = time.perf_counter_ns()
        body = gzip.compress(data, 6, mtime=0) if name == 'gzip-6' else encode(data, int(name[-1]))
        middle = time.perf_counter_ns()
        decoded = gzip.decompress(body) if name == 'gzip-6' else transform(lib.ZSTD_decompress, body, len(data))
        end = time.perf_counter_ns()
        if decoded != data:
            raise RuntimeError('Round trip failed')
        acc[0] += len(body)
        acc[1] += middle-start
        acc[2] += end-middle
print('raw bytes', raw)
for name, (length, write, read) in totals.items():
    print(name, length, 'bytes', round(write/1e6, 1), 'ms encode', round(read/1e6, 1), 'ms decode')
