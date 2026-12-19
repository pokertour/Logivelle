<div class="content space-y-5 ops">
<div class="line flex-wrap"><h1>{{ $application->name }} / {{ __('Operations') }}</h1>
<x-link class="btn" :href="'/'.$project">← {{ __('Back to events') }}</x-link></div>
<nav class="subnav">
@foreach(['tail'=>'Live Tail','monitors'=>__('Monitors & rules'),'releases'=>__('Releases'),'volume'=>__('Storage volume')] as $key=>$label)
<x-link :href="'/'.$project.'/ops/'.$key">{{ $label }}</x-link>
@endforeach
</nav>
@if($errors->any())<p class="text-rose-500" role="alert">{{ $errors->first() }}</p>@endif
@include('ops.'.$tab)
</div>
