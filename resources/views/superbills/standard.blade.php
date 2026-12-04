{{-- The standard superbill (layout version 1): one US Letter page, drawn by dompdf from the superbill's snapshot.
     dompdf reads tables and simple CSS only (no flex or grid). --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Superbill {{ $number }}</title>
<style>
    @page { margin: 36px 40px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #1f2937; }
    h1 { font-size: 18px; margin: 0; color: #111827; }
    .muted { color: #6b7280; }
    .label { font-size: 8px; text-transform: uppercase; letter-spacing: .06em; color: #6b7280; margin: 0 0 3px; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .title { text-align: right; }
    .title .word { font-size: 20px; font-weight: bold; letter-spacing: .08em; color: #111827; }
    .boxes { margin-top: 14px; }
    .boxes td { vertical-align: top; width: 33.3%; padding: 8px 10px; border: 1px solid #e5e7eb; }
    .section { margin-top: 14px; }
    .grid th { font-size: 8px; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; text-align: left; border-bottom: 1px solid #d1d5db; padding: 5px 6px; }
    .grid td { border-bottom: 1px solid #f3f4f6; padding: 5px 6px; }
    .num { text-align: right; white-space: nowrap; }
    .totals { width: 45%; margin-left: 55%; margin-top: 8px; }
    .totals td { padding: 3px 6px; }
    .totals .sum td { border-top: 1px solid #d1d5db; font-weight: bold; }
    .sign { margin-top: 26px; }
    .sign td { vertical-align: bottom; }
    .line { border-top: 1px solid #9ca3af; padding-top: 3px; }
    .foot { margin-top: 18px; font-size: 8px; color: #6b7280; }
    .void { position: fixed; top: 300px; left: 60px; font-size: 90px; color: rgba(220, 38, 38, .15); transform: rotate(-30deg); font-weight: bold; }
</style>
</head>
<body>
@if ($voided)
    <div class="void">VOIDED</div>
@endif

<table class="head">
    <tr>
        <td>
            <h1>{{ $superbill['practice']['name'] }}</h1>
            @foreach ($superbill['practice']['address'] as $line)
                <div>{{ $line }}</div>
            @endforeach
            <div class="muted">
                {{ collect([$superbill['practice']['phone'], $superbill['practice']['email']])->filter()->implode(' · ') }}
            </div>
            <div class="muted">
                Tax ID {{ $superbill['practice']['ein'] }}@if ($superbill['practice']['npi']) · Group NPI {{ $superbill['practice']['npi'] }}@endif
            </div>
        </td>
        <td class="title">
            <div class="word">SUPERBILL</div>
            <div>{{ $number }} · Issued {{ $issuedOn }}</div>
            <div class="muted">Services {{ \Illuminate\Support\Carbon::parse($superbill['period']['starts_on'])->format('m/d/Y') }} – {{ \Illuminate\Support\Carbon::parse($superbill['period']['ends_on'])->format('m/d/Y') }}</div>
        </td>
    </tr>
</table>

<table class="boxes">
    <tr>
        <td>
            <p class="label">Client</p>
            <strong>{{ $superbill['client']['name'] }}</strong>
            <div>Date of birth {{ $superbill['client']['date_of_birth'] }}</div>
            @foreach ($superbill['client']['address'] as $line)
                <div>{{ $line }}</div>
            @endforeach
            @if ($superbill['client']['phone'])
                <div>{{ $superbill['client']['phone'] }}</div>
            @endif
        </td>
        <td>
            @foreach ($superbill['providers'] as $provider)
                <p class="label">{{ $provider['role'] }}</p>
                <strong>{{ $provider['name'] }}</strong>
                <div>NPI {{ $provider['npi'] }}</div>
                @if ($provider['license'])
                    <div>License {{ $provider['license'] }}</div>
                @endif
                @if ($provider['taxonomy'])
                    <div>Taxonomy {{ $provider['taxonomy'] }}</div>
                @endif
                @if (! $loop->last)
                    <div style="height: 6px"></div>
                @endif
            @endforeach
        </td>
        <td>
            <p class="label">Insurance</p>
            @if ($superbill['insurance'])
                <strong>{{ $superbill['insurance']['payer'] }}</strong>
                <div>Member ID {{ $superbill['insurance']['member_number'] }}</div>
                @if ($superbill['insurance']['group_number'])
                    <div>Group {{ $superbill['insurance']['group_number'] }}</div>
                @endif
            @else
                <div class="muted">The client adds their plan's details when they submit it.</div>
            @endif
        </td>
    </tr>
</table>

<div class="section">
    <p class="label">Diagnoses (ICD-10-CM)</p>
    <table class="grid">
        <tr><th style="width: 7%">Ptr</th><th style="width: 13%">Code</th><th>Description</th></tr>
        @foreach ($superbill['diagnoses'] as $diagnosis)
            <tr><td><strong>{{ $diagnosis['letter'] }}</strong></td><td>{{ $diagnosis['code'] }}</td><td>{{ $diagnosis['description'] }}</td></tr>
        @endforeach
    </table>
</div>

<div class="section">
    <p class="label">Services</p>
    <table class="grid">
        <tr>
            <th>Date</th><th>POS</th><th>CPT</th><th>Modifiers</th><th>Description</th><th>Dx ptr</th><th class="num">Units</th><th class="num">Minutes</th><th class="num">Fee</th><th class="num">Paid</th>
        </tr>
        @foreach ($superbill['lines'] as $line)
            <tr>
                <td>{{ $line['date'] }}</td>
                <td>{{ $line['place_of_service'] }}</td>
                <td>{{ $line['procedure_code'] }}</td>
                <td>{{ $line['modifiers'] }}</td>
                <td>{{ $line['procedure'] }}</td>
                <td>{{ $line['pointers'] }}</td>
                <td class="num">{{ $line['units'] }}</td>
                <td class="num">{{ $line['minutes'] }}</td>
                <td class="num">{{ money($line['fee_cents']) }}</td>
                <td class="num">{{ money($line['paid_cents']) }}</td>
            </tr>
        @endforeach
    </table>

    <table class="totals">
        <tr><td>Total charges</td><td class="num">{{ money($superbill['totals']['fee_cents']) }}</td></tr>
        <tr><td>Paid by the client</td><td class="num">{{ money($superbill['totals']['paid_cents']) }}</td></tr>
        <tr class="sum"><td>Balance</td><td class="num">{{ money($superbill['totals']['balance_cents']) }}</td></tr>
    </table>
</div>

@if ($superbill['pay_to'])
    <div class="section"><span class="label">Make payments to</span> {{ $superbill['pay_to'] }}</div>
@endif

@if ($superbill['signature'])
    <table class="sign">
        <tr>
            <td style="width: 55%"><div class="line">{{ $superbill['signature']['name'] }}</div><div class="muted">Provider signature</div></td>
            <td style="width: 10%"></td>
            <td><div class="line">{{ $superbill['signature']['date'] }}</div><div class="muted">Date</div></td>
        </tr>
    </table>
@endif

<div class="foot">
    @if ($superbill['footer'])
        <div>{{ $superbill['footer'] }}</div>
    @endif
    <div>This statement lists the services the client received and what they paid. Submit it to your insurance plan for out-of-network reimbursement. POS: place of service (11 office, 10 telehealth at home, 02 telehealth elsewhere). Modifier 95: video session.</div>
</div>
</body>
</html>
