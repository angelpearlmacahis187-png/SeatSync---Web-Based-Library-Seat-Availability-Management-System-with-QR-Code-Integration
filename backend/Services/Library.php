<?php
namespace App\Services;
use DateTimeImmutable;
class Library
{
    public static function hours(): array
    {
        $now = new DateTimeImmutable();
        $h = one("SELECT * FROM operating_hours WHERE day_of_week=?", [(int) $now->format("w")]);
        $open =
            $h &&
            !$h["is_closed"] &&
            $now->format("H:i:s") >= $h["opening_time"] &&
            $now->format("H:i:s") < $h["closing_time"];
        return [
            "open" => (bool) $open,
            "hours" =>
                $h && !$h["is_closed"]
                    ? self::formatHours($h)
                    : "Closed today",
        ];
    }
    public static function formatHours(array $hours): string
    {
        $opening = new DateTimeImmutable($hours["opening_time"]);
        $closing = new DateTimeImmutable($hours["closing_time"]);
        return $opening->format("g:i A") . " – " . $closing->format("g:i A");
    }
    public static function maintain(bool $force = false): void
    {
        if (!$force && !scalar("SELECT next_due<=UTC_TIMESTAMP() FROM system_lock WHERE id=1")) {
            return;
        }
        locked(function () use ($force) {
            if ($force || scalar("SELECT next_due<=UTC_TIMESTAMP() FROM system_lock WHERE id=1")) {
                self::tick();
            }
        });
    }
    public static function tick(): void
    {
        foreach (
            rows(
                "SELECT r.id,r.user_id,s.seat_code FROM reservations r JOIN seats s ON s.id=r.seat_id WHERE r.status IN ('pending','confirmed') AND r.expires_at<=UTC_TIMESTAMP()",
            )
            as $r
        ) {
            run("UPDATE reservations SET status='expired' WHERE id=?", [$r["id"]]);
            run("UPDATE waiting_list SET status='expired' WHERE reservation_id=? AND status='offered'", [
                $r["id"],
            ]);
            notifyUser(
                $r["user_id"],
                "reservation_expired",
                "Reservation expired",
                "Your hold on " . $r["seat_code"] . " has ended.",
            );
        }
        run(
            "UPDATE seat_sessions SET status='review', verification_status='required' WHERE status='active' AND expected_end_at<=UTC_TIMESTAMP()",
        );
        run("INSERT INTO notifications(user_id,type,title,message,dedupe_key)
   SELECT user_id,'reservation_expiring','Reservation ending soon',CONCAT('Check in at ',seat_code,' before your hold expires.'),CONCAT('hold:',r.id) FROM reservations r JOIN seats s ON s.id=r.seat_id
   WHERE r.status IN ('confirmed','pending') AND expires_at BETWEEN UTC_TIMESTAMP() AND UTC_TIMESTAMP()+INTERVAL 3 MINUTE ON DUPLICATE KEY UPDATE dedupe_key=VALUES(dedupe_key)");
        run("INSERT INTO notifications(user_id,type,title,message,dedupe_key) SELECT user_id,'session_expiring','Session ending soon',CONCAT('Your recorded session at ',seat_code,' ends within ten minutes.'),CONCAT('end:',t.id,':',extension_count)
   FROM seat_sessions t JOIN seats s ON s.id=t.seat_id WHERE t.status='active' AND expected_end_at BETWEEN UTC_TIMESTAMP() AND UTC_TIMESTAMP()+INTERVAL 10 MINUTE ON DUPLICATE KEY UPDATE dedupe_key=VALUES(dedupe_key)");
        self::offer();
        run("UPDATE system_lock SET next_due=UTC_TIMESTAMP()+INTERVAL 3 SECOND WHERE id=1");
    }
    public static function offer(): void
    {
        if (!scalar("SELECT EXISTS(SELECT 1 FROM waiting_list WHERE status='waiting')")) {
            return;
        }
        $s = settings();
        if (!$s["queue_enabled"] || !self::hours()["open"]) {
            return;
        }
        $queue = rows(
            "SELECT w.id,w.user_id,w.area_id FROM waiting_list w JOIN users u ON u.id=w.user_id AND u.account_status='active' AND u.role_id=1 LEFT JOIN reservations r ON r.active_user=u.id LEFT JOIN seat_sessions t ON t.active_user=u.id WHERE w.status='waiting' AND r.id IS NULL AND t.id IS NULL ORDER BY w.joined_at,w.id",
        );
        foreach ($queue as $q) {
            $sql = "SELECT id,seat_code FROM seat_availability WHERE status='available'";
            $args = [];
            if ($q["area_id"]) {
                $sql .= " AND area_id=?";
                $args[] = $q["area_id"];
            }
            $seat = one($sql . " ORDER BY id LIMIT 1", $args);
            if (!$seat) {
                continue;
            }
            $id = self::hold($q["user_id"], $seat["id"], (int) $s["claim_minutes"], "pending");
            run(
                "UPDATE waiting_list SET status='offered',offered_seat_id=?,reservation_id=?,offered_at=UTC_TIMESTAMP(),expires_at=(SELECT expires_at FROM reservations WHERE id=?) WHERE id=?",
                [$seat["id"], $id, $id, $q["id"]],
            );
            notifyUser(
                $q["user_id"],
                "waiting_offer",
                "Seat available · " . $seat["seat_code"],
                "A seat is held for you. Scan its label before the claim period ends.",
            );
        }
    }
    private static function hold(int $user, int $seat, int $minutes, string $status): int
    {
        run(
            "INSERT INTO reservations(user_id,seat_id,reserved_at,expires_at,status) VALUES(?,?,UTC_TIMESTAMP(),TIMESTAMPADD(MINUTE,?,UTC_TIMESTAMP()),?)",
            [$user, $seat, $minutes, $status],
        );
        return (int) db()->lastInsertId();
    }
    public static function seat(int $id): array
    {
        $s = one("SELECT * FROM seat_availability WHERE id=?", [$id]);
        ensure((bool) $s, "Seat is unavailable or archived.", 404);
        return $s;
    }
    public static function token(array $v): array
    {
        $token = field($v, "token", 128);
        ensure(
            (bool) preg_match('/^[a-f0-9]{64}$/D', $token),
            "Invalid seat code. Enter the full code printed on the label.",
        );
        $id = scalar("SELECT id FROM seats WHERE qr_token=? AND operational_status<>'archived'", [$token]);
        ensure((bool) $id, "Unrecognized or revoked seat code.", 404);
        return self::seat((int) $id);
    }
    public static function reserve(array $u, array $v): void
    {
        Auth::student($u);
        ensure(self::hours()["open"], "The library is closed.", 409);
        $seat = self::seat(number($v, "seat_id"));
        ensure(
            $seat["status"] === "available",
            "This seat is already reserved, occupied or unavailable.",
            409,
        );
        ensure(
            !scalar("SELECT id FROM reservations WHERE active_user=?", [$u["id"]]),
            "You already hold a reservation.",
            409,
        );
        ensure(
            !scalar("SELECT id FROM seat_sessions WHERE active_user=?", [$u["id"]]),
            "You already have an active session.",
            409,
        );
        self::hold($u["id"], $seat["id"], (int) settings()["hold_minutes"], "confirmed");
        run("UPDATE waiting_list SET status='left' WHERE active_user=? AND status='waiting'", [$u["id"]]);
        notifyUser(
            $u["id"],
            "reservation_confirmed",
            "Reservation confirmed",
            "Seat " . $seat["seat_code"] . " is held for you.",
        );
    }
    public static function checkin(array $u, array $v): void
    {
        Auth::student($u);
        $seat = self::token($v);
        ensure(self::hours()["open"], "The library is closed.", 409);
        ensure(
            !scalar("SELECT id FROM seat_sessions WHERE active_user=?", [$u["id"]]),
            "You already have an active session.",
            409,
        );
        $r = one("SELECT id,seat_id,expires_at FROM reservations WHERE active_user=?", [$u["id"]]);
        ensure(!$r || $r["seat_id"] == $seat["id"], "Cancel your other reservation first.", 409);
        if (!empty($v["reservation_id"])) {
            ensure(
                $r && $r["id"] == number($v, "reservation_id"),
                "Your reservation has expired or ended.",
                409,
            );
        }
        ensure(
            $seat["status"] === "available" || ($r && $seat["status"] === "reserved"),
            "This seat is occupied, reserved or unavailable.",
            409,
        );
        if ($r) {
            run("UPDATE reservations SET status='checked_in' WHERE id=?", [$r["id"]]);
            run("UPDATE waiting_list SET status='claimed' WHERE reservation_id=?", [$r["id"]]);
        }
        run("UPDATE waiting_list SET status='left' WHERE active_user=? AND status='waiting'", [$u["id"]]);
        run(
            "INSERT INTO seat_sessions(user_id,seat_id,reservation_id,check_in_at,expected_end_at,status) VALUES(?,?,?,UTC_TIMESTAMP(),TIMESTAMPADD(MINUTE,?,UTC_TIMESTAMP()),'active')",
            [$u["id"], $seat["id"], $r["id"] ?? null, (int) settings()["session_minutes"]],
        );
        notifyUser(
            $u["id"],
            "checkin",
            "Checked in",
            "Your session at " . $seat["seat_code"] . " has started.",
        );
    }
    public static function cancel(array $u, array $v): void
    {
        $id = number($v, "id");
        $r = one("SELECT * FROM reservations WHERE id=?", [$id]);
        ensure((bool) $r, "Reservation not found.", 404);
        if ($u["role"] !== "student") {
            Auth::allow($u, "operations");
            $reason = field($v, "reason", 255);
        } else {
            ensure($r["user_id"] == $u["id"], "This reservation belongs to another student.", 403);
            $reason = null;
        }
        ensure(
            in_array($r["status"], ["pending", "confirmed"], true),
            "Reservation expired or already ended.",
            409,
        );
        run("UPDATE reservations SET status='cancelled' WHERE id=?", [$id]);
        run("UPDATE waiting_list SET status='left' WHERE reservation_id=? AND status='offered'", [$id]);
        audit($u["id"], "reservation.cancel", "reservation", $id, $reason, $r["status"], "cancelled");
        notifyUser(
            $r["user_id"],
            "cancelled",
            "Reservation cancelled",
            $reason ?? "You released your reservation.",
        );
    }
    public static function session(array $u, array $v, string $action): void
    {
        $id = number($v, "id");
        $t = one("SELECT * FROM seat_sessions WHERE id=?", [$id]);
        ensure((bool) $t, "Session not found.", 404);
        $student = in_array($action, ["checkout", "request-extension"], true);
        if ($student) {
            Auth::student($u);
            ensure($t["user_id"] == $u["id"], "This session belongs to another student.", 403);
            $reason = null;
        } else {
            Auth::allow($u, "operations");
            $reason = field($v, "reason", 255);
        }
        ensure(in_array($t["status"], ["active", "review"], true), "This session has already ended.", 409);
        $p = settings();
        switch ($action) {
            case "checkout":
            case "end":
                if (!empty($v["token"])) {
                    ensure(self::token($v)["id"] == $t["seat_id"], "Scan the assigned seat label.", 409);
                }
                $status = $student ? "completed" : "terminated";
                run(
                    "UPDATE seat_sessions SET status=?,check_out_at=UTC_TIMESTAMP(),duration_seconds=TIMESTAMPDIFF(SECOND,check_in_at,UTC_TIMESTAMP()),extension_requested=0,correction_reason=? WHERE id=?",
                    [$status, $reason, $id],
                );
                if ($t["reservation_id"]) {
                    run("UPDATE reservations SET status='completed' WHERE id=?", [$t["reservation_id"]]);
                }
                notifyUser(
                    $t["user_id"],
                    "checkout",
                    "Session completed",
                    $reason ?? "Your check-out was recorded.",
                );
                break;
            case "request-extension":
                ensure(
                    !$t["extension_requested"] && $t["extension_count"] < (int) $p["max_extensions"],
                    "Extension pending or limit reached.",
                    409,
                );
                run("UPDATE seat_sessions SET extension_requested=1 WHERE id=?", [$id]);
                break;
            case "extend":
                ensure(
                    $t["status"] === "review" || $t["extension_requested"],
                    "No extension is pending.",
                    409,
                );
                run(
                    "UPDATE seat_sessions SET status='active',verification_status='verified',verified_by=?,extension_count=extension_count+1,extension_requested=0,expected_end_at=TIMESTAMPADD(MINUTE,?,GREATEST(UTC_TIMESTAMP(),expected_end_at)) WHERE id=?",
                    [$u["id"], (int) $p["extension_minutes"], $id],
                );
                notifyUser(
                    $t["user_id"],
                    "extension_approved",
                    "Session extended",
                    "Your new end time is on your dashboard.",
                );
                break;
            case "reject":
                ensure((bool) $t["extension_requested"], "No extension is pending.", 409);
                run("UPDATE seat_sessions SET extension_requested=0 WHERE id=?", [$id]);
                notifyUser($t["user_id"], "extension_rejected", "Extension declined", $reason);
                break;
            case "verify":
                ensure($t["status"] === "active", "Extend the expired session or confirm vacancy.", 409);
                run("UPDATE seat_sessions SET verification_status='verified',verified_by=? WHERE id=?", [
                    $u["id"],
                    $id,
                ]);
                break;
        }
        audit(
            $u["id"],
            "session." . $action,
            "session",
            $id,
            $reason,
            ["status" => $t["status"], "verified" => $t["verification_status"]],
            one("SELECT status,verification_status,expected_end_at FROM seat_sessions WHERE id=?", [$id]),
        );
    }
    public static function queue(array $u, array $v, bool $join): void
    {
        if ($join) {
            Auth::student($u);
            ensure(self::hours()["open"], "Seat requests are only accepted during library hours.", 409);
            ensure((bool) settings()["queue_enabled"], "The waiting list is closed.", 409);
            $a = empty($v["area_id"]) ? null : number($v, "area_id");
            if ($a) {
                ensure(
                    (bool) scalar(
                        "SELECT a.id FROM areas a JOIN floors f ON f.id=a.floor_id WHERE a.id=? AND a.status='active' AND f.status='active'",
                        [$a],
                    ),
                    "Choose an active area.",
                );
            }
            ensure(
                !scalar("SELECT id FROM reservations WHERE active_user=?", [$u["id"]]) &&
                    !scalar("SELECT id FROM seat_sessions WHERE active_user=?", [$u["id"]]),
                "End your current booking first.",
                409,
            );
            ensure(
                !scalar("SELECT id FROM waiting_list WHERE active_user=?", [$u["id"]]),
                "You are already on the waiting list.",
                409,
            );
            $seatOptions = one(
                "SELECT COUNT(*) usable, COUNT(CASE WHEN status='available' THEN 1 END) available
                 FROM seat_availability WHERE status<>'unavailable'" . ($a ? " AND area_id=?" : ""),
                $a ? [$a] : [],
            );
            ensure((int) $seatOptions["usable"] > 0, "There are no reservable seats in this area.", 409);
            ensure(
                (int) $seatOptions["available"] === 0,
                "A suitable seat is already available. Reserve it instead.",
                409,
            );
            run(
                "INSERT INTO waiting_list(user_id,area_id,joined_at,status) VALUES(?,?,UTC_TIMESTAMP(),'waiting')",
                [$u["id"], $a],
            );
            return;
        }
        $q = one("SELECT * FROM waiting_list WHERE id=?", [number($v, "id")]);
        ensure((bool) $q, "Queue entry not found.", 404);
        if ($u["role"] === "student") {
            ensure($q["user_id"] == $u["id"], "Access denied.", 403);
            $reason = null;
        } else {
            Auth::allow($u, "operations");
            $reason = field($v, "reason", 255);
        }
        ensure(in_array($q["status"], ["offered", "waiting"], true), "Entry already closed.", 409);
        if ($q["reservation_id"]) {
            self::cancel($u, ["id" => $q["reservation_id"], "reason" => $reason]);
        }
        run("UPDATE waiting_list SET status='left' WHERE id=?", [$q["id"]]);
        audit($u["id"], "queue.remove", "waiting_list", $q["id"], $reason);
    }
}
