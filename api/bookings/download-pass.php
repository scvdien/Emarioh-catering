<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';

$db = emarioh_db();
$currentUser = emarioh_current_user();

if ($currentUser === null) {
    emarioh_redirect('login.php?reason=session');
}

$role = (string) ($currentUser['role'] ?? '');
if (!in_array($role, ['admin', 'client'], true)) {
    http_response_code(403);
    exit('You do not have access to this booking pass.');
}

emarioh_ensure_booking_coordination_columns($db);

$bookingId = (int) ($_GET['booking_id'] ?? 0);
if ($bookingId <= 0) {
    http_response_code(404);
    exit('Booking pass not found.');
}

emarioh_ensure_booking_addons_table($db);
$booking = emarioh_find_booking_by_id($db, $bookingId);
if ($booking === null) {
    http_response_code(404);
    exit('Booking pass not found.');
}

$bookingAddons = emarioh_fetch_booking_addons($db, $bookingId);
$addonsTotalVal = emarioh_calculate_booking_addons_total($bookingAddons);

if ($role === 'client' && (int) ($booking['user_id'] ?? 0) !== (int) ($currentUser['id'] ?? 0)) {
    http_response_code(403);
    exit('You do not have access to this booking pass.');
}

$invoiceStmt = $db->prepare('
    SELECT invoice_number, amount_due, amount_paid, balance_due, status
    FROM payment_invoices
    WHERE booking_id = :booking_id
    ORDER BY id DESC
    LIMIT 1
');
$invoiceStmt->execute([':booking_id' => $bookingId]);
$invoice = $invoiceStmt->fetch() ?: null;

$publicSiteSettings = emarioh_fetch_public_site_settings($db);
$officeArea = trim((string) ($publicSiteSettings['service_area'] ?? '')) ?: 'Emarioh Catering Services Office';
$officeHours = trim((string) ($publicSiteSettings['business_hours'] ?? '')) ?: 'Mon-Sat, 9:00 AM to 6:00 PM';
$officeMobile = trim((string) ($publicSiteSettings['primary_mobile'] ?? '')) ?: 'Emarioh Desk';

$reference = trim((string) ($booking['reference'] ?? 'BK-' . $bookingId));
$status = strtolower(trim((string) ($booking['status'] ?? 'pending_review')));
$statusLabel = strtoupper(emarioh_booking_status_label($status));
$eventType = trim((string) ($booking['event_type'] ?? 'Event'));
$clientName = trim((string) ($booking['primary_contact'] ?? $currentUser['full_name'] ?? 'Client'));
$clientMobile = trim((string) ($booking['primary_mobile'] ?? ''));
$clientMobileFormatted = $clientMobile !== '' ? emarioh_format_mobile($clientMobile) : 'Not provided';

$eventDateTs = strtotime((string) ($booking['event_date'] ?? ''));
$eventTimeTs = strtotime((string) ($booking['event_time'] ?? ''));
$eventSchedule = ($eventDateTs !== false ? date('F j, Y', $eventDateTs) : 'Date pending')
    . '  |  '
    . ($eventTimeTs !== false ? date('g:i A', $eventTimeTs) : 'Time pending');

$venueName = trim((string) ($booking['venue_name'] ?? '')) ?: 'Venue to follow';
$guestCount = (int) ($booking['guest_count'] ?? 0);
$guestLabel = $guestCount > 0 ? $guestCount . ' pax' : 'TBA';
$packageLabel = trim((string) ($booking['package_label'] ?? '')) ?: 'Package to follow';

$coordDateRaw = trim((string) ($booking['coordination_date'] ?? ''));
$coordTimeRaw = trim((string) ($booking['coordination_time'] ?? ''));
$coordLabelRaw = emarioh_format_coordination_label($coordDateRaw, $coordTimeRaw);
$coordLabelPdf = $coordLabelRaw !== '' ? str_replace('·', '|', $coordLabelRaw) : '';
$hasCoord = $coordLabelPdf !== '';

$invoiceNumber = trim((string) ($invoice['invoice_number'] ?? '')) ?: 'Invoice on file';
$amountDueVal = max(0.0, (float) ($invoice['amount_due'] ?? 0));
$amountPaidVal = max(0.0, (float) ($invoice['amount_paid'] ?? 0));
$balanceDueVal = max(0.0, (float) ($invoice['balance_due'] ?? 0));
$formatMoney = static fn (float $val): string => 'PHP ' . number_format(max(0.0, $val), 2);

// Parse Menu Choices & Extra Notes
$rawNotes = trim((string) ($booking['event_notes'] ?? ''));
$menuItems = [];
$extraNotes = [];
if ($rawNotes !== '') {
    $lines = preg_split('/\r?\n/', $rawNotes) ?: [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '') {
            continue;
        }
        if (preg_match('/selected menu choices\s*:?\s*$/i', $trimmed)) {
            continue;
        }
        if (preg_match('/^(?:[\x{2022}\-\*]\s*)([^:]{2,36}):\s*(.+)$/u', $trimmed, $m)) {
            $menuItems[] = [
                'category' => trim($m[1]),
                'dish' => trim($m[2]),
            ];
        } else {
            $extraNotes[] = $trimmed;
        }
    }
}

