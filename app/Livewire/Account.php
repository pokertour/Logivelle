<?php

namespace App\Livewire;

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Account extends Component
{
    use ToastErrors;

    #[Locked]
    public bool $profile = false;

    #[Locked]
    public bool $welcome = false;

    public string $name = '';

    public function password(string $current, string $password)
    {
        validator(compact('current', 'password'), ['current' => 'required|current_password', 'password' => \App\Security::passwordRules()])->validate();
        auth()->user()->update(['password' => $password]);
        \App\Security::revokeOthers(auth()->id());
        session()->regenerate(true);
        session()->forget('auth.password_confirmed_at');
        \App\Security::record('password.changed');
        $this->dispatch('toast', message: __('Password changed'));
    }

    public function create()
    {
        abort_unless(auth()->user()->admin, 403);
        $this->validate(['name' => 'required|string|max:80|unique:projects']);
        $id = DB::table('projects')->insertGetId(['name' => $this->name]);

        \App\Security::record('application.created', 'project:'.$id);
        session()->flash('toast', __('Application created'));
        $this->redirect('/'.$id, navigate: true);
    }

    public function render()
    {
        return view('console.account');
    }
}
