<?php
include 'auth_check.php';
include 'db_connect.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = $_POST['name'];
    $phone = $_POST['phone'];

    $stmt = $conn->prepare("INSERT INTO members (name, phone) VALUES (?, ?)");
    $stmt->bind_param("ss", $name, $phone);
    $stmt->execute();
    $stmt->close();

    header("Location: members.php");
    exit();
}

$result = $conn->query("SELECT * FROM members WHERE is_active = 1 ORDER BY name ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Chama Ledger — Members</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  :root {
    --ink: #1A1A1A;
    --paper: #F4EFE3;
    --paper-raised: #FFFDF8;
    --forest: #0B3D2E;
    --gold: #D4A23D;
    --line: rgba(11, 61, 46, 0.12);
  }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { background: var(--paper); color: var(--ink); font-family: 'Inter', sans-serif; min-height: 100vh; -webkit-font-smoothing: antialiased; }
  .wrap { max-width: 720px; margin: 0 auto; padding: 28px 20px 60px; }
  header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 28px; }
  .brand-eyebrow { font-size: 11px; letter-spacing: 0.14em; text-transform: uppercase; color: var(--forest); opacity: 0.65; font-weight: 600; margin-bottom: 4px; }
  h1 { font-family: 'Fraunces', serif; font-size: 32px; font-weight: 600; color: var(--forest); line-height: 1.05; }
  .back-link { font-size: 13px; color: var(--forest); opacity: 0.6; text-decoration: none; border: 1px solid var(--line); padding: 7px 14px; border-radius: 100px; white-space: nowrap; margin-top: 6px; }
  .back-link:hover { opacity: 1; background: var(--paper-raised); }

  .section-label { font-family: 'Fraunces', serif; font-size: 19px; font-weight: 600; margin-bottom: 14px; display: flex; align-items: baseline; gap: 8px; }
  .section-label .count { font-family: 'Inter', sans-serif; font-size: 12px; font-weight: 600; opacity: 0.45; }

  .member-list { display: flex; flex-direction: column; gap: 8px; margin-bottom: 36px; }
  .member-row { background: var(--paper-raised); border: 1px solid var(--line); border-radius: 14px; padding: 14px 16px; display: flex; align-items: center; gap: 14px; }
  .avatar { flex-shrink: 0; width: 38px; height: 38px; border-radius: 50%; background: var(--forest); color: var(--paper); display: flex; align-items: center; justify-content: center; font-family: 'Fraunces', serif; font-weight: 600; font-size: 15px; }
  .member-info { flex: 1; min-width: 0; }
  .member-name { font-size: 15px; font-weight: 600; }
  .member-phone { font-size: 12.5px; opacity: 0.5; margin-top: 1px; }
  .member-date { font-size: 11.5px; opacity: 0.4; text-align: right; flex-shrink: 0; }

  .empty-state { text-align: center; padding: 30px 20px; opacity: 0.5; font-size: 14px; }

  /* ADD MEMBER FORM */
  .form-card { background: var(--paper-raised); border: 1px solid var(--line); border-radius: 18px; padding: 22px; }
  .form-card .section-label { margin-bottom: 16px; }
  label { display: block; font-size: 12.5px; font-weight: 600; opacity: 0.6; margin-bottom: 6px; margin-top: 14px; }
  label:first-of-type { margin-top: 0; }
  input { width: 100%; padding: 12px 14px; border-radius: 10px; border: 1.5px solid var(--line); background: var(--paper); font-family: 'Inter', sans-serif; font-size: 15px; color: var(--ink); }
  input:focus { outline: none; border-color: var(--forest); }
  button { width: 100%; margin-top: 20px; padding: 14px; background: var(--forest); color: var(--paper); border: none; border-radius: 10px; font-size: 15px; font-weight: 600; cursor: pointer; transition: transform 0.12s ease; }
  button:active { transform: scale(0.98); }
</style>
</head>
<body>

<div class="wrap">

  <header>
    <div>
      <div class="brand-eyebrow">Chama Ledger</div>
      <h1>Members</h1>
    </div>
    <a href="dashboard.php" class="back-link">&larr; Dashboard</a>
  </header>

  <div class="section-label">All members <span class="count"><?php echo $result->num_rows; ?></span></div>

  <?php if ($result->num_rows === 0) { ?>
    <div class="empty-state">No members yet. Add the first one below.</div>
  <?php } else { ?>
    <div class="member-list">
      <?php while ($row = $result->fetch_assoc()) {
          $initial = strtoupper(substr($row['name'], 0, 1));
      ?>
        <div class="member-row">
          <div class="avatar"><?php echo htmlspecialchars($initial); ?></div>
          <div class="member-info">
            <div class="member-name"><?php echo htmlspecialchars($row['name']); ?></div>
            <div class="member-phone"><?php echo htmlspecialchars($row['phone']); ?></div>
          </div>
          <div class="member-date">Joined<br><?php echo date('M Y', strtotime($row['date_joined'])); ?></div>
        </div>
      <?php } ?>
    </div>
  <?php } ?>

  <div class="form-card">
    <div class="section-label">Add a member</div>
    <form method="POST" action="members.php">
      <label>Full name</label>
      <input type="text" name="name" placeholder="e.g. Wanjiru Kamau" required>

      <label>Phone number</label>
      <input type="text" name="phone" placeholder="e.g. 0712345678" required>

      <button type="submit">Add member</button>
    </form>
  </div>

</div>

</body>
</html>