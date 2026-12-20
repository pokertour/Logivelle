<details class="card space-y-3" wire:key="policy-{{ $stream }}" wire:ignore.self>
<summary>{{ __('Ingestion security') }} · {{ $streams->firstWhere('id',$stream)?->name }}</summary>
<form class="space-y-3" wire:submit="saveIngestion">
<label>{{ __('Authentication') }}
<select class="ctrl" wire:model.live="ingestMode">
<option value="standard">Standard · Bearer</option>
<option value="signed">{{ __('Signed requests') }} · Ed25519</option>
<option value="strict">Strict · Ed25519 + mTLS</option>
</select></label>
<label class="flex items-center gap-2"><input type="checkbox" wire:model.live="agentsOnly">{{ __('Only allow managed agents') }}</label>
<p class="muted">{{ __('Signed modes reject legacy agents. Direct integrations must sign every request, including check-ins and deployments.') }}</p>
@if(!$agentsOnly && $ingestMode !== 'standard')
<label>{{ __('Direct sender public key (Ed25519, 64 lowercase hex characters)') }}<input class="ctrl font-mono" wire:model="directKey" required pattern="[a-f0-9]{64}"></label>
@endif
@if($ingestMode === 'strict')
<label>{{ __('Verified client certificate SHA-256 (lowercase hex)') }}<input class="ctrl font-mono" wire:model="clientCert" required pattern="[a-f0-9]{64}"></label>
@endif
<label>{{ __('Allowed IPs or CIDRs (comma separated, empty allows all)') }}<input class="ctrl" wire:model="sourceNetworks" placeholder="192.0.2.0/24, 2001:db8::/48"></label>
<p class="muted">{{ __('Behind a proxy, configure trusted forwarding before restricting IPs or enabling mTLS.') }}</p>
<div class="line"><a href="https://github.com/pokertour/Logivelle/blob/main/docs/ingestion-security.md" target="_blank" rel="noopener">{{ __('Installation guide') }} ↗</a>
<button class="btn primary">{{ __('Save') }}</button></div>
</form>
</details>
