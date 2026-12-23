<?php
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Find Your Next Opportunity';

// ---- Fetch live data for homepage ----
try {
    $pdo = db();

    // Featured jobs (latest 6 open jobs with active deadline)
    $featuredJobs = $pdo->query("
        SELECT j.job_id, j.job_title, j.job_location, j.employment_type,
               j.experience_level, j.salary_min, j.salary_max, j.salary_currency,
               j.created_at, c.company_name, c.company_logo,
               cat.category_name
        FROM jobs j
        JOIN companies c ON c.company_id = j.company_id
        LEFT JOIN job_categories cat ON cat.category_id = j.category_id
        WHERE j.job_status = 'open'
          AND (j.application_deadline IS NULL OR j.application_deadline >= CURDATE())
        ORDER BY j.created_at DESC
        LIMIT 6
    ")->fetchAll();

    // Categories with job counts
    $categories = $pdo->query("
        SELECT cat.category_id, cat.category_name, cat.category_slug, cat.category_icon,
               COUNT(j.job_id) AS job_count
        FROM job_categories cat
        LEFT JOIN jobs j ON j.category_id = cat.category_id
                        AND j.job_status = 'open'
        WHERE cat.is_active = 1
        GROUP BY cat.category_id
        ORDER BY job_count DESC, cat.category_name ASC
        LIMIT 8
    ")->fetchAll();

    // Top hiring companies (by open jobs)
    $topCompanies = $pdo->query("
        SELECT c.company_id, c.company_name, c.company_logo, c.company_industry,
               COUNT(j.job_id) AS open_jobs
        FROM companies c
        LEFT JOIN jobs j ON j.company_id = c.company_id AND j.job_status = 'open'
        WHERE c.verification_status = 'verified' AND c.is_active = 1
        GROUP BY c.company_id
        ORDER BY open_jobs DESC, c.company_name ASC
        LIMIT 6
    ")->fetchAll();

    // Stats
    $stats = [
        'seekers'   => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE user_role='seeker' AND is_active=1")->fetchColumn(),
        'companies' => (int) $pdo->query("SELECT COUNT(*) FROM companies WHERE verification_status='verified' AND is_active=1")->fetchColumn(),
        'jobs'      => (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE job_status='open'")->fetchColumn(),
        'apps'      => (int) $pdo->query("SELECT COUNT(*) FROM applications")->fetchColumn(),
    ];
} catch (Throwable $e) {
    $featuredJobs = $categories = $topCompanies = [];
    $stats = ['seekers' => 0, 'companies' => 0, 'jobs' => 0, 'apps' => 0];
    if (APP_DEBUG) {
        error_log('Homepage query error: ' . $e->getMessage());
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- ============ HERO ============ -->
<section class="hero">
    <div class="container">
        <span class="badge badge-accent" style="background:rgba(244,180,0,.18);color:#ffd75e;">Intelligent matching · Free for job seekers</span>
        <h1 class="mt-3">Find the right job.<br>Hire the right talent.</h1>
        <p class="lead">
            JobMatch connects job seekers with verified employers through intelligent CV analysis and
            skill-based matching. Upload your CV once and discover roles that actually fit your skills.
        </p>

        <form class="hero-search" action="<?= e(APP_URL) ?>/jobs.php" method="get" role="search">
            <input type="text" name="q" class="form-control" placeholder="Job title, skill or keyword" aria-label="Search jobs">
            <input type="text" name="location" class="form-control" placeholder="Location" aria-label="Location">
            <select name="category" class="form-control" aria-label="Category">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat['category_slug']) ?>"><?= e($cat['category_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-accent btn-lg">Search</button>
        </form>
    </div>
</section>

<!-- ============ STATS ============ -->
<section class="section" style="padding: 2.5rem 0;">
    <div class="container">
        <div class="stats">
            <div class="stat">
                <div class="stat-num"><?= number_format($stats['seekers']) ?></div>
                <div class="stat-label">Job Seekers</div>
            </div>
            <div class="stat">
                <div class="stat-num"><?= number_format($stats['companies']) ?></div>
                <div class="stat-label">Verified Companies</div>
            </div>
            <div class="stat">
                <div class="stat-num"><?= number_format($stats['jobs']) ?></div>
                <div class="stat-label">Open Vacancies</div>
            </div>
            <div class="stat">
                <div class="stat-num"><?= number_format($stats['apps']) ?></div>
                <div class="stat-label">Applications</div>
            </div>
        </div>
    </div>
</section>

<!-- ============ FEATURED JOBS ============ -->
<section class="section section-soft">
    <div class="container">
        <div class="flex items-center justify-between wrap gap-2 mb-3">
            <div>
                <h2 class="mb-0">Featured job vacancies</h2>
                <p class="muted mb-0">Fresh opportunities from verified employers.</p>
            </div>
            <a href="<?= e(APP_URL) ?>/jobs.php" class="btn btn-outline">View all jobs</a>
        </div>

        <?php if (empty($featuredJobs)): ?>
            <div class="empty card">
                <h3>No jobs published yet</h3>
                <p>Be the first employer to post a vacancy — <a href="<?= e(APP_URL) ?>/auth/company_register.php">register your company</a>.</p>
            </div>
        <?php else: ?>
            <div class="row row-3">
                <?php foreach ($featuredJobs as $job): ?>
                    <div class="card card-hover job-card">
                        <h3 class="job-title">
                            <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $job['job_id'] ?>">
                                <?= e($job['job_title']) ?>
                            </a>
                        </h3>
                        <div class="job-company"><?= e($job['company_name']) ?></div>
                        <div class="job-meta">
                            <span class="badge"><span aria-hidden="true">📍</span> <?= e($job['job_location'] ?: 'Unspecified') ?></span>
                            <span class="badge badge-soft"><?= e(ucwords(str_replace('_', ' ', $job['employment_type']))) ?></span>
                            <span class="badge badge-soft"><?= e(ucfirst($job['experience_level'])) ?></span>
                        </div>
                        <?php if ($job['salary_min'] || $job['salary_max']): ?>
                            <div class="small muted mb-2">
                                <?= e(money($job['salary_min'] ? (float) $job['salary_min'] : null, $job['salary_currency'])) ?>
                                <?php if ($job['salary_max']): ?> – <?= e(money((float) $job['salary_max'], $job['salary_currency'])) ?><?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="job-footer">
                            <span class="small muted"><?= e(time_ago($job['created_at'])) ?></span>
                            <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $job['job_id'] ?>" class="btn btn-ghost btn-sm">View details</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ============ CATEGORIES ============ -->
<section class="section">
    <div class="container">
        <h2>Popular job categories</h2>
        <p class="muted mb-3">Browse vacancies by field.</p>
        <div class="cat-grid">
            <?php foreach ($categories as $cat): ?>
                <a class="cat-card" href="<?= e(APP_URL) ?>/jobs.php?category=<?= urlencode($cat['category_slug']) ?>">
                    <span class="cat-icon" aria-hidden="true">★</span>
                    <span>
                        <span class="cat-name"><?= e($cat['category_name']) ?></span><br>
                        <span class="small muted"><?= (int) $cat['job_count'] ?> open <?= (int) $cat['job_count'] === 1 ? 'role' : 'roles' ?></span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ============ TOP COMPANIES ============ -->
<section class="section section-soft">
    <div class="container">
        <h2>Top hiring companies</h2>
        <p class="muted mb-3">Verified employers actively recruiting on JobMatch.</p>
        <div class="row row-3">
            <?php foreach ($topCompanies as $co): ?>
                <div class="card card-hover">
                    <div class="flex items-center gap-2">
                        <span class="brand-mark" aria-hidden="true"><?= e(strtoupper(substr($co['company_name'], 0, 1))) ?></span>
                        <div>
                            <div class="strong"><?= e($co['company_name']) ?> <span class="badge badge-success">Verified</span></div>
                            <div class="small muted"><?= e($co['company_industry'] ?: 'Company') ?></div>
                        </div>
                    </div>
                    <p class="small mt-2 mb-0">
                        <strong><?= (int) $co['open_jobs'] ?></strong> open <?= (int) $co['open_jobs'] === 1 ? 'vacancy' : 'vacancies' ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ============ HOW IT WORKS ============ -->
<section class="section">
    <div class="container">
        <h2 class="text-center">How JobMatch works</h2>
        <p class="muted text-center mb-4">Three simple steps to a smarter job search.</p>
        <div class="steps">
            <div class="step">
                <div class="step-num">1</div>
                <h3>Create your profile</h3>
                <p>Register as a job seeker and complete your profile in minutes.</p>
            </div>
            <div class="step">
                <div class="step-num">2</div>
                <h3>Upload your CV</h3>
                <p>We extract your skills, education and experience automatically.</p>
            </div>
            <div class="step">
                <div class="step-num">3</div>
                <h3>Get matched</h3>
                <p>Receive ranked recommendations based on real compatibility.</p>
            </div>
        </div>
    </div>
</section>

<!-- ============ BENEFITS ============ -->
<section class="section section-soft">
    <div class="container">
        <div class="row row-2">
            <div class="card">
                <h3>For job seekers</h3>
                <ul>
                    <li>Upload your CV once — get matched continuously.</li>
                    <li>Transparent match scores on every recommendation.</li>
                    <li>Track every application in one dashboard.</li>
                    <li>Receive feedback from employers.</li>
                    <li>Save jobs for later.</li>
                </ul>
                <a href="<?= e(APP_URL) ?>/auth/register.php" class="btn btn-primary">Create free account</a>
            </div>
            <div class="card">
                <h3>For employers</h3>
                <ul>
                    <li>Post vacancies with rich requirements.</li>
                    <li>Review ranked applicants quickly.</li>
                    <li>Shortlist, schedule interviews and give feedback.</li>
                    <li>Analytics on your recruitment funnel.</li>
                    <li>Verified company badge.</li>
                </ul>
                <a href="<?= e(APP_URL) ?>/auth/company_register.php" class="btn btn-primary">Register your company</a>
            </div>
        </div>
    </div>
</section>

<!-- ============ CTA ============ -->
<section class="section" style="padding-top: 1rem;">
    <div class="container">
        <div class="cta">
            <div>
                <h2>Ready to hire smarter?</h2>
                <p>Join companies using JobMatch to find qualified candidates faster.</p>
            </div>
            <div class="flex gap-2 wrap">
                <a href="<?= e(APP_URL) ?>/auth/register.php" class="btn btn-accent btn-lg">Get started free</a>
                <a href="<?= e(APP_URL) ?>/jobs.php" class="btn btn-outline btn-lg" style="color:#fff;border-color:#fff;">Browse jobs</a>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>