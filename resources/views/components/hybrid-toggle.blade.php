@props(['enabled' => false])
<label class="hybrid-toggle">
    <input type="checkbox" name="hybrid" value="1" role="switch" @checked($enabled)>
    <span>{{ __('Hybrid') }}</span>
    <small>Ed25519 + ML-DSA-65</small>
</label>