/* =========================================================
   Minimal Pure-PHP Single-Page A4 PDF Builder (595 x 842 pt)
   ========================================================= */

function emarioh_pass_pdf_sanitize(string $value): string
{
    $normalized = trim(preg_replace('/\s+/', ' ', $value) ?? '');
    if ($normalized === '') {
        return '';
    }
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $normalized);
        if ($converted !== false) {
            return preg_replace('/[^\x20-\x7E]/', '', $converted) ?? '';
        }
    }
    return preg_replace('/[^\x20-\x7E]/', '', $normalized) ?? '';
}

function emarioh_pass_pdf_escape(string $value): string
{
    return str_replace(
        ['\\', '(', ')', "\r", "\n"],
        ['\\\\', '\\(', '\\)', '', ''],
        $value
    );
}

function emarioh_pass_pdf_wrap(string $text, int $maxChars = 60, int $maxLines = 2): array
{
    $clean = emarioh_pass_pdf_sanitize($text);
    if ($clean === '') {
        return [];
    }
    $words = preg_split('/\s+/', $clean) ?: [];
    $lines = [];
    $current = '';
    foreach ($words as $word) {
        $candidate = $current === '' ? $word : $current . ' ' . $word;
        if (strlen($candidate) <= $maxChars) {
            $current = $candidate;
            continue;
        }
        if ($current !== '') {
            $lines[] = $current;
        }
        if (strlen($word) <= $maxChars) {
            $current = $word;
        } else {
            $chunks = str_split($word, $maxChars);
            $lastIdx = array_key_last($chunks);
            foreach ($chunks as $idx => $chunk) {
                if ($idx === $lastIdx) {
                    $current = $chunk;
                } else {
                    $lines[] = $chunk;
                }
            }
        }
    }
    if ($current !== '') {
        $lines[] = $current;
    }

    if ($maxLines > 0 && count($lines) > $maxLines) {
        $lines = array_slice($lines, 0, $maxLines);
        $last = rtrim($lines[$maxLines - 1], ' .,-');
        if (strlen($last) > max(0, $maxChars - 3)) {
            $last = rtrim(substr($last, 0, max(0, $maxChars - 3)), ' .,-');
        }
        $lines[$maxLines - 1] = $last . '...';
    }
    return $lines;
}

function emarioh_pass_pdf_y(float $top): float
{
    return 842.0 - $top;
}

function emarioh_pass_pdf_rect(
    float $x,
    float $top,
    float $w,
    float $h,
    ?array $fillRgb = null,
    ?array $strokeRgb = null,
    float $lineWidth = 0.75
): string {
    $yBottom = emarioh_pass_pdf_y($top + $h);
    $cmd = "q\n";
    if ($fillRgb !== null) {
        $cmd .= sprintf("%.3F %.3F %.3F rg\n", $fillRgb[0], $fillRgb[1], $fillRgb[2]);
    }
    if ($strokeRgb !== null) {
        $cmd .= sprintf("%.3F %.3F %.3F RG\n%.2F w\n", $strokeRgb[0], $strokeRgb[1], $strokeRgb[2], $lineWidth);
    }
    $op = ($fillRgb !== null && $strokeRgb !== null) ? 'B' : ($fillRgb !== null ? 'f' : 'S');
    $cmd .= sprintf("%.2F %.2F %.2F %.2F re %s\nQ\n", $x, $yBottom, $w, $h, $op);
    return $cmd;
}

function emarioh_pass_pdf_line(float $x1, float $top1, float $x2, float $top2, array $rgb, float $w = 0.75): string
{
    return sprintf(
        "q\n%.3F %.3F %.3F RG\n%.2F w\n%.2F %.2F m %.2F %.2F l S\nQ\n",
        $rgb[0],
        $rgb[1],
        $rgb[2],
        $w,
        $x1,
        emarioh_pass_pdf_y($top1),
        $x2,
        emarioh_pass_pdf_y($top2)
    );
}

