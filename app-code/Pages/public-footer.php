<footer class="public-footer">
    <nav aria-label="Site information">
        <?php if (!in_array($route, ['terms', 'register'], true)): ?>
            <a href="<?= e(uri('terms')) ?>">Terms &amp; privacy</a>
        <?php endif; ?>
        <a href="https://www.ctu.edu.ph/daanbantayan/contact-us/">Campus library contact</a>
    </nav>
</footer>
