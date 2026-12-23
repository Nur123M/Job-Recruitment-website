</main>
<footer class="footer">
    <div class="container footer-grid">
        <div>
            <div class="brand brand-footer">
                <span class="brand-mark">J</span>
                <span class="brand-text">Job<span class="brand-accent">Match</span></span>
            </div>
            <p class="footer-desc"><?= e(setting('site_tagline', 'Intelligent recruitment and matching for employers and job seekers.')) ?></p>
        </div>
        <div>
            <h4>For Job Seekers</h4>
            <ul>
                <li><a href="<?= e(APP_URL) ?>/auth/register.php">Create account</a></li>
                <li><a href="<?= e(APP_URL) ?>/jobs.php">Browse jobs</a></li>
                <li><a href="<?= e(APP_URL) ?>/auth/login.php">Login</a></li>
            </ul>
        </div>
        <div>
            <h4>For Employers</h4>
            <ul>
                <li><a href="<?= e(APP_URL) ?>/auth/company_register.php">Post a job</a></li>
                <li><a href="<?= e(APP_URL) ?>/auth/login.php">Employer login</a></li>
            </ul>
        </div>
        <div>
            <h4>Contact</h4>
            <ul>
                <li><?= e(setting('contact_email', 'support@jobmatch.local')) ?></li>
                <li><?= e(setting('contact_phone', '+254 700 000 000')) ?></li>
            </ul>
        </div>
    </div>
    <div class="footer-bottom">
        <div class="container">
            <span>© <?= date('Y') ?> <?= e(APP_NAME) ?>. All rights reserved.</span>
        </div>
    </div>
</footer>
<script src="<?= e(ASSETS_URL) ?>/js/main.js"></script>
</body>
</html>