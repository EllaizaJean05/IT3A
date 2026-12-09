CREATE DATABASE IF NOT EXISTS tagay_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tagay_db;

-- Existing-account login structure. There is NO public registration.
CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    user_username VARCHAR(50) NOT NULL UNIQUE,
    user_email VARCHAR(150) NOT NULL UNIQUE,
    user_password VARCHAR(255) NOT NULL,
    user_role ENUM('admin','manager','user') NOT NULL DEFAULT 'user',
    user_status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    user_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stores (
    store_id INT AUTO_INCREMENT PRIMARY KEY,
    store_name VARCHAR(100) NOT NULL,
    store_location VARCHAR(255) NOT NULL,
    latitude DECIMAL(10,8) NULL,
    longitude DECIMAL(11,8) NULL,
    store_status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    store_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CHECK (latitude IS NULL OR latitude BETWEEN -90 AND 90),
    CHECK (longitude IS NULL OR longitude BETWEEN -180 AND 180),
    INDEX idx_store_name (store_name),
    INDEX idx_store_status (store_status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS store_managers (
    assignment_id INT AUTO_INCREMENT PRIMARY KEY,
    store_id INT NOT NULL UNIQUE,
    user_id INT NOT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_sm_store FOREIGN KEY (store_id)
      REFERENCES stores(store_id)
      ON DELETE RESTRICT ON UPDATE CASCADE,

    CONSTRAINT fk_sm_user FOREIGN KEY (user_id)
      REFERENCES users(user_id)
      ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS products (
    product_id INT AUTO_INCREMENT PRIMARY KEY,
    product_name VARCHAR(100) NOT NULL,
    product_brand VARCHAR(100) NULL,
    product_category VARCHAR(80) NOT NULL,
    product_description TEXT NULL,
    product_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_product_name (product_name),
    INDEX idx_product_category (product_category)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS store_products (
    store_product_id INT AUTO_INCREMENT PRIMARY KEY,
    store_id INT NOT NULL,
    product_id INT NOT NULL,
    product_price DECIMAL(10,2) NOT NULL DEFAULT 0,
    product_stock INT NOT NULL DEFAULT 0,
    availability ENUM('available','unavailable') NOT NULL DEFAULT 'available',
    store_product_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    store_product_updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
      ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_sp_store FOREIGN KEY (store_id)
      REFERENCES stores(store_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_sp_product FOREIGN KEY (product_id)
      REFERENCES products(product_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT uq_store_product UNIQUE (store_id, product_id),
    CHECK (product_price >= 0),
    CHECK (product_stock >= 0),
    INDEX idx_sp_store (store_id),
    INDEX idx_sp_availability (availability)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ratings (
    rating_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    store_id INT NOT NULL,
    rating_value TINYINT NOT NULL,
    rating_comment VARCHAR(500) NULL,
    rating_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    rating_updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
      ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rating_user FOREIGN KEY (user_id)
      REFERENCES users(user_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_rating_store FOREIGN KEY (store_id)
      REFERENCES stores(store_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT uq_user_store_rating UNIQUE (user_id, store_id),
    CHECK (rating_value BETWEEN 1 AND 5),
    INDEX idx_rating_store (store_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS favorites (
    favorite_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    store_product_id INT NOT NULL,
    favorite_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_fav_user FOREIGN KEY (user_id)
      REFERENCES users(user_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_fav_store_product FOREIGN KEY (store_product_id)
      REFERENCES store_products(store_product_id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT uq_user_favorite UNIQUE (user_id, store_product_id),
    INDEX idx_favorite_user (user_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_logs (
    activity_log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    user_email VARCHAR(150) NULL,
    activity_log_action VARCHAR(100) NOT NULL,
    activity_log_status VARCHAR(30) NOT NULL DEFAULT 'success',
    activity_log_ip_address VARCHAR(45) NULL,
    activity_log_user_agent VARCHAR(255) NULL,
    activity_log_created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_activity_created (activity_log_created_at),
    INDEX idx_activity_user (user_id)
) ENGINE=InnoDB;