function emarioh_pass_pdf_text(
    float $x,
    float $top,
    string $text,
    string $font = 'F1',
    float $size = 10.0,
    array $rgb = [0.15, 0.13, 0.12]
): string {
    $clean = emarioh_pass_pdf_sanitize($text);
    if ($clean === '') {
        return '';
    }
    return sprintf(
        "q\n%.3F %.3F %.3F rg\nBT /%s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\nQ\n",
        $rgb[0],
        $rgb[1],
        $rgb[2],
        $font,
        $size,
        $x,
        emarioh_pass_pdf_y($top),
        emarioh_pass_pdf_escape($clean)
    );
}

function emarioh_pass_build_single_page_pdf(string $pageStream): string
{
    $objects = [
        1 => '<< /Type /Catalog /Pages 2 0 R >>',
        2 => '<< /Type /Pages /Kids [6 0 R] /Count 1 >>',
        3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
        5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Times-Bold >>',
        6 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents 7 0 R >>',
        7 => "<< /Length " . strlen($pageStream) . " >>\nstream\n" . $pageStream . "\nendstream",
    ];

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $body) {
        $offsets[$index] = strlen($pdf);
        $pdf .= $index . " 0 obj\n" . $body . "\nendobj\n";
    }
    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    foreach (array_keys($objects) as $index) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$index]);
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
    $pdf .= "startxref\n" . $xrefOffset . "\n%%EOF";

    return $pdf;
}

// Color Palette (Emarioh Ivory, Forest Green & Antique Gold)
$cForest    = [0.122, 0.231, 0.184]; // #1F3B2F
$cEmerald   = [0.082, 0.349, 0.235]; // #15593C
$cGold      = [0.650, 0.490, 0.150]; // #A67D26
$cAmber     = [0.604, 0.278, 0.016]; // #9A4704
$cInk       = [0.145, 0.129, 0.118]; // #25211E
$cMuted     = [0.460, 0.420, 0.380]; // #756B61
$cIvoryBg   = [0.980, 0.969, 0.945]; // #FAF7F1
$cSageBg    = [0.949, 0.973, 0.957]; // #F2F8F4
$cPayBg     = [0.941, 0.976, 0.957]; // #F0F9F4
$cWhite     = [1.000, 1.000, 1.000];
$cLine      = [0.902, 0.871, 0.816]; // #E6DED0
$cSageLine  = [0.765, 0.847, 0.800]; // #C3D8CC
$cAmberBg   = [0.992, 0.957, 0.878]; // #FDF4E0

$left = 36.0;
$right = 559.0;
$fullW = $right - $left; // 523.0

$s = '';

// Top Forest Bar + Subtle Header Background
$s .= emarioh_pass_pdf_rect(0.0, 0.0, 595.0, 8.0, $cForest);
$s .= emarioh_pass_pdf_rect(0.0, 8.0, 595.0, 92.0, $cIvoryBg);
$s .= emarioh_pass_pdf_line(0.0, 100.0, 595.0, 100.0, $cLine, 1.0);

// Header Content
$s .= emarioh_pass_pdf_text($left, 32.0, 'EMARIOH CATERING SERVICES  |  BOOKING & COORDINATION PASS', 'F2', 8.2, $cGold);
$s .= emarioh_pass_pdf_text($left, 58.0, $eventType . ' Celebration', 'F3', 22.0, $cForest);
$s .= emarioh_pass_pdf_text($left, 79.0, 'Client: ' . $clientName . '   |   Mobile: ' . $clientMobileFormatted, 'F1', 9.5, $cMuted);

// Right Header Badges: Booking Reference + Status
$s .= emarioh_pass_pdf_rect(424.0, 24.0, 135.0, 23.0, $cWhite, $cLine, 0.8);
$s .= emarioh_pass_pdf_text(433.0, 39.0, 'REF: ' . $reference, 'F2', 8.5, $cForest);

$statusBg = ($status === 'approved' || $status === 'completed') ? $cSageBg : $cAmberBg;
$statusColor = ($status === 'approved' || $status === 'completed') ? $cEmerald : $cAmber;
$s .= emarioh_pass_pdf_rect(424.0, 53.0, 135.0, 22.0, $statusBg, $cSageLine, 0.8);
$s .= emarioh_pass_pdf_text(433.0, 67.5, 'STATUS: ' . $statusLabel, 'F2', 8.2, $statusColor);

