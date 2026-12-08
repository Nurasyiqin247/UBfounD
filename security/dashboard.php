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

// ==========================================
// 3. ADMINISTRATOR INFORMATION
// ==========================================

$adminName = $_SESSION["user_name"] ?? "Administrator";

// ==========================================
// 4. DASHBOARD STATISTICS
// ==========================================

// Total registered users
$totalUsers = 0;

$result = $conn->query(
    "SELECT COUNT(*) AS total FROM user"
);

if ($result) {
    $totalUsers = $result->fetch_assoc()["total"];
}

// Total pending claims
$pendingClaims = 0;

$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM claim
     WHERE Status = ?"
);

$status = "Pending";
$stmt->bind_param("s", $status);
$stmt->execute();

$result = $stmt->get_result();

if ($result) {
    $pendingClaims = $result->fetch_assoc()["total"];
}

$stmt->close();

// Total lost reports
$totalLost = 0;

$result = $conn->query(
    "SELECT COUNT(*) AS total
     FROM item_report
     WHERE ReportType = 'Lost'"
);

if ($result) {
    $totalLost = $result->fetch_assoc()["total"];
}

// Total found reports
$totalFound = 0;

$result = $conn->query(
    "SELECT COUNT(*) AS total
     FROM item_report
     WHERE ReportType = 'FOUND'"
);

if ($result) {
    $totalFound = $result->fetch_assoc()["total"];
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Administrator Dashboard | UBfounD</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link rel="stylesheet" href="security.css">
</head>

<body>

<!-- SIDEBAR -->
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



<!-- MAIN CONTENT -->
<div class="main-content">

    <div class="topbar">
        <div>
            <h4>Dashboard Overview</h4>
            <p>Welcome, <?php echo htmlspecialchars($adminName); ?>!</p>
        </div>

        <span class="admin-label">
            Administrator
        </span>
    </div>

    <!-- STATISTICS -->
    <div class="container-fluid mt-4">

        <div class="row g-4">

            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <h6>Total Users</h6>
                    <h2><?php echo $totalUsers; ?></h2>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <h6>Pending Claims</h6>
                    <h2><?php echo $pendingClaims; ?></h2>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <h6>Lost Reports</h6>
                    <h2><?php echo $totalLost; ?></h2>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <h6>Found Reports</h6>
                    <h2><?php echo $totalFound; ?></h2>
                </div>
            </div>

        </div>

    </div>

</div>

</body>
</html>
