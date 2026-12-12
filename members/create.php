
<?php

// Check authentication
require_once __DIR__ . '/../includes/auth_check.php';

// Temporary database connection (change later!)
require_once __DIR__ . '/../config/database.example.php';

// Only admin and librarian can register members
require_role(['admin', 'librarian']);

// Page information
$pageTitle = 'Add Member';
$activeMenu = 'members';

// Initialize variables
$fullName = '';
$email = '';
$phone = '';
$address = '';
$errors = [];

// Generate CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate CSRF token
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid form submission. Please try again.';
    }

    // Retrieve form values
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');

    // Validate full name
    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    } elseif (strlen($fullName) > 100) {
        $errors[] = 'Full name must not exceed 100 characters.';
    }

    // Validate email
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } elseif (strlen($email) > 100) {
        $errors[] = 'Email must not exceed 100 characters.';
    }

    // Validate phone
    if (strlen($phone) > 20) {
        $errors[] = 'Phone number must not exceed 20 characters.';
    }

    // Validate address
    if (strlen($address) > 255) {
        $errors[] = 'Address must not exceed 255 characters.';
    }

    // Check whether email already exists
    if (empty($errors) && $email !== '') {

        $checkEmail = $pdo->prepare(
            "SELECT id FROM members WHERE email = ?"
        );

        $checkEmail->execute([$email]);

        if ($checkEmail->fetch()) {
            $errors[] = 'This email address is already registered.';
        }
    }

    // Insert new member
    if (empty($errors)) {

        try {

            // Generate a unique member code
            do {
                $memberCode = 'MEM' . date('Ymd') .
                              random_int(1000, 9999);

                $checkCode = $pdo->prepare(
                    "SELECT id FROM members WHERE member_code = ?"
                );

                $checkCode->execute([$memberCode]);

            } while ($checkCode->fetch());

            // Insert member into database
            $sql = "
                INSERT INTO members (
                    member_code,
                    full_name,
                    email,
                    phone,
                    address
                )
                VALUES (?, ?, ?, ?, ?)
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                $memberCode,
                $fullName,
                $email !== '' ? $email : null,
                $phone !== '' ? $phone : null,
                $address !== '' ? $address : null
            ]);

            // Redirect after successful registration
            $_SESSION['success_message'] =
                'Member registered successfully. Member code: ' . $memberCode;

            header('Location: ' . BASE_URL . '/members/index.php');
            exit;

        } catch (PDOException $ex) {

            // Handle duplicate database values
            if ($ex->getCode() === '23000') {
                $errors[] = 'A duplicate member code or email was detected. Please try again.';
            } else {
                $errors[] = 'Unable to register member. Please try again later.';
            }
        }
    }
}

// Load page layout
require __DIR__ . '/../includes/header.php';

?>

<h1>Add New Member</h1>

<div class="panel">

    <h2>Member Information</h2>

    <!-- Display validation errors -->
    <?php if (!empty($errors)): ?>

        <div class="badge badge-danger" style="margin-bottom: 15px;">
            Please correct the following errors:
        </div>

        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>

    <?php endif; ?>

    <!-- Registration Form -->
    <form method="POST" action="">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION['csrf_token']) ?>"
        >

        <div class="form-group">

            <label for="full_name">Full Name *</label>

            <input
                type="text"
                id="full_name"
                name="full_name"
                maxlength="100"
                value="<?= e($fullName) ?>"
                placeholder="Enter full name"
                required
            >

        </div>

        <div class="form-group">

            <label for="email">Email</label>

            <input
                type="email"
                id="email"
                name="email"
                maxlength="100"
                value="<?= e($email) ?>"
                placeholder="Enter email address"
            >

        </div>

        <div class="form-group">

            <label for="phone">Phone Number</label>

            <input
                type="text"
                id="phone"
                name="phone"
                maxlength="20"
                value="<?= e($phone) ?>"
                placeholder="Enter phone number"
            >

        </div>

        <div class="form-group">

            <label for="address">Address</label>

            <textarea
                id="address"
                name="address"
                maxlength="255"
                rows="3"
                placeholder="Enter home address"
            ><?= e($address) ?></textarea>

        </div>

        <p class="empty">
            A member code will be generated automatically.
            Membership status will initially be active.
        </p>

        <div style="display: flex; gap: 10px; margin-top: 20px;">

            <button type="submit">
                Register Member
            </button>

            <a href="<?= BASE_URL ?>/members/index.php">
                Cancel
            </a>

        </div>

    </form>

</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
