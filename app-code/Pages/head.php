<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f8f9fb">
    <meta name="csrf-token" content="<?= e($_SESSION['csrf']) ?>">
    <meta name="app-base" content="<?= e(base()) ?>">
    <meta name="timezone" content="<?= e(date_default_timezone_get()) ?>">
    <title><?= e($title) ?> · SeatSync</title>
    <link rel="icon" href="<?= e(base()) ?>/assets/icons/mark.svg">
    <link rel="stylesheet" href="<?= e(base()) ?>/assets/vendor/tailwind.css">
    <link rel="stylesheet" href="<?= e(assets('styles/app.css')) ?>">
    <?php if (!empty($publicPage)): ?><link rel="stylesheet" href="<?= e(assets('styles/public.css')) ?>"><?php endif; ?>
    <script defer src="<?= e(base()) ?>/assets/vendor/lucide.min.js"></script>
    <script defer src="<?= e(assets('javascript/core.js')) ?>"></script>
</head>
