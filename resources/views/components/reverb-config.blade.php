@php
    $reverbClientConfig = [
        'enabled' => config('broadcasting.default') === 'reverb' && !empty(config('broadcasting.connections.reverb.key')),
        'key' => config('broadcasting.connections.reverb.key'),
        'host' => config('reverb.client.host') ?: null,
        'port' => config('reverb.client.port') ? (int) config('reverb.client.port') : null,
        'scheme' => config('reverb.client.scheme') ?: null,
    ];
@endphp
<script>
    window.__FRICTION_REVERB__ = @json($reverbClientConfig);
</script>
