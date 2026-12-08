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

// Helper function for safe HTML output
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// ==========================================
// 3. GET CLAIM ID
// ==========================================

$claimID = filter_input(
    INPUT_GET,
    "claim_id",
    FILTER_VALIDATE_INT
);

if (!$claimID || $claimID <= 0) {
    die("Invalid claim ID.");
}


// ==========================================
// 4. PROCESS ADMINISTRATOR DECISION
// ==========================================

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$decisionMessage = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["submit_decision"])) {

    // Check CSRF token
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid request. Please refresh the page and try again.");
    }

    $decision = $_POST["decision"] ?? "";
    $comments = trim($_POST["verification_comments"] ?? "");

    if (!in_array($decision, ["Approved", "Declined"], true)) {
        $decisionMessage = "Please select a valid decision.";
    } elseif ($comments === "") {
        $decisionMessage = "Please provide verification comments.";
    } else {

        try {
              $conn->begin_transaction();

            // 1. Lock the claim while it is being reviewed
            $check = $conn->prepare(
                "SELECT UserID, ReportID, Status
                FROM claim
                WHERE ClaimID = ?
                FOR UPDATE"
            );

            $check->bind_param("i", $claimID);
            $check->execute();

            $claimRecord = $check->get_result()->fetch_assoc();
            $check->close();

            if (!$claimRecord) {
                throw new Exception("Claim record not found.");
            }

            $currentStatus = $claimRecord["Status"];

            if (!in_array($currentStatus, ["In process", "Pending"], true)) {
                throw new Exception(
                    "This claim has already been reviewed or is no longer awaiting review."
                );
            }

            // Get claimant and found report information
            $claimantID = (int)$claimRecord["UserID"];
            $reportID = (int)$claimRecord["ReportID"];

            // 2. If approving, check whether the item is still available
            if ($decision === "Approved") {

                // Lock the found item report to prevent another
                // administrator from approving a competing claim
                $reportCheck = $conn->prepare(
                    "SELECT Status
                    FROM item_report
                    WHERE ReportID = ?
                    FOR UPDATE"
                );

                $reportCheck->bind_param("i", $reportID);
                $reportCheck->execute();

                $reportRecord = $reportCheck->get_result()->fetch_assoc();
                $reportCheck->close();

                if (!$reportRecord) {
                    throw new Exception("Found item report not found.");
                }

                if ($reportRecord["Status"] !== "Found item is available to claim") {
                    throw new Exception(
                        "This item is no longer available. It may already have been claimed."
                    );
                }

                // Update the found item's status
                $updateReport = $conn->prepare(
                    "UPDATE item_report
                    SET Status = 'Claimed'
                    WHERE ReportID = ?"
                );

                $updateReport->bind_param("i", $reportID);
                $updateReport->execute();
                $updateReport->close();
            }

            // 3. Update claim status
            $update = $conn->prepare(
                "UPDATE claim
                SET Status = ?
                WHERE ClaimID = ?"
            );

            $update->bind_param("si", $decision, $claimID);
            $update->execute();
            $update->close();

            // 4. Save administrator verification record
            $verification = $conn->prepare(
                "INSERT INTO verification
                (ClaimID, Result, Comments, VerificationDate)
                VALUES (?, ?, ?, NOW())"
            );

            $verification->bind_param(
                "iss",
                $claimID,
                $decision,
                $comments
            );

            $verification->execute();
            $verification->close();

            // 5. Notify the claimant
            $notificationMessage =
                "Your claim #" . $claimID . " has been " .
                strtolower($decision) . ". Administrator comments: " .
                $comments;

            if ($decision === "Approved") {
                $notificationMessage .=
                    " The found item's status has been updated to Claimed.";
            }

            $notification = $conn->prepare(
                "INSERT INTO notification
                (UserID, ReportID, NotificationMessage, IsRead, DateCreated)
                VALUES (?, ?, ?, 0, NOW())"
            );

            $notification->bind_param(
                "iis",
                $claimantID,
                $reportID,
                $notificationMessage
            );

            $notification->execute();
            $notification->close();

            // 6. Save all changes together
            $conn->commit();

            header(
                "Location: review-claim.php?claim_id=" .
                $claimID . "&decision=success"
            );
            exit();
            
        } catch (Exception $e) {

            $conn->rollback();

            $decisionMessage = $e->getMessage();
        }
    }
}

