<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $headline }}</title>
</head>
<body>
    <h1>{{ $headline }}</h1>
    <dl>
        @foreach ($details as $label => $value)
            <dt>{{ $label }}</dt>
            <dd>{{ $value === null || $value === '' ? '—' : $value }}</dd>
        @endforeach
    </dl>
    <p>This message never includes a gift card code or PIN.</p>
</body>
</html>
