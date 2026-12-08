<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18mm 15mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #0a1f4d; }
    h1 { font-size: 15pt; margin: 0 0 1mm; }
    .sub { color: #4a5a78; margin-bottom: 6mm; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 0.2mm solid #c8d3e6; padding: 1.5mm 2mm; text-align: left; vertical-align: top; }
    th { background: #eef2f7; font-size: 8pt; }
    .ref { font-family: 'DejaVu Sans Mono', monospace; white-space: nowrap; }
    h2 { font-size: 11pt; margin: 7mm 0 2mm; }
    .sign td { height: 18mm; }
    .foot { margin-top: 8mm; font-size: 7.5pt; color: #4a5a78; }
</style>
</head>
<body>
<h1>Bordereau d’élimination {{ $disposal->reference }}</h1>
<div class="sub">{{ $disposal->title }} · établi par {{ $disposal->creator->name ?? '—' }} le {{ $disposal->created_at->format('d/m/Y') }}
@if ($disposal->executed_at) · destruction constatée le {{ $disposal->executed_at->format('d/m/Y') }}@endif</div>

<h2>Validations</h2>
<table>
<tr><th>Valideur</th><th>Décision</th><th>Date</th><th>Motif</th></tr>
@foreach ($disposal->approvals->sortBy('decided_at') as $approval)
<tr>
<td>{{ $approval->approver->name ?? '—' }}</td>
<td>{{ $approval->decision === 'approuve' ? 'Approuvée' : 'Refusée' }}</td>
<td>{{ $approval->decided_at->format('d/m/Y H:i') }}</td>
<td>{{ $approval->comment }}</td>
</tr>
@endforeach
</table>

<h2>Éléments à détruire ({{ $disposal->items->count() }})</h2>
<table>
<tr><th>Référence</th><th>Intitulé</th><th>Service</th><th>Échéance</th></tr>
@foreach ($disposal->items->sortBy('reference') as $item)
<tr>
<td class="ref">{{ $item->reference }}</td>
<td>{{ $item->title }}</td>
<td>{{ $item->service }}</td>
<td>{{ $item->due_at->format('d/m/Y') }}</td>
</tr>
@endforeach
</table>

<h2>Constat de destruction</h2>
<table class="sign">
<tr><th>Date et mode de destruction</th><th>Nom et signature du responsable</th></tr>
<tr><td></td><td></td></tr>
</table>

<div class="foot">DocFlow DCS — bordereau généré le {{ now()->format('d/m/Y à H:i') }}. Les décisions et leurs motifs sont inscrits au journal d’audit.</div>
</body>
</html>
