CREATE DATABASE IF NOT EXISTS chama_ledger;
USE chama_ledger;

-- 1. Members tables
CREATE TABLE members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    date_joined DATE NOT NULL DEFAULT (CURRENT_DATE),
    is_active TINYINT(1) NOT NULL DEFAULT 1
);

-- 2. Contribution round table
CREATE TABLE contribution_rounds (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    expected_amount DECIMAL(10,2) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 3. Contributions table(the linking table)
CREATE TABLE contributions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    member_id INT NOT NULL,
    round_id INT NOT NULL,
    amount_paid DECIMAL(10,2) NOT NULL,
    date_paid  DATE NOT NULL,
    notes VARCHAR(255),

    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
    FOREIGN KEY (round_id) REFERENCES contribution_rounds(id) ON DELETE CASCADE,

    -- prevent logging the same member twice for the same round
    UNIQUE KEY unique_member_round (member_id, round_id)
);

--- Helpful indexes for dashboard queries (who's paid, totals, etc.)
CREATE INDEX idx_contributions_round ON contributions(round_id);
CREATE INDEX idx_contributions_member ON contributions(member_id);