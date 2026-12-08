-- Runs once when the local postgres volume is first created.
-- Pest uses a separate database so tests never touch local data.
CREATE DATABASE evcs_test;
