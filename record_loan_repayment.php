<?php
include 'auth_check.php';
include 'db_connect.php';

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $loan_id = $_POST['loan_id'];
    $amount_paid = $_POST['amount_paid'];
    $date_paid = $_POST['date_paid'];
    $notes = $_POST['notes'];

    // STEP 1: Record the repayment
    $stmt = $conn->prepare("INSERT INTO loan_repayments (loan_id, amount_paid, date_paid, notes) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("idss", $loan_id, $amount_paid, $date_paid, $notes);
    $stmt->execute();
    $stmt->close();

    // STEP 2: Check if this loan is now fully paid
    // Get the loan's total_payable
    $loan_stmt = $conn->prepare("SELECT total_payable FROM loans WHERE id = ?");
    $loan_stmt->bind_param("i", $loan_id);
    $loan_stmt->execute();
    $loan = $loan_stmt->get_result()->fetch_assoc();
    $loan_stmt->close();

    // Sum up ALL repayments made so far against this loan
    $sum_stmt = $conn->prepare("SELECT SUM(amount_paid) AS total_paid FROM loan_repayments WHERE loan_id = ?");
    $sum_stmt->bind_param("i", $loan_id);
    $sum_stmt->execute();
    $sum_result = $sum_stmt->get_result()->fetch_assoc();
    $sum_stmt->close();

    $total_paid_so_far = $sum_result['total_paid'] ?? 0;

    // STEP 3: If fully paid (or overpaid), update the loan's status
    if ($total_paid_so_far >= $loan['total_payable']) {
        $update_stmt = $conn->prepare("UPDATE loans SET status = 'paid' WHERE id = ?");
        $update_stmt->bind_param("i", $loan_id);
        $update_stmt->execute();
        $update_stmt->close();
        $message = "Repayment recorded. This loan is now fully paid off.";
    } else {
        $remaining = $loan['total_payable'] - $total_paid_so_far;
        $message = "Repayment recorded. KES " . number_format($remaining, 2) . " remaining.";
    }
    $message_type = "success";
}

// Get all ACTIVE loans only (no point logging repayments against paid-off loans)
$loans_result = $conn->query("
    SELECT loans.id, loans.total_payable, members.name
    FROM loans
    JOIN members ON loans.member_id = members.id
    WHERE loans.status = 'active'
    ORDER BY loans.date_issued DESC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Chama Ledger — Record Loan Repayment</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  :root {
    --ink: #1A1A1A; --paper: #F4EFE3; --paper-raised: #FFFDF8;
    --forest: #0B3D2E; --paid: #2E7D5B; --paid-bg: #E3F0E8;
    --unpaid: #C0392B; --unpaid-bg: #FBEAE7; --line: rgba(11, 61, 46, 0.12);
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { background: var(--paper); color: var(--ink); font-family: 'Inter', sans-serif; min-height: 100vh; -webkit-font-smoothing: antialiased; }
  .wrap { max-width: 560px; margin: 0 auto; padding: 28px 20px 60px; }
  header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; }
  .brand-eyebrow { font-size: 11px; letter-spacing: 0.14em; text-transform: uppercase; color: var(--forest); opacity: 0.65; font-weight: 600; margin-bottom: 4px; }
  h1 { font-family: 'Fraunces', serif; font-size: 26px; font-weight: 600; color: var(--forest); line-height: 1.05; }
  .back-link { font-size: 13px; color: var(--forest); opacity: 0.6; text-decoration: none; border: 1px solid var(--line); padding: 7px 14px; border-radius: 100px; white-space: nowrap; margin-top: 6px; }
  .back-link:hover { opacity: 1; background: var(--paper-raised); }
  .banner { padding: 13px 16px; border-radius: 12px; font-size: 14px; font-weight: 600; margin-bottom: 20px; }
  .banner.success { background: var(--paid-bg); color: var(--paid); }
  .banner.error { background: var(--unpaid-bg); color: var(--unpaid); }
  .form-card { background: var(--paper-raised); border: 1px solid var(--line); border-radius: 18px; padding: 24px; }
  label { display: block; font-size: 12.5px; font-weight: 600; opacity: 0.6; margin-bottom: 6px; margin-top: 16px; }
  label:first-of-type { margin-top: 0; }
  input, select { width: 100%; padding: 12px 14px; border-radius: 10px; border: 1.5px solid var(--line); background: var(--paper); font-family: 'Inter', sans-serif; font-size: 15px; color: var(--ink); appearance: none; }
  select { background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%230B3D2E' stroke-width='1.6' fill='none' stroke-linecap='round'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 14px center; }
  input:focus, select:focus { outline: none; border-color: var(--forest); }
  button { width: 100%; margin-top: 22px; padding: 14px; background: var(--forest); color: var(--paper); border: none; border-radius: 10px; font-size: 15px; font-weight: 600; cursor: pointer; }
  button:active { transform: scale(0.98); }
  .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
  .empty-state { text-align: center; padding: 30px 20px; opacity: 0.5; font-size: 14px; }
</style>
</head>
<body>

<div class="wrap">
  <header>
    <div>
      <div class="brand-eyebrow">Chama Ledger</div>
      <h1>Record Loan Repayment</h1>
    </div>
    <a href="dashboard.php" class="back-link">&larr; Dashboard</a>
  </header>

  <?php if ($message) { ?>
    <div class="banner <?php echo $message_type; ?>"><?php echo htmlspecialchars($message); ?></div>
  <?php } ?>

  <?php if ($loans_result->num_rows === 0) { ?>
    <div class="empty-state">No active loans right now. Issue a loan first.</div>
  <?php } else { ?>
    <div class="form-card">
      <form method="POST" action="record_loan_repayment.php">

        <label>Loan</label>
        <select name="loan_id" required>
          <option value="">Select loan</option>
          <?php while ($row = $loans_result->fetch_assoc()) { ?>
            <option value="<?php echo $row['id']; ?>">
                <?php echo htmlspecialchars($row['name']); ?> — KES <?php echo number_format($row['total_payable'], 0); ?> total
            </option>
          <?php } ?>
        </select>

        <div class="row-2">
          <div>
            <label>Amount paid (KES)</label>
            <input type="number" step="0.01" name="amount_paid" placeholder="0" required>
          </div>
          <div>
            <label>Date paid</label>
            <input type="date" name="date_paid" required>
          </div>
        </div>

        <label>Notes (optional)</label>
        <input type="text" name="notes" placeholder="e.g. Paid via M-Pesa">

        <button type="submit">Record repayment</button>
      </form>
    </div>
  <?php } ?>
</div>

</body>
</html>