<x-frame>
<x-shell>
<x-slot:title>{{ __('Security investigation') }}</x-slot:title>
<livewire:investigation :project="request()->route('project')" />
</x-shell>
</x-frame>
