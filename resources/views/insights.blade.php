<x-frame>
<x-shell>
<x-slot:title>{{ __('Log insights') }}</x-slot:title>
<livewire:insights :project="request()->route('project')" />
</x-shell>
</x-frame>
