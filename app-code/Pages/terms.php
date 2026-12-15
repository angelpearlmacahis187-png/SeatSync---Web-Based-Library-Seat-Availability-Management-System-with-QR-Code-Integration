<?php
$title = 'Terms and Conditions';
$publicPage = true;
require __DIR__ . '/head.php';
?>
<body class="public-body" data-page="terms">
<?php require __DIR__ . '/public-header.php'; ?>
<main class="public-content terms-page" id="main">
    <article aria-labelledby="terms-title">
        <h1 id="terms-title">Terms and Conditions</h1>
        <?php require __DIR__ . '/terms-content.php'; ?>
    </article>
    <a class="secondary" href="<?= e(uri(!empty($u) ? 'dashboard' : 'register')) ?>">
        <?= !empty($u) ? 'Back to dashboard' : 'Back to sign-up' ?>
    </a>
</main>
<?php require __DIR__ . '/public-footer.php'; ?>
</body>
</html>
