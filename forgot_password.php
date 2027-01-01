<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

redirect_if_logged_in();

$message = '';
$message_type = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim(clean_input($_POST['email'] ?? '')));

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $message = 'Invalid security token. Please try again.';
        $message_type = 'danger';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please enter a valid email address.';
        $message_type = 'danger';
    } else {
        try {
            $stmt = $pdo->prepare('SELECT id, email, full_name FROM users WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user) {
                $token = bin2hex(random_bytes(32));
                $token_hash = hash('sha256', $token);
                $expires_at = (new DateTimeImmutable('+30 minutes', new DateTimeZone(APP_TIMEZONE)))
                    ->format('Y-m-d H:i:s');

                $pdo->beginTransaction();
                $delete = $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id');
                $delete->execute([':user_id' => $user['id']]);

                $insert = $pdo->prepare('
                    INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
                    VALUES (:user_id, :token_hash, :expires_at)
                ');
                $insert->execute([
                    ':user_id' => $user['id'],
                    ':token_hash' => $token_hash,
                    ':expires_at' => $expires_at,
                ]);
                $pdo->commit();

                $reset_url = BASE_URL . 'reset_password.php?token=' . rawurlencode($token);
                $subject = 'Password reset request - ' . APP_NAME;
                $body = "Hello " . $user['full_name'] . ",\n\n"
                    . "We received a request to reset your password.\n"
                    . "Reset it within 30 minutes using this link:\n"
                    . $reset_url . "\n\n"
                    . "If you did not request this, you can ignore this email.";
                $headers = "From: no-reply@" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "\r\n"
                    . "Content-Type: text/plain; charset=UTF-8\r\n";

                if (!@mail($user['email'], $subject, $body, $headers)) {
                    error_log('Password reset email could not be sent to ' . $email);
                }
            }

            $message = 'If an account exists for that email, a password reset link has been sent.';
            $message_type = 'success';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset request failed: ' . $e->getMessage());
            $message = 'Unable to process your request right now. Please try again later.';
            $message_type = 'danger';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - <?= APP_NAME ?></title>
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
        <i class="bi bi-key-fill fs-2"></i>
        <h4 class="fw-bold mt-2 mb-1">Forgot Password</h4>
        <p class="small mb-0 text-white-50">Enter your account email</p>
    </div>
    <div class="p-4">
        <?php if ($message): ?>
            <div class="alert alert-<?= e($message_type) ?>"><?= e($message) ?></div>
        <?php endif; ?>
        <form method="POST" action="<?= BASE_URL ?>forgot_password.php">
            <?= csrf_input() ?>
            <div class="mb-3">
                <label for="email" class="form-label fw-semibold">Email address</label>
                <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" required autofocus>
            </div>
            <button type="submit" class="btn btn-primary w-100">
                <i class="bi bi-envelope me-1"></i> Send reset link
            </button>
        </form>
        <div class="text-center mt-3">
            <a href="<?= BASE_URL ?>login.php" class="text-decoration-none small">Back to login</a>
        </div>
    </div>
</div>
</body>
</html>
