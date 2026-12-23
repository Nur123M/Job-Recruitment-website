-- ============================================================
-- AI-POWERED JOB RECRUITMENT & MATCHING PLATFORM
-- Database: job_matching_platform
-- Engine: InnoDB | Charset: utf8mb4
-- ============================================================

DROP DATABASE IF EXISTS job_matching_platform;
CREATE DATABASE job_matching_platform
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE job_matching_platform;

SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- 1. users
-- ------------------------------------------------------------
CREATE TABLE users (
  user_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_name      VARCHAR(120) NOT NULL,
  user_email     VARCHAR(190) NOT NULL,
  user_phone     VARCHAR(30)  DEFAULT NULL,
  user_password  VARCHAR(255) NOT NULL,
  user_role      ENUM('seeker','company','admin') NOT NULL DEFAULT 'seeker',
  user_location  VARCHAR(150) DEFAULT NULL,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  email_verified TINYINT(1) NOT NULL DEFAULT 0,
  last_login     DATETIME DEFAULT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_email (user_email),
  KEY idx_users_role (user_role),
  KEY idx_users_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 2. job_seekers  (profile extension of users)
-- ------------------------------------------------------------
CREATE TABLE job_seekers (
  seeker_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id          INT UNSIGNED NOT NULL,
  seeker_headline  VARCHAR(160) DEFAULT NULL,
  seeker_bio       TEXT DEFAULT NULL,
  seeker_location  VARCHAR(150) DEFAULT NULL,
  education_level  ENUM('none','high_school','diploma','bachelor','master','phd') DEFAULT 'none',
  years_experience TINYINT UNSIGNED DEFAULT 0,
  linkedin_url     VARCHAR(255) DEFAULT NULL,
  portfolio_url    VARCHAR(255) DEFAULT NULL,
  profile_complete TINYINT UNSIGNED DEFAULT 0,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (seeker_id),
  UNIQUE KEY uq_seeker_user (user_id),
  CONSTRAINT fk_seeker_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 3. companies
-- ------------------------------------------------------------
CREATE TABLE companies (
  company_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id             INT UNSIGNED NOT NULL,
  company_name        VARCHAR(180) NOT NULL,
  company_email       VARCHAR(190) NOT NULL,
  company_phone       VARCHAR(30)  DEFAULT NULL,
  company_address     VARCHAR(255) DEFAULT NULL,
  company_industry    VARCHAR(120) DEFAULT NULL,
  company_description TEXT DEFAULT NULL,
  company_website     VARCHAR(255) DEFAULT NULL,
  company_logo        VARCHAR(255) DEFAULT NULL,
  verification_status ENUM('pending','verified','rejected','suspended')
                        NOT NULL DEFAULT 'pending',
  is_active           TINYINT(1) NOT NULL DEFAULT 1,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (company_id),
  UNIQUE KEY uq_company_user (user_id),
  UNIQUE KEY uq_company_email (company_email),
  KEY idx_company_status (verification_status),
  CONSTRAINT fk_company_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 4. company_verifications  (history of verification actions)
-- ------------------------------------------------------------
CREATE TABLE company_verifications (
  verification_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id        INT UNSIGNED NOT NULL,
  action            ENUM('submitted','approved','rejected','suspended','reinstated')
                      NOT NULL,
  action_by_user_id INT UNSIGNED DEFAULT NULL,
  notes             TEXT DEFAULT NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (verification_id),
  KEY idx_cv_company (company_id),
  KEY idx_cv_action (action),
  CONSTRAINT fk_cv_company FOREIGN KEY (company_id)
    REFERENCES companies (company_id) ON DELETE CASCADE,
  CONSTRAINT fk_cv_admin FOREIGN KEY (action_by_user_id)
    REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 5. job_categories
-- ------------------------------------------------------------
CREATE TABLE job_categories (
  category_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category_name  VARCHAR(120) NOT NULL,
  category_slug  VARCHAR(140) NOT NULL,
  category_icon  VARCHAR(60)  DEFAULT NULL,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (category_id),
  UNIQUE KEY uq_category_name (category_name),
  UNIQUE KEY uq_category_slug (category_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 6. skills  (shared taxonomy for CV extraction & job matching)
-- ------------------------------------------------------------
CREATE TABLE skills (
  skill_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  skill_name      VARCHAR(120) NOT NULL,
  skill_slug      VARCHAR(140) NOT NULL,
  skill_category  ENUM('technical','soft','language','certification','other')
                    NOT NULL DEFAULT 'technical',
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (skill_id),
  UNIQUE KEY uq_skill_name (skill_name),
  UNIQUE KEY uq_skill_slug (skill_slug),
  KEY idx_skill_category (skill_category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE skill_aliases (
  alias_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  skill_id   INT UNSIGNED NOT NULL,
  alias_text VARCHAR(120) NOT NULL,
  PRIMARY KEY (alias_id),
  UNIQUE KEY uq_alias_text (alias_text),
  KEY idx_alias_skill (skill_id),
  CONSTRAINT fk_alias_skill FOREIGN KEY (skill_id)
    REFERENCES skills (skill_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 7. jobs
-- ------------------------------------------------------------
CREATE TABLE jobs (
  job_id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  company_id        INT UNSIGNED NOT NULL,
  category_id       INT UNSIGNED DEFAULT NULL,
  job_title         VARCHAR(180) NOT NULL,
  job_description   TEXT NOT NULL,
  job_requirements  TEXT DEFAULT NULL,
  job_location      VARCHAR(180) DEFAULT NULL,
  employment_type   ENUM('full_time','part_time','contract','internship','remote')
                      NOT NULL DEFAULT 'full_time',
  experience_level  ENUM('entry','mid','senior','lead') NOT NULL DEFAULT 'entry',
  salary_min        DECIMAL(12,2) DEFAULT NULL,
  salary_max        DECIMAL(12,2) DEFAULT NULL,
  salary_currency   VARCHAR(10) DEFAULT 'KES',
  application_deadline DATE DEFAULT NULL,
  job_status        ENUM('draft','open','closed','removed') NOT NULL DEFAULT 'open',
  views_count       INT UNSIGNED NOT NULL DEFAULT 0,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (job_id),
  KEY idx_job_company (company_id),
  KEY idx_job_category (category_id),
  KEY idx_job_status (job_status),
  KEY idx_job_deadline (application_deadline),
  KEY idx_job_location (job_location),
  CONSTRAINT fk_job_company FOREIGN KEY (company_id)
    REFERENCES companies (company_id) ON DELETE CASCADE,
  CONSTRAINT fk_job_category FOREIGN KEY (category_id)
    REFERENCES job_categories (category_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 8. job_skills
-- ------------------------------------------------------------
CREATE TABLE job_skills (
  job_skill_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  job_id        INT UNSIGNED NOT NULL,
  skill_id      INT UNSIGNED NOT NULL,
  weight        DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  PRIMARY KEY (job_skill_id),
  UNIQUE KEY uq_job_skill (job_id, skill_id),
  KEY idx_js_skill (skill_id),
  CONSTRAINT fk_js_job FOREIGN KEY (job_id)
    REFERENCES jobs (job_id) ON DELETE CASCADE,
  CONSTRAINT fk_js_skill FOREIGN KEY (skill_id)
    REFERENCES skills (skill_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 9. cvs
-- ------------------------------------------------------------
CREATE TABLE cvs (
  cv_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  seeker_id      INT UNSIGNED NOT NULL,
  cv_file_name   VARCHAR(255) NOT NULL,   -- original name
  cv_stored_name VARCHAR(255) NOT NULL,   -- UUID name on disk
  cv_file_type   ENUM('pdf','docx') NOT NULL,
  cv_file_size   INT UNSIGNED NOT NULL,   -- bytes
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  uploaded_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (cv_id),
  KEY idx_cv_seeker (seeker_id),
  KEY idx_cv_active (seeker_id, is_active),
  CONSTRAINT fk_cv_seeker FOREIGN KEY (seeker_id)
    REFERENCES job_seekers (seeker_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 10. cv_extracted_text
-- ------------------------------------------------------------
CREATE TABLE cv_extracted_text (
  extraction_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  cv_id            INT UNSIGNED NOT NULL,
  extracted_text   LONGTEXT DEFAULT NULL,
  extracted_skills TEXT DEFAULT NULL,          -- JSON snapshot
  extracted_education TEXT DEFAULT NULL,       -- JSON snapshot
  extracted_experience TEXT DEFAULT NULL,      -- JSON snapshot
  extracted_certs  TEXT DEFAULT NULL,          -- JSON snapshot
  extraction_status ENUM('pending','success','failed') NOT NULL DEFAULT 'pending',
  extraction_error VARCHAR(255) DEFAULT NULL,
  extracted_at     DATETIME DEFAULT NULL,
  PRIMARY KEY (extraction_id),
  UNIQUE KEY uq_extract_cv (cv_id),
  CONSTRAINT fk_extract_cv FOREIGN KEY (cv_id)
    REFERENCES cvs (cv_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 11. cv_skills
-- ------------------------------------------------------------
CREATE TABLE cv_skills (
  cv_skill_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  cv_id        INT UNSIGNED NOT NULL,
  skill_id     INT UNSIGNED NOT NULL,
  confidence   DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  PRIMARY KEY (cv_skill_id),
  UNIQUE KEY uq_cv_skill (cv_id, skill_id),
  KEY idx_cvs_skill (skill_id),
  CONSTRAINT fk_cvs_cv FOREIGN KEY (cv_id)
    REFERENCES cvs (cv_id) ON DELETE CASCADE,
  CONSTRAINT fk_cvs_skill FOREIGN KEY (skill_id)
    REFERENCES skills (skill_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 12. applications
-- ------------------------------------------------------------
CREATE TABLE applications (
  application_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  job_id          INT UNSIGNED NOT NULL,
  seeker_id       INT UNSIGNED NOT NULL,
  cv_id           INT UNSIGNED DEFAULT NULL,
  cover_letter    TEXT DEFAULT NULL,
  status          ENUM('submitted','under_review','shortlisted',
                       'interview_scheduled','successful',
                       'unsuccessful','withdrawn')
                    NOT NULL DEFAULT 'submitted',
  applied_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (application_id),
  UNIQUE KEY uq_app_job_seeker (job_id, seeker_id),
  KEY idx_app_seeker (seeker_id),
  KEY idx_app_job (job_id),
  KEY idx_app_status (status),
  CONSTRAINT fk_app_job FOREIGN KEY (job_id)
    REFERENCES jobs (job_id) ON DELETE CASCADE,
  CONSTRAINT fk_app_seeker FOREIGN KEY (seeker_id)
    REFERENCES job_seekers (seeker_id) ON DELETE CASCADE,
  CONSTRAINT fk_app_cv FOREIGN KEY (cv_id)
    REFERENCES cvs (cv_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 13. application_feedback
-- ------------------------------------------------------------
CREATE TABLE application_feedback (
  feedback_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id INT UNSIGNED NOT NULL,
  company_id     INT UNSIGNED NOT NULL,
  feedback_text  TEXT NOT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (feedback_id),
  KEY idx_fb_app (application_id),
  KEY idx_fb_company (company_id),
  CONSTRAINT fk_fb_app FOREIGN KEY (application_id)
    REFERENCES applications (application_id) ON DELETE CASCADE,
  CONSTRAINT fk_fb_company FOREIGN KEY (company_id)
    REFERENCES companies (company_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 14. interviews
-- ------------------------------------------------------------
CREATE TABLE interviews (
  interview_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id  INT UNSIGNED NOT NULL,
  interview_date  DATETIME NOT NULL,
  interview_mode  ENUM('in_person','phone','video') NOT NULL DEFAULT 'video',
  interview_location VARCHAR(255) DEFAULT NULL,
  interview_notes TEXT DEFAULT NULL,
  interview_status ENUM('proposed','accepted','declined','completed','cancelled')
                     NOT NULL DEFAULT 'proposed',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (interview_id),
  KEY idx_int_app (application_id),
  KEY idx_int_status (interview_status),
  CONSTRAINT fk_int_app FOREIGN KEY (application_id)
    REFERENCES applications (application_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 15. saved_jobs
-- ------------------------------------------------------------
CREATE TABLE saved_jobs (
  saved_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  seeker_id  INT UNSIGNED NOT NULL,
  job_id     INT UNSIGNED NOT NULL,
  saved_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (saved_id),
  UNIQUE KEY uq_saved (seeker_id, job_id),
  KEY idx_saved_job (job_id),
  CONSTRAINT fk_saved_seeker FOREIGN KEY (seeker_id)
    REFERENCES job_seekers (seeker_id) ON DELETE CASCADE,
  CONSTRAINT fk_saved_job FOREIGN KEY (job_id)
    REFERENCES jobs (job_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 16. job_recommendations
-- ------------------------------------------------------------
CREATE TABLE job_recommendations (
  recommendation_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  seeker_id         INT UNSIGNED NOT NULL,
  job_id            INT UNSIGNED NOT NULL,
  match_score       DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  score_breakdown   TEXT DEFAULT NULL,   -- JSON per-component scores
  generated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (recommendation_id),
  UNIQUE KEY uq_rec (seeker_id, job_id),
  KEY idx_rec_seeker (seeker_id),
  KEY idx_rec_score (seeker_id, match_score),
  CONSTRAINT fk_rec_seeker FOREIGN KEY (seeker_id)
    REFERENCES job_seekers (seeker_id) ON DELETE CASCADE,
  CONSTRAINT fk_rec_job FOREIGN KEY (job_id)
    REFERENCES jobs (job_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 17. notifications
-- ------------------------------------------------------------
CREATE TABLE notifications (
  notification_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id           INT UNSIGNED NOT NULL,
  notification_title VARCHAR(180) NOT NULL,
  notification_body TEXT DEFAULT NULL,
  notification_link VARCHAR(255) DEFAULT NULL,
  notification_type VARCHAR(60) DEFAULT 'general',
  is_read           TINYINT(1) NOT NULL DEFAULT 0,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (notification_id),
  KEY idx_notif_user (user_id, is_read),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 18. admin_activity_logs
-- ------------------------------------------------------------
CREATE TABLE admin_activity_logs (
  log_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  admin_user_id INT UNSIGNED DEFAULT NULL,
  action_type   VARCHAR(80) NOT NULL,
  action_target VARCHAR(180) DEFAULT NULL,
  action_details TEXT DEFAULT NULL,
  ip_address    VARCHAR(45) DEFAULT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  KEY idx_log_admin (admin_user_id),
  KEY idx_log_type (action_type),
  CONSTRAINT fk_log_admin FOREIGN KEY (admin_user_id)
    REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 19. system_settings
-- ------------------------------------------------------------
CREATE TABLE system_settings (
  setting_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  setting_key   VARCHAR(100) NOT NULL,
  setting_value TEXT DEFAULT NULL,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_id),
  UNIQUE KEY uq_setting_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 20. password_resets
-- ------------------------------------------------------------
CREATE TABLE password_resets (
  reset_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  reset_token VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  used       TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (reset_id),
  KEY idx_reset_user (user_id),
  KEY idx_reset_token (reset_token),
  CONSTRAINT fk_reset_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 21. reported_items
-- ------------------------------------------------------------
CREATE TABLE reported_items (
  report_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reporter_user_id INT UNSIGNED NOT NULL,
  report_type     ENUM('job','company','user') NOT NULL,
  report_target_id INT UNSIGNED NOT NULL,
  report_reason   VARCHAR(255) NOT NULL,
  report_details  TEXT DEFAULT NULL,
  report_status   ENUM('open','reviewed','dismissed','action_taken')
                    NOT NULL DEFAULT 'open',
  reviewed_by_user_id INT UNSIGNED DEFAULT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (report_id),
  KEY idx_rep_reporter (reporter_user_id),
  KEY idx_rep_status (report_status),
  CONSTRAINT fk_rep_reporter FOREIGN KEY (reporter_user_id)
    REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_rep_reviewer FOREIGN KEY (reviewed_by_user_id)
    REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- 22. email_log
-- ------------------------------------------------------------
CREATE TABLE email_log (
  email_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  to_email     VARCHAR(190) NOT NULL,
  subject      VARCHAR(255) NOT NULL,
  body         TEXT DEFAULT NULL,
  status       ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
  error_msg    VARCHAR(255) DEFAULT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at      DATETIME DEFAULT NULL,
  PRIMARY KEY (email_id),
  KEY idx_email_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- SEED DATA
-- ============================================================
-- NOTE: Password hash below = "Password123!" (bcrypt cost 10)
-- Replace admin password after first login.

-- ---- Users (admin, seekers, companies) ----
INSERT INTO users (user_name,user_email,user_phone,user_password,user_role,user_location,is_active,email_verified) VALUES
('System Administrator','admin@jobmatch.local','0700000000','$2y$10$wH8qQyQk1Yh1Vq7bGjJ0Uu9Zx8m3c2h1kLpQ6rTn5aXeYbWcQdEfG','admin','Nairobi, Kenya',1,1),
('Jane Wanjiku','jane.wanjiku@example.com','0711000001','$2y$10$wH8qQyQk1Yh1Vq7bGjJ0Uu9Zx8m3c2h1kLpQ6rTn5aXeYbWcQdEfG','seeker','Nairobi, Kenya',1,1),
('Brian Otieno','brian.otieno@example.com','0711000002','$2y$10$wH8qQyQk1Yh1Vq7bGjJ0Uu9Zx8m3c2h1kLpQ6rTn5aXeYbWcQdEfG','seeker','Mombasa, Kenya',1,1),
('Grace Muthoni','grace.muthoni@example.com','0711000003','$2y$10$wH8qQyQk1Yh1Vq7bGjJ0Uu9Zx8m3c2h1kLpQ6rTn5aXeYbWcQdEfG','seeker','Kisumu, Kenya',1,1),
('TechNova HR','hr@technova.co.ke','0722000001','$2y$10$wH8qQyQk1Yh1Vq7bGjJ0Uu9Zx8m3c2h1kLpQ6rTn5aXeYbWcQdEfG','company','Nairobi, Kenya',1,1),
('GreenField HR','jobs@greenfield.co.ke','0722000002','$2y$10$wH8qQyQk1Yh1Vq7bGjJ0Uu9Zx8m3c2h1kLpQ6rTn5aXeYbWcQdEfG','company','Eldoret, Kenya',1,1);

-- ---- Seekers (user_id 2,3,4) ----
INSERT INTO job_seekers (user_id,seeker_headline,seeker_bio,seeker_location,education_level,years_experience,profile_complete) VALUES
(2,'Junior Full Stack Developer','Passionate developer with hands-on PHP, MySQL and JavaScript experience.','Nairobi, Kenya','bachelor',2,80),
(3,'Backend Developer','Laravel and MySQL specialist focused on scalable APIs.','Mombasa, Kenya','bachelor',3,70),
(4,'Frontend Developer','React and responsive UI enthusiast.','Kisumu, Kenya','diploma',1,60);

-- ---- Companies (user_id 5,6) ----
INSERT INTO companies (user_id,company_name,company_email,company_phone,company_address,company_industry,company_description,company_website,verification_status,is_active) VALUES
(5,'TechNova Solutions','hr@technova.co.ke','0722000001','Westlands, Nairobi','Software Development','We build modern web and mobile solutions for East African businesses.','https://technova.co.ke','verified',1),
(6,'GreenField AgriTech','jobs@greenfield.co.ke','0722000002','Eldoret, Kenya','Agriculture Technology','Smart farming solutions improving yield through data.','https://greenfield.co.ke','verified',1);

-- ---- Verification history ----
INSERT INTO company_verifications (company_id,action,action_by_user_id,notes) VALUES
(1,'submitted',5,'Initial registration'),
(1,'approved',1,'Verified via company email and website'),
(2,'submitted',6,'Initial registration'),
(2,'approved',1,'Verified');

-- ---- Job categories ----
INSERT INTO job_categories (category_name,category_slug,category_icon) VALUES
('Software Development','software-development','code'),
('Data & Analytics','data-analytics','chart'),
('Design & Creative','design-creative','palette'),
('Sales & Marketing','sales-marketing','megaphone'),
('Agriculture & Environment','agriculture-environment','leaf'),
('Finance & Accounting','finance-accounting','wallet'),
('Customer Support','customer-support','headset'),
('Education & Training','education-training','book');

-- ---- Skills taxonomy (seed core set) ----
INSERT INTO skills (skill_name,skill_slug,skill_category) VALUES
('PHP','php','technical'),
('MySQL','mysql','technical'),
('JavaScript','javascript','technical'),
('HTML','html','technical'),
('CSS','css','technical'),
('React','react','technical'),
('Laravel','laravel','technical'),
('Node.js','nodejs','technical'),
('Python','python','technical'),
('Java','java','technical'),
('Git','git','technical'),
('REST API','rest-api','technical'),
('Bootstrap','bootstrap','technical'),
('Database Management','database-management','technical'),
('Software Development','software-development','technical'),
('Linux','linux','technical'),
('Docker','docker','technical'),
('Communication','communication','soft'),
('Teamwork','teamwork','soft'),
('Problem Solving','problem-solving','soft'),
('Time Management','time-management','soft'),
('Leadership','leadership','soft'),
('English','english','language'),
('Kiswahili','kiswahili','language');

-- ---- Skill aliases ----
INSERT INTO skill_aliases (skill_id,alias_text) VALUES
(1,'PHP 8'),(1,'PHP8'),(1,'PHP 7'),
(2,'MySQLi'),(2,'MySQL Database'),
(3,'JS'),(3,'Javascript'),
(4,'HTML5'),
(5,'CSS3'),
(6,'ReactJS'),(6,'React.js'),
(7,'Laravel Framework'),
(8,'Node'),(8,'NodeJS'),
(12,'API'),(12,'RESTful API'),
(14,'DB Management'),
-- ---- continue skills aliases ----
INSERT INTO skill_aliases (skill_id,alias_text) VALUES
(15,'Software Dev'),(15,'Software Engineer'),
(17,'Docker Containers'),
(18,'Verbal Communication'),(18,'Written Communication'),
(19,'Collaboration'),
(20,'Analytical Skills'),
(21,'Scheduling'),
(22,'Team Leadership');

-- ---- Jobs ----
INSERT INTO jobs (company_id,category_id,job_title,job_description,job_requirements,job_location,employment_type,experience_level,salary_min,salary_max,application_deadline,job_status) VALUES
(1,1,'Junior PHP Developer',
 'We are looking for a Junior PHP Developer to build and maintain web applications using PHP, MySQL and modern JavaScript. You will work closely with senior developers on real client projects.',
 'Strong understanding of PHP and MySQL. Familiarity with HTML, CSS, JavaScript and Git. Knowledge of Laravel is a plus. Bachelor degree in Computer Science or related field preferred.',
 'Nairobi, Kenya','full_time','entry',40000,70000,'2026-03-31','open'),
(1,1,'Full Stack Developer',
 'Join our product team to design and deliver full-stack features across our client platforms. You will own features end to end from database to UI.',
 'Proficiency in PHP or Node.js, MySQL, JavaScript, HTML, CSS. Experience with REST APIs. React experience preferred. 2+ years experience.',
 'Nairobi, Kenya','full_time','mid',80000,140000,'2026-04-15','open'),
(1,1,'Web Developer',
 'Build responsive marketing and internal web applications for clients across East Africa.',
 'HTML5, CSS3, JavaScript, PHP, MySQL. Strong communication skills. Portfolio of past work required.',
 'Remote','remote','entry',45000,75000,'2026-03-20','open'),
(1,2,'Database Assistant',
 'Support the data team with database maintenance, reporting and query optimisation.',
 'MySQL experience. Understanding of database normalisation. Problem solving skills.',
 'Nairobi, Kenya','part_time','entry',25000,40000,'2026-04-01','open'),
(2,5,'AgriTech Field Officer',
 'Work with farmers to deploy and support our smart farming platform across Rift Valley.',
 'Diploma in Agriculture or related field. Strong communication skills. Willing to travel.',
 'Eldoret, Kenya','full_time','entry',35000,55000,'2026-03-25','open'),
(2,2,'Data Analyst',
 'Analyse farm sensor data and produce actionable insights for internal and client teams.',
 'Python or SQL for analysis. Strong problem solving skills. Bachelor degree required.',
 'Eldoret, Kenya','full_time','mid',60000,95000,'2026-04-10','open');

-- ---- Job skills ----
INSERT INTO job_skills (job_id,skill_id,weight) VALUES
(1,1,1.0),(1,2,1.0),(1,3,0.8),(1,4,0.6),(1,5,0.6),(1,11,0.5),(1,15,1.0),(1,14,0.8),
(2,1,0.8),(2,2,1.0),(2,3,1.0),(2,4,0.6),(2,5,0.6),(2,6,0.7),(2,12,1.0),(2,15,1.0),
(3,1,0.8),(3,2,0.7),(3,3,0.8),(3,4,1.0),(3,5,1.0),(3,18,0.6),
(4,2,1.0),(4,14,1.0),(4,20,0.8),(4,1,0.5),
(5,18,1.0),(5,19,0.8),(5,3,0.4),
(6,9,1.0),(6,2,1.0),(6,20,1.0),(6,14,0.7);

-- ---- Sample CV records (no real files yet; Phase 5 will create) ----

-- ---- Sample applications ----
INSERT INTO applications (job_id,seeker_id,cover_letter,status) VALUES
(1,1,'I am very excited to apply for the Junior PHP Developer role.','submitted'),
(1,2,'I have 3 years of backend experience and believe I am a strong fit.','under_review'),
(2,3,'I would love to join TechNova as a Full Stack Developer.','shortlisted');

-- ---- Saved jobs ----
INSERT INTO saved_jobs (seeker_id,job_id) VALUES (1,2),(1,3),(2,1);

-- ---- Notifications ----
INSERT INTO notifications (user_id,notification_title,notification_body,notification_link,notification_type) VALUES
(2,'Welcome to JobMatch','Your account has been created successfully.','/seeker/dashboard.php','general'),
(3,'Application received','TechNova Solutions has received your application.','/seeker/applications.php','application'),
(5,'New application','Jane Wanjiku applied to Junior PHP Developer.','/company/applications.php','application');

-- ---- System settings ----
INSERT INTO system_settings (setting_key,setting_value) VALUES
('site_name','JobMatch'),
('site_tagline','AI-powered recruitment and matching'),
('contact_email','support@jobmatch.local'),
('contact_phone','+254 700 000 000'),
('match_weight_skills','40'),
('match_weight_keywords','25'),
('match_weight_education','15'),
('match_weight_experience','15'),
('match_weight_certifications','5'),
('max_cv_size_mb','5'),
('max_logo_size_mb','2'),
('allow_company_registration','1'),
('maintenance_mode','0');

-- ---- Admin log ----
INSERT INTO admin_activity_logs (admin_user_id,action_type,action_target,action_details) VALUES
(1,'system_init','database','Initial seed executed');