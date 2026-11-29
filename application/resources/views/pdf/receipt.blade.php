<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payment Receipt {{ $data['receipt_number'] }}</title>
    <style>
        @page { size: A5 landscape; margin: 12mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #0f172a; font-size: 11px; margin: 0; }
        .header { border-bottom: 2px solid #1e293b; padding-bottom: 8px; margin-bottom: 12px; display: table; width: 100%; }
        .header-left { display: table-cell; vertical-align: middle; }
        .header-right { display: table-cell; text-align: right; vertical-align: middle; }
        .school-name { font-size: 16px; font-weight: bold; color: #1e293b; }
        .doc-title { font-size: 13px; font-weight: bold; color: #d97706; text-transform: uppercase; letter-spacing: 0.5px; }
        .grid { display: table; width: 100%; margin-bottom: 12px; }
        .col { display: table-cell; width: 50%; vertical-align: top; }
        .label { color: #64748b; font-size: 9px; text-transform: uppercase; }
        .value { font-weight: bold; margin-bottom: 6px; }
        table.summary { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.summary th, table.summary td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        table.summary th { background-color: #f1f5f9; font-size: 10px; text-transform: uppercase; }
        .right { text-align: right !important; }
        .footer { margin-top: 16px; font-size: 9px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 6px; display: table; width: 100%; }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-left">
            <div class="school-name">Sri Shiridi Sai Driving School</div>
            <div>Official Payment Receipt</div>
        </div>
        <div class="header-right">
            <div class="doc-title">{{ $data['receipt_number'] }}</div>
            <div>Issued: {{ $data['issued_at'] }} (IST)</div>
        </div>
    </div>

    <div class="grid">
        <div class="col">
            <div class="label">Student Name</div>
            <div class="value">{{ $data['student_name'] }}</div>
            <div class="label">Enrollment Registration No.</div>
            <div class="value">{{ $data['registration_number'] }}</div>
            <div class="label">Course</div>
            <div class="value">{{ $data['course_name'] }}</div>
        </div>
        <div class="col">
            <div class="label">Invoice Number</div>
            <div class="value">{{ $data['invoice_number'] }}</div>
            <div class="label">Payment Reference</div>
            <div class="value">{{ $data['payment_reference'] }}</div>
            <div class="label">Payment Date &amp; Method</div>
            <div class="value">{{ $data['payment_date'] }} — {{ $data['payment_method'] }} @if(!empty($data['external_reference'])) ({{ $data['external_reference'] }}) @endif</div>
        </div>
    </div>

    <table class="summary">
        <thead>
            <tr>
                <th>Description</th>
                <th class="right">Amount (INR)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Amount Received</td>
                <td class="right">Rs. {{ $data['amount_received'] }}</td>
            </tr>
            <tr>
                <td>Amount Allocated to {{ $data['invoice_number'] }}</td>
                <td class="right">Rs. {{ $data['amount_allocated'] }}</td>
            </tr>
            <tr>
                <td><strong>Remaining Invoice Balance</strong></td>
                <td class="right"><strong>Rs. {{ $data['remaining_balance'] }}</strong></td>
            </tr>
        </tbody>
    </table>

    <div class="footer">
        <div class="header-left">Recorded by: {{ $data['recorded_by'] }}</div>
        <div class="header-right">System-generated receipt from immutable ledger snapshot</div>
    </div>
</body>
</html>
