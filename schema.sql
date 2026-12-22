-- Noesis Ventures Database Schema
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


-- =====================================================================
-- VERSION 2 ADDITIONS (public content, deal pipeline, newsletter opt-in,
-- analytics). Safe to run again: uses IF NOT EXISTS (MariaDB/XAMPP).
-- =====================================================================

-- Public portfolio shown on portfolio.html, the map and in search
CREATE TABLE IF NOT EXISTS Portfolio_Company (
    portfolio_id      INT AUTO_INCREMENT PRIMARY KEY,
    slug              VARCHAR(100) NOT NULL,
    name              VARCHAR(255) NOT NULL,
    logo              VARCHAR(255),
    short_description VARCHAR(255),
    description       TEXT,
    website           VARCHAR(255),
    sector_id         INT NULL,
    stage_id          INT NULL,
    hq_city           VARCHAR(100),
    hq_country        VARCHAR(100),
    latitude          DECIMAL(9,6) NULL,
    longitude         DECIMAL(9,6) NULL,
    year_founded      INT NULL,
    year_invested     INT NULL,
    sort_order        INT NOT NULL DEFAULT 0,
    is_published      TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_portfolio_slug (slug),
    FOREIGN KEY (sector_id) REFERENCES Sector(sector_id) ON DELETE SET NULL,
    FOREIGN KEY (stage_id)  REFERENCES Stage(stage_id)   ON DELETE SET NULL
);

-- Team shown on team.html and the home page
CREATE TABLE IF NOT EXISTS Team_Member (
    member_id     INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(150) NOT NULL,
    role          VARCHAR(150) NOT NULL,
    bio           TEXT,
    photo         VARCHAR(255),
    linkedin_url  VARCHAR(255),
    sort_order    INT NOT NULL DEFAULT 0,
    is_published  TINYINT(1) NOT NULL DEFAULT 1
);

-- News / insights. external_url set = links out; body set = own article page
CREATE TABLE IF NOT EXISTS Article (
    article_id    INT AUTO_INCREMENT PRIMARY KEY,
    slug          VARCHAR(150) NOT NULL,
    title         VARCHAR(255) NOT NULL,
    summary       VARCHAR(500),
    body          MEDIUMTEXT,
    image         VARCHAR(255),
    external_url  VARCHAR(255),
    tags          VARCHAR(255),
    published_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    is_published  TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_article_slug (slug)
);

-- Deal pipeline on pitch submissions
ALTER TABLE Submission
    ADD COLUMN IF NOT EXISTS status ENUM('new','reviewing','meeting','passed','invested') NOT NULL DEFAULT 'new',
    ADD COLUMN IF NOT EXISTS notes TEXT NULL,
    ADD COLUMN IF NOT EXISTS status_updated_at DATETIME NULL;

-- Newsletter double opt-in and unsubscribe
ALTER TABLE Newsletter_Subscriber
    ADD COLUMN IF NOT EXISTS is_confirmed    TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS token           CHAR(40) NULL,
    ADD COLUMN IF NOT EXISTS confirmed_at    DATETIME NULL,
    ADD COLUMN IF NOT EXISTS unsubscribed_at DATETIME NULL;
-- Subscribers who joined before double opt-in count as confirmed
UPDATE Newsletter_Subscriber SET is_confirmed = 1, confirmed_at = subscribed_at WHERE token IS NULL AND is_confirmed = 0;

-- Privacy-friendly page-view analytics (no IP addresses, no cookies)
CREATE TABLE IF NOT EXISTS Page_View (
    view_id        BIGINT AUTO_INCREMENT PRIMARY KEY,
    path           VARCHAR(255) NOT NULL,
    referrer_host  VARCHAR(255),
    lang           CHAR(2),
    viewed_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_pv_path (path),
    INDEX idx_pv_time (viewed_at)
);

-- Open roles shown on careers.html
CREATE TABLE IF NOT EXISTS Job_Opening (
    job_id           INT AUTO_INCREMENT PRIMARY KEY,
    slug             VARCHAR(120) NOT NULL,
    title            VARCHAR(150) NOT NULL,
    category         VARCHAR(30)  NOT NULL,
    employment_type  VARCHAR(50)  NOT NULL,
    location         VARCHAR(100) NOT NULL,
    description      TEXT,
    sort_order       INT NOT NULL DEFAULT 0,
    is_open          TINYINT(1) NOT NULL DEFAULT 1,
    posted_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_job_slug (slug)
);

-- Job applications sent from the careers page (job_id is empty for a general application)
CREATE TABLE IF NOT EXISTS Job_Application (
    application_id    INT AUTO_INCREMENT PRIMARY KEY,
    job_id            INT NULL,
    role_title        VARCHAR(150) NOT NULL,
    first_name        VARCHAR(100) NOT NULL,
    last_name         VARCHAR(100) NOT NULL,
    email             VARCHAR(255) NOT NULL,
    phone             VARCHAR(50) NULL,
    profile_url       VARCHAR(255) NULL,
    cover_note        TEXT NULL,
    status            ENUM('new','reviewing','interview','offer','rejected') NOT NULL DEFAULT 'new',
    notes             TEXT NULL,
    status_updated_at DATETIME NULL,
    submitted_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ja_status (status),
    INDEX idx_ja_submitted (submitted_at),
    FOREIGN KEY (job_id) REFERENCES Job_Opening(job_id) ON DELETE SET NULL
);
