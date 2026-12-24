<x-frame><x-shell>
<x-slot:title>{{ __('Privacy') }}</x-slot:title>
<livewire:privacy-panel :project="(int) request()->route('project')" />
</x-shell></x-frame>
