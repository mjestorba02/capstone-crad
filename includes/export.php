<?php
/*
|--------------------------------------------------------------------------
| CSV / PDF EXPORT ENGINE
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/** Prevents spreadsheet formula injection (=, +, -, @ at the start of a cell). */
function crad_csv_cell($value): string
{
    $value = (string) ($value ?? '');
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($value)) {
        return "'" . $value;
    }

    return $value;
}

function crad_export_filename(string $base, string $extension): string
{
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $base), '-')) ?: 'export';

    return $slug . '-' . date('Y-m-d-His') . '.' . $extension;
}

function crad_export_csv(string $title, array $headers, array $rows, array $summary = []): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . crad_export_filename($title, 'csv') . '"');
    header('Cache-Control: no-store');

    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ₱ and accents correctly
    fputcsv($output, array_map('crad_csv_cell', $headers));
    foreach ($rows as $row) {
        fputcsv($output, array_map('crad_csv_cell', array_values($row)));
    }
    if ($summary) {
        fputcsv($output, []);
        foreach ($summary as $label => $value) {
            fputcsv($output, [crad_csv_cell($label), crad_csv_cell($value)]);
        }
    }
    fclose($output);
    exit;
}

function crad_export_pdf(string $title, array $headers, array $rows, array $meta = [], array $summary = []): void
{
    $h = static fn($value) => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');

    $logoPath = __DIR__ . '/../logo.png';
    $logo = is_file($logoPath)
        ? '<img src="data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath)) . '" class="logo">'
        : '';

    $user = crad_current_user();
    $generatedBy = trim(($user['full_name'] ?? 'CRAD User') . ' (' . ($user['role'] ?? '') . ')');

    $metaHtml = '';
    foreach ($meta as $label => $value) {
        if ($value === '' || $value === null) {
            continue;
        }
        $metaHtml .= '<span><b>' . $h($label) . ':</b> ' . $h($value) . '</span>';
    }

    $head = '';
    foreach ($headers as $header) {
        $head .= '<th>' . $h($header) . '</th>';
    }

    $body = '';
    foreach ($rows as $row) {
        $body .= '<tr>';
        foreach (array_values($row) as $cell) {
            $body .= '<td>' . nl2br($h($cell)) . '</td>';
        }
        $body .= '</tr>';
    }
    if ($body === '') {
        $body = '<tr><td colspan="' . max(1, count($headers)) . '" class="empty">No records match the selected filters.</td></tr>';
    }

    $summaryHtml = '';
    if ($summary) {
        $summaryHtml = '<table class="summary">';
        foreach ($summary as $label => $value) {
            $summaryHtml .= '<tr><th>' . $h($label) . '</th><td>' . $h($value) . '</td></tr>';
        }
        $summaryHtml .= '</table>';
    }

    $fontSize = count($headers) > 8 ? '8px' : (count($headers) > 5 ? '9px' : '10px');
    $orientation = count($headers) > 5 ? 'landscape' : 'portrait';

    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>
        @page { margin: 90px 32px 50px 32px; }
        body { font-family: DejaVu Sans, Arial, sans-serif; color: #1f2a3d; font-size: ' . $fontSize . '; }
        header { position: fixed; top: -72px; left: 0; right: 0; height: 62px; border-bottom: 2px solid #173b78; }
        header .logo { height: 46px; float: left; margin-right: 10px; }
        header .org { font-size: 13px; font-weight: bold; color: #173b78; margin-top: 6px; }
        header .sub { font-size: 9px; color: #5b6779; }
        footer { position: fixed; bottom: -34px; left: 0; right: 0; font-size: 8px; color: #7a8794; border-top: 1px solid #dfe6eb; padding-top: 4px; }
        h1 { font-size: 16px; margin: 0 0 4px; color: #173b78; }
        .meta { margin: 0 0 10px; color: #5b6779; font-size: 9px; }
        .meta span { margin-right: 14px; display: inline-block; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #173b78; color: #fff; text-align: left; padding: 5px 6px; font-weight: bold; }
        table.data td { padding: 4px 6px; border-bottom: 1px solid #e3e8ef; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f5f8fc; }
        td.empty { text-align: center; color: #7a8794; padding: 16px; }
        table.summary { margin-top: 14px; border-collapse: collapse; }
        table.summary th { text-align: left; padding: 3px 12px 3px 0; color: #5b6779; }
        table.summary td { padding: 3px 0; font-weight: bold; }
    </style></head><body>
    <header>' . $logo . '<div class="org">CRAD OFFICE PORTAL</div><div class="sub">College Registrar &amp; Admissions · Research Administration</div></header>
    <footer><span>Generated ' . $h(date('F j, Y g:i A')) . ' by ' . $h($generatedBy) . ' · Confidential</span></footer>
    <h1>' . $h($title) . '</h1>
    <div class="meta"><span><b>Records:</b> ' . count($rows) . '</span>' . $metaHtml . '</div>
    <table class="data"><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table>
    ' . $summaryHtml . '
    </body></html>';

    $options = new Options();
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('tempDir', sys_get_temp_dir());

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', $orientation);
    $dompdf->render();

    // Page numbers (bottom right of every page)
    $canvas = $dompdf->getCanvas();
    $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
    $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 30, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7, [0.48, 0.53, 0.58]);
    $dompdf->stream(crad_export_filename($title, 'pdf'), ['Attachment' => true]);
    exit;
}
