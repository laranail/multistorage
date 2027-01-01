@props([
    'profile',
    'name' => 'upload',
    'multiple' => false,
    'maxFiles' => 10,
    'mode' => 'direct',
    'endpoint' => null,
    'nonce' => null,
])
@inject('tokens', 'Simtabi\Laranail\MultiStorage\Support\SealedToken')
@php
    // With several files the limit is enforced by the server too. A single-file field keeps the
    // profile's own limit, so removing a file and choosing another still works.
    if ($multiple) {
        $profile = $profile->maxFiles(min((int) $maxFiles, $profile->maxFiles ?? (int) $maxFiles));
    }
    $id = 'laranail-multistorage-' . bin2hex(random_bytes(6));
    $settings = [
        'endpoint' => $endpoint ?? url((string) config('laranail.multistorage.http.prefix')),
        'token'    => $tokens->grant($profile, auth()->id()),
        'mode'     => in_array($mode, ['server', 'chunked'], true) ? $mode : 'direct',
        'name'     => $name . ($multiple ? '[]' : ''),
        'multiple' => (bool) $multiple,
        'maxFiles' => $multiple ? $profile->maxFiles : 1,
        'maxSize'  => $profile->maxSize,
        'scope'    => hash('xxh128', $name . json_encode($profile->toArray())),
    ];
    $script = asset('vendor/laranail/multistorage/assets/js/component.js');
@endphp
<div id="{{ $id }}" data-laranail-multistorage="{{ json_encode($settings) }}" {{ $attributes->class('laranail-multistorage') }}>
    <label>
        <span data-label>{{ $slot->isEmpty() ? 'Choose files or drop them here' : $slot }}</span>
        <input type="file" data-input accept="{{ implode(',', $profile->allowedMimeTypes) }}" @if ($multiple) multiple @endif>
    </label>
    <ul data-list></ul>
    <p data-status role="status" aria-live="polite"></p>
    <div data-values></div>
</div>
@once
    <script type="module" src="{{ $script }}" @if ($nonce) nonce="{{ $nonce }}" @endif></script>
@endonce
