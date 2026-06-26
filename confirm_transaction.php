<?php
include 'auth_check.php';
include 'db_connect.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $transaction_id = $_POST['transaction_id'];
    $action = $_POST['action'];

    if ($action === 'skip') {
        // Just mark it skipped - no money is recorded anywhere
        $stmt = $conn->prepare("UPDATE mpesa_transactions SET status = 'skipped' WHERE id = ?");
        $stmt->bind_param("i", $transaction_id);
        $stmt->execute();
        $stmt->close();

    } elseif ($action === 'confirm') {
        $member_id = $_POST['member_id'];
        $round_id = $_POST['round_id'];
        $amount = $_POST['amount'];
        $date_paid = $_POST['date_paid'];

        // Insert the actual contribution (same table record-contribution.php writes to)
        $insert = $conn->prepare("INSERT INTO contributions (member_id, round_id, amount_paid, date_paid, notes) VALUES (?, ?, ?, ?, 'Via M-Pesa reconciliation')");
        $insert->bind_param("iids", $member_id, $round_id, $amount, $date_paid);

        if ($insert->execute()) {
            $contribution_id = $conn->insert_id;

            // Link the mpesa_transactions row to the contribution we just created
            // and mark it confirmed, so it disappears from the pending review list
            $update = $conn->prepare("UPDATE mpesa_transactions SET status = 'confirmed', matched_member_id = ?, matched_contribution_id = ? WHERE id = ?");
            $update->bind_param("iii", $member_id, $contribution_id, $transaction_id);
            $update->execute();
            $update->close();
        }
        // If insert fails (e.g. duplicate member+round contribution already exists),
        // the row simply stays in "unmatched" so the treasurer can see and resolve it manually.
        $insert->close();
    }
}

header("Location: upload_statement.php");
exit();
?>