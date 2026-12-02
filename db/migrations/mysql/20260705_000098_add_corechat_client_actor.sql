ALTER TABLE chat_messages
  MODIFY COLUMN actor_type ENUM('user','agent','system','client') NOT NULL DEFAULT 'user';
