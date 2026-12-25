<?php

namespace App\Livewire;

use App\LogParser;
use App\NativeRules;
use App\Security;
use App\Snapshot;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

final class Portability extends Component
{
    public int $stream = 0;

    public string $document = '';

    public string $restored = '';

    private function check(): void
    {
        abort_unless(auth()->user()?->admin, 403);
    }

    private function streams()
    {
        $this->check();

        return DB::table('streams as s')->join('projects as p', 'p.id', 's.project_id')
            ->where('s.deleting', false)->where('p.deleting', false)
            ->select(['s.id', 's.name', 'p.name as project', 's.preset', 's.parser_id', 's.geo_path', 's.retention_hours']);
    }

    private function selected()
    {
        $row = $this->streams()->where('s.id', $this->stream)->first() ?? abort(404);
        if ($row->parser_id) {
            throw ValidationException::withMessages(['stream' => __('Use the parser library for custom parsers.')]);
        }

        return $row;
    }

    private function settings($row): array
    {
        return ['format' => 'logivelle.stream.v1', 'preset' => $row->preset, 'geo_path' => $row->geo_path, 'retention_hours' => $row->retention_hours];
    }

    public function exportSettings(): void
    {
        $this->document = json_encode($this->settings($this->selected()), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $this->resetErrorBag();
    }

    private function parse(): ?array
    {
        $data = json_decode(substr($this->document, 0, 4097), true, 5);
        if (strlen($this->document) > 4096 || ! is_array($data) || count($data) !== 4) {
            return null;
        }
        $validator = validator($data, [
            'format' => 'required|in:logivelle.stream.v1',
            'preset' => ['present', 'nullable', 'string', 'min:1', Rule::in(LogParser::formats())],
            'geo_path' => ['present', 'nullable', 'string', 'max:100', NativeRules::PATH, 'not_regex:/^context\._/'],
            'retention_hours' => 'present|nullable|integer|between:1,87600',
        ]);
        if (array_filter($data, fn ($v) => is_string($v) && trim($v) === '') || $validator->fails() || $data['preset'] === '' || $data['geo_path'] === '' || ($data['retention_hours'] !== null && ! is_int($data['retention_hours']))) {
            return null;
        }
        unset($data['format']);

        return $data;
    }

    public function applySettings(): void
    {
        $this->resetErrorBag();
        $row = $this->selected();
        $settings = $this->parse();
        if (! $settings) {
            throw ValidationException::withMessages(['document' => __('Invalid configuration.')]);
        }
        DB::transaction(function () use ($row, $settings) {
            DB::table('streams')->where('id', $row->id)->whereNull('parser_id')->where('deleting', false)->update($settings);
            Security::record('stream.imported', 'stream:'.$row->id);
        });
        $this->dispatch('toast', message: __('Saved'));
    }

    private function directory(): string
    {
        $this->check();
        abort_unless(DB::getDriverName() === 'sqlite', 403);

        return config('instance.snapshots');
    }

    public function backup(): void
    {
        $this->snapshot(null);
    }

    public function restore(string $name): void
    {
        $this->snapshot($name);
    }

    private function snapshot(?string $name): void
    {
        $dir = $this->directory();
        File::ensureDirectoryExists($dir, 0700);
        $lock = Cache::lock('portable-snapshot', 3600);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['snapshot' => __('Backup already running.')]);
        }
        try {
            $id = now()->format('Ymd-His').'-'.bin2hex(random_bytes(6));
            $key = app('encrypter')->getKey();
            if ($name === null) {
                $file = "$dir/$id.sqlite";
                Snapshot::create($file);
                $mac = hash_hmac_file('sha256', $file, $key);
                if (! $mac || file_put_contents($file.'.mac', $mac, LOCK_EX) !== 64) {
                    throw new \RuntimeException;
                }
                Security::record('backup.created', $id);
            } else {
                abort_unless(preg_match('/^\d{8}-\d{6}-[a-f0-9]{12}\.sqlite$/D', $name), 422);
                $file = "$dir/$name";
                if (! is_file($file) || ! is_file($file.'.mac') || is_link($file) || ! hash_equals((string) file_get_contents($file.'.mac'), hash_hmac_file('sha256', $file, $key))) {
                    throw new \RuntimeException;
                }
                $target = "$dir/restored-$id.sqlite";
                Snapshot::create($target, $file);
                Security::record('backup.restored', $name);
                $this->restored = $target;
            }
            $this->resetErrorBag();
            $this->dispatch('toast', message: __('Saved'));
        } catch (\Throwable $error) {
            report($error);
            $this->addError('snapshot', __('Snapshot failed. Check disk space, integrity, release and APP_KEY.'));
        } finally {
            $lock->release();
        }
    }

    public function render()
    {
        $this->check();
        $streams = $this->streams()->orderBy('p.name')->orderBy('s.name')->get();
        $current = $streams->firstWhere('id', $this->stream);
        $incoming = $this->parse();
        $directory = DB::getDriverName() === 'sqlite' ? $this->directory() : null;
        $files = $directory ? array_reverse(array_filter(glob($directory.'/[0-9]*.sqlite.mac') ?: [],
            fn ($path) => preg_match('/^\d{8}-\d{6}-[a-f0-9]{12}\.sqlite\.mac$/D', basename($path)))) : [];

        return view('livewire.portability', compact('streams', 'incoming', 'current', 'directory', 'files'));
    }
}
