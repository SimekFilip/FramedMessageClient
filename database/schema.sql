-- Applied automatically when the server starts.
-- Amounts are TEXT to keep the exact decimal representation (SQLite has no exact decimal type).
CREATE TABLE IF NOT EXISTS transactions (
    id               INTEGER PRIMARY KEY,
    transaction_type TEXT NOT NULL,
    transaction_id   TEXT NOT NULL,
    amount           TEXT NOT NULL,
    currency         TEXT NOT NULL
);
