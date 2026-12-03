<?php
/*
|--------------------------------------------------------------------------
| UI HELPERS shared by the CRAD module pages
|--------------------------------------------------------------------------
*/

function crad_badge(?string $text, ?string $tone = null): string
{
    $text = (string) $text;
    $tone = $tone ?? crad_status_tone($text);

    return '<span class="crad-badge ' . e($tone) . '">' . e($text !== '' ? $text : '—') . '</span>';
}

function crad_flash(string $type, string $message): void
{
    $_SESSION['crad_flash'][] = ['type' => $type, 'message' => $message];
}

function crad_flash_render(): string
{
    $html = '';
    foreach ($_SESSION['crad_flash'] ?? [] as $flash) {
        $tone = ['success' => 'good', 'error' => 'bad', 'warning' => 'warn', 'info' => 'info'][$flash['type']] ?? 'info';
        $html .= '<div class="crad-alert ' . $tone . '" role="' . ($tone === 'bad' ? 'alert' : 'status') . '">' . e($flash['message']) . '</div>';
    }
    unset($_SESSION['crad_flash']);

    return $html;
}

function crad_redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Reads and validates the CSRF token of a POST; redirects back with an error if it is invalid. */
function crad_require_post_token(string $backUrl): void
{
    if (!crad_csrf_valid($_POST['csrf_token'] ?? null)) {
        crad_flash('error', 'Your session expired or the form is out of date. Please try again.');
        crad_redirect($backUrl);
    }
}

function crad_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(crad_csrf_token()) . '">';
}

function crad_post_str(string $key, int $max = 255): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
}

function crad_post_int(string $key): int
{
    $value = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT);

    return $value === false || $value === null ? 0 : (int) $value;
}

function crad_post_money(string $key): ?float
{
    $value = str_replace([',', '₱', ' '], '', (string) ($_POST[$key] ?? ''));
    if ($value === '' || !is_numeric($value)) {
        return null;
    }

    return round((float) $value, 2);
}

function crad_get_str(string $key, int $max = 150): string
{
    $value = $_GET[$key] ?? '';

    return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
}

function crad_get_int(string $key): int
{
    $value = filter_var($_GET[$key] ?? null, FILTER_VALIDATE_INT);

    return $value === false || $value === null ? 0 : (int) $value;
}

function crad_options(array $options, $selected, bool $useKeys = false, string $placeholder = ''): string
{
    $html = $placeholder !== '' ? '<option value="">' . e($placeholder) . '</option>' : '';
    foreach ($options as $key => $label) {
        $value = $useKeys ? (string) $key : (string) $label;
        $isSelected = is_array($selected) ? in_array($value, array_map('strval', $selected), true) : (string) $selected === $value;
        $html .= '<option value="' . e($value) . '"' . ($isSelected ? ' selected' : '') . '>' . e($label) . '</option>';
    }

    return $html;
}

function crad_page_header(string $eyebrow, string $title, string $subtitle = '', string $actions = ''): string
{
    return '<div class="crad-page-head"><div><div class="crad-breadcrumb">' . e($eyebrow) . '</div><h1>' . e($title) . '</h1>'
        . ($subtitle !== '' ? '<p>' . e($subtitle) . '</p>' : '') . '</div>'
        . ($actions !== '' ? '<div class="crad-head-actions">' . $actions . '</div>' : '') . '</div>';
}

/** Module header with the module number from the revised scope. */
function crad_module_header(string $moduleKey, string $subtitle, string $actions = ''): string
{
    $module = crad_modules()[$moduleKey] ?? ['label' => '', 'number' => null];
    $eyebrow = isset($module['number']) ? 'Core Module ' . $module['number'] : 'CRAD';

    return crad_page_header($eyebrow, $module['label'], $subtitle, $actions);
}

/**
 * Server-side tabs. $tabs = key => label (or [label, count]).
 */
