
<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/database.example.php'; # change later!

require_role(['admin', 'librarian']);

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
        status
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
                                <span class="badge">
                                    <?= e(ucfirst($member['status'])) ?>
                                </span>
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
