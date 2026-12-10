<?php
/**
 * EasyRide Clubs SaaS — Public Marketing API (Lead Subscription & Unsubscribe)
 *
 * Pure PHP & Native MySQL — Zero External Frameworks.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/marketing.php';

$action = strtolower(trim((string)($_GET['action'] ?? $_POST['action'] ?? '')));

if ($action === 'unsubscribe') {
    $token = trim((string)($_GET['token'] ?? ''));
    $ok = $token !== '' && saas_unsubscribe_lead_by_token($token);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>Unsubscribe — EasyRide Clubs</title>
      <style>
        body { background:#06080c; color:#f8fafc; font-family:-apple-system,sans-serif; display:flex; align-items:center; justify-content:center; min-height:100vh; margin:0; padding:20px; }
        .card { background:#111520; border:1px solid rgba(245,158,11,0.3); border-radius:16px; max-width:440px; width:100%; padding:30px; text-align:center; }
        a { color:#f59e0b; text-decoration:none; font-weight:700; }
      </style>
    </head>
    <body>
      <div class="card">
        <h2><?= $ok ? 'Unsubscribed' : 'Invalid Link' ?></h2>
        <p style="color:#94a3b8; line-height:1.6;">
          <?= $ok
            ? 'You have been removed from EasyRide Clubs promotional emails.'
            : 'This unsubscribe link is invalid or expired.' ?>
        </p>
        <p><a href="<?= htmlspecialchars(saas_base_url()) ?>">&larr; Back to EasyRide Clubs</a></p>
      </div>
    </body>
    </html>
    <?php
    exit;
}

header('Content-Type: application/json; charset=utf-8');
$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '', true) ?: $_POST;
$action = strtolower(trim((string)($input['action'] ?? $action ?: 'subscribe_lead')));

try {
    if ($action === 'subscribe_lead') {
        $email    = trim((string)($input['email'] ?? ''));
        $clubName = trim((string)($input['club_name'] ?? ''));
        $lang     = strtolower(trim((string)($input['lang'] ?? 'en')));
        $source   = trim((string)($input['source'] ?? 'footer'));
        $res = saas_subscribe_lead($email, $clubName, $lang, $source);
        echo json_encode($res);
        exit;
    }

    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Unknown marketing action.']);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
