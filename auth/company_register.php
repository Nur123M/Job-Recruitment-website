<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

if (current_user()) {
    redirect(dashboard_url_for_role(current_user()['user_role']));
}

$errors = [];
$pageTitle = 'Register Your Company';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    }

    $companyName = clean($_POST['company_name'] ?? '');
    $contactName = clean($_POST['contact_name'] ?? '');
    $email       = strtolower(clean($_POST['email'] ?? ''));
    $phone       = clean($_POST['phone'] ?? '');
    $address     = clean($_POST['address'] ?? '');
    $industry    = clean($_POST['industry'] ?? '');
    $description = clean($_POST['description'] ?? '');
    $website     = clean($_POST['website'] ?? '');
    $password    = (string) ($_POST['password'] ?? '');
    $confirm     = (string) ($_POST['confirm_password'] ?? '');

    set_old([
        'company_name' => $companyName,
        'contact_name' => $contactName,
        'email'        => $email,
        'phone'        => $phone,
        'address'      => $address,
        'industry'     => $industry,
        'description'  => $description,
        'website'      => $website,
    ]);

    if ($companyName === '' || strlen($companyName) < 2) {
        $errors[] = 'Please enter the company name.';
    }
    if ($contactName === '' || strlen($contactName) < 2) {
        $errors[] = 'Please enter the contact person\'s name.';
    }
    if (!is_valid_email($email)) {
        $errors[] = 'Please enter a valid company email address.';
    }
    if ($phone !== '' && !is_valid_phone($phone)) {
        $errors[] = 'Please enter a valid phone number.';
    }
    if ($address === '') {
        $errors[] = 'Please enter the company physical address.';
    }
    if ($industry === '') {
        $errors[] = 'Please enter the industry.';
    }
    if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
        $errors[] = 'Website URL looks invalid (include http:// or https://).';
    }
    if ($pwErr = validate_password($password)) {
        $errors[] = $pwErr;
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        if (find_user_by_email($email)) {
            $errors[] = 'An account with that email already exists.';
        } else {
            $dup = db()->prepare("SELECT 1 FROM companies WHERE company_email = :e LIMIT 1");
            $dup->execute([':e' => $email]);
            if ($dup->fetchColumn()) {
                $errors[] = 'A company with that email is already registered.';
            }
        }
    }

    if (!$errors) {
        try {
            $pdo = db();
            $pdo->beginTransaction();

            $pdo->prepare("
                INSERT INTO users (user_name, user_email, user_phone, user_password, user_role, user_location, is_active)
                VALUES (:name, :email, :phone, :password, 'company', :location, 1)
            ")->execute([
                ':name'     => $contactName,
                ':email'    => $email,
                ':phone'    => $phone,
                ':password' => password_hash($password, PASSWORD_DEFAULT),
                ':location' => $address,
            ]);
            $userId = (int) $pdo->lastInsertId();

            $pdo->prepare("
                INSERT INTO companies
                    (user_id, company_name, company_email, company_phone, company_address,
                     company_industry, company_description, company_website, verification_status, is_active)
                VALUES
                    (:uid, :cname, :cemail, :cphone, :caddress,
                     :industry, :descr, :website, 'pending', 1)
            ")->execute([
                ':uid'      => $userId,
                ':cname'    => $companyName,
                ':cemail'   => $email,
                ':cphone'   => $phone,
                ':caddress' => $address,
                ':industry' => $industry,
                ':descr'    => $description,
                ':website'  => $website,
            ]);
            $companyId = (int) $pdo->lastInsertId();

            // Verification history: submitted
            $pdo->prepare("
                INSERT INTO company_verifications (company_id, action, action_by_user_id, notes)
                VALUES (:cid, 'submitted', :uid, 'Initial registration')
            ")->execute([':cid' => $companyId, ':uid' => $userId]);

            $pdo->commit();
            clear_old();

            login_user([
                'user_id'    => $userId,
                'user_name'  => $contactName,
                'user_email' => $email,
                'user_role'  => 'company',
            ]);
            flash('success', 'Company registered. Your account is pending admin verification — you can start posting jobs while you wait.');
            redirect(APP_URL . '/company/dashboard.php');

        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Company registration failed: ' . $e->getMessage());
            $errors[] = 'We could not create your company account right now. Please try again.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-wrap">
    <div class="auth-card auth-card-wide">
        <h1>Register your company</h1>
        <p class="muted">Post jobs, review ranked applicants and manage your recruitment pipeline.</p>

        <?php foreach (get_flashes() as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
        <?php endforeach; ?>

        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <strong>Please fix the following:</strong>
                <ul style="margin:.5rem 0 0;padding-left:1.1rem;">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" novalidate>
            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">

            <h3 class="mt-0">Company details</h3>
            <div class="form-group">
                <label class="form-label" for="company_name">Company name</label>
                <input class="form-control" id="company_name" name="company_name" type="text" required
                       value="<?= e(old('company_name')) ?>" placeholder="e.g. TechNova Solutions">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="industry">Industry</label>
                    <input class="form-control" id="industry" name="industry" type="text" required
                           value="<?= e(old('industry')) ?>" placeholder="e.g. Software Development">
                </div>
                <div class="form-group">
                    <label class="form-label" for="website">Website (optional)</label>
                    <input class="form-control" id="website" name="website" type="url"
                           value="<?= e(old('website')) ?>" placeholder="https://example.com">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="address">Physical address</label>
                <input class="form-control" id="address" name="address" type="text" required
                       value="<?= e(old('address')) ?>" placeholder="Street, City, Country">
            </div>

            <div class="form-group">
                <label class="form-label" for="description">Company description</label>
                <textarea class="form-control" id="description" name="description" rows="3"
                          placeholder="What does your company do?"><?= e(old('description')) ?></textarea>
            </div>

            <h3>Contact & login</h3>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="contact_name">Contact person</label>
                    <input class="form-control" id="contact_name" name="contact_name" type="text" required
                           value="<?= e(old('contact_name')) ?>" placeholder="e.g. John Mwangi">
                </div>
                <div class="form-group">
                    <label class="form-label" for="phone">Phone number</label>
                    <input class="form-control" id="phone" name="phone" type="tel"
                           value="<?= e(old('phone')) ?>" placeholder="07XXXXXXXX">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="email">Company email (used for login)</label>
                <input class="form-control" id="email" name="email" type="email" required
                       value="<?= e(old('email')) ?>" placeholder="hr@company.co.ke">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-control" id="password" name="password" type="password" required>
                    <div class="form-hint">Min 8 chars, one letter + one number.</div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm password</label>
                    <input class="form-control" id="confirm_password" name="confirm_password" type="password" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block btn-lg">Register company</button>
        </form>

        <p class="small muted text-center mt-3 mb-0">
            Already registered? <a href="<?= e(APP_URL) ?>/auth/login.php">Log in</a>
            &nbsp;·&nbsp; Looking for a job? <a href="<?= e(APP_URL) ?>/auth/register.php">Create a seeker account</a>
        </p>
    </div>
</section>

<?php
clear_old();
require_once __DIR__ . '/../includes/footer.php';