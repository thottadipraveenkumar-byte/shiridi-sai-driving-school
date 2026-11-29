<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admission Form {{ $data['document_number'] }}</title>
    @include('pdf.documents._styles', ['paperSize' => 'a4', 'orientation' => 'portrait'])
</head>
<body>
    <div class="header">
        <div class="header-left">
            <div class="school">{{ $data['header_text'] ?: 'Sri Shiridi Sai Driving School' }}</div>
            <div class="meta">Official Enrollment Admission Record</div>
        </div>
        <div class="header-right">
            <div class="doc-title">{{ $data['document_title'] }}</div>
            <div class="meta">{{ $data['document_number'] }} (v{{ $data['version_number'] }} • TPL v{{ $data['template_version'] }})</div>
            <div class="meta">Issued: {{ $data['issued_at'] }} (IST)</div>
        </div>
    </div>

    <div class="section-title">Student Details</div>
    <div class="grid">
        <div class="col">
            <div class="field-label">Full Name</div>
            <div class="field-value">{{ $data['student']['full_name'] }}</div>
            <div class="field-label">Phone</div>
            <div class="field-value">{{ $data['student']['phone'] ?? '—' }}</div>
            <div class="field-label">Date of Birth</div>
            <div class="field-value">{{ $data['student']['date_of_birth'] ?? '—' }}</div>
        </div>
        <div class="col">
            <div class="field-label">Emergency Contact</div>
            <div class="field-value">{{ $data['student']['emergency_contact_name'] ?? '—' }} ({{ $data['student']['emergency_contact_phone'] ?? '—' }})</div>
            <div class="field-label">Address</div>
            <div class="field-value">{{ $data['student']['address'] ?? '—' }}</div>
        </div>
    </div>

    <div class="section-title">Enrollment Snapshot</div>
    <div class="grid">
        <div class="col">
            <div class="field-label">Registration Number</div>
            <div class="field-value">{{ $data['enrollment']['registration_number'] }}</div>
            <div class="field-label">Course</div>
            <div class="field-value">{{ $data['enrollment']['course_code'] }} — {{ $data['enrollment']['course_name'] }}</div>
        </div>
        <div class="col">
            <div class="field-label">Snapshotted Fee</div>
            <div class="field-value">Rs. {{ $data['enrollment']['fee_snapshot'] }}</div>
            <div class="field-label">Simulator Applicability</div>
            <div class="field-value">{{ $data['enrollment']['simulator_included'] ? 'Included (Applicable)' : 'Not Applicable' }}</div>
        </div>
    </div>

    <div class="section-title">Applicable Course Requirements</div>
    <table class="tbl">
        <thead>
            <tr>
                <th>Component</th>
                <th>Applicability</th>
                <th class="right">Required Sessions</th>
                <th class="right">Required Minutes</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['progress'] ?? [] as $comp)
                <tr>
                    <td>{{ $comp['name'] }}</td>
                    <td>{{ $comp['is_applicable'] ? 'Applicable' : 'Not Applicable' }}</td>
                    <td class="right">{{ $comp['is_applicable'] ? $comp['required_sessions'] : '—' }}</td>
                    <td class="right">{{ $comp['is_applicable'] ? $comp['required_minutes'] : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        <div class="header-left">{{ $data['footer_text'] ?: 'Validity: '.$data['enrollment']['validity_days'].' calendar days from first verified attended lesson.' }}</div>
        <div class="header-right">Issued by: {{ $data['issued_by'] }}</div>
    </div>
</body>
</html>
