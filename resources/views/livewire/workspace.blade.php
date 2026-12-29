<div class="content space-y-5 ops">
<div class="line flex-wrap"><h1><flux:icon.command-line class="cue green"/>{{ $application->name }} / {{ __('Operations') }}</h1>
<x-link class="btn" :href="'/'.$project">← {{ __('Back to events') }}</x-link></div>
<nav class="subnav">
@foreach(['tail'=>__('Live Tail'),'monitors'=>__('Monitors & rules'),'releases'=>__('Deployments'),'volume'=>__('Storage volume')] as $key=>$label)
<x-link :href="'/'.$project.'/ops/'.$key">{{ $label }}</x-link>
@endforeach
</nav>
@include('ops.'.$tab)
</div>
