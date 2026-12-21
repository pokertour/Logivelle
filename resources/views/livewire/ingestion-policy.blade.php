<label>{{ __('Authentication') }}
<select class="ctrl" wire:model.live="ingestMode">
<option value="standard">Standard · Bearer</option>
<option value="signed">{{ __('Signed requests') }} · Ed25519</option>
<option value="strict">Strict · Ed25519 + mTLS</option>
<option value="hybrid">{{ __('Hybrid') }} · Ed25519 + ML-DSA-65</option>
<option value="hybrid_strict">{{ __('Hybrid') }} · Ed25519 + ML-DSA-65 + mTLS</option>
</select></label>
@if($ingestMode === 'standard')
<p class="muted">{{ __('Direct senders use a bearer key. Managed agents use their own identity.') }}</p>
@else
<p class="muted">{{ __('Signed modes reject legacy agents. Direct integrations must sign every request, including check-ins and deployments.') }}</p>
@endif
@if(str_starts_with($ingestMode,'hybrid'))
<p class="{{ App\HybridSignature::available() ? 'text-emerald-500' : 'text-amber-500' }}">{{ App\HybridSignature::available() ? __('Server supports hybrid signatures') : __('OpenSSL 3.5+ required') }}</p>
@endif
@if($inputMode !== 'agent' && $ingestMode !== 'standard')
<details class="space-y-2" wire:key="prepare-{{ $ingestMode }}">
<summary>{{ __('Prepare signing keys') }}</summary>
<p class="muted">{{ __('On the sending host, reuse existing keys or run this once. Paste only the public output here. After saving, move the private files to the sender directory shown in Integrations.') }}</p>
@php
$commands = <<<'BASH'
set -eu
umask 077
dir=$(mktemp -d "$HOME/logivelle.XXXXXXXX")
echo "$dir"
openssl genpkey -algorithm ED25519 -out "$dir/ed.pem"
openssl pkey -in "$dir/ed.pem" -pubout -outform DER | tail -c 32 | od -An -v -tx1 | tr -d ' \n'
echo
BASH;
if (str_starts_with($ingestMode,'hybrid')) {
    $commands .= PHP_EOL.<<<'BASH'
openssl genpkey -algorithm ML-DSA-65 -out "$dir/ml.pem"
openssl pkey -in "$dir/ml.pem" -pubout -outform DER | tail -c 1952 | openssl base64 -A
echo
BASH;
}
@endphp
<x-snippet label="Bash" :code="$commands"/>
</details>
<label>{{ __('Direct sender public key (Ed25519, 64 lowercase hex characters)') }}<input class="ctrl font-mono" wire:model="directKey" required pattern="[a-f0-9]{64}"></label>
@endif
@if(in_array($ingestMode,['hybrid','hybrid_strict']))
<p class="muted">{{ __('Hybrid enrollment requires Agent 0.6+ and OpenSSL 3.5+ on both hosts.') }}</p>
@if($inputMode !== 'agent')
<label>{{ __('ML-DSA-65 public key (raw, Base64)') }}<textarea class="ctrl font-mono" rows="3" required wire:model="pqKey"></textarea></label>
@endif
@endif
@if(in_array($ingestMode,['strict','hybrid_strict']))
<p class="muted">{{ __('Strict modes also require a client certificate verified by your trusted reverse proxy.') }}</p>
<label>{{ __('Verified client certificate SHA-256 (lowercase hex)') }}<input class="ctrl font-mono" wire:model="clientCert" required pattern="[a-f0-9]{64}"></label>
@endif
<label>{{ __('Allowed IPs or CIDRs (comma separated, empty allows all)') }}<input class="ctrl" wire:model="sourceNetworks" placeholder="192.0.2.0/24, 2001:db8::/48"></label>
<p class="muted">{{ __('Behind a proxy, configure trusted forwarding before restricting IPs or enabling mTLS.') }}</p>
<div class="line"><a href="https://github.com/pokertour/Logivelle/blob/main/docs/ingestion-security.md" target="_blank" rel="noopener">{{ __('Installation guide') }} <flux:icon.arrow-top-right-on-square class="inline size-4"/></a>
</div>
