<?php
namespace App\Controllers;
use App\Services\{Auth, Library, Management, Reports, Status};
use App\Models\Records;
class ApiController
{
    public static function handle(string $route, string $method, array $v): mixed
    {
        if ($method === "POST") {
            $csrf = $_SERVER["HTTP_X_CSRF_TOKEN"] ?? ($v["_csrf"] ?? null);
            ensure(
                is_string($csrf) && hash_equals($_SESSION["csrf"], $csrf),
                "Your form has expired. Reload the page and try again.",
                403,
            );
            if ($route === "login") {
                Auth::login($v);
                return ["csrf" => $_SESSION["csrf"]];
            }
            if ($route === "register") {
                Auth::throttle("register:" . ($_SERVER["REMOTE_ADDR"] ?? ""), 30);
                $status = Auth::register($v);
                return [
                    "message" => $status === "pending"
                        ? "Registration received. Wait for library staff to approve your account before signing in."
                        : "Account created. You can now sign in.",
                ];
            }
            if ($route === "reset") {
                Auth::throttle("reset:" . ($_SERVER["REMOTE_ADDR"] ?? ""), 20);
                locked(fn() => Auth::reset($v));
                return ["message" => "Password updated. Sign in with your new password."];
            }
        }
        $u = Auth::requireUser();
        if ($method === "POST" || $route !== "status" || ($_SERVER["HTTP_X_USER_ACTIVE"] ?? "") === "1") {
            $_SESSION["last"] = time();
        }
        if ($method === "GET") {
            switch ($route) {
                case "me":
                    return $u;
                case "status":
                    Library::maintain();
                    return Status::read($u);
                case "layout":
                    Library::maintain();
                    return Management::catalog($u);
                case "seat":
                    Library::maintain();
                    return Library::seat(number($v, "id"));
                case "records":
                    return Records::page($u, field($v, "collection", 40), $v);
                case "settings":
                    Auth::allow($u, "settings");
                    return [
                        "settings" => settings(),
                        "hours" => array_map(
                            fn($day) => $day + ["display_hours" => $day["is_closed"] ? "Closed" : Library::formatHours($day)],
                            rows("SELECT * FROM operating_hours ORDER BY day_of_week"),
                        ),
                        "permissions" => run(
                            "SELECT permission FROM role_permissions WHERE role_id=2",
                        )->fetchAll(\PDO::FETCH_COLUMN),
                    ];
                case "reports":
                    return Reports::build($u, $v);
                case "csv":
                case "pdf":
                    Reports::export($u, $v, $route);
                case "qr":
                    self::qr($u, $v);
                    exit();
                default:
                    ensure(false, "Endpoint not found.", 404);
            }
        }
        ensure($method === "POST", "Method not allowed.", 405);
        if ($route === "logout") {
            Auth::clear();
            return [];
        }
        if ($route === "qr-validate") {
            Library::maintain();
            return Library::token($v);
        }
        Library::maintain();
        return locked(function () use ($route, $v) {
            $u = Auth::requireUser();
            Library::tick();
            $out = [];
            switch ($route) {
                case "reserve":
                    Library::reserve($u, $v);
                    break;
                case "cancel":
                    Library::cancel($u, $v);
                    break;
                case "checkin":
                    Library::checkin($u, $v);
                    break;
                case "checkout":
                case "request-extension":
                case "end":
                case "verify":
                case "extend":
                case "reject":
                    Library::session($u, $v, $route);
                    break;
                case "join":
                case "leave":
                    Library::queue($u, $v, $route === "join");
                    break;
                case "read":
                    run(
                        "UPDATE notifications SET read_at=COALESCE(read_at,UTC_TIMESTAMP()) WHERE id=? AND user_id=?",
                        [number($v, "id"), $u["id"]],
                    );
                    break;
                case "read-all":
                    run(
                        "UPDATE notifications SET read_at=UTC_TIMESTAMP() WHERE user_id=? AND read_at IS NULL",
                        [$u["id"]],
                    );
                    break;
                case "profile":
                    $values = Auth::identity($v, $u["role"] === "student");
                    run(
                        "UPDATE users SET student_id=?,first_name=?,last_name=?,email=?,course=?,year_level=? WHERE id=?",
                        [...$values, $u["id"]],
                    );
                    break;
                case "password":
                    $old = $v["current_password"] ?? "";
                    ensure(
                        is_string($old) &&
                            password_verify(
                                $old,
                                scalar("SELECT password_hash FROM users WHERE id=?", [$u["id"]]),
                            ),
                        "Current password is incorrect.",
                        403,
                    );
                    run("UPDATE users SET password_hash=?,auth_version=auth_version+1 WHERE id=?", [
                        password_hash(Auth::password($v), PASSWORD_DEFAULT),
                        $u["id"],
                    ]);
                    run(
                        "UPDATE password_resets SET used_at=UTC_TIMESTAMP() WHERE user_id=? AND used_at IS NULL",
                        [$u["id"]],
                    );
                    $_SESSION["version"]++;
                    session_regenerate_id(true);
                    audit($u["id"], "password.change", "user", $u["id"]);
                    break;
                case "floor":
                case "area":
                case "seat":
                case "element":
                    Management::inventory($u, $route, $v);
                    break;
                case "layout":
                    Management::layout($u, $v);
                    break;
                case "block":
                    Management::block($u, $v);
                    break;
                case "regenerate":
                    Auth::allow($u, "inventory");
                    $id = number($v, "id");
                    Library::seat($id);
                    $reason = field($v, "reason", 255);
                    run("UPDATE seats SET qr_token=? WHERE id=?", [bin2hex(random_bytes(32)), $id]);
                    audit($u["id"], "qr.regenerate", "seat", $id, $reason);
                    break;
                case "account":
                    $out = Management::account($u, $v);
                    break;
                case "issue-reset":
                    Auth::allow($u, "accounts");
                    $id = number($v, "id");
                    ensure(
                        (bool) scalar("SELECT id FROM users WHERE id=? AND can_manage_library=0", [$id]),
                        "Full-access librarian recovery requires the local setup tool.",
                        403,
                    );
                    $reason = field($v, "reason", 255);
                    $out = ["reset_code" => Auth::issueReset($id)];
                    audit($u["id"], "password.issue", "user", $id, $reason);
                    break;
                case "settings":
                    Management::config($u, $v);
                    break;
                case "hours":
                    Management::hours($u, $v);
                    break;
                case "permissions":
                    Management::permissions($u, $v);
                    break;
                case "announce":
                    Management::announce($u, $v);
                    break;
                default:
                    ensure(false, "Endpoint not found.", 404);
            }
            Library::offer();
            return $out;
        });
    }
    private static function qr(array $u, array $v): never
    {
        Auth::allow($u, "inventory");
        $seat = Library::seat(number($v, "id"));
        $token = scalar("SELECT qr_token FROM seats WHERE id=?", [$seat["id"]]);
        $qr = \Endroid\QrCode\QrCode::create("seatsync:" . $token)
            ->setSize(320)
            ->setMargin(16);
        $svg = (new \Endroid\QrCode\Writer\SvgWriter())->write($qr)->getString();
        if (isset($v["download"])) {
            header("Content-Type: image/svg+xml");
            header('Content-Disposition: attachment; filename="seatsync-seat-' . $seat["id"] . '.svg"');
            echo $svg;
            exit();
        }
        require PAGE_PATH . "/label.php";
        exit();
    }
}
