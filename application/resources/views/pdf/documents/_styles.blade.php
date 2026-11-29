<style>
    @page { size: {{ $paperSize ?? 'a4' }} {{ $orientation ?? 'portrait' }}; margin: 12mm; }
    body { font-family: DejaVu Sans, sans-serif; color: #0f172a; font-size: 10.5px; line-height: 1.45; margin: 0; }
    .header { border-bottom: 2px solid #1e293b; padding-bottom: 8px; margin-bottom: 12px; display: table; width: 100%; }
    .header-left { display: table-cell; vertical-align: middle; }
    .header-right { display: table-cell; text-align: right; vertical-align: middle; }
    .school { font-size: 15px; font-weight: bold; color: #1e293b; }
    .doc-title { font-size: 12px; font-weight: bold; color: #d97706; text-transform: uppercase; letter-spacing: 0.4px; }
    .meta { font-size: 9px; color: #64748b; }
    .section-title { font-size: 11px; font-weight: bold; color: #1e293b; margin: 12px 0 6px; border-bottom: 1px solid #e2e8f0; padding-bottom: 3px; }
    .grid { display: table; width: 100%; margin-bottom: 8px; }
    .col { display: table-cell; width: 50%; vertical-align: top; padding-right: 10px; }
    .field-label { font-size: 8.5px; color: #64748b; text-transform: uppercase; }
    .field-value { font-weight: bold; margin-bottom: 5px; }
    table.tbl { width: 100%; border-collapse: collapse; margin-top: 6px; }
    table.tbl th, table.tbl td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; }
    table.tbl th { background-color: #f1f5f9; font-size: 9px; text-transform: uppercase; }
    .right { text-align: right !important; }
    .footer { margin-top: 14px; border-top: 1px solid #e2e8f0; padding-top: 6px; font-size: 8.5px; color: #64748b; display: table; width: 100%; }
</style>
