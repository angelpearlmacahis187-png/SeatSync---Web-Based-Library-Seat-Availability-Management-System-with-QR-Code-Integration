<?php
namespace App\Services;
class Auth
{
    public const STUDENT_ID_MAX_LENGTH = 7;
    public const COURSES = ['BSIT', 'BSHM', 'BIT', 'BEED', 'BTLED', 'BEED MATH', 'BSFI', 'BSIE'];
    public const YEAR_LEVELS = ['1', '2', '3', '4'];
    public const TERMS_VERSION = '2026-12-11';

    public static function studentIdPattern(): string
    {
        return '[0-9]{1,' . self::STUDENT_ID_MAX_LENGTH . '}';
    }

    public static function start(): void
    {
        $secure = str_starts_with(base(), "https://");
        ensure(cfg("APP_ENV") !== "production" || $secure, "HTTPS configuration is required.", 503);
        ini_set("session.use_strict_mode", "1");
        ini_set("session.use_only_cookies", "1");
        session_name("seatsync_" . substr(hash("sha256", base()), 0, 10));
        session_set_cookie_params([
            "secure" => $secure,
            "httponly" => true,
            "samesite" => "Lax",
            "path" => (parse_url(base(), PHP_URL_PATH) ?: "") . "/",
        ]);
        session_start();
        if (
            isset($_SESSION["last"]) &&
            time() - $_SESSION["last"] > (int) cfg("SESSION_MINUTES", "45") * 60
        ) {
            self::clear();
        }
        $_SESSION["csrf"] ??= bin2hex(random_bytes(32));
    }
    public static function clear(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION["csrf"] = bin2hex(random_bytes(32));
    }
    public static function user(): ?array
    {
        if (empty($_SESSION["uid"])) {
            return null;
        }
        $u = one(
            "SELECT u.id,student_id,first_name,last_name,email,course,year_level,account_status,role_id,can_manage_library,auth_version,r.name role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?",
            [$_SESSION["uid"]],
        );
        if (!$u || $u["account_status"] !== "active" || $u["auth_version"] != $_SESSION["version"]) {
            self::clear();
            return null;
        }
        $u["permissions"] = [];
        if ($u["role"] === "librarian") {
            $u["permissions"] = $u["can_manage_library"]
                ? ["operations", "reports", "audit", "inventory", "accounts", "settings"]
                : run("SELECT permission FROM role_permissions WHERE role_id=?", [$u["role_id"]])
                    ->fetchAll(\PDO::FETCH_COLUMN);
        }
        unset($u["auth_version"]);
        return $u;
    }
    public static function requireUser(): array
    {
        $u = self::user();
        ensure((bool) $u, "Sign in to continue.", 401);
        return $u;
    }
    public static function allow(array $u, string $permission): void
    {
        ensure(in_array($permission, $u["permissions"], true), "You do not have access to this area.", 403);
    }
    public static function student(array $u): void
    {
        ensure($u["role"] === "student", "A student account is required.", 403);
    }
    public static function password(array $v): string
    {
        $p = $v["password"] ?? "";
        ensure(
            is_string($p) &&
                !str_contains($p, chr(0)) &&
                strlen($p) >= 12 &&
                strlen($p) <= 72 &&
                preg_match("/[a-zA-Z]/", $p) &&
                preg_match("/[^a-zA-Z]/", $p),
            "Use 12–72 bytes with a letter and a number or symbol.",
        );
        ensure($p === ($v["confirm_password"] ?? null), "Passwords must match.");
        return $p;
    }
    public static function identity(array $v, bool $student): array
    {
        $email = strtolower(field($v, "email", 190));
        ensure((bool) filter_var($email, FILTER_VALIDATE_EMAIL), "Enter a valid email address.");
        $rawStudentId = $v['student_id'] ?? '';
        $studentId = is_string($rawStudentId) || is_int($rawStudentId) ? trim((string) $rawStudentId) : null;
        ensure(
            $studentId !== null && (
                ($studentId === '' && !$student) ||
                preg_match('/\A' . self::studentIdPattern() . '\z/', $studentId) === 1
            ),
            'Enter a student ID with 1 to ' . self::STUDENT_ID_MAX_LENGTH . ' digits.',
        );
        $course = field($v, 'course', 120, false);
        ensure(
            ($course === '' && !$student) || in_array($course, self::COURSES, true),
            'Select a course or program from the list.',
        );
        $year = field($v, 'year_level', 30, false);
        ensure(
            ($year === '' && !$student) || in_array($year, self::YEAR_LEVELS, true),
            'Select a year level from 1 to 4.',
        );
        return [
            $studentId === '' ? null : $studentId,
            field($v, "first_name", 80),
            field($v, "last_name", 80),
            $email,
            $course,
            $year,
        ];
    }
    public static function register(array $v): string
    {
        ensure(
            ($v['terms_version'] ?? null) === self::TERMS_VERSION,
            'Review and accept the current Terms and Conditions to register.',
        );
        $values = self::identity($v, true);
        $hash = password_hash(self::password($v), PASSWORD_DEFAULT);
        return locked(function () use ($values, $hash) {
            $status = settings()["approval_required"] === "1" ? "pending" : "active";
            run(
                "INSERT INTO users(student_id,first_name,last_name,email,course,year_level,password_hash,role_id,account_status) VALUES(?,?,?,?,?,?,?,1,?)",
                [...$values, $hash, $status],
            );
            $id = (int) db()->lastInsertId();
            audit($id, 'terms.accept', 'user', $id, null, null, ['version' => self::TERMS_VERSION]);
            return $status;
        });
    }
    public static function throttle(string $key, int $limit): void
    {
        $key = hash("sha256", $key);
        run(
            "INSERT INTO auth_attempts VALUES(?,1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE attempts=IF(started_at<UTC_TIMESTAMP()-INTERVAL 15 MINUTE,1,attempts+1),started_at=IF(attempts=1,UTC_TIMESTAMP(),started_at)",
            [$key],
        );
        ensure(
            (int) scalar("SELECT attempts FROM auth_attempts WHERE bucket=?", [$key]) <= $limit,
            "Too many attempts. Try again in 15 minutes.",
            429,
        );
    }
    public static function login(array $v): void
    {
        $email = strtolower(field($v, "email", 190));
        $ip = $_SERVER["REMOTE_ADDR"] ?? "cli";
        self::throttle("ip:" . $ip, 100);
        self::throttle("login:" . $email, 12);
        $u = one("SELECT id,password_hash,account_status,auth_version FROM users WHERE email=?", [$email]);
        $p = $v["password"] ?? "";
        ensure(is_string($p) && strlen($p) <= 128, "Invalid email or password.", 401);
        $ok = password_verify(
            $p,
            $u["password_hash"] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.',
        );
        ensure($u && $ok, "Invalid email or password.", 401);
        ensure(
            $u["account_status"] === "active",
            $u["account_status"] === "pending"
                ? "Your registration is awaiting approval."
                : "This account is inactive.",
            403,
        );
        run("DELETE FROM auth_attempts WHERE bucket=?", [hash("sha256", "login:" . $email)]);
        self::clear();
        $_SESSION["uid"] = $u["id"];
        $_SESSION["version"] = $u["auth_version"];
        $_SESSION["last"] = time();
    }
    public static function issueReset(int $id): string
    {
        ensure(
            (bool) one("SELECT id FROM users WHERE id=? AND account_status='active'", [$id]),
            "Choose an active account.",
        );
        $token = bin2hex(random_bytes(32));
        run("UPDATE password_resets SET used_at=UTC_TIMESTAMP() WHERE user_id=? AND used_at IS NULL", [$id]);
        run(
            "INSERT INTO password_resets(user_id,token_hash,expires_at) VALUES(?,?,UTC_TIMESTAMP()+INTERVAL 20 MINUTE)",
            [$id, hash("sha256", $token)],
        );
        return $token;
    }
    public static function reset(array $v): void
    {
        $r = one(
            "SELECT id,user_id FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>UTC_TIMESTAMP() FOR UPDATE",
            [hash("sha256", field($v, "token", 128))],
        );
        ensure((bool) $r, "This reset code is invalid or expired.");
        $hash = password_hash(self::password($v), PASSWORD_DEFAULT);
        run("UPDATE users SET password_hash=?,auth_version=auth_version+1 WHERE id=?", [
            $hash,
            $r["user_id"],
        ]);
        run("UPDATE password_resets SET used_at=UTC_TIMESTAMP() WHERE user_id=? AND used_at IS NULL", [
            $r["user_id"],
        ]);
        audit($r["user_id"], "password.reset", "user", $r["user_id"]);
    }
}
