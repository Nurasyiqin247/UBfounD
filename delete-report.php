<?php

// ==========================================
// 1. START SESSION AND CHECK LOGIN
// ==========================================

session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.html");
    exit();
}

$userID = (int)$_SESSION["user_id"];

// ==========================================
// 2. CHECK REQUEST METHOD
// ==========================================

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: my-reports.php");
    exit();
}

// ==========================================
// 3. CHECK CSRF TOKEN
// ==========================================

if (
    !isset($_POST["csrf_token"]) ||
    !isset($_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
) {
    die("Invalid request. Please refresh the page and try again.");
}

// ==========================================
// 4. GET REPORT ID
// ==========================================

$reportID = filter_input(
    INPUT_POST,
    "report_id",
    FILTER_VALIDATE_INT
);

if (!$reportID || $reportID <= 0) {
    die("Invalid report ID.");
}

// ==========================================
// 5. DATABASE CONNECTION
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
// 6. CHECK OWNERSHIP AND DELETE SAFELY
// ==========================================

try {

    $conn->begin_transaction();

    // Lock the report and verify ownership
    $check = $conn->prepare(
        "SELECT UserID, IsDeleted
         FROM item_report
         WHERE ReportID = ?
         FOR UPDATE"
    );

    $check->bind_param("i", $reportID);
    $check->execute();

    $report = $check->get_result()->fetch_assoc();
    $check->close();

    if (!$report) {
        throw new Exception("Report not found.");
    }

    if ((int)$report["UserID"] !== $userID) {
        throw new Exception("You are not allowed to delete this report.");
    }

    if ((int)$report["IsDeleted"] === 1) {
        throw new Exception("This report has already been deleted.");
    }

    // Check whether this report has any claims
    $claimCheck = $conn->prepare(
        "SELECT ClaimID
         FROM claim
         WHERE ReportID = ?
         LIMIT 1"
    );

    $claimCheck->bind_param("i", $reportID);
    $claimCheck->execute();

    $hasClaim = $claimCheck->get_result()->num_rows > 0;
    $claimCheck->close();

    if ($hasClaim) {
        throw new Exception(
            "This report cannot be deleted because it has an associated claim. Please contact the administrator if you believe this is a duplicate."
        );
    }

    // Soft-delete the report
    $update = $conn->prepare(
        "UPDATE item_report
         SET IsDeleted = 1
         WHERE ReportID = ? AND UserID = ?"
    );

    $update->bind_param("ii", $reportID, $userID);
    $update->execute();

    if ($update->affected_rows !== 1) {
        throw new Exception("Unable to delete this report.");
    }

    $update->close();

    $conn->commit();

    header("Location: my-reports.php?deleted=1");
    exit();

} catch (Exception $e) {

    $conn->rollback();

    $errorMessage = $e->getMessage();

    $conn->close();

    die(htmlspecialchars(
        $errorMessage,
        ENT_QUOTES,
        "UTF-8"
    ));
}

?>