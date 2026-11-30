<?php

//====================//
//PUSH NOTIFICATIONS //
//==================//

//Helps to diplay notification whether found the matches, item report loss / found
function createNotification($conn, $userID, $reportID, $message)
{
    $sql = "
        INSERT INTO notification
        (
            UserID,
            ReportID,
            NotificationMessage,
            IsRead,
            DateCreated
        )
        VALUES (?, ?, ?, 0, NOW())
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param("iis", $userID, $reportID, $message);

    $success = $stmt->execute();

    $stmt->close();

    return $success;
}


?>