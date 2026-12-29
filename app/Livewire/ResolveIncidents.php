<?php

namespace App\Livewire;

use App\Incidents;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

trait ResolveIncidents
{
    #[Locked]
    public ?array $resolution = null;

    private function resolutionQuery(bool $filtered)
    {
        $this->edit();
        abort_unless($this->mode === 'issues' && $this->projects()->where('deleting', false)->find($this->project), 403);
        $query = DB::table('issues as i')
            ->join('streams as s', 's.id', 'i.stream_id')
            ->join('projects as p', 'p.id', 's.project_id')
            ->where('s.project_id', $this->project)->where('s.deleting', false)
            ->whereColumn('i.severity', '>=', 'p.incident_rank')
            ->whereIn('i.status', ['open', 'working', 'waiting']);
        if ($filtered) {
            $events = DB::table('events as e')->join('issues as i', 'i.id', 'e.issue_id')
                ->join('streams as s', 's.id', 'i.stream_id')->join('projects as p', 'p.id', 's.project_id')
                ->where('s.project_id', $this->project);
            $query->whereIn('i.id', $this->filtered($events)->select('e.issue_id'));
        }

        return $query->select('i.id', 'i.stream_id', 'i.environment', 'i.status', 'i.last_seen')->orderBy('i.id');
    }

    private function resolutionSnapshot($query, bool $apply = false): array
    {
        $digest = hash_init('sha256');
        $count = 0;
        $query->chunkById(200, function ($rows) use ($digest, &$count, $apply) {
            foreach ($rows as $issue) {
                hash_update($digest, serialize($issue));
                $count++;
                if ($apply) {
                    Incidents::transition($issue, 'resolved', auth()->id());
                }
            }
        }, 'i.id', 'id');

        return ['count' => $count, 'digest' => hash_final($digest)];
    }

    public function previewResolution(): void
    {
        $this->resolution = [
            'filtered' => $this->resolutionSnapshot($this->resolutionQuery(true)),
            'all' => $this->resolutionSnapshot($this->resolutionQuery(false)),
        ];
    }

    public function cancelResolution(): void
    {
        $this->resolution = null;
    }

    public function resolveMany(string $scope): void
    {
        abort_unless(in_array($scope, ['filtered', 'all'], true) && $this->resolution, 422);
        $expected = $this->resolution[$scope];
        $this->resolution = null;
        DB::transaction(function () use ($scope, $expected) {
            $query = $this->resolutionQuery($scope === 'filtered');
            // Resolve only the locked rows being fingerprinted. A changed set rolls
            // back both status changes and history before the transaction commits.
            $actual = $this->resolutionSnapshot($query->lockForUpdate(), true);
            if ($actual !== $expected) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'resolution' => __('Incidents changed. Review the selection again.'),
                ]);
            }
        }, 3);
        $this->resetPage();
        $this->dispatch('toast', message: __('Incidents resolved: :count', ['count' => $expected['count']]));
    }
}
