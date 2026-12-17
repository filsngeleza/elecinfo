<style>
    @font-face { font-family: 'Sora'; font-weight: 700; src: url('{{ $fontDir }}/Sora-Bold.ttf') format('truetype'); }
    @font-face { font-family: 'Sora'; font-weight: 600; src: url('{{ $fontDir }}/Sora-SemiBold.ttf') format('truetype'); }
    @page { margin: 20mm 20mm 28mm 20mm; }
    body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 9.5pt; color: #0C1E26; line-height: 1.4; }
    h1, h2, h3, .sora { font-family: 'Sora', 'DejaVu Sans', sans-serif; }
    h1 { font-size: 18pt; color: #0B5E33; margin: 0; letter-spacing: .5pt; }
    h3 { font-size: 10pt; margin: 18px 0 6px; color: #0B5E33; }
    .muted { color: #5E6B73; }
    .head td { vertical-align: top; }
    .box { background: #EEF2EF; padding: 10px 12px; border-radius: 6px; }
    .cap { font-size: 8pt; text-transform: uppercase; letter-spacing: 1px; color: #5E6B73; }
    table.items { width: 100%; border-collapse: collapse; margin-top: 18px; }
    table.items th { background: #0B5E33; color: #fff; font-weight: bold; font-size: 8.5pt; text-align: left; padding: 7px 6px; }
    table.items td { border-bottom: 1px solid #D5DDD8; padding: 7px 6px; vertical-align: top; }
    .r { text-align: right; white-space: nowrap; }
    table.totals { width: 50%; margin-left: 50%; border-collapse: collapse; margin-top: 10px; }
    table.totals td { padding: 5px 6px; }
    table.totals .grand td { background: #0C1E26; color: #fff; font-weight: bold; font-size: 11pt; }
    table.plan { width: 100%; border-collapse: collapse; }
    table.plan td { padding: 5px 6px; border-bottom: 1px solid #D5DDD8; }
    .footer { position: fixed; bottom: -18mm; left: 0; right: 0; border-top: 2px solid #1A8C44; padding-top: 6px; font-size: 7.5pt; color: #5E6B73; text-align: center; }
    .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; background: #F2A007; color: #0C1E26; font-size: 8pt; font-weight: bold; }
    .sign td { width: 50%; vertical-align: top; padding-top: 6px; }
</style>
