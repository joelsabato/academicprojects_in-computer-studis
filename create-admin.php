<?php
declare(strict_types=1);

/*
 * Run this file ONLY through Windows Command Prompt.
 * It creates or upgrades the Super Admin account.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied. Run this script through Command Prompt.');
}

require_once __DIR__ . '/bootstrap.php';

if (!isset($pdo) || !$pdo instanceof PDO) {
    exit("ERROR: Database connection was not loaded from bootstrap.php\n");
}

$email = 'sabatojoel001@gmail.com';
$name = 'Joel Sabato';

echo "=====================================\n";
echo " JOEL ICT LEARNING - ADMIN SETUP\n";
echo "=====================================\n";
echo "Administrator: $email\n";
echo "Enter a NEW password for this account.\n";
echo "Minimum length: 12 characters\n";
echo "Password: ";

$password = trim((string) fgets(STDIN));

if (strlen($password) < 12) {
    exit("\nERROR: Password must contain at least 12 characters.\n");
}

try {
    $pdo->beginTransaction();

    // Find existing account.
    $stmt = $pdo->prepare(
        "SELECT id FROM users WHERE email = ? LIMIT 1"
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $hash = password_hash($password, PASSWORD_DEFAULT);

    if ($user) {
        $userId = (int) $user['id'];

        $stmt = $pdo->prepare(
            "UPDATE users
             SET full_name = ?, password_hash = ?, status = 'active'
             WHERE id = ?"
        );
        $stmt->execute([$name, $hash, $userId]);

        echo "\nExisting account updated.\n";
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO users (full_name, email, password_hash, status)
             VALUES (?, ?, ?, 'active')"
        );
        $stmt->execute([$name, $email, $hash]);

        $userId = (int) $pdo->lastInsertId();

        echo "\nNew administrator account created.\n";
    }

    // Find Super Admin role.
    $stmt = $pdo->prepare(
        "SELECT id FROM roles WHERE name = 'super_admin' LIMIT 1"
    );
    $stmt->execute();
    $role = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$role) {
        throw new RuntimeException(
            "The super_admin role does not exist. Check the imported database."
        );
    }

    // Assign Super Admin role.
    $stmt = $pdo->prepare(
        "INSERT IGNORE INTO user_roles (user_id, role_id)
         VALUES (?, ?)"
    );
    $stmt->execute([$userId, (int) $role['id']]);

    $pdo->commit();

    echo "\n=====================================\n";
    echo "ADMIN ACCOUNT READY\n";
    echo "Email: $email\n";
    echo "Status: active\n";
    echo "Role: super_admin\n";
    echo "=====================================\n";
    echo "You can now test your login page.\n";

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    echo "\nSETUP FAILED:\n";
    echo $e->getMessage() . "\n";
}
