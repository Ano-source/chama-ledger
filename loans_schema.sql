-- Add-on to schema.sql: Loan tracking (flat interest)
USE chama_ledger;

CREATE TABLE loans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    member_id INT NOT NULL,
    principal_amount DECIMAL(10,2) NOT NULL,
    interest_rate DECIMAL(5,2) NOT NULL,         -- e.g. 10.00 means 10%
    total_payable DECIMAL(10,2) NOT NULL,        -- principal + interest, locked in at issue time
    date_issued DATE NOT NULL,
    due_date DATE NOT NULL,
    status ENUM('active', 'paid', 'defaulted') NOT NULL DEFAULT 'active',

    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
);

CREATE TABLE loan_repayments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loan_id INT NOT NULL,
    amount_paid DECIMAL(10,2) NOT NULL,
    date_paid DATE NOT NULL,
    notes VARCHAR(255),

    FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE CASCADE
);

CREATE INDEX idx_loans_member ON loans(member_id);
CREATE INDEX idx_loans_status ON loans(status);
CREATE INDEX idx_repayments_loan ON loan_repayments(loan_id);