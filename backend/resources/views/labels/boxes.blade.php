<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: {{ $sheet ? '10mm 9mm' : '0' }}; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #0a1f4d; }
    table { border-collapse: separate; border-spacing: {{ $sheet ? '2mm' : '0' }}; }
    td.label { width: {{ $sheet ? '90mm' : '112mm' }}; height: {{ $sheet ? '40mm' : '50mm' }}; padding: {{ $sheet ? '3mm' : '4mm' }}; vertical-align: top; }
    .sheet td.label { border: 0.3mm dashed #9fb8de; }
    .sheet td.empty { border: 0; }
    .qr { width: {{ $sheet ? '32mm' : '44mm' }}; height: {{ $sheet ? '32mm' : '44mm' }}; }
    .ref { font-family: 'DejaVu Sans Mono', monospace; font-weight: bold; font-size: {{ $sheet ? '10.5pt' : '13pt' }}; }
    .title { font-size: {{ $sheet ? '8.5pt' : '10pt' }}; margin-top: 1.5mm; }
    .meta { font-size: {{ $sheet ? '7.5pt' : '8.5pt' }}; color: #4a5a78; margin-top: 1.5mm; }
    .brand { font-size: 6.5pt; color: #4a5a78; margin-top: 2mm; }
    tr { page-break-inside: avoid; }
</style>
</head>
<body class="{{ $sheet ? 'sheet' : '' }}"><table>
@foreach ($labels->chunk($sheet ? 2 : 1) as $row)
<tr>
@foreach ($row as $label)
<td class="label"><table style="border-spacing: 0"><tr>
<td style="vertical-align: top; padding-right: 3mm"><img class="qr" src="{{ $label['qr'] }}" alt=""></td>
<td style="vertical-align: top">
<div class="ref">{{ $label['reference'] }}</div>
<div class="title">{{ $label['title'] }}</div>
<div class="meta">Service {{ $label['service'] }}</div>
<div class="meta">{{ $label['location'] }}</div>
<div class="brand">DCS · DocFlow</div>
</td>
</tr></table></td>
@endforeach
@if ($sheet && $row->count() < 2)<td class="label empty"></td>@endif
</tr>
@endforeach
</table></body>
</html>
