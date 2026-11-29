<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Final Payment Summary {{ $data['document_number'] }}</title>
    @include('pdf.documents._styles', ['paperSize' => 'a5', 'orientation' => 'landscape'])
</head>
<body>
    <div class="header">
        <div class="header-left">
            <div class="school">{{ $data['header_text'] ?: 'Sri Shiridi Sai Driving School' }}</div>
            <div class="meta">Enrollment Financial Statement</div>
        </div>
        <div class="header-right">
            <div class="doc-title">{{ $data['document_title'] }}</div>
            <div class="meta">{{ $data['document_number'] }} (v{{ $data['version_number'] }} • TPL v{{ $data['template_version'] }})</div>
        </div>
    </div>

    @php $fs = $data['financial_summary']; @endphp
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
            <div class="field-label">Settlement Status</div>
            <div class="field-value">{{ $fs['is_settled'] ? 'Settled (Rs. 0.00 Balance)' : 'Balance Outstanding: Rs. '.$fs['outstanding_balance'] }}</div>
        </div>
    </div>

    <table class="tbl">
        <thead>
            <tr>
                <th>Item</th>
                <th class="right">Amount (INR)</th>
            </tr>
        </thead>
        <tbody>
            <tr><td>Original Invoiced Fee ({{ $fs['invoice_count'] }} invoice(s))</td><td class="right">Rs. {{ $fs['original_amount'] }}</td></tr>
            <tr><td>Approved Discounts</td><td class="right">- Rs. {{ $fs['discount_total'] }}</td></tr>
            <tr><td>Net Adjustments</td><td class="right">Rs. {{ $fs['net_adjustments'] }}</td></tr>
            <tr><td><strong>Net Payable</strong></td><td class="right"><strong>Rs. {{ $fs['net_payable'] }}</strong></td></tr>
            <tr><td>Total Refunds Processed</td><td class="right">Rs. {{ $fs['refunded_total'] }}</td></tr>
            <tr><td>Final Collected (Net)</td><td class="right">Rs. {{ $fs['net_collected'] }}</td></tr>
            <tr><td><strong>Outstanding Balance</strong></td><td class="right"><strong>Rs. {{ $fs['outstanding_balance'] }}</strong></td></tr>
        </tbody>
    </table>

    <div class="footer">
        <div class="header-left">{{ $data['footer_text'] ?: 'Derived from verified Finance Ledger records.' }}</div>
        <div class="header-right">Issued: {{ $data['issued_at'] }} (IST)</div>
    </div>
</body>
</html>
