<?php
namespace App\Services;
class Status
{
    public static function read(array $u): array
    {
        $seats = rows("SELECT id,status FROM seat_availability ORDER BY id");
        $counts = ["available" => 0, "occupied" => 0, "reserved" => 0, "unavailable" => 0];
        foreach ($seats as $s) {
            $counts[$s["status"]]++;
        }
        $id = $u["id"];
        $data = [
            "seats" => $seats,
            "counts" => $counts,
            "hours" => Library::hours(),
            "updated" => gmdate("c"),
            "layout_version" => (int) scalar(
                "SELECT COALESCE(MAX(id),0) FROM audit_logs WHERE entity_type IN ('floor','area','seat','element')",
            ),
            "notices" => rows(
                "SELECT id,title,message,created_at,read_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 3",
                [$id],
            ),
            "unread" => (int) scalar(
                "SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL",
                [$id],
            ),
        ];
        if ($u["role"] === "student") {
            $policies = settings();
            $data["booking"] = [
                "hold_minutes" => (int) $policies["hold_minutes"],
                "queue_enabled" => (bool) $policies["queue_enabled"],
            ];
            $data["reservation"] = one(
                "SELECT r.id,r.seat_id,s.seat_code,r.expires_at,r.status FROM reservations r JOIN seats s ON s.id=r.seat_id WHERE active_user=?",
                [$id],
            );
            $data["session"] = one(
                "SELECT t.id,t.seat_id,s.seat_code,t.expected_end_at,t.check_in_at,t.status,t.verification_status,t.extension_requested,t.extension_count FROM seat_sessions t JOIN seats s ON s.id=t.seat_id WHERE active_user=?",
                [$id],
            );
            $data["queue"] = one(
                "SELECT w.id,w.status,COALESCE(a.name,'Any area') area,1+(SELECT COUNT(*) FROM waiting_list p WHERE p.status='waiting' AND (p.joined_at<w.joined_at OR (p.joined_at=w.joined_at AND p.id<w.id))) queue_position FROM waiting_list w LEFT JOIN areas a ON a.id=w.area_id WHERE w.active_user=?",
                [$id],
            );
        } elseif (in_array("operations", $u["permissions"], true)) {
            $data["operations"] = one(
                "SELECT COUNT(*) active,COALESCE(SUM(verification_status='pending'),0) pending,COALESCE(SUM(status='review'),0) review,COALESCE(SUM(extension_requested),0) extensions,(SELECT COUNT(*) FROM waiting_list WHERE active_user IS NOT NULL) waiting FROM seat_sessions WHERE active_user IS NOT NULL",
            );
            $data["activity"] = rows(
                "SELECT 'Check-in' action,s.seat_code,t.check_in_at event_time FROM seat_sessions t JOIN seats s ON s.id=t.seat_id UNION ALL SELECT 'Check-out',s.seat_code,t.check_out_at FROM seat_sessions t JOIN seats s ON s.id=t.seat_id WHERE t.check_out_at IS NOT NULL UNION ALL SELECT 'Reservation',s.seat_code,r.reserved_at FROM reservations r JOIN seats s ON s.id=r.seat_id ORDER BY event_time DESC LIMIT 4",
            );
        }
        return $data;
    }
}
