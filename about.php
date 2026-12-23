<?php
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'About';
require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container" style="max-width:820px;">
        <h1>About <?= e(setting('site_name', APP_NAME)) ?></h1>
        <p class="lead muted" style="font-size:1.1rem;">
            <?= e(setting('site_tagline', 'Intelligent recruitment and matching for employers and job seekers.')) ?>
        </p>

        <div class="card mt-3">
            <h3>What we do</h3>
            <p>
                <?= e(setting('site_name', APP_NAME)) ?> connects job seekers with verified employers
                through intelligent CV analysis and skill-based matching. Upload your CV once and
                we'll show you the roles that actually fit your skills — with a transparent match
                score on every recommendation.
            </p>
            <p>
                Employers get a modern recruitment workspace: post vacancies in minutes,
                review ranked applicants, schedule interviews, and give feedback — all in one place.
            </p>
        </div>

        <div class="card mt-2">
            <h3>How matching works</h3>
            <p>Every recommendation is scored on five transparent components:</p>
            <ul>
                <li><strong>Skills</strong> — overlap between your CV's skills and the job's required skills</li>
                <li><strong>Keywords</strong> — token overlap with the job description and requirements</li>
                <li><strong>Education</strong> — your qualification vs. the role's expectation</li>
                <li><strong>Experience</strong> — your years of experience vs. the role's level</li>
                <li><strong>Certifications</strong> — professional certifications detected in your CV</li>
            </ul>
            <p class="small muted">
                The score is a guide, not a gate. You can always apply to any open job —
                matching just helps you find the best fits faster.
            </p>
        </div>

        <div class="card mt-2">
            <h3>Contact</h3>
            <p>
                Email: <a href="mailto:<?= e(setting('contact_email', 'support@jobmatch.local')) ?>"><?= e(setting('contact_email', 'support@jobmatch.local')) ?></a><br>
                Phone: <?= e(setting('contact_phone', '+254 700 000 000')) ?>
            </p>
            <p class="mb-0">
                <a href="<?= e(APP_URL) ?>/contact.php" class="btn btn-primary">Send us a message</a>
            </p>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>