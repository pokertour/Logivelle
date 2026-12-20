<div class="preferences space-y-4" x-data="{client:'curl'}">
@php
$clients = ['curl'=>'cURL','laravel'=>'Laravel','php'=>'PHP','node'=>'Node.js','python'=>'Python'];
$read = fn($file) => file_get_contents(base_path('integrations/'.$file));
$bash = 'export LOGIVELLE_URL='.escapeshellarg(rtrim(config('app.url'),'/')).PHP_EOL.'read -rsp "Stream key: " LOGIVELLE_KEY; echo'.PHP_EOL.'export LOGIVELLE_KEY';
$tests = [
    'curl' => $read('curl.sh'),
    'laravel' => 'php artisan tinker --execute="Log::info(\'Logivelle connection test\');"',
    'php' => 'php -r \'require "Logivelle.php"; var_dump(\\App\\Support\\Logivelle::send("Logivelle connection test"));\'',
    'node' => 'node --input-type=module -e \'import {send} from "./logivelle.mjs"; console.log(await send("Logivelle connection test"))\'',
    'python' => 'python3 -c \'from logivelle import send; print(send("Logivelle connection test"))\'',
];
@endphp
<div class="line flex-wrap"><h1>{{ $application->name }} / {{ $source->name }}</h1>
<div class="flex flex-wrap gap-2">
<x-link class="btn" :href="'/'.$project.'/agents'">Logivelle Agent</x-link>
<x-link class="btn" :href="'/'.$project.'/settings'">{{ __('Streams and settings') }}</x-link></div></div>
<div class="tabs flex-wrap">
@foreach($clients as $id=>$name)
<button type="button" @click="client='{{ $id }}'" :class="{active: client==='{{ $id }}'}" :aria-pressed="client==='{{ $id }}'">{{ $name }}</button>
@endforeach
</div>
<section class="card space-y-4">
<h2>01 · {{ __('Configure the sender') }}</h2>
@if(!$source->active)
<p class="text-amber-600">{{ __('Ask an administrator to create a key for this stream first.') }}</p>
@endif
<p class="muted">{{ __('Use the stream key on the server only. Use HTTPS in production and keep secrets out of messages.') }}</p>
<div x-show="client==='laravel'" x-cloak>
<x-snippet label=".env" :code="'LOGIVELLE_URL='.rtrim(config('app.url'),'/').PHP_EOL.'LOGIVELLE_KEY=REPLACE_ME'"/>
</div>
<div x-show="client!=='laravel'">
<x-snippet label="Bash" :code="$bash"/>
</div>
</section>
<section class="card space-y-4" x-show="client!=='curl'" x-cloak>
<h2>02 · {{ __('Add the integration') }}</h2>
<div x-show="client==='laravel'" class="space-y-3">
<p>{{ __('Forward warnings and higher with PHP cURL. Add these entries to the services array and the provider boot method, then reload configuration.') }}</p>
<x-snippet label="config/services.php" :code="$read('laravel.config')"/>
<x-snippet label="app/Providers/AppServiceProvider.php · boot()" :code="$read('laravel.boot')"/>
</div>
<div x-show="['php','laravel'].includes(client)">
<x-snippet label="Logivelle.php · PHP 8 + cURL" :code="$read('Logivelle.php')"/>
<p class="muted" x-show="client==='laravel'">app/Support/Logivelle.php</p>
</div>
<div x-show="client==='node'"><x-snippet label="logivelle.mjs · Node.js 20+" :code="$read('logivelle.mjs')"/></div>
<div x-show="client==='python'"><x-snippet label="logivelle.py · Python 3" :code="$read('logivelle.py')"/></div>
</section>
<section class="card space-y-4">
<h2><span x-text="client==='curl'?'02':'03'"></span> · {{ __('Send a test event') }}</h2>
@foreach($tests as $id=>$code)
<div x-show="client==='{{ $id }}'" x-cloak>
<x-snippet :label="$clients[$id]" :code="$code"/>
</div>
@endforeach
<p class="muted">{{ __('Run the command on the sending server, then check the timestamp below.') }}</p>
<div class="line flex-wrap gap-2" @if($source->active && ($received?->id ?? 0) <= $baseline) wire:poll.visible.5s @endif>
<div role="status"><b>{{ __('Last test received') }}</b>
<p class="{{ $received?'text-emerald-500':'muted' }}">{{ $received ? $received->received.' UTC' : __('No test received yet') }}</p>
@if(($received?->id ?? 0) > $baseline)
<strong class="text-emerald-500">{{ __('New test received') }}</strong>
@elseif($source->active)
<p class="muted">{{ __('Waiting for a new test on this stream…') }}</p>
@endif
</div>
<div class="flex flex-wrap gap-2">
@if($received)
<x-link class="btn" :href="'/'.$project.'?detail='.$received->id">{{ __('View log') }}</x-link>
@endif
<button class="btn primary" wire:click="$refresh" wire:loading.attr="disabled">{{ __('Check again') }}</button>
</div>
</div>
<details><summary>{{ __('No log yet?') }}</summary>
<p>{{ __('Check the server URL and proxy. For HTTP 401, verify the stream key. If lost, rotate it in settings and update your senders.') }}</p>
</details>
</section>
</div>
