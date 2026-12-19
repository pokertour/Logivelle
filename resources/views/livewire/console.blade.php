<div class="shell" x-data="{tab:'feed',key:''}" x-on:key-created="key=$event.detail.token">
<aside>
<a class="nav {{ !$current?'active':'' }}" href="/"><flux:icon.squares-2x2 class="size-4"/> Vue globale</a>
<h3>Applications</h3>
@foreach($projects as $p)
<a class="nav {{ $current?->id===$p->id?'active':'' }}" href="/{{ $p->id }}"><span class="dot"></span>{{ $p->name }}</a>
@endforeach
@if(auth()->user()->admin)
<details class="mt-4"><summary>＋ Application</summary>
<form class="space-y-2 mt-3" wire:submit="create"><input class="ctrl w-full" aria-label="Nom de l’application" placeholder="Nom" wire:model="name" required><button class="btn primary">Créer</button></form></details>
@endif
@if(auth()->user()->admin)
<details class="mt-2"><summary>＋ Compte</summary>
<form class="space-y-2" x-data="{pw:''}" x-on:submit.prevent="$wire.registerAccount(pw);pw=''">
<input class="ctrl w-full" type="email" placeholder="E-mail" wire:model="account" required>
<input class="ctrl w-full" type="password" x-model="pw" autocomplete="new-password" placeholder="12 caractères min." minlength="12" required>
<button class="btn">Créer le compte</button>
@if(session('created'))<p>Compte créé</p>@endif
</form></details>
@endif
<details class="mt-2"><summary>Mot de passe</summary>
<form class="space-y-2" x-data="{old:'',pw:''}" x-on:submit.prevent="$wire.password(old,pw);old='';pw=''">
<input class="ctrl w-full" type="password" x-model="old" autocomplete="current-password" placeholder="Actuel" required>
<input class="ctrl w-full" type="password" x-model="pw" autocomplete="new-password" placeholder="12 caractères min." minlength="12" required>
<button class="btn">Modifier</button>
@if(session('changed'))<p>Mot de passe modifié</p>@endif
</form></details>
</aside>
<main class="min-w-0 space-y-6">
<div class="line"><h1>{{ $current?->name ?? 'Vue globale' }}</h1>
@if($current)<button class="btn" x-on:click="tab=tab==='feed'?'config':'feed';key=''" x-text="tab==='feed'?'Flux et réglages':'Retour aux événements'"></button>@endif</div>
@if($errors->any())<p role="alert" class="text-red-500">{{ $errors->first() }}</p>@endif
<div x-show="tab==='feed'" class="space-y-5" wire:poll.visible.30s>
<div class="grid gap-3 sm:grid-cols-3">
@foreach(['Événements'=>$stats->total,'Groupes'=>$stats->groups_count,'Groupes ouverts'=>$stats->pending] as $label=>$value)
<section class="card"><div class="line muted">{{ $label }} <small>24 h</small></div><strong class="metric">{{ number_format($value,0,',',' ') }}</strong></section>
@endforeach
</div>
<div class="line"><div class="flex gap-2">
@foreach(['issues'=>'Groupes','events'=>'Journal'] as $k=>$label)
<button class="btn {{ $mode===$k?'active':'' }}" wire:click="$set('mode','{{ $k }}')">{{ $label }}</button>
@endforeach</div><small class="muted">Actualisation toutes les 30 s</small></div>
<div class="flex flex-wrap gap-2">
<input class="ctrl grow" placeholder="Rechercher un message…" aria-label="Message" wire:model.live.debounce.400ms="search">
<input class="ctrl w-36" placeholder="Environnement" aria-label="Environnement" wire:model.live.debounce.400ms="env">
<select class="ctrl" aria-label="Période" wire:model.live="since"><option value="">Toute période</option><option value="1">1 h</option><option value="24">24 h</option><option value="168">7 jours</option></select>
<select class="ctrl" aria-label="Flux"  wire:model.live="source"><option value="">Tous les flux</option>@foreach($streams as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
<select class="ctrl" aria-label="Niveau" wire:model.live="level"><option value="">Niveaux</option>@foreach(explode(' ','debug info notice warning error critical alert emergency') as $l)<option>{{ $l }}</option>@endforeach</select>
<select class="ctrl" aria-label="État" wire:model.live="status"><option value="">États</option><option value="open">Ouvert</option><option value="resolved">Résolu</option><option value="ignored">Ignoré</option></select>
</div>
@if($selected)
<section class="card space-y-4">
<div class="line"><b>{{ $selected->stream }} · #{{ $selected->id }}</b><button class="btn" wire:click="$set('detail',null)">Fermer</button></div>
<pre>{{ json_encode(json_decode($selected->payload),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}</pre>
@if($access!=='reader')
<div class="flex flex-wrap gap-2">
@foreach(['resolved'=>'Résoudre','ignored'=>'Ignorer','open'=>'Rouvrir'] as $state=>$action)
@if($selected->status!==$state)<button class="btn" wire:click="change({{ $selected->issue_id }},'{{ $state }}')">{{ $action }}</button>@endif
@endforeach</div>
@endif
</section>
@endif
<section class="panel">
@forelse($rows as $r)
<button class="event" wire:key="event-{{ $r->id }}" wire:click="$set('detail',{{ $r->id }})">
<span class="badge {{ $r->level }}">{{ $r->level }}</span>
<span class="min-w-0 grow"><b class="truncate block">{{ $r->message }}</b><small class="muted">{{ $r->project }} / {{ $r->stream }} · {{ $r->environment }} · {{ ['open'=>'Ouvert','resolved'=>'Résolu','ignored'=>'Ignoré'][$r->status] }}</small></span>
<span class="text-right shrink-0">@if($mode==='issues')<b>× {{ $r->occurrences }}</b>@endif<small class="block muted">{{ $r->received }} UTC</small></span>
</button>
@empty
<div class="text-center py-14 px-5"><flux:icon.signal class="mx-auto mb-4 size-8 text-violet-500"/><b>Aucun événement</b>
<p class="muted mt-2">{{ !$projects->count() ? (auth()->user()->admin?'Crée ta première application dans le menu.':'Demande un accès à ton administrateur.') : ($current && !$streams->count()?'Ouvre Flux et réglages pour ajouter un flux.':'Vérifie les filtres ou envoie un événement à /api/v1/events.') }}</p></div>
@endforelse
</section>
{{ $rows->links() }}
</div>
@if($current)
<div x-cloak x-show="tab==='config'" class="space-y-5">
<section class="card space-y-4"><h2>Flux</h2>
@foreach($streams as $s)
<div class="line"><div><b>{{ $s->name }}</b><p class="muted">{{ $s->active?'Clé active':'Sans clé' }} · Dernier signal {{ $s->heartbeat??'—' }}</p></div>
@if($access==='admin')
<div class="flex gap-2"><button class="btn" wire:confirm="Créer une clé et invalider la précédente ?" wire:click="rotate({{ $s->id }})">{{ $s->active?'Renouveler':'Créer une clé' }}</button>
@if($s->active)<button class="btn" wire:confirm="Révoquer la clé ?" x-on:click="key=''" wire:click="rotate({{ $s->id }},true)">Révoquer</button>@endif</div>
@endif</div>
@endforeach
<div x-show="key" class="space-y-2">Copie cette clé maintenant, elle ne sera plus affichée.<pre x-text="key"></pre><button class="btn" x-on:click="key=''">Masquer</button></div>
@if($access!=='reader')
<form wire:submit="addStream" class="line"><input class="ctrl grow" placeholder="Nom du flux" wire:model="stream" required><button class="btn primary">Ajouter un flux</button></form>
@endif
</section>
@if($access==='admin')
<section class="card space-y-4"><h2>Membres</h2>
@foreach($members as $m)<div class="line">{{ $m->email }} · {{ $m->role }} <button class="btn" wire:confirm="Retirer ce membre ?" wire:click="remove({{ $m->user_id }})">Retirer</button></div>@endforeach
<form wire:submit="member" class="line"><input class="ctrl grow" type="email" wire:model="email" placeholder="E-mail du compte existant" required>
<select class="ctrl" wire:model="role"><option value="reader">Lecteur</option><option value="developer">Développeur</option><option value="admin">Administrateur</option></select>
<button class="btn primary">Attribuer le rôle</button></form></section>
<form class="card space-y-4" wire:submit="settings"><h2>Conservation et alertes</h2>
<flux:input type="number" min="1" max="1000000" label="Quota d’événements par minute" wire:model="quota"/>
<flux:input type="number" min="1" max="3650"  label="Conservation en jours avant suppression automatique" wire:model="days"/>
<flux:input type="email" label="Destinataire des alertes (facultatif)" wire:model="alert"/>
<button class="btn primary">Enregistrer</button> @if(session('saved')) Enregistré @endif</form>
<button class="btn text-rose-600" wire:confirm.prompt="Effacer tous les événements de cette application ? Saisir PURGER|PURGER" wire:click="purge">Purger les événements</button>
@if(session('purged')) Purge terminée @endif
@endif
</div>
@endif
</main>
</div>
