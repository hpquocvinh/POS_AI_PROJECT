-- Additive permission flag; do not alter the existing users.role enum.
ALTER TABLE users ADD COLUMN is_shift_lead TINYINT(1) NOT NULL DEFAULT 0 AFTER role;
