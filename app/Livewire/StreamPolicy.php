<?php

namespace App\Livewire;

use App\HybridSignature;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait StreamPolicy
{
    public string $ingestMode = 'standard';

    public bool $agentsOnly = false;

    public string $sourceNetworks = '';

    public string $pqKey = '';

    public string $directKey = '';

    public string $clientCert = '';

    private function validatedPolicy(): array
    {
        $hex = ['nullable', 'regex:/\A(?!0{64})[a-f0-9]{64}\z/'];
        $this->validate([
            'ingestMode' => 'required|in:standard,signed,strict,hybrid,hybrid_strict',
            'directKey' => [Rule::requiredIf(! $this->agentsOnly && $this->ingestMode !== 'standard'), ...$hex],
            'clientCert' => ['required_if:ingestMode,strict,hybrid_strict', ...$hex],
            'sourceNetworks' => 'max:2048',
        ]);
        $hybrid = in_array($this->ingestMode, ['hybrid', 'hybrid_strict'], true);
        if ($hybrid && ! HybridSignature::available()) {
            throw ValidationException::withMessages(['pqKey' => __('OpenSSL 3.5+ required')]);
        }
        if ($hybrid && ! $this->agentsOnly && ! HybridSignature::validKey($this->pqKey)) {
            throw ValidationException::withMessages(['pqKey' => __('Invalid ML-DSA-65 public key')]);
        }
        $nets = preg_split('/[,\s]+/', trim($this->sourceNetworks), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($nets as $net) {
            [$ip,$bits] = array_pad(explode('/', $net, 2), 2, null);
            if (! filter_var($ip, FILTER_VALIDATE_IP) || ($bits !== null && (! ctype_digit($bits) || (int) $bits > (str_contains($ip, ':') ? 128 : 32) || (string) (int) $bits !== $bits))) {
                throw ValidationException::withMessages(['sourceNetworks' => __('Invalid IP address or CIDR range')]);
            }
        }

        return [
            'ingest_mode' => $this->ingestMode, 'agents_only' => $this->agentsOnly, 'source_networks' => implode(',', $nets) ?: null,
            'signing_key' => $this->agentsOnly || $this->ingestMode === 'standard' ? null : ($this->directKey ?: null),
            'pq_key' => $hybrid && ! $this->agentsOnly ? $this->pqKey : null,
            'client_cert' => in_array($this->ingestMode, ['strict', 'hybrid_strict'], true) ? $this->clientCert : null,
        ];
    }
}
