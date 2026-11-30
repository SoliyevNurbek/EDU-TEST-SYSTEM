<!DOCTYPE html>
<html lang="uz">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 36px 36px 48px 36px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1f2333; }
        .header { border-bottom: 2px solid #4f46e5; padding-bottom: 8px; margin-bottom: 14px; }
        .brand { color: #4f46e5; font-size: 9px; letter-spacing: 1px; text-transform: uppercase; }
        h1 { font-size: 17px; margin: 4px 0 2px; }
        .meta { color: #6b7080; font-size: 9px; }
        h2 { font-size: 12px; margin: 16px 0 6px; color: #2c2f45; }
        .stats { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 6px; }
        .stats td { background: #f2f3fb; border-radius: 6px; padding: 8px; width: 25%; }
        .stats .label { color: #6b7080; font-size: 8px; text-transform: uppercase; }
        .stats .value { font-size: 15px; font-weight: bold; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #eef0fa; text-align: left; font-size: 8.5px; text-transform: uppercase; color: #4a4e66; padding: 5px 6px; }
        table.data td { border-bottom: 1px solid #e4e6ef; padding: 5px 6px; }
        table.data tr:nth-child(even) td { background: #fafbfe; }
        table.data .num, .num { text-align: right; white-space: nowrap; }
        .pass { color: #0f8a55; font-weight: bold; }
        .fail { color: #c2362f; font-weight: bold; }
        .bar { background: #e7e8f3; height: 6px; width: 120px; border-radius: 3px; }
        .bar span { display: block; background: #4f46e5; height: 6px; border-radius: 3px; }
        .empty { color: #6b7080; padding: 10px 0; }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">{{ $institutionName }}</div>
        <h1>{{ $title }}</h1>
        <div class="meta">Tayyorlandi: {{ $generatedAt }}@isset($subtitle) · {{ $subtitle }}@endisset</div>
    </div>
    @yield('content')
</body>
</html>
