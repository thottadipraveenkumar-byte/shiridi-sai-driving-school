# Document Management

Documents must support preview, generate, download and print using a shared-hosting-compatible pure-PHP PDF engine (DomPDF, avoiding headless Chromium/wkhtmltopdf dependencies). Admin manages templates, branding, layout and versions. Student access is limited to their own issued documents. Issuance should preserve a snapshot/version of the template and relevant data, with dates formatted in `Asia/Kolkata`.

## Formats
- Form-14: A4 Portrait
- Admission Form: A4 Portrait
- Attendance Report: A4 Portrait
- Training Report: A4 Portrait
- Invoice: A5 Landscape
- Payment Receipt: A5 Landscape
- Final Payment Summary: A5 Landscape
- Completion Certificate: A4 Landscape

Completion certificates only after completion validation. Document generation and issuance are auditable. Template changes should not silently alter previously issued documents.
