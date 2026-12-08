<?php
// ==========================================
// 1. START SESSION AND CHECK LOGIN
// ==========================================

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.html");
    exit();
}

// ==========================================
// 2. DATABASE CONNECTION
// ==========================================

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$conn = new mysqli(
    "localhost",
    "root",
    "1234",
    "lostandfound",
    4406
);

$conn->set_charset("utf8mb4");

// Escape output safely.
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// ==========================================
// 3. GET FOUND REPORT ID
// ==========================================

if (!isset($_GET["id"]) || !ctype_digit($_GET["id"])) {
    die("Invalid found item report.");
}

$reportID = (int) $_GET["id"];
$currentUserID = (int) $_SESSION["user_id"];

// ==========================================
// 4. RETRIEVE FINDER AND ITEM INFORMATION
// ==========================================

$sql = "
    SELECT
        r.ReportID,
        r.UserID AS FinderUserID,
        r.ReportType,
        r.Status,
        r.Location,
        r.DateOccurred,
        r.DateReported,

        p.ItemName,
        p.Size,
        p.Brand,
        p.Colour,
        p.OtherComments,

        c.CategoryName,

        u.Name AS FinderName,
        u.ProfilePicture AS FinderPicture,

        (
            SELECT i.ImageLink
            FROM item_image i
            WHERE i.ItemProfileID = p.ItemProfileID
            ORDER BY i.DateUpload DESC
            LIMIT 1
        ) AS ImageLink

    FROM item_report r

    INNER JOIN item_profile p
        ON r.ItemProfileID = p.ItemProfileID

    LEFT JOIN category c
        ON p.CategoryID = c.CategoryID

    INNER JOIN user u
        ON r.UserID = u.UserID

    WHERE r.ReportID = ?
        AND UPPER(r.ReportType) = 'FOUND'
        AND r.Status = 'Found item is available to claim'
        AND r.IsDeleted = 0
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $reportID);
$stmt->execute();

$result = $stmt->get_result();
$finder = $result->fetch_assoc();

$stmt->close();
$conn->close();

// ==========================================
// 5. CHECK WHETHER REPORT EXISTS
// ==========================================

if (!$finder) {
    die(
        "This found item is unavailable or no longer exists. "
        . "It may already have been claimed or returned."
    );
}

// Do not allow users to view their own finder profile.
if ((int)$finder["FinderUserID"] === $currentUserID) {
    die("You cannot view your own finder information.");
}

// ==========================================
// 6. PREPARE DISPLAY INFORMATION
// ==========================================

$finderPicture = trim($finder["FinderPicture"] ?? "");
$itemImage = trim($finder["ImageLink"] ?? "");

$validFinderPicture = (
    $finderPicture !== "" &&
    file_exists(__DIR__ . "/" . $finderPicture)
);

$itemName = $finder["ItemName"] ?? "Unnamed Item";
$categoryName = $finder["CategoryName"] ?? "Other";

$foundDate = !empty($finder["DateOccurred"])
    ? date("d F Y", strtotime($finder["DateOccurred"]))
    : "Not specified";

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>View Finder | UBfounD</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link rel="stylesheet" href="css/style.css">
</head>

