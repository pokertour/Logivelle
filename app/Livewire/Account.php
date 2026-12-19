<?php

namespace App\Livewire;

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Account extends Component
{
    #[Locked]
    public bool $profile = false;

    public string $name = '';

    public function password(string $current, string $password)
    {
        validator(compact('current', 'password'), ['current' => 'required|current_password', 'password' => 'required|string|min:12|max:72'])->validate();
        auth()->user()->update(['password' => $password]);
        session()->regenerate();
        $this->dispatch('toast', message: __('Password changed'));
    }

    public function create()
    {
        abort_unless(auth()->user()->admin, 403);
        $this->validate(['name' => 'required|string|max:80|unique:projects']);
        $id = DB::table('projects')->insertGetId(['name' => $this->name]);

        session()->flash('toast', __('Application created'));
        $this->redirect('/'.$id, navigate: true);
    }

    public function render()
    {
        return view('console.account');
    }
}
