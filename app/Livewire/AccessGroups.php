<?php

namespace App\Livewire;

use App\Access;
use App\Security;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class AccessGroups extends Component
{
    use ToastErrors;

    #[Locked]
    public ?int $groupId = null;

    #[Locked]
    public int $revision = 0;

    public bool $editing = false;

    public string $name = '';

    public array $people = [];

    public array $roles = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->admin, 403);
    }

    public function edit(?int $id = null): void
    {
        $this->reset();
        $this->resetValidation();
        $this->editing = true;
        if (! $id) {
            return;
        }
        $group = DB::table('access_groups')->find($id) ?? abort(404);
        $this->groupId = $id;
        $this->name = $group->name;
        $this->revision = $group->revision;
        $this->people = DB::table('access_group_users')->where('group_id', $id)->pluck('user_id')->all();
        $this->roles = DB::table('access_group_projects')->where('group_id', $id)->pluck('role', 'project_id')->all();
    }

    public function save(): void
    {
        $this->name = trim($this->name);
        $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('access_groups')->ignore($this->groupId)],
            'people.*' => 'required|integer|distinct|exists:users,id',
            'roles.*' => 'nullable|string|in:reader,developer,admin',
        ]);
        $this->roles = array_filter($this->roles);
        $projects = array_keys($this->roles);
        if (array_filter($projects, fn ($key) => ! is_int($key)) || DB::table('projects')->whereIn('id', $projects)->count() !== count($projects)) {
            throw ValidationException::withMessages(['roles' => __('Unknown application')]);
        }
        $this->change(false);
    }

    public function deleteGroup(): void
    {
        abort_unless($this->groupId, 404);
        $this->change(true);
    }

    private function change(bool $delete): void
    {
        $id = DB::transaction(function () use ($delete) {
            $id = $this->groupId;
            $users = DB::table('access_group_users');
            $apps = DB::table('access_group_projects');
            $oldProjects = $oldUsers = [];
            if ($id) {
                $group = DB::table('access_groups')->where('id', $id);
                if ($group->lockForUpdate()->value('revision') !== $this->revision) {
                    throw ValidationException::withMessages(['name' => __('Group changed. Reload before editing.')]);
                }
                $oldUsers = $users->where('group_id', $id)->pluck('user_id')->all();
                $oldProjects = $apps->where('group_id', $id)->pluck('project_id')->all();
                $users->delete();
                $apps->delete();
                if ($delete) {
                    $group->delete();
                } else {
                    $group->update(['name' => $this->name, 'revision' => $this->revision + 1]);
                }
            } else {
                $id = DB::table('access_groups')->insertGetId(['name' => $this->name]);
            }
            if (! $delete) {
                foreach (array_chunk($this->people, 300) as $chunk) {
                    DB::table('access_group_users')->insert(array_map(fn ($user) => ['group_id' => $id, 'user_id' => $user], $chunk));
                }
                foreach ($this->roles as $project => $role) {
                    DB::table('access_group_projects')->insert(['group_id' => $id, 'project_id' => $project, 'role' => $role]);
                }
            }
            foreach ($oldProjects as $project) {
                Access::clean($project, $oldUsers);
            }
            Security::record($delete ? 'group.deleted' : 'group.saved', 'group:'.$id);

            return $id;
        });
        $this->edit($delete ? null : $id);
        $this->editing = ! $delete;
        $this->dispatch('toast', message: __('Saved'));
    }

    public function render()
    {
        return view('livewire.access-groups', [
            'groups' => DB::table('access_groups')->select('id', 'name')
                ->selectSub(DB::table('access_group_users')->whereColumn('group_id', 'access_groups.id')->selectRaw('count(*)'), 'members')
                ->selectSub(DB::table('access_group_projects')->whereColumn('group_id', 'access_groups.id')->selectRaw('count(*)'), 'apps')
                ->orderBy('name')->get(),
            'accounts' => DB::table('users')->orderBy('email')->get(['id', 'email', 'name', 'suspended']),
            'applications' => DB::table('projects')->orderBy('name')->pluck('name','id'),
        ]);
    }
}
