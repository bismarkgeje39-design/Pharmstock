-- PharmStock Database Schema (Import into phpMyAdmin -> SQL tab)
-- Creates 7 InnoDB tables with Foreign Keys (supports phpMyAdmin Designer ERD)

CREATE DATABASE IF NOT EXISTS pharmstock
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE pharmstock;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(64) NOT NULL UNIQUE,
  full_name VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin', 'employee') NOT NULL DEFAULT 'employee',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS suppliers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(140) NOT NULL UNIQUE,
  contact_person VARCHAR(120) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  lead_time_days INT NOT NULL DEFAULT 3
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS drugs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  batch_code VARCHAR(32) NOT NULL UNIQUE,
  drug_name VARCHAR(160) NOT NULL,
  category VARCHAR(64) NOT NULL,
  cost_price DECIMAL(10, 2) NOT NULL,
  selling_price DECIMAL(10, 2) NOT NULL,
  stock_qty INT NOT NULL DEFAULT 0,
  reorder_level INT NOT NULL DEFAULT 20,
  expiry_date DATE NOT NULL,
  supplier_id INT NOT NULL,
  CONSTRAINT fk_drugs_supplier
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sales (
  id INT AUTO_INCREMENT PRIMARY KEY,
  invoice_no VARCHAR(32) NOT NULL UNIQUE,
  user_id INT NOT NULL,
  payment_method VARCHAR(40) NOT NULL DEFAULT 'Cash',
  total_amount DECIMAL(10, 2) NOT NULL,
  sale_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sales_user
    FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sale_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sale_id INT NOT NULL,
  drug_id INT NOT NULL,
  quantity INT NOT NULL,
  unit_price DECIMAL(10, 2) NOT NULL,
  subtotal DECIMAL(10, 2) NOT NULL,
  CONSTRAINT fk_sale_items_sale
    FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
  CONSTRAINT fk_sale_items_drug
    FOREIGN KEY (drug_id) REFERENCES drugs(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS purchase_orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  po_number VARCHAR(32) NOT NULL UNIQUE,
  drug_id INT NOT NULL,
  supplier_id INT NOT NULL,
  order_qty INT NOT NULL,
  total_cost DECIMAL(10, 2) NOT NULL,
  status ENUM('Pending', 'Approved', 'Delivered') NOT NULL DEFAULT 'Pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_po_drug
    FOREIGN KEY (drug_id) REFERENCES drugs(id),
  CONSTRAINT fk_po_supplier
    FOREIGN KEY (supplier_id) REFERENCES suppliers(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audit_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  action_type VARCHAR(40) NOT NULL,
  details VARCHAR(255) NOT NULL,
  actor_name VARCHAR(120) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
