<?php
namespace App\Services;
class Management
{
    public static function catalog(array $u): array
    {
        $floors = rows(
            "SELECT id,name,floor_number FROM floors WHERE status='active' ORDER BY floor_number,name",
        );
        $areas = rows(
            "SELECT a.id,a.name,a.floor_id,a.description FROM areas a JOIN floors f ON f.id=a.floor_id WHERE a.status='active' AND f.status='active' ORDER BY a.name",
        );
        return [
            "floors" => $floors,
            "areas" => $areas,
            "seats" => rows("SELECT * FROM seat_availability ORDER BY seat_code"),
            "elements" => rows(
                "SELECT l.* FROM layout_elements l JOIN floors f ON f.id=l.floor_id WHERE f.status='active' ORDER BY l.id",
            ),
        ];
    }
    public static function inventory(array $u, string $type, array $v): void
    {
        Auth::allow($u, "inventory");
        $id = empty($v["id"]) ? null : number($v, "id");
        $tables = ["floor" => "floors", "area" => "areas", "seat" => "seats", "element" => "layout_elements"];
        $table = $tables[$type];
        $before = $id ? one("SELECT * FROM $table WHERE id=?", [$id]) : null;
        ensure(!$id || $before, "Record not found.", 404);
        $reason = $id ? field($v, "reason", 255) : null;
        if (($v["archive"] ?? "") === "1") {
            ensure((bool) $id, "Choose a record.");
            if ($type === "floor") {
                ensure(
                    !scalar("SELECT COUNT(*) FROM areas WHERE floor_id=? AND status='active'", [$id]) &&
                        !scalar("SELECT COUNT(*) FROM layout_elements WHERE floor_id=?", [$id]),
                    "Archive child areas and remove floor landmarks first.",
                    409,
                );
            }
            if ($type === "area") {
                ensure(
                    !scalar("SELECT COUNT(*) FROM seats WHERE area_id=? AND operational_status<>'archived'", [
                        $id,
                    ]) &&
                        !scalar(
                            "SELECT COUNT(*) FROM waiting_list WHERE area_id=? AND active_user IS NOT NULL",
                            [$id],
                        ),
                    "Move or archive seats and resolve this area’s queue first.",
                    409,
                );
            }
            if ($type === "seat") {
                self::vacant($id);
            }
            if ($type === "element") {
                run("DELETE FROM layout_elements WHERE id=?", [$id]);
            } else {
                $column = $type === "seat" ? "operational_status" : "status";
                run("UPDATE $table SET $column='archived' WHERE id=?", [$id]);
            }
            audit($u["id"], "inventory.archive", $type, $id, $reason);
            return;
        }
        ensure(
            ($before["status"] ?? ($before["operational_status"] ?? "active")) !== "archived",
            "Archived records are read-only.",
            409,
        );
        $values = match ($type) {
            "floor" => [
                "name" => field($v, "name", 80),
                "floor_number" => number($v, "floor_number", -10, 200),
            ],
            "area" => [
                "floor_id" => self::parent("floors", $v, "floor_id"),
                "name" => field($v, "name", 80),
                "description" => field($v, "description", 255, false),
            ],
            "seat" => [
                "area_id" => self::parent("areas", $v, "area_id"),
                "seat_code" => field($v, "seat_code", 32),
                "seat_type" => field($v, "seat_type", 60),
                "facilities" => field($v, "facilities", 200, false),
                "rotation" => number($v, "rotation", -180, 180),
            ] + self::position($v),
            "element" => [
                "floor_id" => self::parent("floors", $v, "floor_id"),
                "kind" => choice($v, "kind", ["entrance", "exit", "desk", "table", "label"]),
                "label" => field($v, "label", 80),
            ] + self::position($v),
        };
        if ($type === "seat" && $id && $before["area_id"] != $values["area_id"]) {
            self::vacant($id);
        }
        if ($type === "area" && $id && $before["floor_id"] != $values["floor_id"]) {
            ensure(
                !scalar("SELECT COUNT(*) FROM seats WHERE area_id=? AND operational_status<>'archived'", [
                    $id,
                ]),
                "Move the seats first.",
                409,
            );
        }
        if ($id) {
            run("UPDATE $table SET " . implode("=?,", array_keys($values)) . "=? WHERE id=?", [
                ...array_values($values),
                $id,
            ]);
        } else {
            if ($type === "seat") {
                $values["qr_token"] = bin2hex(random_bytes(32));
            }
            run(
                "INSERT INTO $table(" .
                    implode(",", array_keys($values)) .
                    ") VALUES(" .
                    implode(",", array_fill(0, count($values), "?")) .
                    ")",
                array_values($values),
            );
            $id = (int) db()->lastInsertId();
        }
        unset($before["qr_token"], $values["qr_token"]);
        audit($u["id"], "inventory.save", $type, $id, $reason, $before, $values);
    }
    private static function parent(string $table, array $v, string $k): int
    {
        $id = number($v, $k);
        ensure(
            (bool) scalar("SELECT id FROM $table WHERE id=? AND status='active'", [$id]),
            "Choose an active parent location.",
        );
        return $id;
    }
    public static function position(array $v): array
    {
        $p = [];
        foreach (["position_x", "position_y"] as $k) {
            $n = filter_var($v[$k] ?? null, FILTER_VALIDATE_FLOAT);
            ensure($n !== false && $n >= 0 && $n <= 100, "Position must be between 0 and 100.");
            $p[$k] = round($n, 2);
        }
        return $p;
    }
    private static function vacant(int $id): void
    {
        ensure(
            !scalar("SELECT id FROM seat_sessions WHERE active_seat=?", [$id]) &&
                !scalar("SELECT id FROM reservations WHERE active_seat=?", [$id]),
            "End the session or cancel the hold before changing this seat.",
            409,
        );
    }
    public static function block(array $u, array $v): void
    {
        Auth::allow($u, "operations");
        $id = number($v, "id");
        $before = Library::seat($id);
        $reason = field($v, "reason", 255);
        $status = choice($v, "status", ["active", "blocked"]);
        self::vacant($id);
        run("UPDATE seats SET operational_status=? WHERE id=?", [$status, $id]);
        audit($u["id"], "seat.status", "seat", $id, $reason, $before["operational_status"], $status);
    }
    public static function layout(array $u, array $v): void
    {
        Auth::allow($u, "inventory");
        $floor = self::parent("floors", $v, "floor_id");
        $list = $v["items"] ?? null;
        ensure(is_array($list) && count($list) > 0 && count($list) <= 2000, "Choose up to 2,000 items.");
        $reason = field($v, "reason", 255);
        foreach ($list as $item) {
            ensure(is_array($item), "Invalid item.");
            $p = self::position($item);
            $id = number($item, "id");
            $kind = choice($item, "kind", ["seat", "element"]);
            if ($kind === "seat") {
                ensure(Library::seat($id)["floor_id"] == $floor, "Seat belongs to another floor.");
                $table = "seats";
            } else {
                ensure(
                    scalar("SELECT floor_id FROM layout_elements WHERE id=?", [$id]) == $floor,
                    "Landmark belongs to another floor.",
                );
                $table = "layout_elements";
            }
            $old = one("SELECT position_x,position_y FROM $table WHERE id=?", [$id]);
            run("UPDATE $table SET position_x=?,position_y=? WHERE id=?", [...array_values($p), $id]);
            audit($u["id"], "layout.position", $kind, $id, $reason, $old, $p);
        }
    }
    public static function account(array $u, array $v): array
    {
        Auth::allow($u, "accounts");
        $reason = field($v, "reason", 255);
        $id = empty($v["id"]) ? null : number($v, "id");
        $role = number($v, "role_id", 1, 2);
        $status = choice($v, "account_status", ["active", "pending", "disabled", "archived"]);
        $old = $id ? one("SELECT id,role_id,account_status,can_manage_library FROM users WHERE id=?", [$id]) : null;
        ensure(
            !$id || ($old && !$old["can_manage_library"]),
            "Librarians with full access must manage their own profile.",
            403,
        );
        if ($id && ($status !== "active" || $old["role_id"] != $role)) {
            ensure(
                !scalar("SELECT id FROM reservations WHERE active_user=?", [$id]) &&
                    !scalar("SELECT id FROM seat_sessions WHERE active_user=?", [$id]) &&
                    !scalar("SELECT id FROM waiting_list WHERE active_user=?", [$id]),
                "Resolve active sessions, reservations and queue entries first.",
                409,
            );
        }
        $values = Auth::identity($v, $role === 1);
        if ($id) {
            run(
                "UPDATE users SET student_id=?,first_name=?,last_name=?,email=?,course=?,year_level=?,role_id=?,account_status=?,auth_version=auth_version+1 WHERE id=?",
                [...$values, $role, $status, $id],
            );
        } else {
            run(
                "INSERT INTO users(student_id,first_name,last_name,email,course,year_level,role_id,account_status,password_hash) VALUES(?,?,?,?,?,?,?,?,?)",
                [...$values, $role, $status, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)],
            );
            $id = (int) db()->lastInsertId();
        }
        if ($status === "active" && ($old["account_status"] ?? null) !== "active") {
            notifyUser($id, "approval", "Account approved", "Your library account is ready.");
        }
        audit($u["id"], "account.save", "user", $id, $reason, $old, [
            "role_id" => $role,
            "account_status" => $status,
        ]);
        return !$old && $status === "active" ? ["reset_code" => Auth::issueReset($id)] : [];
    }
    public static function config(array $u, array $v): void
    {
        Auth::allow($u, "settings");
        $reason = field($v, "reason", 255);
        $old = settings();
        $s = ["institution" => field($v, "institution", 120)];
        foreach (["approval_required", "queue_enabled"] as $k) {
            $s[$k] = number($v, $k, 0, 1);
        }
        foreach (
            ["hold_minutes", "session_minutes", "claim_minutes", "extension_minutes", "max_extensions"]
            as $k
        ) {
            $s[$k] = number($v, $k, $k === "max_extensions" ? 0 : 1, $k === "max_extensions" ? 20 : 1440);
        }
        foreach ($s as $k => $value) {
            run("UPDATE settings SET setting_value=? WHERE setting_key=?", [$value, $k]);
        }
        audit($u["id"], "settings.update", "settings", null, $reason, $old, $s);
    }
    public static function hours(array $u, array $v): void
    {
        Auth::allow($u, "settings");
        $day = number($v, "day_of_week", 0, 6);
        $open = field($v, "opening_time", 5);
        $close = field($v, "closing_time", 5);
        $closed = number($v, "is_closed", 0, 1);
        $reason = field($v, "reason", 255);
        foreach ([$open, $close] as $t) {
            ensure((bool) preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $t), "Use a valid 24-hour time.");
        }
        ensure($closed || $open < $close, "Closing time must follow opening time.");
        $old = one("SELECT * FROM operating_hours WHERE day_of_week=?", [$day]);
        run("UPDATE operating_hours SET opening_time=?,closing_time=?,is_closed=? WHERE day_of_week=?", [
            $open,
            $close,
            $closed,
            $day,
        ]);
        audit($u["id"], "hours.update", "hours", $day, $reason, $old, [$open, $close, $closed]);
    }
    public static function permissions(array $u, array $v): void
    {
        Auth::allow($u, "settings");
        ensure($u["role"] === "librarian" && !empty($u["can_manage_library"]), "Full management access required.", 403);
        $reason = field($v, "reason", 255);
        $before = rows("SELECT permission FROM role_permissions WHERE role_id=2");
        run("DELETE FROM role_permissions WHERE role_id=2");
        $new = [];
        foreach (["operations", "reports", "audit"] as $k) {
            if (number($v, $k, 0, 1)) {
                run("INSERT INTO role_permissions VALUES(2,?)", [$k]);
                $new[] = $k;
            }
        }
        audit($u["id"], "permissions.update", "role", 2, $reason, $before, $new);
    }
    public static function announce(array $u, array $v): void
    {
        Auth::allow($u, "operations");
        $reason = field($v, "reason", 255);
        if (!empty($v["id"])) {
            $id = number($v, "id");
            ensure(
                (bool) scalar("SELECT id FROM announcements WHERE id=? AND status='published'", [$id]),
                "Announcement not found.",
                404,
            );
            run("UPDATE announcements SET status='archived' WHERE id=?", [$id]);
            audit($u["id"], "announcement.archive", "announcement", $id, $reason);
            return;
        }
        $title = field($v, "title", 120);
        $msg = field($v, "content", 500);
        run("INSERT INTO announcements(title,content,created_by) VALUES(?,?,?)", [$title, $msg, $u["id"]]);
        $id = (int) db()->lastInsertId();
        run(
            "INSERT INTO notifications(user_id,type,title,message) SELECT id,'announcement',?,? FROM users WHERE account_status='active'",
            [$title, $msg],
        );
        audit($u["id"], "announcement.publish", "announcement", $id, $reason);
    }
}
