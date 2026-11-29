<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Form-14 {{ $data['document_number'] }}</title>
    @include('pdf.documents._styles', ['paperSize' => 'a4', 'orientation' => 'portrait'])
</head>
<body>
    <div class="header">
        <div class="header-left">
            <div class="school">{{ $data['header_text'] ?: 'Sri Shiridi Sai Driving School' }}</div>
            <div class="meta">Training Register &amp; Form-14 Summary</div>
        </div>
        <div class="header-right">
            <div class="doc-title">{{ $data['document_title'] }}</div>
            <div class="meta">{{ $data['document_number'] }} (v{{ $data['version_number'] }} • TPL v{{ $data['template_version'] }})</div>
            <div class="meta">Issued: {{ $data['issued_at'] }} (IST)</div>
        </div>
    </div>

    @if(!empty($data['body_intro']))
        <p>{{ $data['body_intro'] }}</p>
    @endif

    <div class="section-title">Trainee &amp; Enrollment Record</div>
    <div class="grid">
        <div class="col">
            <div class="field-label">Trainee Name</div>
            <div class="field-value">{{ $data['student']['full_name'] }}</div>
            <div class="field-label">Date of Birth</div>
            <div class="field-value">{{ $data['student']['date_of_birth'] ?? '—' }}</div>
            <div class="field-label">Address</div>
            <div class="field-value">{{ $data['student']['address'] ?? '—' }}</div>
        </div>
        <div class="col">
            <div class="field-label">Registration Number</div>
            <div class="field-value">{{ $data['enrollment']['registration_number'] }}</div>
            <div class="field-label">Course &amp; Transmission</div>
            <div class="field-value">{{ $data['enrollment']['course_name'] }} ({{ $data['enrollment']['transmission_type'] }})</div>
            <div class="field-label">Commencement / Expiry</div>
            <div class="field-value">{{ $data['enrollment']['commencement_date'] }} to {{ $data['enrollment']['expiry_date'] }}</div>
        </div>
    </div>

    <div class="section-title">Verified Training Log</div>
    <table class="tbl">
        <thead>
            <tr>
                <th>Date</th>
                <th>Time (IST)</th>
                <th>Component</th>
                <th>Status</th>
                <th class="right">Verified Minutes</th>
            </tr>
        </thead>
        <tbody>
            @forelse($data['sessions'] ?? [] as $s)
                <tr>
                    <td>{{ $s['date'] }}</td>
                    <td>{{ $s['time'] }}</td>
                    <td>{{ $s['component'] }}</td>
                    <td>{{ $s['status'] }}</td>
                    <td class="right">{{ $s['actual_minutes'] }}</td>
                </tr>
            @empty
                <tr><td colspan="5">No verified attendance sessions recorded.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        <div class="header-left">{{ $data['footer_text'] ?: 'Issued by: '.$data['issued_by'] }}</div>
        <div class="header-right">Status: {{ $data['enrollment']['status_label'] }}</div>
    </div>
</body>
</html>
