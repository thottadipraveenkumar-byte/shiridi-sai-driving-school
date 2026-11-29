<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Completion Certificate {{ $data['certificate_number'] }}</title>
    <style>
        @page { size: a4 landscape; margin: 14mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #0f172a; margin: 0; }
        .frame { border: 4px solid #1e293b; padding: 24px 32px; }
        .inner-frame { border: 1.5px solid #d97706; padding: 26px 34px; text-align: center; }
        .school { font-size: 20px; font-weight: bold; color: #1e293b; letter-spacing: 0.6px; text-transform: uppercase; }
        .title { font-size: 26px; font-weight: bold; color: #d97706; margin: 14px 0 8px; letter-spacing: 1px; text-transform: uppercase; }
        .subtitle { font-size: 12px; color: #475569; margin-bottom: 18px; }
        .recipient { font-size: 22px; font-weight: bold; color: #0f172a; border-bottom: 1px solid #cbd5e1; display: inline-block; padding: 4px 28px; margin: 8px 0 14px; }
        .body-copy { font-size: 12.5px; line-height: 1.6; max-width: 680px; margin: 0 auto 22px; color: #1e293b; }
        .meta-table { width: 100%; border-collapse: collapse; margin-top: 18px; text-align: left; font-size: 10.5px; }
        .meta-table td { border-top: 1px solid #e2e8f0; padding: 8px 10px; }
        .label { font-size: 9px; color: #64748b; text-transform: uppercase; }
        .val { font-weight: bold; color: #0f172a; }
    </style>
</head>
<body>
    <div class="frame">
        <div class="inner-frame">
            <div class="school">{{ $data['header_text'] ?: 'Sri Shiridi Sai Driving School' }}</div>
            <div class="title">{{ $data['document_title'] ?: 'Certificate of Training Completion' }}</div>
            <div class="subtitle">Certificate No: <strong>{{ $data['certificate_number'] }}</strong> &bull; Document: {{ $data['document_number'] }} (v{{ $data['version_number'] }})</div>

            <div class="subtitle">This certifies that</div>
            <div class="recipient">{{ $data['student']['full_name'] }}</div>

            <div class="body-copy">
                {{ $data['body_intro'] ?: 'has successfully completed all applicable training components and verified duration requirements for the course below:' }}
                <br><br>
                <strong>{{ $data['enrollment']['course_name'] }}</strong> ({{ $data['enrollment']['category'] }} &bull; {{ ucfirst($data['enrollment']['transmission_type']) }})
            </div>

            <table class="meta-table">
                <tr>
                    <td>
                        <div class="label">Registration Number</div>
                        <div class="val">{{ $data['enrollment']['registration_number'] }}</div>
                    </td>
                    <td>
                        <div class="label">Training Period</div>
                        <div class="val">{{ $data['enrollment']['commencement_date'] }} to {{ $data['enrollment']['expiry_date'] }}</div>
                    </td>
                    <td>
                        <div class="label">Completion Validated</div>
                        <div class="val">{{ $data['enrollment']['completed_at'] }}</div>
                    </td>
                    <td>
                        <div class="label">Issued By &amp; Date (IST)</div>
                        <div class="val">{{ $data['issued_by'] }} &bull; {{ $data['issued_at'] }}</div>
                    </td>
                </tr>
            </table>

            <div class="subtitle" style="margin-top: 18px; margin-bottom: 0; font-size: 9.5px;">
                {{ $data['footer_text'] ?: 'Template Version '.$data['template_version'].' • Issued only after verified completion validation.' }}
            </div>
        </div>
    </div>
</body>
</html>