// Section 1: 2x2 Event Highlights Grid
$y = 114.0;
$colGap = 11.0;
$colW = ($fullW - $colGap) / 2.0; // 256.0
$tileH = 46.0;

$tiles = [
    ['EVENT SCHEDULE', $eventSchedule, $left, $y],
    ['VENUE', $venueName, $left + $colW + $colGap, $y],
    ['GUESTS (PAX)', $guestLabel, $left, $y + $tileH + 8.0],
    ['SELECTED PACKAGE', $packageLabel, $left + $colW + $colGap, $y + $tileH + 8.0],
];

foreach ($tiles as [$tLabel, $tVal, $tx, $ty]) {
    $s .= emarioh_pass_pdf_rect($tx, $ty, $colW, $tileH, $cIvoryBg, $cLine, 0.75);
    $s .= emarioh_pass_pdf_text($tx + 10.0, $ty + 14.0, $tLabel, 'F2', 7.2, $cMuted);
    $valLines = emarioh_pass_pdf_wrap($tVal, 45, 2);
    foreach ($valLines as $idx => $vLine) {
        $s .= emarioh_pass_pdf_text($tx + 10.0, $ty + 28.0 + ($idx * 11.0), $vLine, 'F2', 9.4, $cInk);
    }
}

$y += ($tileH * 2.0) + 22.0; // ~228

// Section 2: Final Coordination (Office Visit) Card
$coordH = 152.0;
$s .= emarioh_pass_pdf_rect($left, $y, $fullW, $coordH, $cSageBg, $cForest, 1.0);
$s .= emarioh_pass_pdf_text($left + 12.0, $y + 18.0, 'FINAL COORDINATION (OFFICE VISIT)', 'F2', 9.5, $cForest);

$coordBadgeText = $hasCoord ? 'SCHEDULED' : 'NOT SCHEDULED YET';
$coordBadgeColor = $hasCoord ? $cEmerald : $cAmber;
$s .= emarioh_pass_pdf_text($right - ($hasCoord ? 72.0 : 108.0), $y + 18.0, $coordBadgeText, 'F2', 8.0, $coordBadgeColor);

// Scheduled Office Visit Highlight Box
$s .= emarioh_pass_pdf_rect($left + 12.0, $y + 27.0, $fullW - 24.0, 40.0, $cWhite, $cSageLine, 0.8);
$s .= emarioh_pass_pdf_text($left + 22.0, $y + 41.0, 'SCHEDULED OFFICE VISIT DATE & TIME', 'F2', 7.2, $cMuted);
$visitDisplay = $hasCoord
    ? $coordLabelPdf
    : 'Not scheduled yet - please choose a date in your Client Portal.';
$s .= emarioh_pass_pdf_text(
    $left + 22.0,
    $y + 57.5,
    $visitDisplay,
    'F2',
    $hasCoord ? 12.5 : 9.5,
    $hasCoord ? $cForest : $cAmber
);

// Instruction
$instText = 'Please visit the Emarioh Catering Services office on your scheduled date and present this Booking Pass (Ref: ' . $reference . ') for menu tasting, motif/styling, and final event coordination.';
foreach (emarioh_pass_pdf_wrap($instText, 112, 2) as $idx => $iLine) {
    $s .= emarioh_pass_pdf_text($left + 12.0, $y + 82.0 + ($idx * 11.0), $iLine, 'F1', 8.4, $cInk);
}

// 3-Column Emarioh Office Info
$officeY = $y + 102.0;
$officeGap = 8.0;
$officeColW = ($fullW - 24.0 - ($officeGap * 2.0)) / 3.0;
$officeTiles = [
    ['OFFICE LOCATION', $officeArea],
    ['BUSINESS HOURS', $officeHours],
    ['OFFICE CONTACT', $officeMobile],
];
foreach ($officeTiles as $idx => [$oLabel, $oVal]) {
    $ox = $left + 12.0 + ($idx * ($officeColW + $officeGap));
    $s .= emarioh_pass_pdf_rect($ox, $officeY, $officeColW, 40.0, $cWhite, $cLine, 0.7);
    $s .= emarioh_pass_pdf_text($ox + 8.0, $officeY + 12.0, $oLabel, 'F2', 6.8, $cGold);
    foreach (emarioh_pass_pdf_wrap($oVal, 28, 2) as $lIdx => $oLine) {
        $s .= emarioh_pass_pdf_text($ox + 8.0, $officeY + 23.5 + ($lIdx * 9.5), $oLine, 'F2', 8.0, $cInk);
    }
}

