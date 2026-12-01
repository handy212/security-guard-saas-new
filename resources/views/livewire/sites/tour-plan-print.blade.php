<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $tourPlan->name }} · Tour plan</title>
    <style>
        @page { size: landscape; margin: 12mm; }
        body { margin: 1.5rem; color: #18181b; font: 14px/1.5 system-ui, sans-serif; }
        h1 { margin-bottom: .25rem; }
        p { margin: .25rem 0; }
        .data-table-heading { margin-top: 1rem; font-weight: 600; }
        table { width: 100%; margin-top: .5rem; border-collapse: collapse; }
        th, td { padding: .5rem; border: 1px solid #d4d4d8; }
        th { text-align: left; }
        .text-center { text-align: center; }
        .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
        @media print {
            body { margin: 0; }
            button { display: none; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <button type="button" onclick="window.print()">Print plan</button>
    <h1>{{ $tourPlan->name }}</h1>
    <p>{{ $site->name }} · {{ $tourPlan->begin_on->toDateString() }} to {{ $tourPlan->end_on->toDateString() }}</p>
    @if ($checkpoints)
        <p><strong>Checkpoints</strong> {{ implode(', ', $checkpoints) }}</p>
    @endif
    @if ($tourPlan->week_rest)
        <p><strong>Weekly rest days</strong> {{ implode(', ', array_map(fn ($day) => $days[$day], $tourPlan->week_rest)) }}</p>
    @endif
    @if ($tourPlan->special_rest)
        <p><strong>Special rest dates</strong> {{ implode(', ', $tourPlan->special_rest) }}</p>
    @endif
    @include('livewire.sites.tour-plan-schedule-table', ['planName' => $tourPlan->name])
</body>
</html>
