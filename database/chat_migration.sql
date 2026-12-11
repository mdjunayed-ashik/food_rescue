-- database/chat_migration.sql
-- EXTRA table for the chat feature (not part of the 26 tables of the brief).
-- You can run this in phpMyAdmin (SQL tab) OR just open database/install_chat.php in the browser.
USE smart_food_rescue_db;

CREATE TABLE IF NOT EXISTS Messages (
  message_id   INT AUTO_INCREMENT PRIMARY KEY,
  sender_id    INT NOT NULL,
  receiver_id  INT NOT NULL,
  message_text VARCHAR(1000) NOT NULL,
  is_read      BOOLEAN NOT NULL DEFAULT FALSE,
  created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pair (sender_id, receiver_id, message_id),
  INDEX idx_unread (receiver_id, is_read),
  FOREIGN KEY (sender_id)   REFERENCES Users(user_id),
  FOREIGN KEY (receiver_id) REFERENCES Users(user_id)
) ENGINE=InnoDB;
