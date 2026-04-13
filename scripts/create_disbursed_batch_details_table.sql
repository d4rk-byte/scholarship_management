-- Disbursed batch details table migration
-- Safe to run multiple times.

CREATE TABLE IF NOT EXISTS disbursed_batch_details (
    id INT(11) NOT NULL AUTO_INCREMENT,
    billing_batch_id INT(11) NOT NULL,
    date_on_ada_details DATE DEFAULT NULL,
    ada_no VARCHAR(100) NOT NULL DEFAULT '',
    admin_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    or_number VARCHAR(100) NOT NULL DEFAULT '',
    or_date DATE DEFAULT NULL,
    status_students_disbursed INT(11) NOT NULL DEFAULT 0,
    remarks VARCHAR(255) NOT NULL DEFAULT '',
    deadline_of_liquidation DATE DEFAULT NULL,
    created_by INT(11) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_billing_batch (billing_batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Optional performance index for date filters in report pages.
-- Add manually only if it does not already exist:
-- CREATE INDEX idx_ada_date ON disbursed_batch_details (date_on_ada_details);
