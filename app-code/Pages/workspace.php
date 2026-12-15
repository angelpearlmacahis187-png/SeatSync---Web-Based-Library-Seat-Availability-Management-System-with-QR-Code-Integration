<?php
use App\Services\Auth;

$title = $pages[$route][0];
$groups = [
    'Library' => ['dashboard', 'map', 'scan', 'history'],
    'Operations' => ['sessions', 'reservations', 'queue', 'announcements'],
    'Management' => ['inventory', 'accounts', 'reports', 'audit', 'settings'],
];
require __DIR__ . '/head.php';
?>
<body data-page="<?= e($route) ?>" data-role="<?= e($u['role']) ?>" data-permissions="<?= e(implode(',', $u['permissions'])) ?>"
      data-student-fields="<?= e(json_encode([
          'maxLength' => Auth::STUDENT_ID_MAX_LENGTH,
          'pattern' => Auth::studentIdPattern(),
          'courses' => Auth::COURSES,
          'years' => Auth::YEAR_LEVELS,
      ])) ?>">
<a class="skip" href="#main">Skip to content</a>
<div class="app-shell">
    <aside id="sidebar">
        <a class="brand" href="<?= e(uri('dashboard')) ?>" aria-label="SeatSync home">
            <img src="<?= e(base()) ?>/assets/icons/mark.svg" alt="">
            <span>SeatSync<small><?= e($config['institution']) ?></small></span>
        </a>
        <button type="button" id="nav-close" class="icon-button" aria-label="Close navigation"><i data-lucide="x" aria-hidden="true"></i></button>
        <nav aria-label="Main navigation">
            <?php foreach ($groups as $group => $keys):
                $visible = array_filter($keys, function ($key) use ($pages, $u) {
                    $required = $pages[$key][1];
                    return !$required || ($required === 'student' ? $u['role'] === 'student' : in_array($required, $u['permissions'], true));
                });
                if (!$visible) continue;
            ?>
                <div class="nav-group">
                    <h2><?= e($group) ?></h2>
                    <?php foreach ($visible as $key): ?>
                        <a class="nav-link <?= $key === $route ? 'selected' : '' ?>" <?= $key === $route ? 'aria-current="page"' : '' ?>
                           href="<?= e(uri($key)) ?>" aria-label="<?= e($pages[$key][0]) ?>" title="<?= e($pages[$key][0]) ?>">
                            <i data-lucide="<?= e($pages[$key][2]) ?>" aria-hidden="true"></i><span><?= e($pages[$key][0]) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>
        <div class="side-account">
            <a href="<?= e(uri('profile')) ?>" class="user-link" aria-label="My profile" title="My profile" <?= $route === 'profile' ? 'aria-current="page"' : '' ?>>
                <span class="avatar" aria-hidden="true"><?= e(mb_substr($u['first_name'], 0, 1) . mb_substr($u['last_name'], 0, 1)) ?></span>
                <span><strong><?= e($u['first_name'] . ' ' . $u['last_name']) ?></strong><small><?= e(ucfirst($u['role'])) ?></small></span>
            </a>
            <button id="logout" class="icon-button" aria-label="Sign out" title="Sign out"><i data-lucide="log-out" aria-hidden="true"></i></button>
        </div>
    </aside>
    <button type="button" id="scrim" aria-label="Close navigation" tabindex="-1"></button>
    <div class="content-shell">
        <header class="topbar">
            <button type="button" class="icon-button" id="menu" aria-controls="sidebar" aria-expanded="true" aria-label="Toggle navigation"><i data-lucide="panel-left" aria-hidden="true"></i></button>
            <span class="top-institution"><?= e($config['institution']) ?></span>
            <div class="top-actions">
                <span id="connection" class="connection" role="status" hidden></span>
                <div class="notification-menu">
                    <button type="button" id="notification-toggle" class="bell" aria-label="Notifications" aria-expanded="false" aria-controls="notification-panel">
                        <i data-lucide="bell" aria-hidden="true"></i><span id="badge" aria-hidden="true" hidden></span>
                    </button>
                    <section id="notification-panel" aria-labelledby="notification-title" hidden>
                        <header class="notification-head">
                            <h2 id="notification-title">Notifications</h2>
                            <button type="button" id="notification-read-all" class="plain small" data-act="read-all" data-write hidden>Mark all read</button>
                        </header>
                        <div id="notification-items"><p class="empty">Loading notifications…</p></div>
                        <?php if ($route !== 'notifications'): ?>
                            <a class="notification-history" href="<?= e(uri('notifications')) ?>">View all notifications</a>
                        <?php endif; ?>
                    </section>
                </div>
            </div>
        </header>
        <main id="main">
            <?php if ($route === 'dashboard'): ?>
                <div class="dashboard-heading <?= $u['role'] === 'student' ? 'dashboard-heading-student' : '' ?>">
                    <div>
                        <h1><?= $u['role'] === 'student' ? 'Your library' : 'Library operations' ?></h1>
                        <p class="page-date"><?= e(date('l, F j, Y')) ?></p>
                    </div>
                    <div class="library-hours">
                        <strong id="open-status">Checking hours</strong>
                        <span id="operating"></span>
                    </div>
                </div>
            <?php else: ?>
                <div class="page-heading"><h1><?= e($title) ?></h1><div id="page-actions"></div></div>
            <?php endif; ?>
            <div id="banner" role="status" hidden></div>
            <div id="workspace" aria-busy="true"><p class="empty">Loading…</p></div>
        </main>
    </div>
</div>
<dialog id="dialog" aria-labelledby="dialog-title">
    <form method="dialog" class="dialog-head">
        <h2 id="dialog-title"></h2>
        <button class="icon-button" aria-label="Close dialog"><i data-lucide="x" aria-hidden="true"></i></button>
    </form>
    <div id="dialog-content"></div>
</dialog>
<script defer src="<?= e(assets('javascript/workspace.js')) ?>"></script>
<script defer src="<?= e(assets('javascript/management.js')) ?>"></script>
<?php if ($route === 'reports'): ?><script defer src="<?= e(base()) ?>/assets/vendor/chart.umd.js"></script><?php endif; ?>
<?php if ($route === 'scan'): ?><script defer src="<?= e(base()) ?>/assets/vendor/html5-qrcode.min.js"></script><?php endif; ?>
</body>
</html>
