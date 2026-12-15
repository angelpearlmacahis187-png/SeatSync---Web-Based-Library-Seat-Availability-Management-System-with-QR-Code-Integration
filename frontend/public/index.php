<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . "/backend/config.php";
use App\Services\{Auth, Problem};
use App\Controllers\ApiController;
$route = $_GET["r"] ?? trim((string) parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH), "/");
if (!is_string($route)) {
    $route = "";
}
if (!isset($_GET["r"])) {
    $prefix = trim((string) parse_url(base(), PHP_URL_PATH), "/");
    if ($prefix !== "" && str_starts_with($route, $prefix . "/")) {
        $route = substr($route, strlen($prefix) + 1);
    }
    if ($route === $prefix || $route === "index.php") {
        $route = "";
    }
}
$isApi = str_starts_with($route, "api/");
header_remove("X-Powered-By");
header("Cache-Control: no-store");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: no-referrer");
header("X-Frame-Options: DENY");
header("Permissions-Policy: camera=(self), microphone=(), geolocation=()");
header(
    "Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src 'self' blob:; connect-src 'self'; worker-src 'self' blob:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
);
if (cfg("APP_ENV") === "production") {
    header("Strict-Transport-Security: max-age=31536000");
}
try {
    Auth::start();
    $method = $_SERVER["REQUEST_METHOD"];
    if ($isApi) {
        $v = $_GET;
        if ($method === "POST") {
            ensure((int) ($_SERVER["CONTENT_LENGTH"] ?? 0) <= 524288, "Request too large.", 413);
            $raw = file_get_contents("php://input", false, null, 0, 524289);
            ensure(strlen($raw) <= 524288, "Request too large.", 413);
            $v = str_starts_with($_SERVER["CONTENT_TYPE"] ?? "", "application/json")
                ? json_decode($raw, true)
                : $_POST;
            ensure(is_array($v), "Invalid request body.", 400);
        }
        $data = ApiController::handle(substr($route, 4), $method, $v);
        header("Content-Type: application/json; charset=utf-8");
        echo json_encode(["ok" => true, "data" => $data], JSON_THROW_ON_ERROR);
        exit();
    }
    ensure($method === "GET", "Method not allowed.", 405);
    $u = Auth::user();
    $route = $route ?: ($u ? "dashboard" : "welcome");
    $pages = require APP_PATH . "/routes.php";
    $config = settings();
    if (in_array($route, ["welcome", "terms"], true)) {
        require PAGE_PATH . "/" . $route . ".php";
        exit();
    }
    if (in_array($route, ["login", "register", "reset"], true)) {
        if ($u) {
            header("Location: " . uri("dashboard"));
            exit();
        }
        require PAGE_PATH . "/auth.php";
        exit();
    }
    ensure(isset($pages[$route]), "Page not found.", 404);
    if (!$u) {
        header("Location: " . uri("login"));
        exit();
    }
    $perm = $pages[$route][1];
    if ($perm === "student") {
        Auth::student($u);
    } elseif ($perm) {
        Auth::allow($u, $perm);
    }
    $_SESSION["last"] = time();
    require PAGE_PATH . "/workspace.php";
} catch (Throwable $failure) {
    $status = 503;
    $message = "SeatSync could not reach the application service. Please try again.";
    if ($failure instanceof Problem) {
        $status = $failure->getCode();
        $message = $failure->getMessage();
    } elseif ($failure instanceof PDOException && ($failure->errorInfo[1] ?? 0) == 1062) {
        $status = 409;
        $message =
            "This record conflicts with an existing entry. Check the email, student ID, seat code or active booking.";
    } else {
        logFailure($failure);
    }
    http_response_code($status);
    if ($isApi) {
        header("Content-Type: application/json; charset=utf-8");
        echo json_encode(["ok" => false, "error" => $message]);
    } else {
        require PAGE_PATH . "/error.php";
    }
}
