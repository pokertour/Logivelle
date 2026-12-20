@php($projectId = request()->route('project'))
@if($projectId)
<x-frame><x-shell>
<x-slot:title>{{ $screen==='project-agents' ? 'Agents' : \App\Alerts::projects(auth()->user())->where('id',$projectId)->value('name') }}</x-slot:title>
<livewire:panel :screen="$screen" :resource="(int)$projectId"/>
</x-shell></x-frame>
@else
<x-preferences>
<livewire:panel :screen="$screen" :resource="request()->route('id')"/>
</x-preferences>
@endif
