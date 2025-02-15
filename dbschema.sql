CREATE DATABASE IF NOT EXISTS poll;
USE poll;

--
-- 1) Users table
--
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL UNIQUE,     -- Unique user name
  password_hash VARCHAR(255) NULL,       -- Argon2 hash
  salt VARCHAR(64) NULL,                 -- random salt in hex
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

--
-- 2) Polls
--
CREATE TABLE polls (
  id INT AUTO_INCREMENT PRIMARY KEY,
  question VARCHAR(255) NOT NULL,
  max_votes INT NOT NULL DEFAULT 1,
  is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
  user_id INT NULL,                        -- poll's creator
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  closing_at DATETIME NULL,                -- poll closing time
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

--
-- 3) Poll options
--
CREATE TABLE poll_options (
  id INT AUTO_INCREMENT PRIMARY KEY,
  poll_id INT NOT NULL,
  option_text VARCHAR(255) NOT NULL,
  user_id INT NULL,        -- option's creator
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

--
-- 4) Poll responses (i.e. votes)
--
CREATE TABLE poll_responses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  poll_id INT NOT NULL,
  option_id INT NOT NULL,
  user_id INT NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE,
  FOREIGN KEY (option_id) REFERENCES poll_options(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);