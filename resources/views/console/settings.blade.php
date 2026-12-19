<section class="card space-y-4"><h2>Flux de données</h2><p class="muted">Chaque flux reçoit ses événements avec une clé dédiée. Renouveler la clé invalide immédiatement la précédente.</p>
@foreach($streams as $s)
<div class="line"><div><b>{{ $s->name }}</b><p class="muted">{{ $s->active?'Clé active':'Sans clé' }} · Dernier signal {{ $s->heartbeat??'—' }}</p></div>
@if($access==='admin')
<div class="flex gap-2"><button class="btn" wire:confirm="Créer une clé et invalider la précédente ?" wire:click="rotate({{ $s->id }})">{{ $s->active?'Renouveler':'Créer une clé' }}</button>
@if($s->active)<button class="btn" wire:confirm="Révoquer la clé ?" x-on:click="key=''" wire:click="rotate({{ $s->id }},true)">Révoquer</button>@endif</div>
@endif</div>
@endforeach
<div x-show="key" class="space-y-2">Copiez cette clé maintenant. Elle ne sera plus affichée.<pre x-text="key"></pre><button class="btn" x-on:click="key=''">Masquer</button></div>
@if($access!=='reader')
<form wire:submit="addStream" class="line"><input class="ctrl grow" placeholder="Nom du flux" wire:model="stream" required><button class="btn primary">Ajouter un flux</button></form>
@endif
</section>
@if($access==='admin')
<section class="card space-y-4"><h2>Membres</h2><p class="muted">Attribuez un rôle à un compte existant pour cette application uniquement.</p>
@foreach($members as $m)<div class="line">{{ $m->email }} · {{ ['admin'=>'Administrateur','developer'=>'Développeur','reader'=>'Lecteur'][$m->role] }} <button class="btn" wire:confirm="Retirer ce membre ?" wire:click="remove({{ $m->user_id }})">Retirer</button></div>@endforeach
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
