-- Neosis Ventures Database Schema
-- Run against VC_database in phpMyAdmin or via mysql command line

USE VC_database;

-- Company core info
CREATE TABLE IF NOT EXISTS Company (
    company_id   INT AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(255) NOT NULL,
    website      VARCHAR(255)
);

-- Company headquarters details
CREATE TABLE IF NOT EXISTS Company_HQ (
    hq_id        INT AUTO_INCREMENT PRIMARY KEY,
    company_id   INT NOT NULL,
    hq_country   VARCHAR(100),
    hq_city      VARCHAR(100),
    year_founded INT,
    FOREIGN KEY (company_id) REFERENCES Company(company_id) ON DELETE CASCADE
);

-- Sector lookup table
CREATE TABLE IF NOT EXISTS Sector (
    sector_id    INT AUTO_INCREMENT PRIMARY KEY,
    sector_name  VARCHAR(100) NOT NULL,
    UNIQUE KEY uq_sector_name (sector_name)
);

-- Many-to-many: Company <-> Sector
CREATE TABLE IF NOT EXISTS Company_Sector (
    company_id   INT NOT NULL,
    sector_id    INT NOT NULL,
    PRIMARY KEY (company_id, sector_id),
    FOREIGN KEY (company_id) REFERENCES Company(company_id) ON DELETE CASCADE,
    FOREIGN KEY (sector_id)  REFERENCES Sector(sector_id)  ON DELETE CASCADE
);

-- Investment stage lookup table
CREATE TABLE IF NOT EXISTS Stage (
    stage_id     INT AUTO_INCREMENT PRIMARY KEY,
    stage_name   VARCHAR(100) NOT NULL,
    UNIQUE KEY uq_stage_name (stage_name)
);

-- Founder details; email is unique to prevent duplicates
CREATE TABLE IF NOT EXISTS Founder (
    founder_id   INT AUTO_INCREMENT PRIMARY KEY,
    first_name   VARCHAR(100) NOT NULL,
    last_name    VARCHAR(100) NOT NULL,
    email        VARCHAR(255) NOT NULL,
    role         VARCHAR(100),
    country      VARCHAR(100),
    city         VARCHAR(100),
    UNIQUE KEY uq_founder_email (email)
);

-- Many-to-many: Company <-> Founder (INSERT IGNORE requires UNIQUE key)
CREATE TABLE IF NOT EXISTS Company_Founder (
    company_id   INT NOT NULL,
    founder_id   INT NOT NULL,
    PRIMARY KEY (company_id, founder_id),
    FOREIGN KEY (company_id)  REFERENCES Company(company_id)  ON DELETE CASCADE,
    FOREIGN KEY (founder_id)  REFERENCES Founder(founder_id)  ON DELETE CASCADE
);

-- Main submission record linking everything together
CREATE TABLE IF NOT EXISTS Submission (
    submission_id             INT AUTO_INCREMENT PRIMARY KEY,
    company_id                INT NOT NULL,
    primary_contact_founder_id INT,
    stage_id                  INT,
    team_size                 INT,
    elevator_pitch            TEXT,
    submitted_at              TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (company_id)                 REFERENCES Company(company_id) ON DELETE CASCADE,
    FOREIGN KEY (primary_contact_founder_id) REFERENCES Founder(founder_id) ON DELETE SET NULL,
    FOREIGN KEY (stage_id)                   REFERENCES Stage(stage_id)     ON DELETE SET NULL
);

-- Newsletter subscribers; email is unique so INSERT IGNORE skips duplicates
CREATE TABLE IF NOT EXISTS Newsletter_Subscriber (
    subscriber_id  INT AUTO_INCREMENT PRIMARY KEY,
    first_name     VARCHAR(100) NOT NULL,
    last_name      VARCHAR(100) NOT NULL,
    email          VARCHAR(255) NOT NULL,
    company_name   VARCHAR(255),
    role           VARCHAR(100),
    subscribed_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_subscriber_email (email)
);
