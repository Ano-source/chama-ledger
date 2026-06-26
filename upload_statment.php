<?php
include 'auth_check.php';
include 'db_connect.php';

$message = "";
$message_type = "";
$new_rows_count = 0;

// Pull phone -> member and a normalized name list once, used for every row
function get_members_lookup($conn) {
    $by_phone = [];
    $by_name = [];
    $result = $conn->query("SELECT id, name, phone FROM members WHERE is_active = 1");
    while ($row = $result->fetch_assoc()) {
        // Normalize phone: strip spaces/dashes so "0712 345 678" matches "0712345678"
        $clean_phone = preg_replace('/\D/', '', $row['phone']);
        $by_phone[$clean_phone] = $row;
        $by_name[strtoupper(trim($row['name']))] = $row;
    }
    return [$by_phone, $by_name];
}

// Try to pull a Kenyan phone number out of the M-Pesa "Details" text
function extract_phone($details) {
    if (preg_match('/0\d{9}/', $details, $matches)) {
        return $matches[0];
    }
    return null;
}

// Try to pull a name out of "Funds received from NAME HERE 07XXXXXXXX"
function extract_name($details) {
    if (preg_match('/from (.+?)\s+0\d{9}/', $details, $matches)) {
        return trim($matches[1]);
    }
    return null;
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_FILES['statement_csv'])) {

    $file = $_FILES['statement_csv']['tmp_name'];
    $handle = fopen($file, 'r');

    if ($handle === false) {
        $message = "Could not read the uploaded file.";
        $message_type = "error";
    } else {
        $header = fgetcsv($handle); // skip header row
        list($by_phone, $by_name) = get_members_lookup($conn);

        while (($line = fgetcsv($handle)) !== false) {
            // Expected columns: Receipt No., Completion Time, Details, Transaction Status, Paid In, Withdrawn, Balance
            $receipt_no = trim($line[0]);
            $completion_time = trim($line[1]);
            $details = trim($line[2]);
            $paid_in = trim($line[4]);

            // Skip rows with no incoming amount (charges, withdrawals, etc.)
            if ($paid_in === "" || (float)$paid_in <= 0) {
                continue;
            }

            // Skip if we've already seen this exact receipt number before
            $check = $conn->prepare("SELECT id FROM mpesa_transactions WHERE receipt_no = ?");
            $check->bind_param("s", $receipt_no);
            $check->execute();
            $exists = $check->get_result()->fetch_assoc();
            $check->close();
            if ($exists) {
                continue;
            }

            // Try to match: phone number first (most reliable), then exact name
            $extracted_phone = extract_phone($details);
            $extracted_name = extract_name($details);
            $matched_member_id = null;

            if ($extracted_phone && isset($by_phone[$extracted_phone])) {
                $matched_member_id = $by_phone[$extracted_phone]['id'];
            } elseif ($extracted_name && isset($by_name[strtoupper($extracted_name)])) {
                $matched_member_id = $by_name[strtoupper($extracted_name)]['id'];
            }
            // If neither matches, $matched_member_id stays null -> shows as "no match" for manual review

            $insert = $conn->prepare("INSERT INTO mpesa_transactions (receipt_no, transaction_time, raw_details, amount, matched_member_id, status) VALUES (?, ?, ?, ?, ?, 'unmatched')");
            $insert->bind_param("sssdi", $receipt_no, $completion_time, $details, $paid_in, $matched_member_id);
            $insert->execute();
            $insert->close();

            $new_rows_count++;
        }
        fclose($handle);

        $message = "$new_rows_count new transaction(s) imported. Review matches below.";
        $message_type = "success";
    }
}

