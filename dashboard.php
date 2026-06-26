<?php
include 'auth_check.php';
include 'db_connect.php';

// STEP 1: Get all rounds for the tab selector
$rounds_result = $conn->query("SELECT id, label, expected_amount FROM contribution_rounds ORDER BY due_date DESC");
$rounds = [];
while ($row = $rounds_result->fetch_assoc()) {
    $rounds[] = $row;
}

$selected_round_id = isset($_GET['round_id']) ? $_GET['round_id'] : ($rounds[0]['id'] ?? null);

$expected_amount = 0;
$round_label = "";
foreach ($rounds as $r) {
    if ($r['id'] == $selected_round_id) {
        $expected_amount = $r['expected_amount'];
        $round_label = $r['label'];
    }
}

// STEP 2: LEFT JOIN to catch members who haven't paid at all
$stmt = $conn->prepare("
    SELECT members.name, members.phone, contributions.amount_paid
    FROM members
    LEFT JOIN contributions
        ON members.id = contributions.member_id
        AND contributions.round_id = ?
    WHERE members.is_active = 1
    ORDER BY members.name ASC
");
$stmt->bind_param("i", $selected_round_id);
$stmt->execute();
$result = $stmt->get_result();

$total_collected = 0;
$total_expected = 0;
$rows = [];

while ($row = $result->fetch_assoc()) {
    $paid = $row['amount_paid'] ?? 0;
    $total_collected += $paid;
    $total_expected += $expected_amount;
    $row['balance'] = $expected_amount - $paid;
    $rows[] = $row;
}

$collection_rate = $total_expected > 0 ? round(($total_collected / $total_expected) * 100) : 0;

// STEP 3: Get all active loans with how much has been repaid so far
$loans_result = $conn->query("
    SELECT
        loans.id,
        loans.total_payable,
        loans.due_date,
        members.name,
        COALESCE(SUM(loan_repayments.amount_paid), 0) AS total_repaid
    FROM loans
    JOIN members ON loans.member_id = members.id
    LEFT JOIN loan_repayments ON loan_repayments.loan_id = loans.id
    WHERE loans.status = 'active'
    GROUP BY loans.id, loans.total_payable, loans.due_date, members.name
    ORDER BY loans.due_date ASC
");
$active_loans = [];
$today = date('Y-m-d');
while ($row = $loans_result->fetch_assoc()) {
    $row['balance'] = $row['total_payable'] - $row['total_repaid'];
    $row['is_overdue'] = ($row['due_date'] < $today);
    $active_loans[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Chama Ledger — Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  :root {
    --ink: #1A1A1A;
    --paper: #F4EFE3;
    --paper-raised: #FFFDF8;
    --forest: #0B3D2E;
    --gold: #D4A23D;
    --paid: #2E7D5B;
    --paid-bg: #E3F0E8;
    --unpaid: #C0392B;
    --unpaid-bg: #FBEAE7;
    --partial-bg: #FBF1DD;
    --line: rgba(11, 61, 46, 0.12);
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    background: var(--paper);
    color: var(--ink);
    font-family: 'Inter', sans-serif;
    min-height: 100vh;
    -webkit-font-smoothing: antialiased;
  }
  .wrap { max-width: 720px; margin: 0 auto; padding: 28px 20px 60px; }
  header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 28px; }
  .brand-eyebrow { font-size: 11px; letter-spacing: 0.14em; text-transform: uppercase; color: var(--forest); opacity: 0.65; font-weight: 600; margin-bottom: 4px; }
  h1 { font-family: 'Fraunces', serif; font-size: 32px; font-weight: 600; color: var(--forest); line-height: 1.05; }
  .logout-link { font-size: 13px; color: var(--forest); opacity: 0.6; text-decoration: none; border: 1px solid var(--line); padding: 7px 14px; border-radius: 100px; white-space: nowrap; margin-top: 6px; transition: opacity 0.15s ease, background 0.15s ease; }
  .logout-link:hover { opacity: 1; background: var(--paper-raised); }
  .round-tabs { display: flex; gap: 8px; overflow-x: auto; padding-bottom: 4px; margin-bottom: 24px; scrollbar-width: none; }
  .round-tabs::-webkit-scrollbar { display: none; }
  .round-tab { flex-shrink: 0; padding: 9px 18px; border-radius: 100px; font-size: 13.5px; font-weight: 600; border: 1.5px solid var(--line); background: var(--paper-raised); color: var(--ink); opacity: 0.55; cursor: pointer; text-decoration: none; display: inline-block; transition: all 0.15s ease; }
  .round-tab.active { background: var(--forest); border-color: var(--forest); color: var(--paper); opacity: 1; }
  .stats { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; margin-bottom: 32px; }
  .stat-card { background: var(--paper-raised); border: 1px solid var(--line); border-radius: 14px; padding: 16px 14px; }
  .stat-card .value { font-family: 'Fraunces', serif; font-size: 22px; font-weight: 600; color: var(--forest); line-height: 1.1; }
  .stat-card.rate .value { color: var(--gold); }
  .stat-card .label { font-size: 11px; color: var(--ink); opacity: 0.55; margin-top: 4px; font-weight: 500; }
  .progress-strip { height: 6px; background: var(--line); border-radius: 100px; overflow: hidden; margin: -20px 0 28px; }
  .progress-fill { height: 100%; background: linear-gradient(90deg, var(--gold), var(--forest)); border-radius: 100px; transition: width 0.4s ease; }
  .section-label { font-family: 'Fraunces', serif; font-size: 19px; font-weight: 600; color: var(--ink); margin-bottom: 14px; display: flex; align-items: baseline; gap: 8px; }
  .section-label .count { font-family: 'Inter', sans-serif; font-size: 12px; font-weight: 600; color: var(--ink); opacity: 0.45; }
  .member-list { display: flex; flex-direction: column; gap: 8px; margin-bottom: 32px; }
  .member-row { background: var(--paper-raised); border: 1px solid var(--line); border-radius: 14px; padding: 14px 16px; display: flex; align-items: center; gap: 14px; }
  .status-icon { flex-shrink: 0; width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
  .status-icon.paid { background: var(--paid-bg); }
  .status-icon.partial { background: var(--partial-bg); }
  .status-icon.unpaid { background: var(--unpaid-bg); }
  .member-info { flex: 1; min-width: 0; }
  .member-name { font-size: 15px; font-weight: 600; color: var(--ink); }
  .member-phone { font-size: 12.5px; color: var(--ink); opacity: 0.5; margin-top: 1px; }
  .member-amounts { text-align: right; flex-shrink: 0; }
  .amount-paid { font-size: 15px; font-weight: 700; color: var(--ink); }
  .amount-status { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; margin-top: 2px; }
  .amount-status.paid { color: var(--paid); }
  .amount-status.partial { color: var(--gold); }
  .amount-status.unpaid { color: var(--unpaid); }
  .nav-footer { display: flex; gap: 10px; }
  .nav-btn { flex: 1; text-align: center; padding: 14px; border-radius: 14px; font-size: 14px; font-weight: 600; text-decoration: none; transition: transform 0.12s ease; }
  .nav-btn:active { transform: scale(0.97); }
  .nav-btn.primary { background: var(--forest); color: var(--paper); }
  .nav-btn.secondary { background: transparent; border: 1.5px solid var(--line); color: var(--forest); }
  .empty-state { text-align: center; padding: 40px 20px; color: var(--ink); opacity: 0.5; font-size: 14px; }
  .loan-list { display: flex; flex-direction: column; gap: 8px; margin-bottom: 32px; }
  .loan-row { background: var(--paper-raised); border: 1px solid var(--line); border-radius: 14px; padding: 14px 16px; display: flex; align-items: center; gap: 14px; }
  .loan-row.overdue { border-color: rgba(192, 57, 43, 0.35); }
  .loan-info { flex: 1; min-width: 0; }
  .loan-name { font-size: 15px; font-weight: 600; color: var(--ink); }
  .loan-due { font-size: 12.5px; color: var(--ink); opacity: 0.5; margin-top: 1px; }
  .loan-due.overdue-text { color: var(--unpaid); opacity: 1; font-weight: 600; }
  .loan-amounts { text-align: right; flex-shrink: 0; }
  .loan-balance { font-size: 15px; font-weight: 700; color: var(--ink); }
  .loan-balance-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: var(--gold); margin-top: 2px; }
  @media (max-width: 420px) {
    h1 { font-size: 26px; }
    .stat-card .value { font-size: 18px; }
  }
</style>
</head>
<body>

<div class="wrap">

  <header>
    <div>
      <div class="brand-eyebrow">Chama Ledger</div>
      <h1>Dashboard</h1>
    </div>
    <a href="logout.php" class="logout-link">Log out</a>
  </header>

  <?php if (count($rounds) === 0) { ?>

    <div class="empty-state">No contribution rounds yet. Create one to get started.</div>

  <?php } else { ?>

    <div class="round-tabs">
      <?php foreach ($rounds as $r) { ?>
        <a href="dashboard.php?round_id=<?php echo $r['id']; ?>"
           class="round-tab <?php echo ($r['id'] == $selected_round_id) ? 'active' : ''; ?>">
            <?php echo htmlspecialchars($r['label']); ?>
        </a>
      <?php } ?>
    </div>

    <div class="stats">
      <div class="stat-card">
        <div class="value"><?php echo number_format($total_collected, 0); ?></div>
        <div class="label">Collected (KES)</div>
      </div>
      <div class="stat-card">
        <div class="value"><?php echo number_format($total_expected, 0); ?></div>
        <div class="label">Expected (KES)</div>
      </div>
      <div class="stat-card rate">
        <div class="value"><?php echo $collection_rate; ?>%</div>
        <div class="label">Collection rate</div>
      </div>
    </div>

    <div class="progress-strip">
      <div class="progress-fill" style="width: <?php echo min($collection_rate, 100); ?>%;"></div>
    </div>

    <div class="section-label">
        <?php echo htmlspecialchars($round_label); ?>
        <span class="count"><?php echo count($rows); ?> members</span>
    </div>

    <div class="member-list">
      <?php foreach ($rows as $row) {
          $paid = $row['amount_paid'] ?? 0;
          if ($row['amount_paid'] === null) {
              $status = 'unpaid';
          } elseif ($row['balance'] > 0) {
              $status = 'partial';
          } else {
              $status = 'paid';
          }
      ?>
        <div class="member-row">
          <div class="status-icon <?php echo $status; ?>">
            <?php if ($status === 'paid') { ?>
              <svg width="18" height="18" viewBox="0 0 18 18" fill="none">
                <path d="M3 9.5L6.5 13L15 4" stroke="#2E7D5B" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>
              </svg>
            <?php } elseif ($status === 'partial') { ?>
              <svg width="18" height="18" viewBox="0 0 18 18" fill="none">
                <circle cx="9" cy="5.5" r="1.3" fill="#D4A23D"/>
                <rect x="7.8" y="8" width="2.4" height="6" rx="1.2" fill="#D4A23D"/>
              </svg>
            <?php } else { ?>
              <svg width="18" height="18" viewBox="0 0 18 18" fill="none">
                <path d="M5 5L13 13M13 5L5 13" stroke="#C0392B" stroke-width="2.2" stroke-linecap="round"/>
              </svg>
            <?php } ?>
          </div>
          <div class="member-info">
            <div class="member-name"><?php echo htmlspecialchars($row['name']); ?></div>
            <div class="member-phone"><?php echo htmlspecialchars($row['phone']); ?></div>
          </div>
          <div class="member-amounts">
            <div class="amount-paid">KES <?php echo number_format($paid, 0); ?></div>
            <?php if ($status === 'unpaid') { ?>
              <div class="amount-status unpaid">Not paid</div>
            <?php } elseif ($status === 'partial') { ?>
              <div class="amount-status partial">KES <?php echo number_format($row['balance'], 0); ?> left</div>
            <?php } else { ?>
              <div class="amount-status paid">Paid</div>
            <?php } ?>
          </div>
        </div>
      <?php } ?>
    </div>

  <?php } ?>

  <div class="section-label">
    Active loans <span class="count"><?php echo count($active_loans); ?></span>
  </div>

  <?php if (count($active_loans) === 0) { ?>
    <div class="empty-state" style="margin-bottom: 24px;">No active loans right now.</div>
  <?php } else { ?>
    <div class="loan-list">
      <?php foreach ($active_loans as $loan) { ?>
        <div class="loan-row <?php echo $loan['is_overdue'] ? 'overdue' : ''; ?>">
          <div class="loan-info">
            <div class="loan-name"><?php echo htmlspecialchars($loan['name']); ?></div>
            <div class="loan-due <?php echo $loan['is_overdue'] ? 'overdue-text' : ''; ?>">
                Due <?php echo date('j M Y', strtotime($loan['due_date'])); ?>
                <?php echo $loan['is_overdue'] ? '— Overdue' : ''; ?>
            </div>
          </div>
          <div class="loan-amounts">
            <div class="loan-balance">KES <?php echo number_format($loan['balance'], 0); ?></div>
            <div class="loan-balance-label">Remaining</div>
          </div>
        </div>
      <?php } ?>
    </div>
  <?php } ?>

  <div class="nav-footer">
    <a href="members.php" class="nav-btn secondary">Members</a>
    <a href="record_contribution.php" class="nav-btn primary">Record contribution</a>
  </div>

  <div class="nav-footer" style="margin-top: 10px;">
    <a href="issue_loan.php" class="nav-btn secondary">Issue loan</a>
    <a href="record_loan_repayment.php" class="nav-btn secondary">Record loan repayment</a>
  </div>

</div>

</body>
</html>