function crad_tabs(array $tabs, string $active, array $query = []): string
{
    $html = '<nav class="crad-tabs" aria-label="Sections">';
    foreach ($tabs as $key => $label) {
        $count = null;
        if (is_array($label)) {
            [$label, $count] = $label;
        }
        $url = '?' . http_build_query(array_merge($query, ['tab' => $key]));
        $html .= '<a href="' . e($url) . '" class="crad-tab' . ($key === $active ? ' active' : '') . '"'
            . ($key === $active ? ' aria-current="page"' : '') . '>' . e($label)
            . ($count !== null ? ' <span class="crad-tab-count">' . (int) $count . '</span>' : '') . '</a>';
    }

    return $html . '</nav>';
}

function crad_active_tab(array $tabs, string $default): string
{
    $tab = crad_get_str('tab', 40);

    return array_key_exists($tab, $tabs) ? $tab : $default;
}

function crad_empty(string $title, string $text = '', string $icon = '📭'): string
{
    return '<div class="crad-empty"><div class="crad-empty-icon" aria-hidden="true">' . $icon . '</div><strong>' . e($title) . '</strong>'
        . ($text !== '' ? '<p>' . e($text) . '</p>' : '') . '</div>';
}

function crad_stat(string $label, $value, string $note = '', ?string $url = null, string $tone = ''): string
{
    $tag = $url ? 'a' : 'div';
    $href = $url ? ' href="' . e($url) . '"' : '';

    return '<' . $tag . $href . ' class="crad-stat ' . e($tone) . '"><span class="crad-stat-label">' . e($label) . '</span>'
        . '<span class="crad-stat-value">' . e((string) $value) . '</span>'
        . ($note !== '' ? '<span class="crad-stat-note">' . e($note) . '</span>' : '')
        . ($url ? '<span class="crad-stat-open">Open →</span>' : '') . '</' . $tag . '>';
}

function crad_progress(int $percent, string $tone = ''): string
{
    $percent = max(0, min(100, $percent));
    if ($tone === '') {
        $tone = $percent >= 75 ? 'good' : ($percent >= 40 ? 'warn' : 'bad');
    }

    return '<div class="crad-progress ' . e($tone) . '" role="progressbar" aria-valuenow="' . $percent
        . '" aria-valuemin="0" aria-valuemax="100"><span style="width:' . $percent . '%"></span></div>';
}

/** AI disclaimer required by the revised scope (PDF 3 and 6). */
function crad_ai_note(string $text): string
{
    return '<p class="crad-ai-note"><span class="crad-ai-tag">✦ AI-assisted</span> ' . e($text) . '</p>';
}

function crad_insight_list(array $insights, string $emptyText = 'No issues were flagged.'): string
{
    if (!$insights) {
        return '<div class="crad-insight success"><span class="crad-insight-icon" aria-hidden="true">✅</span><div class="crad-insight-body"><div class="crad-insight-title">'
            . e($emptyText) . '</div></div></div>';
    }
    $icons = ['critical' => '⛔', 'warning' => '⚠️', 'info' => '💡', 'success' => '✅'];
    $html = '<div class="crad-insights">';
    foreach ($insights as $insight) {
        $level = $insight['level'] ?? 'info';
        $html .= '<div class="crad-insight ' . e($level) . '"><span class="crad-insight-icon" aria-hidden="true">' . ($icons[$level] ?? '💡') . '</span>'
            . '<div class="crad-insight-body"><div class="crad-insight-title">' . e($insight['title']) . '</div>'
            . (!empty($insight['detail']) ? '<div class="crad-insight-detail">' . e($insight['detail']) . '</div>' : '') . '</div>'
            . (!empty($insight['url']) ? '<a href="' . e($insight['url']) . '">' . e($insight['action'] ?? 'Open') . ' →</a>' : '')
            . '</div>';
    }

    return $html . '</div>';
}

function crad_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim(preg_replace('/^(Dr\.|Prof\.|Engr\.|Mr\.|Ms\.|Mrs\.)\s*/i', '', $name)));
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }

    return $initials ?: '?';
}

function crad_truncate(?string $text, int $length = 120): string
{
    $text = trim((string) $text);

    return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1) . '…' : $text;
}
