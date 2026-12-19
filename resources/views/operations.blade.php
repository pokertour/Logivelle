<x-frame>
<x-shell>
<x-slot:title>{{ __('Operations') }}</x-slot:title>
<livewire:workspace :project="request()->route('project')" :tab="request()->route('tab')"/>
</x-shell>
</x-frame>
