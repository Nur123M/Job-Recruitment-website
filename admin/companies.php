<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$pdo = db();

// POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $action = $_POST['action'] ?? '';
    $companyId = (int) ($_POST['company_id'] ?? 0);
    $notes = clean($_POST['notes'] ?? '');

    if (in_array($action, ['approve','reject','suspend','reinstate','pending'], true) && $companyId > 0) {
        $r = admin_set_company_status($companyId, $action, $notes);
        flash($r['success'] ? 'success' : 'danger',
              $r['success'] ? 'Company status updated.' : ($r['error'] ?? 'Action failed.'));
    }
    $qs = http_build_query(array_intersect_key($_GET, array_flip(['status','q','page'])));
    redirect(APP_URL . '/admin/companies.php' . ($qs ? '?' . $qs : ''));
}

// Filters
$statusFilter = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

$where = ["1=1"];
$params = [];
if ($statusFilter !== '' && in_array($statusFilter, ['pending','verified','rejected','suspended'], true)) {
    $where[] = "c.verification_status = :st";
    $params[':st'] = $statusFilter;
}
if ($q !== '') {
    $where[] = "(c.company_name LIKE :q OR c.company_email LIKE :q OR c.company_industry LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM companies c $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$sql = "SELECT c.*, u.user_name AS contact_name, u.user_email AS contact_email,
               (SELECT COUNT(*) FROM jobs j WHERE j.company_id = c.company_id) AS job_count,
               (SELECT COUNT(*) FROM applications a JOIN jobs j ON j.job_id = a.job_id WHERE j.company_id = c.company_id) AS app_count
        FROM companies c
        JOIN users u ON u.user_id = c.user_id
        $whereSql
        ORDER BY c.created_at DESC
        LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$companies = $stmt->fetchAll();

render_area_header('admin', 'companies', 'Companies', $user);
?>

<div class="card">
    <h3>Companies (<?= number_format($total) ?>)</h3>

    <form method="get" class="form-row" style="margin-bottom:1rem;">
        <div class="form-group mb-0">
            <label class="form-label">Status</label>
            <select class="form-control" name="status">
                <option value="">All statuses</option>
                <?php foreach (['pending'=>'Pending','verified'=>'Verified','rejected'=>'Rejected','suspended'=>'Suspended'] as $v=>$l): ?>
                    <option value="<?= e($v) ?>" <?= $statusFilter === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group mb-0" style="flex:2;">
            <label class="form-label">Search</label>
            <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Company name, email, industry">
        </div>
        <div class="form-group mb-0" style="flex:0 0 auto;display:flex;align-items:flex-end;gap:.5rem;">
            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="<?= e(APP_URL) ?>/admin/companies.php" class="btn btn-ghost">Reset</a>
        </div>
    </form>

    <?php if (empty($companies)): ?>
        <div class="empty"><h3>No companies match your filters</h3></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Company</th>
                        <th>Contact</th>
                        <th>Industry</th>
                        <th>Jobs</th>
                        <th>Apps</th>
                        <th>Status</th>
                        <th>Registered</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($companies as $c): ?>
                        <tr>
                            <td>
                                <a href="<?= e(APP_URL) ?>/admin/company_view.php?id=<?= (int) $c['company_id'] ?>" class="strong">
                                    <?= e($c['company_name']) ?>
                                </a>
                                <div class="small muted"><?= e($c['company_email']) ?></div>
                            </td>
                            <td>
                                <?= e($c['contact_name']) ?>
                                <div class="small muted"><?= e($c['contact_email']) ?></div>
                            </td>
                            <td><?= e($c['company_industry'] ?: '—') ?></td>
                            <td><?= (int) $c['job_count'] ?></td>
                            <td><?= (int) $c['app_count'] ?></td>
                            <td>
                                <span class="badge badge-<?= $c['verification_status'] === 'verified' ? 'success' : ($c['verification_status'] === 'pending' ? 'warning' : 'danger') ?>">
                                    <?= e(ucfirst($c['verification_status'])) ?>
                                </span>
                            </td>
                            <td><?= e(time_ago($c['created_at'])) ?></td>
                            <td>
                                <div class="flex gap-1 wrap">
                                    <a href="<?= e(APP_URL) ?>/admin/company_view.php?id=<?= (int) $c['company_id'] ?>" class="btn btn-ghost btn-sm">View</a>
                                    <?php if ($c['verification_status'] !== 'verified'): ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="approve">
                                            <input type="hidden" name="company_id" value="<?= (int) $c['company_id'] ?>">
                                            <button class="btn btn-primary btn-sm" type="submit">Approve</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($c['verification_status'] === 'pending'): ?>
                                        <form method="post" style="margin:0;" onsubmit="return confirm('Reject this company?');">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="reject">
                                            <input type="hidden" name="company_id" value="<?= (int) $c['company_id'] ?>">
                                            <button class="btn btn-danger btn-sm" type="submit">Reject</button>
                                        </form>
                                    <?php elseif ($c['verification_status'] === 'verified'): ?>
                                        <form method="post" style="margin:0;" onsubmit="return confirm('Suspend this company?');">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="suspend">
                                            <input type="hidden" name="company_id" value="<?= (int) $c['company_id'] ?>">
                                            <button class="btn btn-danger btn-sm" type="submit">Suspend</button>
                                        </form>
                                    <?php elseif ($c['verification_status'] === 'suspended' || $c['verification_status'] === 'rejected'): ?>
                                        <form method="post" style="margin:0;">
                                            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="reinstate">
                                            <input type="hidden" name="company_id" value="<?= (int) $c['company_id'] ?>">
                                            <button class="btn btn-primary btn-sm" type="submit">Reinstate</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination">
                <?php $baseQs = $_GET; for ($i = 1; $i <= $totalPages; $i++): $baseQs['page'] = $i; $url = APP_URL . '/admin/companies.php?' . http_build_query($baseQs); ?>
                    <?php if ($i === $page): ?><span class="active"><?= $i ?></span><?php else: ?><a href="<?= e($url) ?>"><?= $i ?></a><?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>