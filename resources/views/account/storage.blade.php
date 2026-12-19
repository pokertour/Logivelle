<x-preferences>
<nav class="flex flex-wrap gap-2">
@forelse($projects as $app)
<x-link class="btn" href="/admin/storage/{{ $app->id }}">{{ $app->name }}</x-link>
@empty <p>{{ __('Create an application first.') }}</p>
@endforelse
</nav>
@if($project)
<livewire:pipeline :project="$project" :storage="true"/>
@endif
</x-preferences>
