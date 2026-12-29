@php($projectId = request()->route('project'))
@if($projectId)
<x-frame><x-shell>
<x-slot:title>{{ ['project-agents'=>'Agents','diagnostics'=>__('Ingestion diagnostics'),'data'=>__('Exports and API')][$screen] }}</x-slot:title>
<livewire:panel :screen="$screen" :resource="(int)$projectId"/>
</x-shell></x-frame>
@else
<x-preferences>
<livewire:panel :screen="$screen" :resource="request()->route('id')"/>
</x-preferences>
@endif
