CREATE TABLE IF NOT EXISTS bench_item (
    id INTEGER PRIMARY KEY,
    value TEXT NOT NULL
);
DELETE FROM bench_item;
INSERT INTO bench_item (id, value) VALUES (1, 'one row');
