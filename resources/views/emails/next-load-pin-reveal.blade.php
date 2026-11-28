<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Next Load code</title>
</head>
<body>
    <h1>Next Load code</h1>
    <p>A manager requested this supplier code. It is not shown in the browser.</p>
    <dl>
        <dt>Reference</dt>
        <dd>{{ $order->reference }}</dd>
        <dt>Next Load id</dt>
        <dd>{{ $order->next_load_order_id ?? '—' }}</dd>
        <dt>Product</dt>
        <dd>{{ $order->product_name }}</dd>
        <dt>Requested by</dt>
        <dd>{{ $actor }}</dd>
        <dt>Reason</dt>
        <dd>{{ $reason }}</dd>
        <dt>Serial</dt>
        <dd style="font-family: monospace;">{{ $serial ?: '—' }}</dd>
        <dt>PIN / code</dt>
        <dd style="font-family: monospace; font-size: 18px; letter-spacing: 1px;">{{ $pin }}</dd>
    </dl>
</body>
</html>
