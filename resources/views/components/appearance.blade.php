<dialog class="lv-options card" x-ref="appearance" @click.self="$el.close()">
<div class="space-y-4">
<div class="line"><h2>{{ __('Appearance') }}</h2><button class="btn" @click="$refs.appearance.close()" aria-label="{{ __('Close') }}">×</button></div>
@foreach(['skin'=>['Theme'=>['obsidian'=>'Obsidian','midnight'=>'Midnight','oled'=>'OLED','arctic'=>'Arctic']], 'density'=>['Density'=>['tight'=>'Compact','normal'=>'Normal','roomy'=>'Comfortable']], 'accent'=>['Accent'=>[''=>'Default','mint'=>'Mint','violet'=>'Violet','blue'=>'Blue']], 'size'=>['Text size'=>['13'=>'13 px','14'=>'14 px','16'=>'16 px']]] as $field=>$group)
<label class="block">{{ __(array_key_first($group)) }}
<select class="ctrl w-full" x-model="prefs.{{ $field }}" @if($field==='skin') @change="$flux.dark=$el.value!=='arctic'" @endif>
@if($field==='skin')<option value="">{{ __('Default') }}</option>@endif
@foreach(reset($group) as $key=>$name)<option value="{{ $key }}">{{ __($name) }}</option>@endforeach
</select></label>
@endforeach
<label class="flex gap-2"><input type="checkbox" x-model="prefs.still">{{ __('Reduce motion') }}</label>
<label class="hidden lg:flex gap-2"><input type="checkbox" x-model="prefs.compact">{{ __('Compact sidebar') }}</label>
</div></dialog>
