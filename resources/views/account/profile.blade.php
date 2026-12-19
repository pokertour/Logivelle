<x-preferences>
<section class="card line">
<div class="min-w-0 break-all"><h2>{{ auth()->user()->name }}</h2><p class="muted">{{ auth()->user()->email }}</p></div>
<span class="state">{{ auth()->user()->admin?__('Administrator'):__('Member') }}</span>
</section>
<livewire:account :profile="true"/>
</x-preferences>
