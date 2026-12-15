<?php
namespace App\Models;
use App\Services\Auth;
class Records
{
    public static function page(array $u, string $key, array $v): array
    {
        $maps = [
            "accounts" => [
                "accounts",
                "SELECT u.id,u.student_id,u.first_name,u.last_name,u.email,u.course,u.year_level,u.role_id,u.can_manage_library,r.name role,u.account_status status FROM users u JOIN roles r ON r.id=u.role_id",
                ["email", "first_name", "last_name", "student_id"],
            ],
            "reservations" => [
                "operations",
                "SELECT r.id,r.user_id,CONCAT(u.first_name,' ',u.last_name) student,s.seat_code,r.reserved_at,r.expires_at,r.status FROM reservations r JOIN users u ON u.id=r.user_id JOIN seats s ON s.id=r.seat_id",
                ["student", "seat_code"],
            ],
            "sessions" => [
                "operations",
                "SELECT t.id,t.user_id,CONCAT(u.first_name,' ',u.last_name) student,s.seat_code,t.check_in_at,t.expected_end_at,t.check_out_at,t.duration_seconds,t.verification_status,t.extension_count,t.extension_requested,t.correction_reason,t.status FROM seat_sessions t JOIN users u ON u.id=t.user_id JOIN seats s ON s.id=t.seat_id",
                ["student", "seat_code", "verification_status"],
            ],
            "queue" => [
                "operations",
                "SELECT w.id,w.user_id,CONCAT(u.first_name,' ',u.last_name) student,COALESCE(a.name,'Any area') area,s.seat_code,w.joined_at,w.offered_at,w.expires_at,w.status FROM waiting_list w JOIN users u ON u.id=w.user_id LEFT JOIN areas a ON a.id=w.area_id LEFT JOIN seats s ON s.id=w.offered_seat_id",
                ["student", "area"],
            ],
            "audit" => [
                "audit",
                "SELECT l.id,COALESCE(u.email,'System') actor,l.action,l.entity_type,l.entity_id,l.previous_value,l.new_value,l.reason,l.created_at,l.action status FROM audit_logs l LEFT JOIN users u ON u.id=l.user_id",
                ["actor", "entity_type", "action", "reason"],
            ],
            "announcements" => [
                "operations",
                "SELECT id,title,content,published_at,status FROM announcements",
                ["title", "content"],
            ],
            "seats" => [
                "inventory",
                "SELECT s.id,s.seat_code,s.area_id,a.name area,s.seat_type,s.facilities,s.position_x,s.position_y,s.rotation,s.operational_status status FROM seats s JOIN areas a ON a.id=s.area_id",
                ["seat_code", "area", "seat_type"],
            ],
            "floors" => ["inventory", "SELECT id,name,floor_number,status FROM floors", ["name"]],
            "areas" => [
                "inventory",
                "SELECT a.id,a.floor_id,a.name,f.name floor,a.description,a.status FROM areas a JOIN floors f ON f.id=a.floor_id",
                ["name", "floor"],
            ],
            "elements" => [
                "inventory",
                "SELECT l.*,f.name floor,'active' status FROM layout_elements l JOIN floors f ON f.id=l.floor_id",
                ["label", "kind", "floor"],
            ],
            "notifications" => [
                "self",
                "SELECT id,user_id,title,message,type,created_at,IF(read_at IS NULL,'unread','read') status FROM notifications",
                ["title", "message", "type"],
            ],
        ];
        ensure(isset($maps[$key]), "Unknown collection.", 404);
        [$perm, $query, $fields] = $maps[$key];
        $personal =
            $perm === "self" ||
            (in_array($key, ["reservations", "sessions", "queue"]) && $u["role"] === "student");
        if (!$personal) {
            Auth::allow($u, $perm);
        }
        $where = [];
        $args = [];
        if ($personal) {
            $where[] = "user_id=?";
            $args[] = $u["id"];
        }
        if ($search = field($v, "search", 120, false)) {
            $where[] = "(" . implode(" OR ", array_map(fn($s) => "$s LIKE ?", $fields)) . ")";
            foreach ($fields as $f) {
                $args[] = "%" . $search . "%";
            }
        }
        if ($status = field($v, "status", 80, false)) {
            $where[] = "status=?";
            $args[] = $status;
        }
        $task = field($v, "task", 30, false);
        if ($task !== "") {
            $taskFilters = [
                "sessions" => [
                    "verification" => "status='active' AND verification_status='pending'",
                    "extension" => "status IN ('active','review') AND extension_requested=1",
                    "active" => "status IN ('active','review')",
                ],
                "queue" => ["waiting" => "status IN ('waiting','offered')"],
            ];
            ensure(isset($taskFilters[$key][$task]), "Invalid record filter.");
            $where[] = $taskFilters[$key][$task];
        }
        $sort = $v["sort"] ?? "id";
        ensure(in_array($sort, ["id", "status", ...$fields], true), "Invalid sort column.");
        $dir = ($v["direction"] ?? "desc") === "asc" ? "ASC" : "DESC";
        $page = number($v + ["page" => 1], "page", 1, 100000);
        $size = 20;
        $from = " FROM ($query) records" . ($where ? " WHERE " . implode(" AND ", $where) : "");
        $total = (int) scalar("SELECT COUNT(*)" . $from, $args);
        $page = min($page, max(1, (int) ceil($total / $size)));
        $offset = ($page - 1) * $size;
        return [
            "rows" => rows(
                "SELECT *" . $from . " ORDER BY $sort $dir,id DESC LIMIT $size OFFSET $offset",
                $args,
            ),
            "page" => $page,
            "total" => $total,
            "size" => $size,
        ];
    }
}