// ==========================================
// 4B. PROCESS MARK AS RETURNED
// ==========================================

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["submit_return"])
) {

    // Check CSRF token
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $decisionMessage = "Invalid request. Please refresh the page and try again.";

    } else {

        try {
            $conn->begin_transaction();

            // Get the Administrator's UserID
            $adminID = (int)$_SESSION["user_id"];

            // 1. Lock the claim record
            $check = $conn->prepare(
                "SELECT UserID, ReportID, Status
                 FROM claim
                 WHERE ClaimID = ?
                 FOR UPDATE"
            );

            $check->bind_param("i", $claimID);
            $check->execute();

            $claimRecord = $check->get_result()->fetch_assoc();
            $check->close();

            if (!$claimRecord) {
                throw new Exception("Claim record not found.");
            }

            // Only an approved claim can be marked as returned
            if ($claimRecord["Status"] !== "Approved") {
                throw new Exception(
                    "Only approved claims can be marked as returned."
                );
            }

            $claimantID = (int)$claimRecord["UserID"];
            $reportID = (int)$claimRecord["ReportID"];

            // 2. Lock the associated found item report
            $reportCheck = $conn->prepare(
                "SELECT Status
                 FROM item_report
                 WHERE ReportID = ?
                 FOR UPDATE"
            );

            $reportCheck->bind_param("i", $reportID);
            $reportCheck->execute();

            $reportRecord = $reportCheck->get_result()->fetch_assoc();
            $reportCheck->close();

            if (!$reportRecord) {
                throw new Exception("Found item report not found.");
            }

            // The report must currently be Claimed
            if ($reportRecord["Status"] !== "Claimed") {
                throw new Exception(
                    "This item is not currently marked as Claimed. Please check its report status."
                );
            }

            // 3. Update the claim record
            $updateClaim = $conn->prepare(
                "UPDATE claim
                 SET Status = 'Returned',
                     ReturnedDate = NOW(),
                     ReturnedBy = ?
                 WHERE ClaimID = ?
                 AND Status = 'Approved'"
            );

            $updateClaim->bind_param("ii", $adminID, $claimID);
            $updateClaim->execute();

            if ($updateClaim->affected_rows !== 1) {
                $updateClaim->close();

                throw new Exception(
                    "Unable to update the claim. Please try again."
                );
            }

            $updateClaim->close();

            // 4. Update the found item report
            $updateReport = $conn->prepare(
                "UPDATE item_report
                 SET Status = 'Returned'
                 WHERE ReportID = ?
                 AND Status = 'Claimed'"
            );

            $updateReport->bind_param("i", $reportID);
            $updateReport->execute();

            if ($updateReport->affected_rows !== 1) {
                $updateReport->close();

                throw new Exception(
                    "Unable to update the found item report."
                );
            }

            $updateReport->close();

            // 5. Notify the claimant
            $notificationMessage =
                "Your claim #" . $claimID .
                " has been marked as Returned. " .
                "The found item has been handed back successfully.";

            $notification = $conn->prepare(
                "INSERT INTO notification
                 (UserID, ReportID, NotificationMessage, IsRead, DateCreated)
                 VALUES (?, ?, ?, 0, NOW())"
            );

            $notification->bind_param(
                "iis",
                $claimantID,
                $reportID,
                $notificationMessage
            );

            $notification->execute();
            $notification->close();

            // 6. Save all changes
            $conn->commit();

            header(
                "Location: review-claim.php?claim_id=" .
                $claimID . "&returned=success"
            );
            exit();

        } catch (Exception $e) {

            $conn->rollback();

            $decisionMessage = $e->getMessage();
        }
    }
}

// ==========================================
// 5. RETRIEVE CLAIM DETAILS
// ==========================================

$sql = "
    SELECT
        c.ClaimID,
        c.ClaimDate,
        c.Description AS ClaimDescription,
        c.Status,
        c.ReturnedDate,
        c.ReturnedBy,

        u.UserID,
        u.Name AS ClaimantName,
        u.Email AS ClaimantEmail,
        u.StudentID,

        r.ReportID,
        r.Location,
        r.DateOccurred,
        r.Comments AS ReportComments,

        p.ItemName,
        p.Colour,
        p.Brand,
        p.Size,
        p.OtherComments,

        (
            SELECT i.ImageLink
            FROM item_image i
            WHERE i.ItemProfileID = p.ItemProfileID
            ORDER BY i.DateUpload DESC
            LIMIT 1
        ) AS ItemImage

    FROM claim c

    INNER JOIN user u
        ON c.UserID = u.UserID

    INNER JOIN item_report r
        ON c.ReportID = r.ReportID

    INNER JOIN item_profile p
        ON r.ItemProfileID = p.ItemProfileID

    WHERE c.ClaimID = ?

    LIMIT 1
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Unable to prepare claim details query.");
}

