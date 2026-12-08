<?php
session_start();

// ==========================================
// HELPER FUNCTION
// ==========================================

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// ==========================================
// 1. CHECK ADMINISTRATOR ACCESS
// ==========================================

if (!isset($_SESSION["user_id"])) {
    header("Location: ../login.html");
    exit();
}

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "Administrator"
) {
    header("Location: ../index.php");
    exit();
}

// ==========================================
// 2. DATABASE CONNECTION
// ==========================================

$conn = new mysqli(
    "localhost",
    "root",
    "1234",
    "lostandfound",
    4406
);

if ($conn->connect_error) {
    die("Database connection failed.");
}

$conn->set_charset("utf8mb4");

$adminName = $_SESSION["user_name"] ?? "Administrator";

// ==========================================
// 3. RETRIEVE CLAIM RECORDS
// ==========================================

$sql = "
    SELECT
        c.ClaimID,
        c.UserID,
        c.ReportID,
        c.ClaimDate,
        c.Description,
        c.Status,
        u.Name AS ClaimantName,
        p.ItemName
    FROM claim c

    INNER JOIN user u
        ON c.UserID = u.UserID

    INNER JOIN item_report r
        ON c.ReportID = r.ReportID

    INNER JOIN item_profile p
        ON r.ItemProfileID = p.ItemProfileID

    ORDER BY c.ClaimDate DESC
";

$result = $conn->query($sql);

if (!$result) {
    die("Unable to retrieve claim records.");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Claims | UBfounD</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link rel="stylesheet" href="security.css">

</head>

<body>

<!-- ======================================
     SIDEBAR
====================================== -->

<div class="sidebar">

    <div class="sidebar-brand">
    <img
        src="../assets/images/ubfound-logo-version3d.png"
        alt="UBFounD Logo"
        class="admin-logo"
    >
    <p class="sidebar-subtitle">ADMINISTRATION</p>

</div>

     <!-- SIDEBAR NAVIGATION -->
    <a href="dashboard.php" class="active">
        Dashboard
    </a>

    <a href="manage-users.php">
        Manage Users
    </a>

    <a href="manage-claims.php">
        Manage Claims
    </a>

    <a href="verify-claim.php">
        Verify Claims
    </a>

    <a href="manage-reports.php">
        Manage Reports
    </a>

    <hr>

    <a href="logout.php">
        Logout
    </a>

</div>



<!-- ======================================
     MAIN CONTENT
====================================== -->

<div class="main-content">

    <div class="topbar">

        <div>

            <h4>Manage Claims</h4>

            <p>
                Welcome,
                <?php echo htmlspecialchars($adminName); ?>!
            </p>

        </div>

        <span class="admin-label">
            Administrator
        </span>

    </div>


    <!-- CLAIMS TABLE -->

    <div class="container-fluid mt-4">

        <div class="card shadow-sm">

            <div class="card-body">

                <h5 class="mb-3">
                    Submitted Claims
                </h5>

                <p class="text-muted">
                    View and manage claims submitted by students.
                </p>

                <div class="table-responsive">

                    <table class="table table-bordered table-hover align-middle">

                        <thead class="table-light">

                            <tr>
                                <th>Claim ID</th>
                                <th>Claimant</th>
                                <th>Found Item</th>
                                <th>Claim Date</th>
                                <th>Description</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>

                        </thead>

                        <tbody>

                        <?php if ($result->num_rows > 0): ?>

                            <?php while ($claim = $result->fetch_assoc()): ?>
                             
                                    <tr>

                                        <!-- CLAIM ID -->
                                        <td>
                                            <?php echo (int)$claim["ClaimID"]; ?>
                                        </td>

                                        <!-- CLAIMANT -->
                                        <td>
                                            <?php echo e($claim["ClaimantName"]); ?>
                                        </td>

                                        <!-- FOUND ITEM -->
                                        <td>
                                            <?php echo e($claim["ItemName"]); ?>
                                        </td>

                                        <!-- CLAIM DATE -->
                                        <td>
                                            <?php echo e($claim["ClaimDate"]); ?>
                                        </td>

                                        <!-- DESCRIPTION -->
                                        <td style="min-width: 200px;">
                                            <?php echo nl2br(e($claim["Description"])); ?>
                                        </td>

                                        <!-- STATUS -->
                                        <td>

                                            <?php if (
                                                $claim["Status"] === "In process" ||
                                                $claim["Status"] === "Pending"
                                            ): ?>

                                                <span class="badge bg-warning text-dark">
                                                    <?php echo e($claim["Status"]); ?>
                                                </span>

                                            <?php elseif ($claim["Status"] === "Approved"): ?>

                                                <span class="badge bg-success">
                                                    Approved
                                                </span>

                                            <?php elseif (
                                                $claim["Status"] === "Declined" ||
                                                $claim["Status"] === "Rejected"
                                            ): ?>

                                                <span class="badge bg-danger">
                                                    <?php echo e($claim["Status"]); ?>
                                                </span>

                                            <?php else: ?>

                                                <span class="badge bg-secondary">
                                                    <?php echo e($claim["Status"]); ?>
                                                </span>

                                            <?php endif; ?>

                                        </td>

                                        <!-- ACTION -->
                                        <td>
                                            <a href="review-claim.php?claim_id=<?php echo (int)$claim["ClaimID"]; ?>">
                                                View Details
                                            </a>
                                        </td>

                                    </tr>


                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="7" class="text-center text-muted">

                                    No claims have been submitted yet.

                                </td>

                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    </div>

</div>

</body>
</html>

<?php
$conn->close();
?>