<body>

    <!-- NAVIGATION -->
    <nav class="navbar navbar-expand-lg bg-white border-bottom">

        <div class="container">

            <a class="navbar-brand fw-bold" href="index.php">
                <img
                    src="\UBfounD\assets\images\ubfound-logo-version3d.png"
                    alt="UBfounD Logo"
                    class="navbar-logo"
                >
            </a>

            <a href="matches.php" class="btn btn-outline-primary">
                Back to Matches
            </a>

        </div>

    </nav>


    <!-- PAGE CONTENT -->
    <main class="container py-5">

        <h1 class="fw-bold mb-2">View Finder</h1>

        <p class="text-muted mb-4">
            Information about the person who reported this item as found.
        </p>


        <!-- FINDER PROFILE -->
        <div class="card border-0 shadow-sm rounded-4 mb-4">

            <div class="card-body p-4">

                <h4 class="fw-bold mb-4">Finder Information</h4>

                <div class="d-flex align-items-center gap-3">

                    <?php if ($validFinderPicture): ?>

                        <img
                            src="<?= e($finderPicture) ?>"
                            alt="Finder Profile Picture"
                            class="rounded-circle"
                            width="80"
                            height="80"
                            style="object-fit: cover;"
                        >

                    <?php else: ?>

                        <div
                            class="rounded-circle bg-light d-flex
                                   align-items-center justify-content-center"
                            style="width: 80px; height: 80px; font-size: 30px;"
                        >
                            👤
                        </div>

                    <?php endif; ?>

                    <div>

                        <h5 class="fw-bold mb-1">
                            <?= e($finder["FinderName"]) ?>
                        </h5>

                        <span class="badge bg-success">
                            Registered UBD User
                        </span>

                    </div>

                </div>

                <p class="text-muted small mt-3 mb-0">
                    Personal contact information is kept private.
                    Please use the official claim and verification process.
                </p>

            </div>

        </div>


        <!-- FOUND ITEM INFORMATION -->
        <div class="card border-0 shadow-sm rounded-4">

            <div class="card-body p-4">

                <h4 class="fw-bold mb-4">Found Item Information</h4>

                <div class="row g-4">

                    <!-- ITEM IMAGE -->
                    <div class="col-md-5">

                        <div
                            class="bg-light rounded-3 d-flex
                                   align-items-center justify-content-center"
                            style="min-height: 250px; overflow: hidden;"
                        >

                            <?php if ($itemImage !== ""): ?>

                                <img
                                    src="<?= e($itemImage) ?>"
                                    alt="<?= e($itemName) ?>"
                                    class="img-fluid"
                                    style="max-height: 350px; object-fit: contain;"
                                >

                            <?php else: ?>

                                <span class="text-muted">
                                    No image available
                                </span>

                            <?php endif; ?>

                        </div>

                    </div>


                    <!-- ITEM DETAILS -->
                    <div class="col-md-7">

                        <span class="badge bg-success mb-2">
                            FOUND
                        </span>

                        <h4 class="fw-bold">
                            <?= e($itemName) ?>
                        </h4>

                        <p>
                            <strong>Category:</strong>
                            <?= e($categoryName) ?>
                        </p>

                        <p>
                            <strong>Found Location:</strong>
                            <?= e($finder["Location"]) ?>
                        </p>

                        <p>
                            <strong>Date Found:</strong>
                            <?= e($foundDate) ?>
                        </p>

                        <?php if (!empty($finder["Colour"])): ?>
                            <p>
                                <strong>Colour:</strong>
                                <?= e($finder["Colour"]) ?>
                            </p>
                        <?php endif; ?>

                        <?php if (!empty($finder["Brand"])): ?>
                            <p>
                                <strong>Brand:</strong>
                                <?= e($finder["Brand"]) ?>
                            </p>
                        <?php endif; ?>

                        <?php if (!empty($finder["Size"])): ?>
                            <p>
                                <strong>Size:</strong>
                                <?= e($finder["Size"]) ?>
                            </p>
                        <?php endif; ?>

                        <?php if (!empty($finder["OtherComments"])): ?>
                            <p>
                                <strong>Additional Description:</strong>
                                <?= nl2br(e($finder["OtherComments"])) ?>
                            </p>
                        <?php endif; ?>

                    </div>

                </div>

                <hr class="my-4">

                <div class="alert alert-info">
                    Think this item belongs to you?

                    You can continue to the item details page
                    to submit a claim.
                </div>

                <a
                    href="item-details.php?id=<?= (int)$finder["ReportID"] ?>"
                    class="btn btn-primary w-100"
                >
                    View Item Details and Submit Claim
                </a>

            </div>

        </div>

    </main>


    <!-- FOOTER -->
    <footer class="py-2">

        <div class="container text-center">

            <p class="fw-bold mb-1">UBfounD</p>

            <p class="small mb-1">
                Campus Lost &amp; Found System
            </p>

            <p class="small mb-0">
                &copy; 2026 UBfounD.
                Helping UBD students return found items.
            </p>

        </div>

    </footer>

    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
    ></script>

</body>
</html>