<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance Report {{ $data['document_number'] }}</title>
    @include('pdf.documents._styles', ['paperSize' => 'a4', 'orientation' => 'portrait'])
</head>
<body>
    <div class="header">
        <div class="header-left">
            <div class="school">{{ $data['header_text'] ?: 'Sri Shiridi Sai Driving School' }}</div>
            <div class="meta">Verified Attendance &amp; Correction Report</div>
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
            <div class="field-value">{{ $data['enrollment']['course_name'] }}</div>
        </div>
        <div class="col">
            <div class="field-label">Registration Number</div>
            <div class="field-value">{{ $data['enrollment']['registration_number'] }}</div>
            <div class="field-label">Validity</div>
            <div class="field-value">{{ $data['enrollment']['commencement_date'] }} to {{ $data['enrollment']['expiry_date'] }}</div>
        </div>
    </div>

    <div class="section-title">Component Progress (Verified Attendance Only)</div>
    <table class="tbl">
        <thead>
            <tr>
                <th>Component</th>
                <th>Applicability</th>
                <th class="right">Sessions</th>
                <th class="right">Actual Minutes</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['progress'] ?? [] as $comp)
                <tr>
                    <td>{{ $comp['name'] }}</td>
                    <td>{{ $comp['is_applicable'] ? 'Applicable' : 'Not Applicable' }}</td>
                    <td class="right">{{ $comp['is_applicable'] ? $comp['completed_sessions'].' / '.$comp['required_sessions'] : '—' }}</td>
                    <td class="right">{{ $comp['is_applicable'] ? $comp['completed_minutes'].' / '.$comp['required_minutes'] : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="section-title">Session Attendance History</div>
    <table class="tbl">
        <thead>
            <tr>
                <th>Date</th>
                <th>Time (IST)</th>
                <th>Component</th>
                <th>Status</th>
                <th class="right">Duration (m)</th>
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
                <tr><td colspan="5">No attendance records.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if(!empty($data['corrections']))
        <div class="section-title">Attendance Correction Audit History</div>
        <table class="tbl">
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Change</th>
                    <th>Reason</th>
                    <th>By</th>
                </tr>
            </thead>
            <tbody>
                @foreach($data['corrections'] as $c)
                    <tr>
                        <td>{{ $c['at'] }}</td>
                        <td>{{ $c['previous'] }} -> {{ $c['new'] }}</td>
                        <td>{{ $c['reason'] }}</td>
                        <td>{{ $c['by'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        <div class="header-left">{{ $data['footer_text'] ?: 'Absent and cancelled sessions do not count toward training.' }}</div>
        <div class="header-right">Issued by: {{ $data['issued_by'] }}</div>
    </div>
</body>
</html>
