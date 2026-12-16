<?php

require_once __DIR__ . '/admin-account.php';

function adminRecoveryIssueCode(PDO $pdo): string
{
    $code = bin2hex(random_bytes(24));
    $hash = hash('sha256', $code);
    $stmt = $pdo->prepare(
        'INSERT INTO admin_recovery_codes (id, code_hash, expires_at)
         VALUES (1, ?, UTC_TIMESTAMP() + INTERVAL 15 MINUTE)
         ON DUPLICATE KEY UPDATE code_hash = ?, expires_at = UTC_TIMESTAMP() + INTERVAL 15 MINUTE'
    );
    $stmt->execute([$hash, $hash]);
    return $code;
}

function adminRecoveryCreateAccount(PDO $pdo, string $code, string $email, string $password): bool
{
    if (preg_match('/\A[a-f0-9]{48}\z/', $code) !== 1) {
        return false;
    }

    $pdo->beginTransaction();
    try {
        $consume = $pdo->prepare(
            'DELETE FROM admin_recovery_codes WHERE id = 1 AND code_hash = ? AND expires_at > UTC_TIMESTAMP()'
        );
        $consume->execute([hash('sha256', $code)]);
        if ($consume->rowCount() !== 1) {
            $pdo->rollBack();
            return false;
        }

        adminAccountCreate($pdo, $email, $password);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
