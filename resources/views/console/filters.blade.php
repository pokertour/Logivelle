<input class="ctrl grow" placeholder="Rechercher un message…" aria-label="Message" wire:model.live.debounce.400ms="search">
<input class="ctrl w-36" placeholder="Environnement" aria-label="Environnement" wire:model.live.debounce.400ms="env">
<select class="ctrl" aria-label="Période" wire:model.live="since"><option value="">Toute période</option><option value="1">1 h</option><option value="24">24 h</option><option value="168">7 jours</option></select>
<select class="ctrl" aria-label="Flux"  wire:model.live="source"><option value="">Tous les flux</option>@foreach($streams as $s)<option value="{{ $s->id }}">{{ $current?"":$projects->firstWhere("id",$s->project_id)->name." / " }}{{ $s->name }}</option>@endforeach</select>
<select class="ctrl" aria-label="Niveau" wire:model.live="level"><option value="">Niveaux</option>@foreach(explode(' ','debug info notice warning error critical alert emergency') as $l)<option>{{ $l }}</option>@endforeach</select>
<select class="ctrl" aria-label="État" wire:model.live="status"><option value="">États</option><option value="open">Ouvert</option><option value="resolved">Résolu</option><option value="ignored">Ignoré</option></select>

