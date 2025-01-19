-- Create the database (if not already created)
CREATE DATABASE IF NOT EXISTS poll;
USE poll;

-- Table to store polls
CREATE TABLE polls (
    id INT AUTO_INCREMENT PRIMARY KEY,
    question VARCHAR(255) NOT NULL,
    max_votes INT NOT NULL DEFAULT 1, -- if 1 => single choice, if >1 => multiple choice
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Table to store poll options
CREATE TABLE poll_options (
    id INT AUTO_INCREMENT PRIMARY KEY,
    poll_id INT NOT NULL,
    option_text VARCHAR(255) NOT NULL,
    created_by VARCHAR(255),
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE
);

-- Table to store poll responses
CREATE TABLE poll_responses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    poll_id INT NOT NULL,
    option_id INT NOT NULL,
    user_name VARCHAR(255) NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE,
    FOREIGN KEY (option_id) REFERENCES poll_options(id) ON DELETE CASCADE
);

-- OPTIONAL: In a single-choice scenario, you may want to prevent a user
-- from voting on more than one option. But if multi-choice is allowed,
-- you can skip strict constraints or create a partial unique index.
-- For single-choice:
-- ALTER TABLE poll_responses ADD UNIQUE KEY (poll_id, user_name);

