<?php
include 'auth_check.php';
include 'db_connect.php';

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $member_id = $_POST['member_id'];
    $principal_amount = $_POST['principal_amount'];
    $interest_rate = $_POST['interest_rate'];
    $date_issued = $_POST['date_issued'];
    $due_date = $_POST['due_date'];

    // STEP 1: Check if this member already has an active loan
    $check_stmt = $conn->prepare("SELECT id FROM loans WHERE member_id = ? AND status = 'active'");
    $check_stmt->bind_param("i", $member_id);
    $check_stmt->execute();
    $existing_loan = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();

    if ($existing_loan) {
        $message = "This member already has an active loan. They must fully repay it before taking a new one.";
        $message_type = "error";
    } else {
        // STEP 2: Calculate total payable (flat interest, calculated once)
        $total_payable = $principal_amount + ($principal_amount * $interest_rate / 100);

        $stmt = $conn->prepare("INSERT INTO loans (member_id, principal_amount, interest_rate, total_payable, date_issued, due_date, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
        $stmt->bind_param("idddss", $member_id, $principal_amount, $interest_rate, $total_payable, $date_issued, $due_date);
        // "idddss" = int, double, double, double, string, string

        if ($stmt->execute()) {
            $message = "Loan issued successfully. Total payable: KES " . number_format($total_payable, 2);
            $message_type = "success";
        } else {
            $message = "Something went wrong. Please try again.";
            $message_type = "error";
        }
        $stmt->close();
    }
}

// Get members for the dropdown
$members_result = $conn->query("SELECT id, name FROM members WHERE is_active = 1 ORDER BY name ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Chama Ledger — Issue Loan</title>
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
  h1 { font-family: 'Fraunces', serif; font-size: 28px; font-weight: 600; color: var(--forest); line-height: 1.05; }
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
  .hint { font-size: 12px; opacity: 0.5; margin-top: 6px; }
</style>
</head>
<body>

<div class="wrap">
  <header>
    <div>
      <div class="brand-eyebrow">Chama Ledger</div>
      <h1>Issue a Loan</h1>
    </div>
    <a href="dashboard.php" class="back-link">&larr; Dashboard</a>
  </header>

  <?php if ($message) { ?>
    <div class="banner <?php echo $message_type; ?>"><?php echo htmlspecialchars($message); ?></div>
  <?php } ?>

  <div class="form-card">
    <form method="POST" action="issue_loan.php">

      <label>Borrower</label>
      <select name="member_id" required>
        <option value="">Select member</option>
        <?php while ($row = $members_result->fetch_assoc()) { ?>
          <option value="<?php echo $row['id']; ?>"><?php echo htmlspecialchars($row['name']); ?></option>
        <?php } ?>
      </select>

      <div class="row-2">
        <div>
          <label>Principal (KES)</label>
          <input type="number" step="0.01" name="principal_amount" placeholder="10000" required>
        </div>
        <div>
          <label>Interest rate (%)</label>
          <input type="number" step="0.01" name="interest_rate" placeholder="10" required>
        </div>
      </div>
      <div class="hint">Flat interest — calculated once on the principal, not on the reducing balance.</div>

      <div class="row-2">
        <div>
          <label>Date issued</label>
          <input type="date" name="date_issued" required>
        </div>
        <div>
          <label>Due date</label>
          <input type="date" name="due_date" required>
        </div>
      </div>

      <button type="submit">Issue loan</button>
    </form>
  </div>
</div>

</body>
</html>