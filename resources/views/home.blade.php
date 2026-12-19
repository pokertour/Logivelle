<x-frame>
<x-shell>
<x-slot:title>{{ request()->routeIs('project.settings')?__('Settings'):(request()->route('project')?'Application':__('Overview')) }}</x-slot:title>
<livewire:console :project="request()->route('project')" />
</x-shell>
</x-frame>
