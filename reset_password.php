<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

redirect_if_logged_in();

$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$token_hash = $token !== '' ? hash('sha256', $token) : '';
$error = '';
$success = false;
$valid_token = false;
$reset_record = null;

if ($token_hash !== '') {
    try {
        $stmt = $pdo->prepare('
            SELECT rt.id, rt.user_id, rt.expires_at
            FROM password_reset_tokens rt
            WHERE rt.token_hash = :token_hash
              AND rt.used_at IS NULL
              AND rt.expires_at > UTC_TIMESTAMP()
            LIMIT 1
        ');
        $stmt->execute([':token_hash' => $token_hash]);
        $reset_record = $stmt->fetch();
        $valid_token = (bool)$reset_record;
    } catch (Throwable $e) {
        error_log('Password reset token lookup failed: ' . $e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid_token) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid security token. Please try again.';
    } else {
        $password = (string)($_POST['password'] ?? '');
        $confirm_password = (string)($_POST['confirm_password'] ?? '');

        if (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif (!hash_equals($password, $confirm_password)) {
            $error = 'Passwords do not match.';
        } else {
            try {
                $pdo->beginTransaction();
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $update = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
                $update->execute([
                    ':password' => $hash,
                    ':id' => $reset_record['user_id'],
                ]);

                $consume = $pdo->prepare('
                    UPDATE password_reset_tokens
                    SET used_at = UTC_TIMESTAMP()
                    WHERE user_id = :user_id AND used_at IS NULL
                ');
                $consume->execute([':user_id' => $reset_record['user_id']]);
                $pdo->commit();
                $success = true;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Password reset failed: ' . $e->getMessage());
                $error = 'Unable to reset your password. Please try again.';
            }
        }
    }
}

if (!$valid_token && !$success) {
    $error = 'This password reset link is invalid or has expired.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - <?= APP_NAME ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.5rem; background: linear-gradient(135deg, #0f172a, #1e293b); font-family: Inter, sans-serif; }
        .reset-card { width: 100%; max-width: 480px; border-radius: 1rem; overflow: hidden; background: #fff; box-shadow: 0 20px 25px rgba(15,23,42,.25); }
        .reset-header { background: linear-gradient(135deg, #2563eb, #1d4ed8); color: #fff; padding: 2rem; text-align: center; }
    </style>
</head>
<body>
<div class="reset-card">
    <div class="reset-header">
        <i class="bi bi-shield-lock-fill fs-2"></i>
        <h4 class="fw-bold mt-2 mb-1">Reset Password</h4>
    </div>
    <div class="p-4">
        <?php if ($success): ?>
            <div class="alert alert-success">Your password has been reset successfully.</div>
            <a href="<?= BASE_URL ?>login.php" class="btn btn-primary w-100">Continue to login</a>
        <?php else: ?>
            <?php if ($error): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>
            <?php if ($valid_token): ?>
                <form method="POST" action="<?= BASE_URL ?>reset_password.php">
                    <?= csrf_input() ?>
                    <input type="hidden" name="token" value="<?= e($token) ?>">
                    <div class="mb-3">
                        <label for="password" class="form-label fw-semibold">New password</label>
                        <input type="password" class="form-control" id="password" name="password" minlength="8" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label fw-semibold">Confirm password</label>
                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="8" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Reset password</button>
                </form>
            <?php endif; ?>
            <div class="text-center mt-3">
                <a href="<?= BASE_URL ?>login.php" class="text-decoration-none small">Back to login</a>
            </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
