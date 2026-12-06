
<?php
// ==========================================
// 1.START SESSION
// ==========================================
session_start();

// ==========================================
// 2. CHECK LOGIN
// ==========================================
if (!isset($_SESSION["user_id"])) {
    header("Location: login.html");
    exit();
}

$userID = (int) $_SESSION["user_id"];

// ==========================================
// 3. DATABASE CONNECTION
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
// GET REPORT ID
// ==========================================
$reportID = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$reportID || $reportID <= 0) {
    die("Invalid found item.");
}

// ==========================================
// GET FOUND ITEM DETAILS
// ==========================================
$stmt = $conn->prepare("
    SELECT
        r.ReportID,
        r.ReportType,
        r.Status,
        r.Location,
        p.ItemName
    FROM item_report r
    INNER JOIN item_profile p
        ON r.ItemProfileID = p.ItemProfileID
    WHERE r.ReportID = ?
    LIMIT 1
");

$stmt->bind_param("i", $reportID);
$stmt->execute();

$result = $stmt->get_result();
$item = $result->fetch_assoc();

$stmt->close();

// Check whether the report exists
if (!$item) {
    die("Found item report not found.");
}

// Check whether this is a found item
if (strtoupper(trim($item["ReportType"])) !== "FOUND") {
    die("You can only claim found items.");
}

// Check whether the item is available to claim
if (strtolower(trim($item["Status"])) !==
    "found item is available to claim") {

    die("This item is currently unavailable for claiming.");
}

// ==========================================
// CREATE CSRF TOKEN
// ==========================================
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$errorMessage = "";
$successMessage = "";

// ==========================================
// HANDLE CLAIM SUBMISSION
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Check CSRF token
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals(
            $_SESSION["csrf_token"],
            $_POST["csrf_token"]
        )
    ) {
        $errorMessage = "Invalid request. Please try again.";
    }

    // Get claimant's description
    $description = trim($_POST["description"] ?? "");

    if ($errorMessage === "") {

        if ($description === "") {
            $errorMessage = "Please provide details to support your claim.";
        } elseif (mb_strlen($description) > 2000) {
            $errorMessage = "Your description must not exceed 2000 characters.";
        }
    }

    if ($errorMessage === "") {

        // Check whether this user has already claimed this item
        $check = $conn->prepare("
            SELECT ClaimID
            FROM claim
            WHERE UserID = ?
              AND ReportID = ?
            LIMIT 1
        ");

        $check->bind_param("ii", $userID, $reportID);
        $check->execute();

        $existingClaim = $check->get_result()->fetch_assoc();

        $check->close();

        if ($existingClaim) {

            $errorMessage = "You have already submitted a claim for this item.";

        } else {

            // ==========================================
            // INSERT NEW CLAIM
            // ==========================================
            $insert = $conn->prepare("
                INSERT INTO claim
                    (UserID, ReportID, ClaimDate, Description, Status)
                VALUES
                    (?, ?, NOW(), ?, 'In process')
            ");

            $insert->bind_param(
                "iis",
                $userID,
                $reportID,
                $description
            );

            if ($insert->execute()) {

                $claimID = $conn->insert_id;

                // Generate a new CSRF token
                $_SESSION["csrf_token"] = bin2hex(random_bytes(32));

                $insert->close();
                $conn->close();

                // Redirect after successful submission
                header(
                    "Location: submit-claim.php?id=" .
                    $reportID .
                    "&submitted=1"
                );
                exit();

            } else {

                $errorMessage = "Unable to submit your claim. Please try again.";
            }

            $insert->close();
        }
    }
}

// ==========================================
// SUCCESS MESSAGE
// ==========================================
if (isset($_GET["submitted"]) && $_GET["submitted"] == "1") {
    $successMessage = "Your claim has been submitted successfully. Please wait for the administrator to review it.";
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Submit Claim - UBFounD</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >
</head>

<body class="bg-light">

<div class="container py-5">

    <div class="card shadow-sm mx-auto" style="max-width: 700px;">

        <div class="card-header text-white"
             style="background-color: #17365d;">

            <h4 class="mb-0">Claim Found Item</h4>

        </div>

        <div class="card-body p-4">

            <h5><?php echo e($item["ItemName"]); ?></h5>

            <p class="text-muted mb-4">
                Location: <?php echo e($item["Location"]); ?>
            </p>

            <?php if ($errorMessage !== ""): ?>
                <div class="alert alert-danger">
                    <?php echo e($errorMessage); ?>
                </div>
            <?php endif; ?>

            <?php if ($successMessage !== ""): ?>
                <div class="alert alert-success">
                    <?php echo e($successMessage); ?>
                </div>

                <a href="my-reports.php"
                   class="btn btn-primary">
                    View My Reports
                </a>

                <a href="found-items.php"
                   class="btn btn-outline-secondary">
                    Back to Found Items
                </a>

            <?php else: ?>

                <p>
                    Please provide a description explaining why you
                    believe this item belongs to you.
                </p>

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo e($_SESSION["csrf_token"]); ?>"
                    >

                    <div class="mb-3">

                        <label for="description" class="form-label">
                            Claim Description
                        </label>

                        <textarea
                            name="description"
                            id="description"
                            class="form-control"
                            rows="5"
                            maxlength="2000"
                            placeholder="Describe identifying details, such as unique marks, contents, or other information that can help verify ownership."
                            required
                        ><?php echo e($_POST["description"] ?? ""); ?></textarea>

                        <small class="text-muted">
                            Maximum 2000 characters.
                        </small>

                    </div>

                    <button
                        type="submit"
                        class="btn btn-primary"
                        style="background-color: #17365d;"
                    >
                        Submit Claim
                    </button>

                    <a href="item-details.php?id=<?php echo (int)$reportID; ?>"
                       class="btn btn-outline-secondary">
                        Cancel
                    </a>

                </form>

            <?php endif; ?>

        </div>
    </div>

</div>

</body>
</html>
