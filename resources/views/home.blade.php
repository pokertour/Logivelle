<x-frame>
<x-shell>
<x-slot:title>{{ request()->routeIs('project.settings')?__('Settings'):(request()->is('*/incidents')?__('Incidents'):(request()->route('project')?'Logs':__('Overview'))) }}</x-slot:title>
<livewire:console :project="request()->route('project')" />
</x-shell>
</x-frame>
