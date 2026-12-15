<?php
declare(strict_types=1);
define("ROOT", dirname(__DIR__));
define("APP_PATH", ROOT . "/app-code");
define("PAGE_PATH", APP_PATH . "/Pages");
$env = is_file(ROOT . "/.env") ? parse_ini_file(ROOT . "/.env", false, INI_SCANNER_RAW) : [];
function cfg(string $key, string $default = ""): string
{
    global $env;
    $value = getenv($key);
    return $value !== false ? $value : $env[$key] ?? $default;
}
date_default_timezone_set(cfg("APP_TIMEZONE", "Asia/Manila"));
ini_set("display_errors", "0");
ini_set("session.gc_maxlifetime", (string) (max(1, (int) cfg("SESSION_MINUTES", "45")) * 60));
spl_autoload_register(function ($class) {
    if (str_starts_with($class, "App\\")) {
        $file = APP_PATH . "/" . str_replace("\\", "/", substr($class, 4)) . ".php";
        if (is_file($file)) {
            require $file;
        }
    }
});
require APP_PATH . "/Helpers/functions.php";
if (is_file(ROOT . "/vendor/autoload.php")) {
    require ROOT . "/vendor/autoload.php";
}
