-- ============================================
-- Jain Drilling - Database Setup
-- Run this file in phpMyAdmin or MySQL CLI
-- ============================================



-- Admin Table
CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Contact Enquiries
CREATE TABLE IF NOT EXISTS contacts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    phone VARCHAR(15) NOT NULL,
    email VARCHAR(120),
    address VARCHAR(255),
    village VARCHAR(100),
    service_type VARCHAR(100),
    message TEXT,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Daily Borewell Work
CREATE TABLE IF NOT EXISTS borewell_work (
    id INT AUTO_INCREMENT PRIMARY KEY,
    work_date DATE NOT NULL,
    customer_name VARCHAR(100) NOT NULL,
    phone VARCHAR(15),
    location VARCHAR(200),
    service_type VARCHAR(100),
    bore_qty INT DEFAULT 1,
    depth_feet INT DEFAULT 0,
    rate_per_feet DECIMAL(10,2) DEFAULT 0,
    pipe_size VARCHAR(50),
    pipe_feet INT DEFAULT 0,
    pipe_rate DECIMAL(10,2) DEFAULT 0,
    pump_type VARCHAR(100),
    total_amount DECIMAL(10,2) DEFAULT 0,
    paid_amount DECIMAL(10,2) DEFAULT 0,
    balance DECIMAL(10,2) DEFAULT 0,
    status ENUM('unpaid','paid','discount') DEFAULT 'unpaid',
    payment_mode ENUM('Online','Cash','RTGS') DEFAULT 'Cash',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Daily Purchases
CREATE TABLE IF NOT EXISTS purchases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    purchase_date DATE NOT NULL,
    item_name VARCHAR(150) NOT NULL,
    category ENUM('Food','Fuel','Material','Tools','Labour','Other') DEFAULT 'Other',
    quantity DECIMAL(10,2) DEFAULT 1,
    unit VARCHAR(30),
    rate DECIMAL(10,2) DEFAULT 0,
    amount DECIMAL(10,2) NOT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Invoices
CREATE TABLE IF NOT EXISTS invoices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_no VARCHAR(50) NOT NULL UNIQUE,
    invoice_date DATE NOT NULL,
    customer_name VARCHAR(100) NOT NULL,
    phone VARCHAR(15),
    address TEXT,
    service_type VARCHAR(100),
    depth_feet INT DEFAULT 0,
    pipe_size VARCHAR(50),
    pump_type VARCHAR(100),
    details_json TEXT NULL,
    items_json TEXT,
    subtotal DECIMAL(10,2) DEFAULT 0,
    discount DECIMAL(10,2) DEFAULT 0,
    total DECIMAL(10,2) NOT NULL,
    paid_amount DECIMAL(10,2) DEFAULT 0,
    balance DECIMAL(10,2) DEFAULT 0,
    status ENUM('unpaid','partial','paid','discount') DEFAULT 'unpaid',
    payment_mode ENUM('Online','Cash','RTGS') DEFAULT 'Cash',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
