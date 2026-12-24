<?php

namespace App\Livewire;

use Carbon\CarbonImmutable;
use Livewire\Attributes\Locked;

trait LogWindow
{
    public const WINDOWS = ['5m' => 5, '15m' => 15, '30m' => 30, '1h' => 60, '3h' => 180, '6h' => 360, '12h' => 720, '24h' => 1440, '2d' => 2880, '7d' => 10080, '30d' => 43200, '90d' => 129600];

    #[Locked]
    public string $since = '24h';

    #[Locked]
    public ?string $startAt = null;

    #[Locked]
    public ?string $endAt = null;

    public string $parseState = '';

    public string $httpCode = '';

    public string $releaseFilter = '';

    public function period(string $range, ?string $from = null, ?string $to = null): void
    {
        if ($range === 'custom') {
            validator(compact('from', 'to'), [
                'from' => 'required|date_format:Y-m-d\TH:i:s',
                'to' => 'required|date_format:Y-m-d\TH:i:s|after:from',
            ])->validate();
        } else {
            abort_unless(isset(self::WINDOWS[$range]) || in_array($range, ['', 'today', 'yesterday'], true), 422);
            $from = $to = null;
        }
        $this->since = $range;
        $this->startAt = $from;
        $this->endAt = $to;
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    protected function windowBounds(): array
    {
        $now = CarbonImmutable::now('UTC');

        return match ($this->since) {
            'custom' => [CarbonImmutable::parse($this->startAt, 'UTC'), CarbonImmutable::parse($this->endAt, 'UTC')],
            'today' => [$now->startOfDay(), $now],
            'yesterday' => [$now->subDay()->startOfDay(), $now->subDay()->endOfDay()],
            '' => [null, $now],
            default => [$now->subMinutes(self::WINDOWS[$this->since]), $now],
        };
    }

    public function shiftPeriod(int $direction): void
    {
        abort_unless(in_array($direction, [-1, 1], true), 422);
        [$from, $to] = $this->windowBounds();
        if (! $from) {
            return;
        }
        $offset = $direction * ($to->timestamp - $from->timestamp + 1);
        $this->period('custom', $from->addSeconds($offset)->format('Y-m-d\TH:i:s'), $to->addSeconds($offset)->format('Y-m-d\TH:i:s'));
    }

    public const COLUMNS = ['ip' => 'field_ip', 'user' => 'field_user', 'category' => 'field_category', 'level' => 'level', 'environment' => 'environment', 'http_status' => 'http_status', 'request_id' => 'request_id', 'release' => 'release_name', 'parse_state' => 'parse_state'];

    #[Locked]
    public string $fieldName = '';

    #[Locked]
    public string $fieldValue = '';

    public function filterField(string $name = '', string $value = ''): void
    {
        abort_unless(($name === '' || isset(self::COLUMNS[$name])) && mb_strlen($value) <= 255, 422);
        $this->fieldName = $name;
        $this->fieldValue = $value;
        $this->detail = null;
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    public function refine(string $field,string $value,bool $exclude=false): void
    {
        $key=property_exists($this,'expression')?'expression':'search';
        try {
            $this->$key=\App\Explorer::refine($this->$key,$field,$value,$exclude);
        } catch (\InvalidArgumentException) {
            $this->dispatch('toast',type:'error',message:__('Invalid query'));
            return;
        }
        $this->detail=null;
        if (method_exists($this,'resetPage')) $this->resetPage();
    }

    private function filterWindow($query)
    {
        [$from, $to] = $this->windowBounds();
        if ($this->fieldName !== '') {
            $query->where('e.'.self::COLUMNS[$this->fieldName], $this->fieldValue);
        }
        if ($from) {
            $query->whereBetween('e.received', [$from, $to]);
        }
        if ($this->httpCode !== '') {
            \App\Explorer::statusFilter($query, $this->httpCode);
        }
        foreach (['e.parse_state' => $this->parseState, 'e.release_name' => $this->releaseFilter] as $column => $value) {
            if ($value !== '') {
                $query->where($column, $value);
            }
        }

        return $query;
    }
}