$y += $coordH + 12.0; // ~392

// Section 3: Slim Payment Record Strip
$payH = 48.0;
$s .= emarioh_pass_pdf_rect($left, $y, $fullW, $payH, $cPayBg, $cSageLine, 0.9);
$s .= emarioh_pass_pdf_text($left + 12.0, $y + 16.0, 'PAYMENT RECORD', 'F2', 7.5, $cEmerald);
$s .= emarioh_pass_pdf_text($left + 12.0, $y + 29.0, 'Invoice: ' . $invoiceNumber, 'F2', 9.2, $cInk);
if ($amountDueVal > 0.009) {
    $contractMetaText = 'Total Contract: ' . $formatMoney($amountDueVal);
    if ($addonsTotalVal > 0.009) {
        $contractMetaText .= ' (Incl. Add-ons: ' . $formatMoney($addonsTotalVal) . ')';
    }
    $s .= emarioh_pass_pdf_text($left + 12.0, $y + 40.5, $contractMetaText, 'F1', 7.6, $cMuted);
}

$s .= emarioh_pass_pdf_text($left + 255.0, $y + 16.0, 'AMOUNT SETTLED', 'F2', 7.5, $cMuted);
$s .= emarioh_pass_pdf_text($left + 255.0, $y + 33.0, $formatMoney($amountPaidVal), 'F2', 12.0, $cEmerald);

$s .= emarioh_pass_pdf_text($left + 395.0, $y + 16.0, 'REMAINING BALANCE', 'F2', 7.5, $cMuted);
$balText = $balanceDueVal > 0.009 ? $formatMoney($balanceDueVal) : 'Fully Paid';
$s .= emarioh_pass_pdf_text($left + 395.0, $y + 33.0, $balText, 'F2', 11.5, $balanceDueVal > 0.009 ? $cAmber : $cEmerald);

$y += $payH + 12.0; // ~452

$maxContentBottom = 776.0;

// Section 3.5: Event Add-ons (Compact 2-Column List if present)
if ($bookingAddons !== [] && $y < $maxContentBottom - 60.0) {
    $addonsHeaderRight = $addonsTotalVal > 0.009
        ? 'ADD-ONS TOTAL: ' . $formatMoney($addonsTotalVal)
        : 'PRICING TBD AT OFFICE VISIT';
    $s .= emarioh_pass_pdf_text($left, $y + 10.0, 'EVENT ADD-ONS', 'F2', 9.0, $cForest);
    $s .= emarioh_pass_pdf_text($right - 150.0, $y + 10.0, $addonsHeaderRight, 'F2', 7.6, $addonsTotalVal > 0.009 ? $cEmerald : $cAmber);
    $s .= emarioh_pass_pdf_line($left, $y + 15.0, $right, $y + 15.0, $cLine, 0.7);
    $y += 21.0;

    $visibleAddons = array_slice($bookingAddons, 0, 6);
    $addonCellH = 24.0;
    $addonRowGap = 4.0;
    foreach ($visibleAddons as $idx => $addonRow) {
        $rowIdx = intdiv($idx, 2);
        $colIdx = $idx % 2;
        $ax = $left + ($colIdx * ($colW + $colGap));
        $ay = $y + ($rowIdx * ($addonCellH + $addonRowGap));
        if ($ay + $addonCellH > $maxContentBottom - 40.0) {
            break;
        }
        $isPriced = strtolower(trim((string) ($addonRow['status'] ?? ''))) === 'priced';
        $qty = max(1, (int) ($addonRow['quantity'] ?? 1));
        $itemLabel = trim((string) ($addonRow['item_name'] ?? 'Add-on')) . ($qty > 1 ? ' x' . $qty : '');
        $specsStr = trim((string) ($addonRow['specs_note'] ?? ''));
        if ($specsStr !== '') {
            $itemLabel .= ' (' . $specsStr . ')';
        }
        $priceStr = $isPriced ? $formatMoney((float) ($addonRow['line_total'] ?? 0)) : 'TBD';
        $wrappedItem = emarioh_pass_pdf_wrap($itemLabel, 32, 1);

        $s .= emarioh_pass_pdf_rect($ax, $ay, $colW, $addonCellH, $cIvoryBg, $cLine, 0.65);
        $s .= emarioh_pass_pdf_text($ax + 8.0, $ay + 15.0, $wrappedItem[0] ?? 'Add-on', 'F2', 8.0, $cInk);
        $s .= emarioh_pass_pdf_text($ax + $colW - 64.0, $ay + 15.0, $priceStr, 'F2', 7.8, $isPriced ? $cEmerald : $cAmber);
    }
    $addonRowsUsed = (int) ceil(count($visibleAddons) / 2);
    $y += ($addonRowsUsed * ($addonCellH + $addonRowGap)) + 8.0;
}

