<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice {{ $data['invoice']['invoice_number'] ?? $data['document_number'] }}</title>
    @include('pdf.documents._styles', ['paperSize' => 'a5', 'orientation' => 'landscape'])
</head>
<body>
    <div class="header">
        <div class="header-left">
            <div class="school">{{ $data['header_text'] ?: 'Sri Shiridi Sai Driving School' }}</div>
            <div class="meta">Course Fee Invoice</div>
        </div>
        <div class="header-right">
            <div class="doc-title">{{ $data['invoice']['invoice_number'] }}</div>
            <div class="meta">{{ $data['document_number'] }} • TPL v{{ $data['template_version'] }} • {{ $data['invoice']['status_label'] }}</div>
        </div>
    </div>

    <div class="grid">
        <div class="col">
            <div class="field-label">Student</div>
            <div class="field-value">{{ $data['student']['full_name'] }}</div>
            <div class="field-label">Course</div>
            <div class="field-value">{{ $data['enrollment']['course_name'] }}</div>
        </div>
        <div class="col">
            <div class="field-label">Registration Number</div>
            <div class="field-value">{{ $data['enrollment']['registration_number'] }}</div>
            <div class="field-label">Invoice Date</div>
            <div class="field-value">{{ $data['invoice']['invoice_date'] }}</div>
        </div>
    </div>

    @php $sum = $data['invoice']['summary']; @endphp
    <table class="tbl">
        <thead>
            <tr>
                <th>Ledger Summary</th>
                <th class="right">Amount (INR)</th>
            </tr>
        </thead>
        <tbody>
            <tr><td>Original Course Fee</td><td class="right">Rs. {{ $sum['original_amount'] }}</td></tr>
            <tr><td>Approved Discounts</td><td class="right">- Rs. {{ $sum['discount_total'] }}</td></tr>
            <tr><td>Adjustments (Debit / Credit)</td><td class="right">+ Rs. {{ $sum['debit_adjustments'] }} / - Rs. {{ $sum['credit_adjustments'] }}</td></tr>
            <tr><td><strong>Net Payable</strong></td><td class="right"><strong>Rs. {{ $sum['net_payable'] }}</strong></td></tr>
            <tr><td>Net Collected (Payments - Refunds)</td><td class="right">Rs. {{ $sum['net_collected'] }}</td></tr>
            <tr><td><strong>Outstanding Balance</strong></td><td class="right"><strong>Rs. {{ $sum['outstanding_balance'] }}</strong></td></tr>
        </tbody>
    </table>

    <div class="footer">
        <div class="header-left">{{ $data['footer_text'] ?: 'Generated from Finance Ledger' }}</div>
        <div class="header-right">Issued: {{ $data['issued_at'] }} (IST)</div>
    </div>
</body>
</html>
