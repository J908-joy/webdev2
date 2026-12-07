<?php
declare(strict_types=1);

/**
 * Small, shared helper functions used by every page.
 */

/** Escape output for HTML. Always use this when printing data. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $location): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

// ---------------------------------------------------------------------------
// Request input
// ---------------------------------------------------------------------------

function post_string(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

function query_string(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

function post_int(string $key, int $default = 0): int
{
    $value = $_POST[$key] ?? $default;

    return is_numeric($value) ? (int) $value : $default;
}

function query_int(string $key, int $default = 0): int
{
    $value = $_GET[$key] ?? $default;

    return is_numeric($value) ? (int) $value : $default;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function client_ip(): string
{
    $address = $_SERVER['REMOTE_ADDR'] ?? '';

    return is_string($address) ? $address : '';
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }

    $trustedProxy = getenv('ELITECARE_TRUSTED_PROXY_IP');
    $remote = client_ip();

    return is_string($trustedProxy) && $trustedProxy !== ''
        && hash_equals($trustedProxy, $remote)
        && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

// ---------------------------------------------------------------------------
// Flash messages (survive exactly one redirect)
// ---------------------------------------------------------------------------

function flash(string $type, string $message): void
{
    $_SESSION['flashes'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);

    return is_array($flashes) ? $flashes : [];
}

// ---------------------------------------------------------------------------
// CSRF protection
// ---------------------------------------------------------------------------

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function csrf_is_valid(): bool
{
    $provided = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';

    return is_string($provided) && is_string($expected)
        && $expected !== '' && hash_equals($expected, $provided);
}

/**
 * Any state-changing POST must carry a valid token. A failure aborts the
 * request so a forged form can never write to the database.
 */
function require_csrf(): void
{
    if (!csrf_is_valid()) {
        http_response_code(419);
        render_error_page(
            'Session expired',
            'Your security token has expired. Reload the page and submit the form again.'
        );
        exit;
    }
}

// ---------------------------------------------------------------------------
// Formatting
// ---------------------------------------------------------------------------

function money(float|int|string $amount): string
{
    return 'KSh ' . number_format((float) $amount, 2);
}

function format_date(?string $date): string
{
    if ($date === null || $date === '' || $date === '0000-00-00') {
        return '—';
    }
    $timestamp = strtotime($date);

    return $timestamp === false ? (string) $date : date('d M Y', $timestamp);
}

function format_time(?string $time): string
{
    if ($time === null || $time === '') {
        return '—';
    }
    $timestamp = strtotime($time);

    return $timestamp === false ? (string) $time : date('H:i', $timestamp);
}

function today(): string
{
    return (new DateTimeImmutable('today'))->format('Y-m-d');
}

/**
 * CSS class + readable label for an appointment or payment status.
 *
 * @return array{class: string, label: string}
 */
function status_badge(string $status): array
{
    $map = [
        'Confirmed' => ['class' => 'badge badge-confirmed', 'label' => 'Confirmed'],
        'Completed' => ['class' => 'badge badge-completed', 'label' => 'Completed'],
        'Cancelled' => ['class' => 'badge badge-cancelled', 'label' => 'Cancelled'],
        'Paid' => ['class' => 'badge badge-paid', 'label' => 'Paid'],
        'Unpaid' => ['class' => 'badge badge-unpaid', 'label' => 'Unpaid'],
    ];

    return $map[$status] ?? ['class' => 'badge badge-neutral', 'label' => $status];
}

// ---------------------------------------------------------------------------
// Pages
// ---------------------------------------------------------------------------

function render_error_page(string $title, string $message): void
{
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }
    $appName = e((string) config('app.name'));
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>' . e($title) . ' | ' . $appName . '</title>'
        . '<link rel="stylesheet" href="assets/css/styles.css"></head>'
        . '<body><main class="container narrow"><section class="card">'
        . '<h1>' . e($title) . '</h1><p>' . e($message) . '</p>'
        . '<p><a class="btn" href="index.php">Back to the dashboard</a></p>'
        . '</section></main></body></html>';
}

/**
 * Build a pure-CSS/SVG bar chart. No JavaScript and no external chart library,
 * so the reports work offline and on any host.
 *
 * @param array<int, array{label: string, value: float|int}> $data
 */
function bar_chart(array $data, string $valuePrefix = '', int $height = 190): string
{
    $data = array_values(array_filter($data, static fn (array $row): bool => $row !== []));
    if ($data === []) {
        return '<p class="muted">No data to chart yet.</p>';
    }

    $maximum = 0.0;
    foreach ($data as $row) {
        $maximum = max($maximum, (float) $row['value']);
    }
    if ($maximum <= 0) {
        $maximum = 1.0;
    }

    $bars = '';
    foreach ($data as $row) {
        $value = (float) $row['value'];
        $percent = max(0.0, min(100.0, ($value / $maximum) * 100));
        $label = e($row['label']);
        $display = $valuePrefix === ''
            ? number_format($value)
            : $valuePrefix . number_format($value, 2);
        $bars .= '<div class="chart-bar" style="--bar-height:' . round($percent, 2) . '%" role="presentation">'
            . '<span class="chart-value">' . e($display) . '</span>'
            . '<span class="chart-column" aria-hidden="true"></span>'
            . '<span class="chart-label">' . $label . '</span>'
            . '</div>';
    }

    return '<div class="chart" style="--chart-height:' . (int) $height . 'px">' . $bars . '</div>';
}

/**
 * Neutralise spreadsheet formula injection: a cell beginning with one of
 * = + - @ (or a tab/CR) is prefixed with an apostrophe so Excel and LibreOffice
 * treat it as text instead of executing it.
 */
function csv_safe(mixed $value): string
{
    $text = (string) $value;
    if ($text !== '' && strpbrk($text[0], "=+-@\t\r") !== false) {
        return "'" . $text;
    }

    return $text;
}

/**
 * Stream an array of rows as a CSV download.
 *
 * @param list<string> $headers
 * @param list<array<int, mixed>> $rows
 */
function csv_download(string $filename, array $headers, array $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');

    $handle = fopen('php://output', 'wb');
    if ($handle === false) {
        exit;
    }
    fputcsv($handle, $headers);
    foreach ($rows as $row) {
        fputcsv($handle, array_map('csv_safe', $row));
    }
    fclose($handle);
    exit;
}

/** Rebuild the current query string with one changed parameter. */
function query_with(array $changes): string
{
    $params = $_GET;
    foreach ($changes as $key => $value) {
        if ($value === null || $value === '') {
            unset($params[$key]);
        } else {
            $params[$key] = $value;
        }
    }

    return http_build_query($params);
}
