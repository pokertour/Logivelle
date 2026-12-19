<section class="card space-y-4">
@if($errors->any())<p role="alert" class="text-rose-500">{{ $errors->first() }}</p>@endif
<h2>{{ __('Archive storage') }} · {{ $app->name }}</h2>
<p>{{ __('New blocks use the selected destination. Keep previous destinations accessible until their blocks expire.') }}</p>
<form wire:submit="activate" class="line">
<select class="ctrl grow" aria-label="{{ __('Destination') }}" wire:model="target"><option value="">{{ __('Database') }}</option>
@foreach($targets as $t)<option value="{{ $t->id }}">{{ $t->name }} / {{ $t->driver }}</option>@endforeach</select>
<button class="btn primary">{{ __('Apply') }}</button></form>
@if(auth()->user()->admin)
<details><summary>+ {{ __('New destination') }}</summary>
<form class="space-y-3" x-data="{pw:''}" x-on:submit.prevent="await $wire.destination(pw);pw=''">
<label>{{ __('Name') }}<input class="ctrl" wire:model="destinationName" required></label>
<label>{{ __('Backend') }}<select class="ctrl" wire:model.live="driver"><option value="path">{{ __('Local path') }}</option><option value="nfs">NFS</option><option value="s3">S3</option><option value="ftps">FTPS</option>@if(config('archives.allow_ftp'))<option value="ftp">FTP</option>@endif</select></label>
@if($driver==='s3')
<label>Bucket<input class="ctrl" wire:model="bucket" required></label>
<label>{{ __('Region') }}<input class="ctrl" wire:model="region" placeholder="eu-west-3" required></label>
@else
<label>{{ __('Relative directory') }}<input class="ctrl" wire:model="folder" required placeholder="archives/team"></label>
@if($driver==='nfs')<p class="muted">{{ __('Mount NFS first and create the .logivelle-volume marker.') }}</p>@endif
@endif
@if(in_array($driver,['ftp','ftps']))
<label>{{ __('Allowed host') }}<input class="ctrl" wire:model="host" required></label>
@if($driver==='ftp')<p class="text-rose-500">{{ __('FTP sends credentials and logs in clear text.') }}</p>@endif
@endif
@if(in_array($driver,['ftp','ftps','s3']))
<label>{{ __('Username or access key') }}<input class="ctrl" wire:model="username" required></label>
<label>{{ __('Password or secret') }}<input class="ctrl" type="password" x-model="pw" autocomplete="new-password" required></label>
@endif
<button class="btn">{{ __('Test and activate') }}</button></form>
</details>
@endif
</section>
