<?php

namespace App\Livewire;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Account extends Component
{
    public string $name = '';

    public string $account = '';

    public function registerAccount(string $password)
    {
        abort_unless(auth()->user()->admin, 403);
        $this->account = strtolower(trim($this->account));
        $this->validate(['account' => 'required|email|max:254|unique:users,email']);
        validator(compact('password'), ['password' => 'required|string|min:12|max:72'])->validate();
        User::create(['name' => $this->account, 'email' => $this->account, 'password' => $password]);
        $this->reset('account');
        session()->flash('created', true);
    }

    public function password(string $current, string $password)
    {
        validator(compact('current', 'password'), ['current' => 'required|current_password', 'password' => 'required|string|min:12|max:72'])->validate();
        auth()->user()->update(['password' => $password]);
        session()->regenerate();
        session()->flash('changed', true);
    }

    public function create()
    {
        abort_unless(auth()->user()->admin, 403);
        $this->validate(['name' => 'required|string|max:80|unique:projects']);
        $id = DB::table('projects')->insertGetId(['name' => $this->name]);

        $this->redirect('/'.$id, navigate: true);
    }

    public function render()
    {
        return view('console.account');
    }
}
