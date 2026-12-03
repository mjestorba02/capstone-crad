<?php
/*
|--------------------------------------------------------------------------
| EXPORT BUTTONS
|--------------------------------------------------------------------------
| crad_export_buttons('payments', $_GET)  -> server-side dataset export
| crad_table_export_buttons('#grantTable', 'Research Grants', 'grants')
|                                          -> exports an on-screen table
*/

function crad_export_buttons(string $dataset, array $params = [], string $label = 'Export'): string
{
    unset($params['dataset'], $params['format'], $params['page'], $params['export']);
    $params = array_filter($params, static fn($value) => is_scalar($value) && $value !== '');

    $links = '';
    foreach (['csv' => 'CSV', 'pdf' => 'PDF'] as $format => $text) {
        $query = http_build_query(['dataset' => $dataset, 'format' => $format] + $params);
        $links .= '<a class="crad-export-btn crad-export-' . $format . '" href="export.php?' . e($query) . '"'
            . ' title="Download ' . $text . '">'
            . '<span aria-hidden="true">' . ($format === 'csv' ? '⬇' : '🖨') . '</span> ' . $text . '</a>';
    }

    return '<div class="crad-export" role="group" aria-label="' . e($label !== '' ? $label : 'Export') . '">'
        . ($label !== '' ? '<span class="crad-export-label">' . e($label) . '</span>' : '') . $links . '</div>';
}

function crad_table_export_buttons(string $tableSelector, string $title, string $source, string $label = 'Export'): string
{
    $buttons = '';
    foreach (['csv' => 'CSV', 'pdf' => 'PDF'] as $format => $text) {
        $buttons .= '<button type="button" class="crad-export-btn crad-export-' . $format . '"'
            . ' data-crad-table-export="' . e($tableSelector) . '"'
            . ' data-format="' . $format . '"'
            . ' data-title="' . e($title) . '"'
            . ' data-source="' . e($source) . '">'
            . '<span aria-hidden="true">' . ($format === 'csv' ? '⬇' : '🖨') . '</span> ' . $text . '</button>';
    }

    return '<div class="crad-export" role="group" aria-label="' . e($label) . '">'
        . '<span class="crad-export-label">' . e($label) . '</span>' . $buttons . '</div>';
}
