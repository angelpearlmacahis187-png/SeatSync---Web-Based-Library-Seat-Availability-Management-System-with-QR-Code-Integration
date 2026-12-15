<?php
use App\Services\{Auth, Library};

$title = ['login' => 'Sign in', 'register' => 'Student sign-up', 'reset' => 'Reset your password'][$route];
$publicPage = true;
$hours = $route === 'login' ? Library::hours() : null;
require __DIR__ . '/head.php';
?>
<body class="public-body auth-body" data-page="<?= e($route) ?>">
<?php require __DIR__ . '/public-header.php'; ?>
<main class="public-content public-auth" id="main">
    <?php if ($hours): ?>
        <aside class="sign-in-library" aria-label="Library information">
            <img src="<?= e(assets('images/ctu-daanbantayan-library.jpg')) ?>" width="1024" height="453" alt="Reading area of the CTU Daanbantayan library">
            <div>
                <strong><?= $hours['open'] ? 'Library open' : 'Library closed' ?></strong>
                <?php if ($hours['hours'] !== 'Closed today'): ?><span><?= e($hours['hours']) ?></span><?php endif; ?>
                <a class="photo-credit" href="https://www.ctu.edu.ph/2020/08/remodeled-ctu-daanbantayan-has-more-to-give/">CTU archive</a>
            </div>
        </aside>
    <?php endif; ?>

    <section class="public-form" aria-labelledby="auth-title">
        <?php if ($route === 'register'): ?>
            <div class="signup-heading">
                <h1 id="auth-title"><?= e($title) ?></h1>
                <div class="signup-account">
                    <span>Already registered?</span>
                    <a class="secondary" href="<?= e(uri('login')) ?>">Sign in</a>
                </div>
            </div>
        <?php else: ?>
            <h1 id="auth-title"><?= e($title) ?></h1>
        <?php endif; ?>
        <?php if ($route === 'register'): ?>
            <p class="public-form-intro">
                Use the student ID and program on your school record.
                <?php if ($config['approval_required']): ?>Library staff will review your registration before you can sign in.<?php endif; ?>
            </p>
        <?php elseif ($route === 'reset'): ?>
            <p class="public-form-intro">Enter the one-time code provided by your librarian.</p>
        <?php endif; ?>
        <form id="auth-form" class="form-stack">
            <?php if ($route === 'register'): ?>
                <fieldset class="register-fields">
                    <legend class="sr-only">Student details</legend>
                    <div class="form-grid register-grid">
                        <label>First name<input name="first_name" maxlength="80" autocomplete="given-name" required></label>
                        <label>Last name<input name="last_name" maxlength="80" autocomplete="family-name" required></label>
                        <label class="register-full-on-phone">Student ID
                            <input type="text" name="student_id" inputmode="numeric" autocomplete="off"
                                maxlength="<?= Auth::STUDENT_ID_MAX_LENGTH ?>" pattern="<?= e(Auth::studentIdPattern()) ?>"
                                title="Enter 1 to <?= Auth::STUDENT_ID_MAX_LENGTH ?> digits" required>
                        </label>
                        <label class="register-full-on-phone">Email address<input type="email" name="email" autocomplete="email" required maxlength="190"></label>
                        <label class="register-course">Course or program
                            <select name="course" required>
                                <option value="">Select course</option>
                                <?php foreach (Auth::COURSES as $course): ?><option value="<?= e($course) ?>"><?= e($course) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                        <label class="register-year">Year level
                            <select name="year_level" required>
                                <option value="">Select year</option>
                                <?php foreach (Auth::YEAR_LEVELS as $year): ?><option value="<?= e($year) ?>"><?= e($year) ?></option><?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                </fieldset>
            <?php elseif ($route === 'login'): ?>
                <label>Email address<input type="email" name="email" autocomplete="username" required maxlength="190"></label>
            <?php else: ?>
                <label>One-time reset code<input name="token" autocomplete="one-time-code" spellcheck="false" required maxlength="128"></label>
            <?php endif; ?>

            <div class="<?= $route === 'register' ? 'form-grid register-passwords' : 'form-stack' ?>">
                <div class="password-field">
                    <label for="auth-password"><?= $route === 'reset' ? 'New password' : 'Password' ?></label>
                    <?php if ($route === 'login'): ?><a class="forgot" href="<?= e(uri('reset')) ?>">Forgot password?</a><?php endif; ?>
                    <div class="password-wrap">
                        <input id="auth-password" type="password" name="password" autocomplete="<?= $route === 'login' ? 'current-password' : 'new-password' ?>"
                            <?php if ($route !== 'login'): ?>minlength="12" aria-describedby="password-hint"<?php endif; ?> required>
                        <button type="button" class="icon-button" data-toggle-password aria-label="Show password" aria-controls="auth-password"><i data-lucide="eye" aria-hidden="true"></i></button>
                    </div>
                </div>
                <?php if ($route !== 'login'): ?>
                    <label>Confirm password<input type="password" name="confirm_password" autocomplete="new-password" required></label>
                    <p class="hint password-rule" id="password-hint">Use 12–72 bytes with a letter and a number or symbol.</p>
                <?php endif; ?>
            </div>

            <?php if ($route === 'register'): ?>
                <div class="terms-agreement">
                    <input type="checkbox" name="terms_version" id="agree-terms" value="<?= e(Auth::TERMS_VERSION) ?>" required>
                    <div>
                        <label for="agree-terms">I agree to the Terms and Conditions.</label>
                        <a href="<?= e(uri('terms')) ?>" data-open-terms>Read the terms and privacy notice</a>
                    </div>
                </div>
            <?php endif; ?>
            <div class="form-feedback" role="status" hidden></div>
            <button class="primary full" type="submit"><?= $route === 'register' ? 'Create account' : e($title) ?></button>
        </form>
        <?php if ($route !== 'register'): ?><div class="auth-foot">
            <?php if ($route === 'login'): ?>
                New student? <a href="<?= e(uri('register')) ?>">Create an account</a>
            <?php else: ?>
                <a href="<?= e(uri('login')) ?>">Back to sign in</a>
            <?php endif; ?>
        </div><?php endif; ?>
    </section>
</main>
<?php if ($route === 'register'): ?>
    <dialog id="signup-terms" class="terms-dialog" aria-labelledby="signup-terms-title">
        <form method="dialog" class="dialog-head">
            <h2 id="signup-terms-title">Terms and Conditions</h2>
            <button class="icon-button" aria-label="Close terms"><i data-lucide="x" aria-hidden="true"></i></button>
        </form>
        <?php require __DIR__ . '/terms-content.php'; ?>
        <form method="dialog" class="terms-dialog-footer"><button class="secondary">Back to sign-up</button></form>
    </dialog>
<?php endif; ?>
<?php require __DIR__ . '/public-footer.php'; ?>
</body>
</html>
