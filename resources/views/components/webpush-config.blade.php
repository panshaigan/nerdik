@if (filled(config('webpush.vapid.public_key')))
@php
    $nerdikWebPushClient = [
        'public_key' => config('webpush.vapid.public_key'),
        'store_url' => route('push-subscriptions.store', [], false),
        'destroy_url' => route('push-subscriptions.destroy', [], false),
    ];
@endphp
<script>
    window.__nerdikWebPushConfig = @json($nerdikWebPushClient);
</script>
@endif