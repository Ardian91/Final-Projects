
<?php

// Check authentication and load shared configuration
require_once __DIR__ . '/../includes/auth_check.php';


// Change this to database.php when finished.
require_once __DIR__ . '/../config/database.example.php';

// Only admin and librarian can manage members
require_role(['admin', 'librarian']);

// Page information
$pageTitle = 'Member Management';
$activeMenu = 'members';

// Get search input
$search = trim($_GET['search'] ?? '');

// Retrieve members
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

    $searchTerm = '%' . $search . '%';

    $params = [
        $searchTerm,
        $searchTerm,
        $searchTerm
    ];
}

$sql .= " ORDER BY joined_date DESC, id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$members = $stmt->fetchAll();

// Load shared page layout
require __DIR__ . '/../includes/header.php';

?>

<h1>Member Management</h1>

<div class="panel">

    <h2>Library Members</h2>

    <!-- Search and Add Member -->
    <div style="display: flex; justify-content: space-between;
                align-items: center; gap: 12px; margin-bottom: 20px;">

        <form method="GET" style="display: flex; gap: 8px;">

            <input
                type="text"
                name="search"
                placeholder="Search by name, code, or email"
                value="<?= e($search) ?>"
            >

            <button type="submit">Search</button>

            <?php if ($search !== ''): ?>
                <a href="<?= BASE_URL ?>/members/index.php">
                    Clear
                </a>
            <?php endif; ?>

        </form>

        <a href="<?= BASE_URL ?>/members/create.php">
            + Add Member
        </a>

    </div>

    <!-- Member Table -->
    <?php if (count($members) > 0): ?>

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

                <?php foreach ($members as $member): ?>

                    <tr>

                        <td><?= e($member['member_code']) ?></td>

                        <td><?= e($member['full_name']) ?></td>

                        <td><?= e($member['email'] ?? '-') ?></td>

                        <td><?= e($member['phone'] ?? '-') ?></td>

                        <td>
                            <?= e(date('d M Y', strtotime($member['joined_date']))) ?>
                        </td>

                        <td>
                            <?php if ($member['status'] === 'active'): ?>
                                <span class="badge badge-ok">Active</span>
                            <?php else: ?>
                                <span class="badge badge-danger">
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

            </tbody>

        </table>

    <?php else: ?>

        <p class="empty">
            <?php if ($search !== ''): ?>
                No members found matching your search.
            <?php else: ?>
                No members have been registered yet.
            <?php endif; ?>
        </p>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
