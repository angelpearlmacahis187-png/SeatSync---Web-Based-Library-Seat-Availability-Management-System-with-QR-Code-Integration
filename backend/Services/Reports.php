<?php
namespace App\Services;
use DateTimeImmutable;
use DateTimeZone;
class Reports
{
    public static function build(array $u, array $v, bool $details = false): array
    {
        Auth::allow($u, "reports");
        $tz = new DateTimeZone(date_default_timezone_get());
        $utc = new DateTimeZone("UTC");
        $start = $v["from"] ?? date("Y-m-01");
        $end = $v["to"] ?? date("Y-m-d");
        foreach ([$start, $end] as $d) {
            ensure(
                is_string($d) &&
                    preg_match('/^\d{4}-\d{2}-\d{2}$/D', $d) &&
                    checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4)),
                "Choose valid report dates.",
            );
        }
        $first = new DateTimeImmutable($start, $tz);
        $until = (new DateTimeImmutable($end, $tz))->modify("+1 day");
        ensure($until > $first && $first->diff($until)->days <= 366, "Select a date range of 1–366 days.");
        $bounds = [
            $first->setTimezone($utc)->format("Y-m-d H:i:s"),
            $until->setTimezone($utc)->format("Y-m-d H:i:s"),
        ];
        $grain = choice($v + ["grain" => "daily"], "grain", ["daily", "weekly", "monthly"]);
        $fmt = ["daily" => "Y-m-d", "weekly" => "o-\WW", "monthly" => "Y-m"][$grain];
        $trend = [];
        for ($day = $first; $day < $until; $day = $day->modify("+1 day")) {
            $trend[$day->format($fmt)] = 0;
        }
        $visitors = [];
        $count = 0;
        $duration = 0;
        $completed = 0;
        $list = [];
        $hours = array_fill(0, 24, 0);
        $areas = [];
        $seats = [];
        foreach (rows("SELECT id,seat_code FROM seats ORDER BY seat_code") as $seat) {
            $seats[$seat["seat_code"]] = 0;
        }
        $q = run(
            "SELECT t.id,s.seat_code,a.name area,f.name floor,u.student_id,u.first_name,u.last_name,t.user_id,t.check_in_at,t.check_out_at,t.duration_seconds,t.verification_status,t.status FROM seat_sessions t JOIN seats s ON s.id=t.seat_id JOIN areas a ON a.id=s.area_id JOIN floors f ON f.id=a.floor_id JOIN users u ON u.id=t.user_id WHERE t.check_in_at<? AND COALESCE(t.check_out_at,UTC_TIMESTAMP())>=? ORDER BY t.check_in_at",
            [$bounds[1], $bounds[0]],
        );
        $now = time();
        while ($r = $q->fetch()) {
            $in = (new DateTimeImmutable($r["check_in_at"], $utc))->setTimezone($tz);
            if ($in >= $first) {
                $count++;
                $visitors[$r["user_id"]] = 1;
                $trend[$in->format($fmt)]++;
                $seats[$r["seat_code"]]++;
                if ($r["duration_seconds"] !== null) {
                    $completed++;
                    $duration += (int) $r["duration_seconds"];
                }
            }
            $low = max($in->getTimestamp(), $first->getTimestamp());
            $high = min(
                $until->getTimestamp(),
                $r["check_out_at"] ? (new DateTimeImmutable($r["check_out_at"], $utc))->getTimestamp() : $now,
            );
            $area = $r["floor"] . " / " . $r["area"];
            $areas[$area] = ($areas[$area] ?? 0) + max(0, $high - $low);
            for ($t = $low; $t < $high; ) {
                $local = (new DateTimeImmutable("@" . $t))->setTimezone($tz);
                $next = min($high, $t + 3600 - (int) $local->format("i") * 60 - (int) $local->format("s"));
                $hours[(int) $local->format("G")] += $next - $t;
                $t = $next;
            }
            if ($details) {
                unset($r["user_id"]);
                $r["check_in_at"] = displayUtcTime($r["check_in_at"]);
                $r["check_out_at"] = $r["check_out_at"] ? displayUtcTime($r["check_out_at"]) : "";
                $list[] = $r;
            }
        }
        arsort($seats);
        $status = array_fill_keys(["available", "occupied", "reserved", "unavailable"], 0);
        foreach (rows("SELECT status,COUNT(*) n FROM seat_availability GROUP BY status") as $row) {
            $status[$row["status"]] = (int) $row["n"];
        }
        $reserv = one(
            "SELECT COUNT(*) total,COALESCE(SUM(status='completed'),0) completed,COALESCE(SUM(status='cancelled'),0) cancelled,COALESCE(SUM(status='expired'),0) expired FROM reservations WHERE reserved_at>=? AND reserved_at<?",
            $bounds,
        );
        $rate = fn($key) => $reserv["total"] ? round(($reserv[$key] * 100) / $reserv["total"], 1) : 0;
        $wait = scalar(
            "SELECT AVG(TIMESTAMPDIFF(SECOND,joined_at,offered_at)) FROM waiting_list WHERE offered_at>=? AND offered_at<?",
            $bounds,
        );
        $summary = [
            "Recorded visits" => $count,
            "Unique student visitors" => count($visitors),
            "Average completed visit (min)" => $completed ? round($duration / 60 / $completed, 1) : 0,
            "Current occupancy (%)" => array_sum($status)
                ? round(($status["occupied"] * 100) / array_sum($status), 1)
                : 0,
            "Reservation completion (%)" => $rate("completed"),
            "Cancellation (%)" => $rate("cancelled"),
            "No-show (%)" => $rate("expired"),
            "Average wait to offer (min)" => round((float) $wait / 60, 1),
            "Peak recorded hour" => array_sum($hours)
                ? sprintf("%02d:00", array_search(max($hours), $hours))
                : "No visits",
            "Most used seat" => array_sum($seats) ? array_key_first($seats) : "No visits",
            "Least used seat" => $seats ? array_key_last($seats) : "No seats",
        ];
        return [
            "institution" => settings()["institution"],
            "title" => "Library utilization report",
            "from" => $start,
            "to" => $end,
            "generated" => date("Y-m-d H:i T"),
            "generator" => $u["first_name"] . " " . $u["last_name"],
            "summary" => $summary,
            "trend" => $trend,
            "hours" => array_map(fn($n) => round($n / 3600, 2), $hours),
            "seats" => $seats,
            "areas" => array_map(fn($n) => round($n / 3600, 2), $areas),
            "status" => $status,
            "details" => $list,
        ];
    }
    public static function export(array $u, array $v, string $format): never
    {
        $r = self::build($u, $v, true);
        $name = "seatsync-" . $r["from"] . "-" . $r["to"];
        $intro = [
            [$r["institution"]],
            [$r["title"]],
            ["Period", $r["from"], $r["to"]],
            ["Generated", $r["generated"]],
            ["Authorized generator", $r["generator"]],
            ["Source", "Recorded attendance. Physical presence requires librarian verification."],
        ];
        $columns = [
            "Session",
            "Seat",
            "Area",
            "Floor",
            "Student ID",
            "First name",
            "Last name",
            "Check-in",
            "Check-out",
            "Duration (seconds)",
            "Verification",
            "Status",
        ];
        if ($format === "csv") {
            header("Content-Type: text/csv; charset=UTF-8");
            header('Content-Disposition: attachment; filename="' . $name . '.csv"');
            $out = fopen("php://output", "wb");
            fwrite($out, "\xEF\xBB\xBF");
            $csv = function (array $row) use ($out) {
                fputcsv(
                    $out,
                    array_map(
                        fn($v) => is_string($v) && preg_match('/^\s*[=+@-]|^[\t\r\n]/u', $v) ? "'" . $v : $v,
                        $row,
                    ),
                    ",",
                    '"',
                    "",
                );
            };
            foreach ($intro as $row) {
                $csv($row);
            }
            foreach ($r["summary"] as $k => $v) {
                $csv([$k, $v]);
            }
            $csv($columns);
            foreach ($r["details"] as $row) {
                $csv(array_values($row));
            }
            fclose($out);
            exit();
        }
        ob_start();
        require PAGE_PATH . '/report.php';
        $html = ob_get_clean();
        $options = new \Dompdf\Options();
        $options->setIsRemoteEnabled(false);
        $options->setTempDir(ROOT . "/storage/tmp");
        $options->setFontCache(ROOT . "/storage/tmp");
        $pdf = new \Dompdf\Dompdf($options);
        $pdf->loadHtml($html, "UTF-8");
        $pdf->setPaper("a4", "landscape");
        $pdf->render();
        $pdf->getCanvas()->page_text(735, 575, "Page {PAGE_NUM} of {PAGE_COUNT}", $pdf->getFontMetrics()->getFont("Helvetica"), 8, [0.27,0.34,0.43]);
        $pdf->stream($name . ".pdf");
        exit();
    }
}
