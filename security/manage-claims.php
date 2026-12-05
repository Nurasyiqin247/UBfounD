
<?php
session_start();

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

    <h3>UBFounD</h3>

    <p class="sidebar-subtitle">ADMINISTRATION</p>

    <a href="dashboard.php">
        Dashboard
    </a>

    <a href="manage-users.php">
        Manage Users
    </a>

    <a href="manage-claims.php" class="active">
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

                                    <td>
                                        <?php echo (int)$claim["ClaimID"]; ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($claim["ClaimantName"]); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($claim["ItemName"]); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($claim["ClaimDate"]); ?>
                                    </td>

                                    <td style="min-width: 200px;">
                                        <?php echo nl2br(htmlspecialchars($claim["Description"])); ?>
                                    </td>

                                    <td>

                                        <?php
                                        $status = $claim["Status"];

                                        if ($status === "In Process" || $status === "Pending") {
                                            $badgeClass = "bg-warning text-dark";
                                        } elseif ($status === "Approved") {
                                            $badgeClass = "bg-success";
                                        } elseif ($status === "Rejected" || $status === "Rejected") {
                                            $badgeClass = "bg-danger";
                                        } else {
                                            $badgeClass = "bg-secondary";
                                        }
                                        ?>

                                        <span class="badge <?php echo $badgeClass; ?>">
                                            <?php echo htmlspecialchars($status); ?>
                                                     </span>
                                                    <td>
                                                 <a href="review-claim.php?claim_id=<?php echo (int)$claim["ClaimID"]; ?>"
                                                class="btn btn-primary btn-sm">
                                                    View Details
                                            </a>
                                        </td>   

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
