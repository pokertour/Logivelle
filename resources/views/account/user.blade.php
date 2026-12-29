<div class="space-y-4" data-panel>
<section class="card space-y-4">
<div class="line flex-wrap gap-2"><h2 class="break-all">{{ $person->email }}</h2>
<span class="state {{ $person->suspended?'open':'resolved' }}">{{ $person->suspended?__('Suspended'):($person->admin?__('Administrator'):__('Member')) }}</span></div>
<p class="muted">{{ __('Last login') }} · {{ $last ? $last.' UTC' : '—' }} &nbsp; / &nbsp; 2FA · {{ $person->two_factor_confirmed_at?__('Enabled'):__('Disabled') }}</p>
@if($person->id!==auth()->id())
<form data-panel-form method="post" class="flex flex-wrap gap-2">@csrf
<input type="hidden" name="action" value="rename">
<input class="ctrl min-w-0 grow" name="name" aria-label="{{ __('Name') }}" required maxlength="80" value="{{ $person->name }}">
<button class="btn">{{ __('Rename') }}</button></form>
<div class="flex flex-wrap gap-2">
@foreach(['disconnect'=>'Sign out everywhere',($person->suspended?'restore':'suspend')=>($person->suspended?'Reactivate':'Suspend'),($person->admin?'demote':'promote')=>($person->admin?'Remove instance administrator':'Grant instance administrator')] as $action=>$label)
<form data-panel-form method="post">@csrf<input type="hidden" name="action" value="{{ $action }}">
<x-confirm :message="__($label).' · '.$person->email.' ?'">{{ __($label) }}</x-confirm>
</form>
@endforeach
<form data-panel-form method="post">@csrf<input type="hidden" name="action" value="delete">
<x-confirm :phrase="$person->email" :message="__('Delete this account permanently? Type :email', ['email'=>$person->email])"><span class="text-red-500">{{ __('Delete account') }}</span></x-confirm>
</form>
</div>
@endif
</section>
<section class="card space-y-3"><h2><flux:icon.users class="cue blue"/>{{ __('Application access') }}</h2>
@if($person->admin)<p>{{ __('Instance administrators have access to every application.') }}</p>@endif
@foreach($projects as $id=>$name)
<form data-panel-form class="person line flex-wrap gap-3" method="post">@csrf
<input type="hidden" name="action" value="access"><input type="hidden" name="project_id" value="{{ $id }}">
<x-link class="grow break-all" href="/{{ $id }}/settings">{{ $name }}</x-link>
@if(isset($effective[$id]) && $effective[$id]!==($roles[$id]??null))<span class="muted">{{ __('Via group') }} · {{ __(['admin'=>'Application administrator','developer'=>'Developer','reader'=>'Reader'][$effective[$id]]) }}</span>@endif
<select class="ctrl max-w-full" name="role" aria-label="{{ $name }}" @disabled($person->admin)>
<option value="none" @selected(!isset($roles[$id]))>{{ __('No explicit access') }}</option>
<x-role-options :selected="$roles[$id]??'none'"/>
</select>
@if(!$person->admin)<x-confirm :message="__('Update access? Removing access also removes subscriptions and assignments.').' · '.$name">{{ __('Save') }}</x-confirm>@endif
</form>
@endforeach
</section>
</div>
