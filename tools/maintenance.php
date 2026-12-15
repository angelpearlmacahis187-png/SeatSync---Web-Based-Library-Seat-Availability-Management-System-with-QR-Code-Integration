<?php
if (PHP_SAPI !== "cli") {
    exit(1);
}
require dirname(__DIR__) . "/backend/config.php";
try {
    App\Services\Library::maintain(true);
    run("DELETE FROM auth_attempts WHERE started_at<UTC_TIMESTAMP()-INTERVAL 1 DAY");
    run("DELETE FROM password_resets WHERE expires_at<UTC_TIMESTAMP()-INTERVAL 1 DAY");
    echo "Maintenance complete.\n";
} catch (Throwable $e) {
    logFailure($e);
    fwrite(STDERR, "Maintenance failed. See the private application log.\n");
    exit(1);
}