// Section 4: Selected Menu Choices & Event Notes (Strictly Bounded Above Footer y=780)
if ($menuItems !== [] || $extraNotes !== []) {
    $s .= emarioh_pass_pdf_text($left, $y + 10.0, 'SELECTED MENU & EVENT NOTES', 'F2', 9.2, $cForest);
    $s .= emarioh_pass_pdf_line($left, $y + 16.0, $right, $y + 16.0, $cLine, 0.7);
    $y += 23.0;

    if ($menuItems !== []) {
        $visibleMenu = array_slice($menuItems, 0, 14);
        $rowCount = (int) ceil(count($visibleMenu) / 2);
        $cellH = $rowCount > 5 ? 28.0 : 32.0;
        $rowGap = 5.0;

        foreach ($visibleMenu as $idx => $item) {
            $rowIdx = intdiv($idx, 2);
            $colIdx = $idx % 2;
            $cx = $left + ($colIdx * ($colW + $colGap));
            $cy = $y + ($rowIdx * ($cellH + $rowGap));
            if ($cy + $cellH > $maxContentBottom - 26.0) {
                break;
            }
            $s .= emarioh_pass_pdf_rect($cx, $cy, $colW, $cellH, $cIvoryBg, $cLine, 0.65);
            $s .= emarioh_pass_pdf_text($cx + 8.0, $cy + 11.0, strtoupper($item['category']), 'F2', 6.8, $cMuted);
            $dishLines = emarioh_pass_pdf_wrap($item['dish'], 42, 1);
            $s .= emarioh_pass_pdf_text($cx + 8.0, $cy + 22.5, $dishLines[0] ?? '-', 'F2', 8.8, $cInk);
        }

        $usedRows = min($rowCount, (int) floor(($maxContentBottom - 26.0 - $y) / ($cellH + $rowGap)));
        $y += max(0, $usedRows) * ($cellH + $rowGap) + 6.0;
    }

    if ($extraNotes !== [] && $y < $maxContentBottom - 22.0) {
        $notesJoined = implode(' | ', $extraNotes);
        $availLines = max(1, min(4, (int) floor(($maxContentBottom - $y - 12.0) / 11.5)));
        $noteLines = emarioh_pass_pdf_wrap($notesJoined, 98, $availLines);
        if ($noteLines !== []) {
            $s .= emarioh_pass_pdf_text($left, $y + 9.0, 'ADDITIONAL NOTES:', 'F2', 7.5, $cMuted);
            foreach ($noteLines as $lIdx => $nLine) {
                $s .= emarioh_pass_pdf_text($left, $y + 20.5 + ($lIdx * 11.0), $nLine, 'F1', 8.5, $cInk);
            }
        }
    }
}

// Footer Band (Always pinned cleanly near bottom of Page 1)
$footerTop = 790.0;
$s .= emarioh_pass_pdf_line($left, $footerTop, $right, $footerTop, $cLine, 0.8);
$s .= emarioh_pass_pdf_text($left, $footerTop + 14.0, 'Emarioh Catering Services  |  Official Client Booking Pass', 'F2', 8.2, $cForest);
$s .= emarioh_pass_pdf_text($left, $footerTop + 26.0, 'Present this single-page pass at our office during your final coordination visit.', 'F1', 7.8, $cMuted);

$generatedOn = date('F j, Y \a\t g:i A');
$s .= emarioh_pass_pdf_text(412.0, $footerTop + 14.0, 'GENERATED ON', 'F2', 7.2, $cMuted);
$s .= emarioh_pass_pdf_text(412.0, $footerTop + 26.0, $generatedOn, 'F1', 8.0, $cInk);

$pdfBytes = emarioh_pass_build_single_page_pdf($s);
$safeRef = strtolower(trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', $reference) ?? 'booking-pass', '-'));
$fileName = 'booking-pass-' . ($safeRef !== '' ? $safeRef : 'emarioh') . '.pdf';

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Content-Length: ' . strlen($pdfBytes));
header('Cache-Control: private, max-age=0, must-revalidate');

echo $pdfBytes;
exit;
