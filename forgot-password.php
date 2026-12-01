
<?php
session_start();

// Connect to database
$conn = new mysqli(
    "localhost",
    "root",
    "1234",
    "lostandfound",
    4406
);

// Check database connection
if ($conn->connect_error) {
    die("Database connection failed.");
}

$message = "";

// Process the submitted email
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");

    if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";

    } else {

        // Check whether the email exists
        $sql = "SELECT UserID FROM USER WHERE Email = ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        if ($result->num_rows > 0) {

            $message = "Your account was found. Password reset functionality will be added next.";

        } else {

            $message = "If an account exists with that email, reset instructions will be provided.";
        }

        $stmt->close();
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Forgot Password - UBFounD</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >
</head>

<body class="bg-light">

<div class="container d-flex justify-content-center align-items-center min-vh-100">

    <div class="card shadow p-4" style="width: 100%; max-width: 450px;">

        <h3 class="text-center mb-3">Forgot Password?</h3>

        <p class="text-center text-muted">
            Enter your registered email address to reset your password.
        </p>

        <?php if ($message !== ""): ?>
            <div class="alert alert-info">
                <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <div class="mb-3">
                <label for="email" class="form-label">
                    Email Address
                </label>

                <input
                    type="email"
                    class="form-control"
                    id="email"
                    name="email"
                    placeholder="Enter your registered email"
                    required
                >
            </div>

            <button type="submit" class="btn btn-primary w-100">
                Submit
            </button>

        </form>

        <div class="text-center mt-3">
            <a href="login.html" class="text-decoration-none">
                Back to Login
            </a>
        </div>

    </div>

</div>

</body>
</html>
