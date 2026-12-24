<details class="col-span-full rule-options" x-data="{field:'message',op:'~',value:'',join:'AND'}">
    <summary>{{ __('Build a condition') }}</summary>
    <div class="ops-form mt-3">
        <label>{{ __('Combine with') }}<select class="ctrl" x-model="join"><option>AND</option><option>OR</option></select></label>
        <label>{{ __('Field') }}<select class="ctrl" x-model="field" @change="op='='">
            @foreach(['message','status','level','release','ip','user','category','geo.country_code','geo.asn','tags.method','tags.route'] as $field)
                <option>{{ $field }}</option>
            @endforeach
        </select></label>
        <label>{{ __('Operator') }}<select class="ctrl" x-model="op">
            <option>=</option><option>!=</option><option :disabled="field==='status'">~</option>
            <option :disabled="field!=='status'">&gt;=</option><option :disabled="field!=='status'">&lt;=</option>
        </select></label>
        <label>{{ __('Value') }}<input class="ctrl" x-model="value" maxlength="160"></label>
        <button type="button" class="btn" :disabled="!value.trim()" @click="let q=$wire.geoQuery.trim(); $wire.geoQuery=(q?q+' '+join+' ':'')+field+op+JSON.stringify(value.trim());value=''">{{ __('Add to query') }}</button>
    </div>
    <p class="muted mt-2">{{ __('AND runs before OR. Edit the expression in Advanced search.') }}</p>
</details>