// Pull all unmatched/pending transactions for review, along with member name if matched
$pending_result = $conn->query("
    SELECT mpesa_transactions.*, members.name AS matched_name
    FROM mpesa_transactions
    LEFT JOIN members ON mpesa_transactions.matched_member_id = members.id
    WHERE mpesa_transactions.status = 'unmatched'
    ORDER BY mpesa_transactions.transaction_time ASC
");

$members_result = $conn->query("SELECT id, name FROM members WHERE is_active = 1 ORDER BY name ASC");
$members_list = [];
while ($row = $members_result->fetch_assoc()) {
    $members_list[] = $row;
}

$rounds_result = $conn->query("SELECT id, label FROM contribution_rounds ORDER BY due_date DESC");
$rounds_list = [];
while ($row = $rounds_result->fetch_assoc()) {
    $rounds_list[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Chama Ledger — M-Pesa Reconciliation</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  :root {
    --ink: #1A1A1A; --paper: #F4EFE3; --paper-raised: #FFFDF8;
    --forest: #0B3D2E; --gold: #D4A23D; --paid: #2E7D5B; --paid-bg: #E3F0E8;
    --unpaid: #C0392B; --unpaid-bg: #FBEAE7; --partial-bg: #FBF1DD; --line: rgba(11, 61, 46, 0.12);
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { background: var(--paper); color: var(--ink); font-family: 'Inter', sans-serif; min-height: 100vh; -webkit-font-smoothing: antialiased; }
  .wrap { max-width: 720px; margin: 0 auto; padding: 28px 20px 60px; }
  header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 24px; }
  .brand-eyebrow { font-size: 11px; letter-spacing: 0.14em; text-transform: uppercase; color: var(--forest); opacity: 0.65; font-weight: 600; margin-bottom: 4px; }
  h1 { font-family: 'Fraunces', serif; font-size: 28px; font-weight: 600; color: var(--forest); line-height: 1.05; }
  .back-link { font-size: 13px; color: var(--forest); opacity: 0.6; text-decoration: none; border: 1px solid var(--line); padding: 7px 14px; border-radius: 100px; white-space: nowrap; margin-top: 6px; }
  .banner { padding: 13px 16px; border-radius: 12px; font-size: 14px; font-weight: 600; margin-bottom: 20px; }
  .banner.success { background: var(--paid-bg); color: var(--paid); }
  .banner.error { background: var(--unpaid-bg); color: var(--unpaid); }

  .upload-card { background: var(--paper-raised); border: 1.5px dashed var(--line); border-radius: 16px; padding: 22px; margin-bottom: 32px; text-align: center; }
  .upload-card input[type="file"] { margin: 14px 0; font-size: 13px; }
  .upload-card button { padding: 12px 24px; background: var(--forest); color: var(--paper); border: none; border-radius: 10px; font-size: 14px; font-weight: 600; cursor: pointer; }
  .upload-hint { font-size: 12.5px; opacity: 0.55; margin-top: 4px; }

  .section-label { font-family: 'Fraunces', serif; font-size: 19px; font-weight: 600; margin-bottom: 14px; display: flex; align-items: baseline; gap: 8px; }
  .section-label .count { font-family: 'Inter', sans-serif; font-size: 12px; font-weight: 600; opacity: 0.45; }

  .txn-card { background: var(--paper-raised); border: 1px solid var(--line); border-radius: 14px; padding: 16px; margin-bottom: 10px; }
  .txn-top { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 12px; }
  .txn-details { font-size: 13.5px; font-weight: 600; }
  .txn-meta { font-size: 12px; opacity: 0.5; margin-top: 2px; }
  .txn-amount { font-family: 'Fraunces', serif; font-size: 17px; font-weight: 600; color: var(--forest); white-space: nowrap; }

  .match-badge { display: inline-block; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.03em; padding: 3px 9px; border-radius: 100px; margin-bottom: 10px; }
  .match-badge.found { background: var(--paid-bg); color: var(--paid); }
  .match-badge.none { background: var(--unpaid-bg); color: var(--unpaid); }

  .txn-actions { display: flex; gap: 8px; flex-wrap: wrap; }
  select { flex: 1; min-width: 140px; padding: 10px 12px; border-radius: 8px; border: 1.5px solid var(--line); background: var(--paper); font-size: 13.5px; appearance: none; }
  .btn-small { padding: 10px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; border: none; cursor: pointer; white-space: nowrap; }
  .btn-confirm { background: var(--forest); color: var(--paper); }
  .btn-skip { background: transparent; border: 1.5px solid var(--line); color: var(--ink); opacity: 0.7; }

  .empty-state { text-align: center; padding: 30px 20px; opacity: 0.5; font-size: 14px; }
</style>
</head>
<body>

<div class="wrap">
  <header>
    <div>
      <div class="brand-eyebrow">Chama Ledger</div>
      <h1>M-Pesa Reconciliation</h1>
    </div>
    <a href="dashboard.php" class="back-link">&larr; Dashboard</a>
  </header>

  <?php if ($message) { ?>
    <div class="banner <?php echo $message_type; ?>"><?php echo htmlspecialchars($message); ?></div>
  <?php } ?>

  <div class="upload-card">
    <form method="POST" action="upload_statement.php" enctype="multipart/form-data">
      <div class="section-label" style="justify-content: center;">Upload statement</div>
      <input type="file" name="statement_csv" accept=".csv" required>
      <br>
      <button type="submit">Import transactions</button>
      <div class="upload-hint">CSV exported/converted from your M-Pesa statement.</div>
    </form>
  </div>

  <div class="section-label">
    Pending review <span class="count"><?php echo $pending_result->num_rows; ?></span>
  </div>

  <?php if ($pending_result->num_rows === 0) { ?>
    <div class="empty-state">No transactions waiting for review. Upload a statement above.</div>
  <?php } else { ?>

    <?php while ($txn = $pending_result->fetch_assoc()) { ?>
      <div class="txn-card">
        <?php if ($txn['matched_name']) { ?>
          <div class="match-badge found">Matched: <?php echo htmlspecialchars($txn['matched_name']); ?></div>
        <?php } else { ?>
          <div class="match-badge none">No automatic match</div>
        <?php } ?>

        <div class="txn-top">
          <div>
            <div class="txn-details"><?php echo htmlspecialchars($txn['raw_details']); ?></div>
            <div class="txn-meta">
                <?php echo date('j M Y, g:i A', strtotime($txn['transaction_time'])); ?>
                · Receipt <?php echo htmlspecialchars($txn['receipt_no']); ?>
            </div>
          </div>
          <div class="txn-amount">KES <?php echo number_format($txn['amount'], 0); ?></div>
        </div>

        <form method="POST" action="confirm_transaction.php">
          <input type="hidden" name="transaction_id" value="<?php echo $txn['id']; ?>">
          <input type="hidden" name="amount" value="<?php echo $txn['amount']; ?>">
          <input type="hidden" name="date_paid" value="<?php echo date('Y-m-d', strtotime($txn['transaction_time'])); ?>">

          <div class="txn-actions">
            <select name="member_id" required>
              <option value="">Assign to member...</option>
              <?php foreach ($members_list as $m) { ?>
                <option value="<?php echo $m['id']; ?>" <?php echo ($txn['matched_member_id'] == $m['id']) ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($m['name']); ?>
                </option>
              <?php } ?>
            </select>

            <select name="round_id" required>
              <option value="">Round...</option>
              <?php foreach ($rounds_list as $r) { ?>
                <option value="<?php echo $r['id']; ?>"><?php echo htmlspecialchars($r['label']); ?></option>
              <?php } ?>
            </select>
          </div>
          <div class="txn-actions" style="margin-top: 8px;">
            <button type="submit" name="action" value="confirm" class="btn-small btn-confirm" style="flex:1;">Confirm match</button>
            <button type="submit" name="action" value="skip" class="btn-small btn-skip">Not a contribution — skip</button>
          </div>
        </form>
      </div>
    <?php } ?>

  <?php } ?>

</div>

</body>
</html>