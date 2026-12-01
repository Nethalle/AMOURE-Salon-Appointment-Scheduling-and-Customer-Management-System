-- =============================================================
-- AMOURÉ SALON: service-completion email log support
-- Run once on existing databases: phpMyAdmin > amoure_salon_db > Import > this file > Go.
-- Safe to run again.
-- =============================================================

USE amoure_salon_db;

ALTER TABLE email_logs
  MODIFY type ENUM('confirmation','cancellation','reminder','completion') NOT NULL;
