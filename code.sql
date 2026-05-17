-- ============================================================
--  FILE: config/setup_database.sql
--  PURPOSE: Run this once to create all tables
--  HOW TO USE: Open phpMyAdmin → SQL tab → paste & run
-- ============================================================

-- Step 1: Create the database
CREATE DATABASE IF NOT EXISTS fitpulse_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fitpulse_db;

-- ---------------------------------------------------------------
-- Table 1: users — stores registered accounts
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100)        NOT NULL,
    email       VARCHAR(150)        UNIQUE NOT NULL,
    password    VARCHAR(255)        NOT NULL,   -- bcrypt hashed
    created_at  DATETIME            DEFAULT CURRENT_TIMESTAMP
);

-- ---------------------------------------------------------------
-- Table 2: profiles — stores fitness profile for each user
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS profiles (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT             NOT NULL,
    gender          ENUM('male','female','other') NOT NULL,
    age             INT             NOT NULL,
    weight_kg       DECIMAL(5,2)    NOT NULL,
    height_cm       DECIMAL(5,2)    NOT NULL,
    fitness_goal    ENUM('lose','maintain','gain','endurance') NOT NULL,
    activity_level  ENUM('sedentary','light','moderate','active','extra') NOT NULL,
    bmi             DECIMAL(5,2),
    bmr             INT,
    tdee            INT,
    target_calories INT,
    protein_goal    INT,
    water_goal_ml   INT,
    created_at      DATETIME        DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME        DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------
-- Table 3: water_logs — tracks daily water intake per user
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS water_logs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT             NOT NULL,
    glasses     INT             DEFAULT 0,
    log_date    DATE            NOT NULL,
    created_at  DATETIME        DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_date (user_id, log_date),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------
-- Table 4: workout_logs — tracks completed workout sessions
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS workout_logs (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT             NOT NULL,
    day_name    VARCHAR(20)     NOT NULL,   -- e.g. "MONDAY"
    workout_type VARCHAR(50),              -- e.g. "Chest & Triceps"
    notes       TEXT,
    completed   BOOLEAN         DEFAULT TRUE,
    log_date    DATE            NOT NULL,
    created_at  DATETIME        DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------
-- Table 5: meal_logs — tracks daily nutrition intake
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS meal_logs (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT             NOT NULL,
    meal_name       VARCHAR(50)     NOT NULL,   -- e.g. "Breakfast"
    food_items      TEXT,                       -- comma-separated food items
    protein_g       DECIMAL(6,2)    DEFAULT 0,
    calories        INT             DEFAULT 0,
    log_date        DATE            NOT NULL,
    created_at      DATETIME        DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------
-- Table 6: contact_messages — stores contact form submissions
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS contact_messages (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(100)    NOT NULL,
    email       VARCHAR(150)    NOT NULL,
    subject     VARCHAR(200),
    message     TEXT            NOT NULL,
    created_at  DATETIME        DEFAULT CURRENT_TIMESTAMP
);

-- ---------------------------------------------------------------
-- Sample data (optional — for testing)
-- ---------------------------------------------------------------
INSERT IGNORE INTO users (name, email, password) VALUES
('Test User', 'test@fitpulse.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');
-- password above = "password" (bcrypt hashed)