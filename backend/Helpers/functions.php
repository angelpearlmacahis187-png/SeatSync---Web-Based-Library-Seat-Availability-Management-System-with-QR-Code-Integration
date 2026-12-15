<?php
use App\Models\Database;
use App\Services\Problem;
function db(): PDO
{
    return Database::connection();
}
function run(string $sql, array $args = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s;
}
function rows(string $sql, array $args = []): array
{
    return run($sql, $args)->fetchAll();
}
function one(string $sql, array $args = []): ?array
{
    return run($sql, $args)->fetch() ?: null;
}
function scalar(string $sql, array $args = []): mixed
{
    return run($sql, $args)->fetchColumn();
}
function ensure(bool $condition, string $message, int $status = 422): void
{
    if (!$condition) {
        throw new Problem($message, $status);
    }
}
function field(array $v, string $k, int $max, bool $required = true): string
{
    $s = $v[$k] ?? "";
    ensure(is_string($s) || is_numeric($s), "Invalid " . str_replace("_", " ", $k) . ".");
    $s = trim((string) $s);
    ensure(
        (!$required || $s !== "") && mb_strlen($s) <= $max,
        "Check " . str_replace("_", " ", $k) . " (up to " . $max . " characters).",
    );
    return $s;
}
function number(array $v, string $k, int $min = 1, int $max = 2147483647): int
{
    $n = filter_var($v[$k] ?? null, FILTER_VALIDATE_INT);
    ensure($n !== false && $n >= $min && $n <= $max, "Invalid " . str_replace("_", " ", $k) . ".");
    return $n;
}
function choice(array $v, string $k, array $allowed): string
{
    $s = field($v, $k, 100);
    ensure(in_array($s, $allowed, true), "Invalid " . str_replace("_", " ", $k) . ".");
    return $s;
}
function settings(): array
{
    return run(
        "SELECT setting_key,setting_value FROM settings
         WHERE setting_key NOT IN ('student_id_required','course_required','year_required')",
    )->fetchAll(PDO::FETCH_KEY_PAIR);
}
function notifyUser(int $id, string $type, string $title, string $message, ?string $key = null): void
{
    run(
        "INSERT INTO notifications(user_id,type,title,message,dedupe_key) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE dedupe_key=VALUES(dedupe_key)",
        [$id, $type, $title, $message, $key],
    );
}
function audit(
    ?int $actor,
    string $action,
    string $entity,
    ?int $id,
    ?string $reason = null,
    mixed $before = null,
    mixed $after = null,
): void {
    run(
        "INSERT INTO audit_logs(user_id,action,entity_type,entity_id,reason,previous_value,new_value) VALUES(?,?,?,?,?,?,?)",
        [
            $actor,
            $action,
            $entity,
            $id,
            $reason,
            $before === null ? null : json_encode($before),
            $after === null ? null : json_encode($after),
        ],
    );
}
function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}
function base(): string
{
    return rtrim(cfg("APP_URL", "http://localhost/seatsync/frontend/public"), "/");
}
function assets(string $name): string
{
    return base() . '/' . $name . '?v=' . filemtime(ROOT . '/frontend/public/' . $name);
}
function uri(string $route): string
{
    return base() . "/index.php?r=" . rawurlencode($route);
}
function logFailure(Throwable $e): void
{
    error_log(
        json_encode([
            "utc" => gmdate("c"),
            "error" => get_class($e),
            "code" => $e->getCode(),
            "file" => basename($e->getFile()),
            "line" => $e->getLine(),
        ]) . PHP_EOL,
        3,
        ROOT . "/storage/logs/app.log",
    );
}
function locked(callable $job): mixed
{
    return Database::locked($job);
}
function displayUtcTime(string $utc): string
{
    return (new DateTimeImmutable($utc, new DateTimeZone("UTC")))
        ->setTimezone(new DateTimeZone(date_default_timezone_get()))
        ->format("M j, Y H:i");
}
