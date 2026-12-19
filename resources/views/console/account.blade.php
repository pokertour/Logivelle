@if(auth()->user()->admin)
<details class="mt-4"><summary class="nav"><flux:icon.plus-circle class="size-5"/>Nouvelle application</summary>
<form class="space-y-2 mt-3" wire:submit="create"><input class="ctrl w-full" aria-label="Nom de l’application" placeholder="Nom" wire:model="name" required><button class="btn primary">Créer</button></form></details>
@endif
@if(auth()->user()->admin)
<details class="mt-2"><summary class="nav"><flux:icon.user-plus class="size-5"/>Créer un compte</summary>
<form class="space-y-2" x-data="{pw:''}" x-on:submit.prevent="$wire.registerAccount(pw);pw=''">
<input class="ctrl w-full" type="email" placeholder="E-mail" wire:model="account" required>
<input class="ctrl w-full" type="password" x-model="pw" autocomplete="new-password" placeholder="12 caractères min." minlength="12" required>
<button class="btn">Créer le compte</button>
@if(session('created'))<p>Compte créé</p>@endif
</form></details>
@endif
<details class="mt-2"><summary class="nav"><flux:icon.key class="size-5"/>Mot de passe</summary>
<form class="space-y-2" x-data="{old:'',pw:''}" x-on:submit.prevent="$wire.password(old,pw);old='';pw=''">
<input class="ctrl w-full" type="password" x-model="old" autocomplete="current-password" placeholder="Actuel" required>
<input class="ctrl w-full" type="password" x-model="pw" autocomplete="new-password" placeholder="12 caractères min." minlength="12" required>
<button class="btn">Modifier</button>
@if(session('changed'))<p>Mot de passe modifié</p>@endif
</form></details>
