<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Training Report {{ $data['document_number'] }}</title>
    @include('pdf.documents._styles', ['paperSize' => 'a4', 'orientation' => 'portrait'])
</head>
<body>
    <div class="header">
        <div class="header-left">
            <div class="school">{{ $data['header_text'] ?: 'Sri Shiridi Sai Driving School' }}</div>
            <div class="meta">Enrollment Training &amp; Completion Summary</div>
        </div>
        <div class="header-right">
            <div class="doc-title">{{ $data['document_title'] }}</div>
            <div class="meta">{{ $data['document_number'] }} (v{{ $data['version_number'] }} • TPL v{{ $data['template_version'] }})</div>
            <div class="meta">Issued: {{ $data['issued_at'] }} (IST)</div>
        </div>
    </div>

    <div class="grid">
        <div class="col">
            <div class="field-label">Student</div>
            <div class="field-value">{{ $data['student']['full_name'] }}</div>
            <div class="field-label">Course</div>
            <div class="field-value">{{ $data['enrollment']['course_name'] }} ({{ $data['enrollment']['transmission_type'] }})</div>
            <div class="field-label">Completion Status</div>
            <div class="field-value">{{ $data['enrollment']['status_label'] }} @if(!empty($data['enrollment']['completed_at'])) ({{ $data['enrollment']['completed_at'] }}) @endif</div>
        </div>
        <div class="col">
            <div class="field-label">Registration Number</div>
            <div class="field-value">{{ $data['enrollment']['registration_number'] }}</div>
            <div class="field-label">Validity Window</div>
            <div class="field-value">{{ $data['enrollment']['commencement_date'] }} to {{ $data['enrollment']['expiry_date'] }}</div>
            <div class="field-label">Total Verified Training</div>
            <div class="field-value">{{ $data['total_verified_sessions'] ?? 0 }} sessions / {{ $data['total_verified_minutes'] ?? 0 }} minutes</div>
        </div>
    </div>

    <div class="section-title">Component-Wise Training Progress</div>
    <table class="tbl">
        <thead>
            <tr>
                <th>Component</th>
                <th>Status</th>
                <th class="right">Sessions</th>
                <th class="right">Actual Duration (m)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['progress'] ?? [] as $comp)
                <tr>
                    <td>{{ $comp['name'] }}</td>
                    <td>{{ !$comp['is_applicable'] ? 'Not Applicable' : ($comp['met'] ? 'Requirement Met' : 'In Progress') }}</td>
                    <td class="right">{{ $comp['is_applicable'] ? $comp['completed_sessions'].' / '.$comp['required_sessions'] : '—' }}</td>
                    <td class="right">{{ $comp['is_applicable'] ? $comp['completed_minutes'].' / '.$comp['required_minutes'] : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="footer">
        <div class="header-left">{{ $data['footer_text'] ?: 'Progress derived from verified attendance and actual durations.' }}</div>
        <div class="header-right">Issued by: {{ $data['issued_by'] }}</div>
    </div>
</body>
</html>
