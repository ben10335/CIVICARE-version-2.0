<?php
require_once '../dbconn.php';
require_once '../civicare_functions.php';
require_once '../classes/Announcements.php';

$auth = new Auth($pdo);
$auth->require_role(['citizen']);
$user = $auth->user();

$my_complaints = null;
$latest_announcements = null;
$open_count = 0;
$resolved_count = 0;
$open_statuses = ['Pending', 'Under Investigation', 'Action Taken'];

try {
    $complaints = new Complaints($pdo);
    $my_complaints = $complaints->show_citizen_complaints($user['id'], '');

    foreach ($my_complaints as $complaint) {
        $status = $complaint['status'];

        if (in_array($status, $open_statuses, true)) {
            $open_count++;
        } elseif ($status === 'Resolved') {
            $resolved_count++;
        }
    }
} catch (PDOException $e) {
    error_log('Resident reports error: ' . $e->getMessage());
}

try {
    $announcements = new Announcements($pdo);
    $latest_announcements = array_slice($announcements->show_public_announcements(), 0, 3);
} catch (PDOException $e) {
    error_log('Resident announcements error: ' . $e->getMessage());
}

$recent_reports = array_slice($my_complaints ?? [], 0, 4);
$status_classes = [
    'Pending' => 'pending',
    'Under Investigation' => 'pending',
    'Action Taken' => 'action-taken',
    'Resolved' => '',
    'Rejected' => 'rejected',
];

$submit_url = BASE_URL . 'citizen/submit_complaint.php';
$reports_url = BASE_URL . 'citizen/complaints.php';
$announcements_url = BASE_URL . 'Announcements.php';

$page_title = 'My Dashboard';
require_once '../includes/header.php';
?>

<div class="resident-dashboard">
    <section class="dashboard-welcome">
        <div>
            <h1>Welcome, <?= m1h($user['first_name']) ?>!</h1>
            <p>Report a problem and track its progress.</p>
        </div>

        <a class="btn btn-primary" href="<?= m1h($submit_url) ?>">
            <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M12 5v14M5 12h14"/>
            </svg>
            Report a problem
        </a>
    </section>

    <?php if ($my_complaints !== null): ?>
        <dl class="dashboard-stats" aria-label="Report totals">
            <div>
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M5 3h10l4 4v14H5zM14 3v5h5M8 13h8M8 17h6"/>
                </svg>
                <dt>Reports sent</dt>
                <dd><?= count($my_complaints) ?></dd>
            </div>

            <div>
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 7v5l3 2"/>
                </svg>
                <dt>In progress</dt>
                <dd><?= $open_count ?></dd>
            </div>

            <div>
                <svg class="icon" viewBox="0 0 24 24" aria-hidden="true">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M8 12l3 3 5-6"/>
                </svg>
                <dt>Resolved</dt>
                <dd><?= $resolved_count ?></dd>
            </div>
        </dl>
    <?php endif; ?>

    <div class="dashboard-panels">
        <section class="dashboard-panel" aria-labelledby="barangay_news">
            <div class="dashboard-panel-heading">
                <h2 id="barangay_news">Barangay announcements</h2>

                <?php if (!empty($latest_announcements)): ?>
                    <a href="<?= m1h($announcements_url) ?>">View all announcements</a>
                <?php endif; ?>
            </div>

            <?php if ($latest_announcements === null): ?>
                <div class="dashboard-entry">
                    <p>Announcements are temporarily unavailable.</p>
                </div>
            <?php elseif ($latest_announcements === []): ?>
                <div class="dashboard-entry">
                    <p>No announcements yet.</p>
                </div>
            <?php else: ?>
                <?php foreach ($latest_announcements as $announcement): ?>
                    <?php
                    $announcement_url = BASE_URL . 'Announcement_view.php?id=' . (int) $announcement['id'];
                    $publish_date = date('M j, Y', strtotime($announcement['publish_at']));
                    $summary = mb_strimwidth(strip_tags($announcement['content']), 0, 220, '...');
                    ?>

                    <article class="dashboard-entry">
                        <h3>
                            <a href="<?= m1h($announcement_url) ?>"><?= m1h($announcement['title']) ?></a>
                        </h3>
                        <p>
                            <?= m1h($announcement['announcement_type']) ?> &middot; <?= m1h($publish_date) ?>
                        </p>
                        <p><?= m1h($summary) ?></p>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="dashboard-panel" aria-labelledby="recent_reports">
            <div class="dashboard-panel-heading">
                <h2 id="recent_reports">Recent reports</h2>

                <?php if ($recent_reports !== []): ?>
                    <a href="<?= m1h($reports_url) ?>">View all reports</a>
                <?php endif; ?>
            </div>

            <?php if ($my_complaints === null): ?>
                <div class="dashboard-entry">
                    <p>Reports are temporarily unavailable.</p>
                </div>
            <?php elseif ($recent_reports === []): ?>
                <div class="dashboard-entry">
                    <h3>No reports yet</h3>
                    <p>Reports you submit will appear here with their status.</p>
                </div>
            <?php else: ?>
                <?php foreach ($recent_reports as $report): ?>
                    <?php
                    $report_url = $reports_url . '?id=' . (int) $report['id'];
                    $report_date = date('M j, Y', strtotime($report['created_at']));
                    $status = $report['status'];
                    $status_class = $status_classes[$status] ?? '';
                    $status_label = $status === 'Rejected' ? 'Rejected / Invalid' : $status;
                    ?>

                    <article class="dashboard-entry dashboard-report">
                        <div>
                            <h3>
                                <a href="<?= m1h($report_url) ?>"><?= m1h($report['subject']) ?></a>
                            </h3>
                            <p><?= m1h($report['reference_no']) ?> &middot; <?= m1h($report_date) ?></p>
                            <p><?= m1h($report['category_name']) ?> &middot; <?= m1h($report['purok']) ?></p>
                        </div>
                        <span class="status <?= m1h($status_class) ?>"><?= m1h($status_label) ?></span>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>