CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(25) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM(
        'user',
        'admin'
    ) NOT NULL DEFAULT 'user',
    room ENUM('general', 'ceo') NULL,
    status ENUM(
        'pending',
        'approved',
        'rejected'
    ) NOT NULL DEFAULT 'approved'
);