<?php
use App\Services\Library;

$title = 'Welcome';
$publicPage = true;
$hours = Library::hours();
require __DIR__ . '/head.php';
?>
<body class="public-body" data-page="welcome">
<?php require __DIR__ . '/public-header.php'; ?>
<main class="public-content welcome-content" id="main">
    <section class="welcome-hero" aria-labelledby="welcome-title">
        <div class="welcome-intro">
            <h1 id="welcome-title">Find a seat at the campus library.</h1>
            <div class="welcome-actions">
                <a class="public-primary" href="<?= e(uri(!empty($u) ? 'dashboard' : 'login')) ?>">
                    <?= !empty($u) ? 'Open dashboard' : 'Sign in' ?>
                </a>
                <?php if (empty($u)): ?><a class="welcome-link" href="<?= e(uri('register')) ?>">Create a student account</a><?php endif; ?>
            </div>
            <div class="welcome-hours">
                <i data-lucide="clock-3" aria-hidden="true"></i>
                <div><strong><?= $hours['open'] ? 'Library open' : 'Library closed' ?></strong>
                    <?php if ($hours['hours'] !== 'Closed today'): ?><span><?= e($hours['hours']) ?></span><?php endif; ?>
                </div>
            </div>
        </div>
        <figure class="welcome-photo">
            <img src="<?= e(assets('images/ctu-daanbantayan-library.jpg')) ?>" width="1024" height="453" alt="Reading tables and bookshelves inside the CTU Daanbantayan library">
            <figcaption><a href="https://www.ctu.edu.ph/2020/08/remodeled-ctu-daanbantayan-has-more-to-give/">CTU Daanbantayan library, CTU archive</a></figcaption>
        </figure>
    </section>
    <section class="welcome-guide" aria-labelledby="visit-title">
        <h2 id="visit-title">Plan your visit</h2>
        <div><i data-lucide="map-pin" aria-hidden="true"></i><p><strong>Choose a seat</strong>Use the floor plan to find a spot during opening hours.</p></div>
        <div><i data-lucide="list-ordered" aria-hidden="true"></i><p><strong>Join the waiting list</strong>Request a seat when your preferred area is full.</p></div>
        <div><i data-lucide="scan-line" aria-hidden="true"></i><p><strong>Check in at your desk</strong>Scan the label or enter the printed seat code.</p></div>
    </section>
</main>
<?php require __DIR__ . '/public-footer.php'; ?>
</body>
</html>
