<?php
declare(strict_types=1);
if (PHP_SAPI !== "cli") {
    exit(1);
}
require dirname(__DIR__) . "/backend/config.php";
use App\Services\Auth;
try {
    $email = strtolower(trim($argv[1] ?? ""));
    ensure(
        (bool) filter_var($email, FILTER_VALIDATE_EMAIL),
        "Usage: php tools/librarian.php librarian@institution.edu [--recover]",
    );
    $token = locked(function () use ($email, $argv) {
        $user = one("SELECT id,role_id,can_manage_library FROM users WHERE email=?", [$email]);
        if (in_array("--recover", $argv, true)) {
            ensure($user && (int) $user["role_id"] === 2 && $user["can_manage_library"], "Full-access librarian account not found.");
            $id = $user["id"];
        } else {
            ensure(
                !scalar("SELECT COUNT(*) FROM users WHERE role_id=2 AND can_manage_library=1"),
                "A full-access librarian already exists. Use --recover with its address.",
            );
            run(
                "INSERT INTO users(first_name,last_name,email,password_hash,role_id,can_manage_library,account_status) VALUES('Library','Librarian',?,?,2,1,'active')",
                [$email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)],
            );
            $id = (int) db()->lastInsertId();
        }
        audit(null, "librarian.bootstrap", "user", $id, "Local CLI operator");
        return Auth::issueReset($id);
    });
    echo "Open " . uri("reset") . PHP_EOL . "One-use setup code (20 minutes): " . $token . PHP_EOL;
} catch (Throwable $e) {
    fwrite(
        STDERR,
        ($e instanceof App\Services\Problem
            ? $e->getMessage()
            : "Unable to initialize. Check database configuration.") . PHP_EOL,
    );
    exit(1);
}