$stmt->bind_param("i", $claimID);
$stmt->execute();

$result = $stmt->get_result();
$claim = $result->fetch_assoc();

$stmt->close();
$conn->close();

// Check whether claim exists
if (!$claim) {
    die("Claim record not found.");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Review Claim | UBfounD</title>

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

            <h4>Review Claim</h4>

            <p>
                Welcome,
                <?php echo e($adminName); ?>!
            </p>

        </div>

        <span class="admin-label">
            Administrator
        </span>

    </div>


    <div class="container-fluid mt-4">

        <!-- BACK BUTTON -->

        <a href="manage-claims.php"
           class="btn btn-secondary mb-3">

            Back to Manage Claims

        </a>


        <!-- CLAIM INFORMATION -->

        <div class="card shadow-sm mb-4">

            <div class="card-body">

                <h5 class="mb-3">
                    Claim Information
                </h5>

                <div class="row g-3">

                    <div class="col-md-6">

                        <strong>Claim ID:</strong>

                        <p><?php echo e($claim["ClaimID"]); ?></p>

                    </div>

                    <div class="col-md-6">

                        <strong>Claim Date:</strong>

                        <p><?php echo e($claim["ClaimDate"]); ?></p>

                    </div>

                    <div class="col-md-6">

                        <strong>Current Status:</strong>

                        <p>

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

                            <?php elseif ($claim["Status"] === "Returned"): ?>

                                <span class="badge bg-success">
                                    Returned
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

                        </p>

                    </div>

                    <?php if ($claim["Status"] === "Returned"): ?>

                        <div class="col-md-6">
                            <strong>Returned Date:</strong>
                            <p><?php echo e($claim["ReturnedDate"]); ?></p>
                        </div>

                        <div class="col-md-6">
                            <strong>Returned By (Administrator ID):</strong>
                            <p><?php echo e($claim["ReturnedBy"]); ?></p>
                        </div>

                    <?php endif; ?>


                        </p>   
                    </div>

                    <div class="col-12">

                        <strong>Claimant's Description:</strong>

                        <p>
                            <?php
                            echo nl2br(e($claim["ClaimDescription"]));
                            ?>
                        </p>

                    </div>

                </div>

            </div>

        </div>


        <!-- CLAIMANT INFORMATION -->

        <div class="card shadow-sm mb-4">

            <div class="card-body">

                <h5 class="mb-3">
                    Claimant Information
                </h5>

                <div class="row g-3">

                    <div class="col-md-6">

                        <strong>Name:</strong>

                        <p><?php echo e($claim["ClaimantName"]); ?></p>

                    </div>

                    <div class="col-md-6">

                        <strong>Student ID:</strong>

                        <p><?php echo e($claim["StudentID"]); ?></p>

                    </div>

                    <div class="col-md-6">

                        <strong>Email:</strong>

                        <p><?php echo e($claim["ClaimantEmail"]); ?></p>

                    </div>

                    <div class="col-md-6">

                        <strong>User ID:</strong>

                        <p><?php echo e($claim["UserID"]); ?></p>

                    </div>

                </div>

            </div>

        </div>


        <!-- FOUND ITEM INFORMATION -->

        <div class="card shadow-sm mb-4">

            <div class="card-body">

                <h5 class="mb-3">
                    Found Item Information
                </h5>

                <?php if (!empty($claim["ItemImage"])): ?>

                    <div class="mb-3">

                     <a
                      href="../<?php echo e($claim["ItemImage"]); ?>"
                      target="_blank"
                      rel="noopener noreferrer"
                      title="Click to view original image"
                       >

                        <img
                            src="../<?php echo e($claim["ItemImage"]); ?>"
                            alt="Found item photograph"
                            class="img-fluid rounded"
                            style="max-width: 350px; 
                            max-height: 300px; 
                            object-fit: contain;
                            cursor: zoom-in;
                            boder: 1px solid #ddd;"
                        >

                    </a>

                        <p class="text-muted mt-2">
                         <small>
                            <i class="bi bi-zoom-in"></i>
                            Click the image to view its original resolution.
                            </small>
                            </p>
                        </div>

                <?php else: ?>

                    <p class="text-muted">
                        No photograph available for this item.
                    </p>

                <?php endif; ?>


                <div class="row g-3">

                    <div class="col-md-6">

                        <strong>Item Name:</strong>

                        <p><?php echo e($claim["ItemName"]); ?></p>

                    </div>

                    <div class="col-md-6">

                        <strong>Colour:</strong>

                        <p><?php echo e($claim["Colour"]); ?></p>

                    </div>

                    <div class="col-md-6">

                        <strong>Brand:</strong>

                        <p><?php echo e($claim["Brand"]); ?></p>

                    </div>

                    <div class="col-md-6">

                        <strong>Size:</strong>

                        <p><?php echo e($claim["Size"]); ?></p>

                    </div>

                    <div class="col-md-6">

                        <strong>Found Location:</strong>

                        <p><?php echo e($claim["Location"]); ?></p>

                    </div>

                    <div class="col-md-6">

                        <strong>Date Occurred:</strong>

                        <p><?php echo e($claim["DateOccurred"]); ?></p>

                    </div>

                    <div class="col-12">

                        <strong>Additional Item Information:</strong>

                        <p>
                            <?php
                            echo nl2br(e($claim["OtherComments"]));
                            ?>
                        </p>

                    </div>

                    <div class="col-12">

                        <strong>Found Report Comments:</strong>

                        <p>
                            <?php
                            echo nl2br(e($claim["ReportComments"]));
                            ?>
                        </p>

                    </div>
                    

                </div>


            </div>

        </div>

        <!-- ======================================
            ADMINISTRATOR VERIFICATION
        ====================================== -->

        <div class="card shadow-sm mb-4">

        <div class="card-body">

        <h5 class="mb-3">Administrator Verification</h5>

        <?php if (
            isset($_GET["decision"]) &&
            $_GET["decision"] === "success"
        ): ?>

            <div class="alert alert-success">
                Claim decision successfully recorded!
                The claimant has been notified.
            </div>

        <?php endif; ?>


        <?php if (
            isset($_GET["returned"]) &&
            $_GET["returned"] === "success"
        ): ?>

            <div class="alert alert-success">
                Item successfully marked as Returned!
                The found item report has been updated
                and the claimant has been notified.
            </div>

        <?php endif; ?>


        <?php if (!empty($decisionMessage)): ?>

            <div class="alert alert-danger">
                <?php echo e($decisionMessage); ?>
            </div>

        <?php endif; ?>

        <?php if (in_array(
            $claim["Status"],
            ["In process", "Pending"],
            true
        )): ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo e($_SESSION["csrf_token"]); ?>"
                >

                <div class="mb-3">

                    <label class="form-label">
                        Verification Comments
                    </label>

                    <textarea
                        name="verification_comments"
                        class="form-control"
                        rows="4"
                        placeholder="Explain why this claim is approved or declined..."
                        required
                    ></textarea>

                </div>

                <div class="mb-3">

                    <label class="form-label">
                        Administrator Decision
                    </label>

                    <select
                        name="decision"
                        class="form-select"
                        required
                    >

                        <option value="">
                            Select a decision
                        </option>

                        <option value="Approved">
                            Approve Claim
                        </option>

                        <option value="Declined">
                            Decline Claim
                        </option>

                    </select>

                </div>

                <button
                    type="submit"
                    name="submit_decision"
                    class="btn btn-primary"
                    onclick="return confirm('Are you sure you want to submit this claim decision?');"
                >
                    Submit Decision
                </button>

            </form>

        <?php else: ?>

             <?php if ($claim["Status"] === "Approved"): ?>

        <div class="alert alert-success">
            This claim has been approved.
            The item is waiting to be physically handed back.
        </div>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e($_SESSION["csrf_token"]); ?>"
            >

            <button
                type="submit"
                name="submit_return"
                class="btn btn-success"
                onclick="return confirm('Have you physically handed the item back to the claimant? Confirm only after the handover is complete.');"
            >
                Mark as Returned
            </button>

        </form>
         <!-- ======================================
            ADMINISTRATOR CLAIM DECISION
         ====================================== -->

            <?php elseif ($claim["Status"] === "Returned"): ?>
                      

                    <div class="alert alert-success">
                        <strong>Item Returned Successfully!</strong><br>
                        This item has already been handed back to the claimant.
                    </div>

                        <?php elseif (
                            $claim["Status"] === "Declined" ||
                            $claim["Status"] === "Rejected"
                        ): ?>

                        <div class="alert alert-danger">
                            This claim was declined. The item cannot be marked as returned through this claim.
                        </div>

                        <?php else: ?>

                            <div class="alert alert-info">
                                This claim has already been reviewed.
                                Current status:
                                <strong><?php echo e($claim["Status"]); ?></strong>
                            </div>

                    <?php endif; ?>


                    <?php endif; ?>

                     </div>

                </div>

            </div>

        </div>

    </body>
</html>
