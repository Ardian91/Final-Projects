<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.example.php'; # change later!

require_role(['admin', 'librarian']);

// Days a member stays deactivated before the membership is deleted.
if (!defined('DEACTIVATION_DAYS')) {
    define('DEACTIVATION_DAYS', 30);
}

/**
 * Permanently delete members deactivated for DEACTIVATION_DAYS days or more,
 * together with their loans, reservations, fines (cascade) and member login.
 */
function purge_expired_members(PDO $pdo): void
{
    $expired = $pdo->query(
        "SELECT id, user_id FROM members
         WHERE status = 'suspended'
           AND deactivated_at IS NOT NULL
           AND deactivated_at + INTERVAL " . DEACTIVATION_DAYS . " DAY <= NOW()"
    )->fetchAll();

    foreach ($expired as $m) {
        $pdo->beginTransaction();
        try {
            // loans/reservations use ON DELETE RESTRICT, so delete them first.
            $pdo->prepare("DELETE FROM reservations WHERE member_id = ?")->execute([$m['id']]);
            $pdo->prepare("DELETE FROM loans WHERE member_id = ?")->execute([$m['id']]);
            $pdo->prepare("DELETE FROM members WHERE id = ?")->execute([$m['id']]);

            if ($m['user_id'] !== null) {
                $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'member'")
                    ->execute([$m['user_id']]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
        }
    }
}

// Delete members whose deactivation period has ended.
purge_expired_members($pdo);

$pageTitle = 'Member Management';
$activeMenu = 'members';

// Get search keyword
$search = trim($_GET['search'] ?? '');

// Display success message
$successMessage = $_SESSION['success_message'] ?? '';
unset($_SESSION['success_message']);

// Fetch members
$sql = "
    SELECT
        id,
        member_code,
        full_name,
        email,
        phone,
        joined_date,
        status,
        GREATEST(0, CEIL(TIMESTAMPDIFF(
            SECOND, NOW(), deactivated_at + INTERVAL " . DEACTIVATION_DAYS . " DAY
        ) / 86400)) AS days_left
    FROM members
";

$params = [];

if ($search !== '') {
    $sql .= "
        WHERE member_code LIKE ?
        OR full_name LIKE ?
        OR email LIKE ?
    ";

    $keyword = '%' . $search . '%';

    $params = [$keyword, $keyword, $keyword];
}

$sql .= " ORDER BY joined_date DESC, id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$members = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<div class="panel">

    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px;">
        <h2>Members</h2>

        <a href="<?= BASE_URL ?>/members/create.php" class="btn">
            + Add Member
        </a>
    </div>

    <?php if ($successMessage !== ''): ?>
        <div class="alert-success">
            <?= e($successMessage) ?>
        </div>
    <?php endif; ?>

    <!-- Search Form -->
    <form method="GET" style="margin-bottom:20px;">
        <input
            type="text"
            name="search"
            placeholder="Search by member code, name, or email..."
            value="<?= e($search) ?>"
        >

        <button type="submit">Search</button>

        <?php if ($search !== ''): ?>
            <a href="<?= BASE_URL ?>/members/index.php">Clear</a>
        <?php endif; ?>
    </form>

    <!-- Members Table -->
    <div style="overflow-x:auto;">
        <table>
            <thead>
                <tr>
                    <th>Member Code</th>
                    <th>Full Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Joined Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>
                <?php if (count($members) > 0): ?>

                    <?php foreach ($members as $member): ?>
                        <tr>
                            <td><?= e($member['member_code']) ?></td>
                            <td><?= e($member['full_name']) ?></td>
                            <td><?= e($member['email'] ?? '-') ?></td>
                            <td><?= e($member['phone'] ?? '-') ?></td>
                            <td><?= e($member['joined_date']) ?></td>

                            <td>
                                <?php if ($member['status'] === 'suspended'): ?>
                                    <span class="badge badge-danger">Deactivated</span>
                                    <?php if ($member['days_left'] !== null): ?>
                                        <small>(deleted in <?= (int) $member['days_left'] ?> day(s))</small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge">
                                        <?= e(ucfirst($member['status'])) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <a href="<?= BASE_URL ?>/members/detail.php?id=<?= (int) $member['id'] ?>">
                                    View
                                </a>

                                |

                                <a href="<?= BASE_URL ?>/members/edit.php?id=<?= (int) $member['id'] ?>">
                                    Edit
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>
                    <tr>
                        <td colspan="7" style="text-align:center;">
                            No members found.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
