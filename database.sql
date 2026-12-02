CREATE DATABASE IF NOT EXISTS za_pharmacare;
USE za_pharmacare;

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role VARCHAR(20) DEFAULT 'Admin',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS medicines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    generic_name VARCHAR(150) DEFAULT NULL,
    category VARCHAR(50) NOT NULL,
    batch_no VARCHAR(50) NOT NULL,
    expiry_date DATE NOT NULL,
    quantity INT NOT NULL DEFAULT 0,
    cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    selling_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_no VARCHAR(30) NOT NULL UNIQUE,
    customer_name VARCHAR(100) DEFAULT 'Walk-in Customer',
    subtotal DECIMAL(10,2) NOT NULL,
    discount DECIMAL(10,2) DEFAULT 0.00,
    total_amount DECIMAL(10,2) NOT NULL,
    payment_method VARCHAR(30) DEFAULT 'Cash',
    sold_by VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS sale_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sale_id INT NOT NULL,
    medicine_id INT NOT NULL,
    medicine_name VARCHAR(150) NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    total_price DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE
);

INSERT INTO medicines (name, generic_name, category, batch_no, expiry_date, quantity, cost_price, selling_price) VALUES
('Panadol 500mg', 'Paracetamol', 'Tablet', 'B-1042', '2027-09-15', 150, 28.00, 35.00),
('Augmentin 625mg', 'Amoxicillin + Clavulanic', 'Antibiotic', 'B-2088', '2026-12-18', 8, 350.00, 420.00),
('Risek 20mg', 'Omeprazole', 'Capsule', 'B-3105', '2027-05-20', 65, 220.00, 280.00),
('Brufen Syrup 120ml', 'Ibuprofen', 'Syrup', 'B-4410', '2027-02-10', 12, 115.00, 150.00),
('Glucophage 500mg', 'Metformin', 'Tablet', 'B-5591', '2028-01-30', 90, 95.00, 125.00),
('Azomax 500mg', 'Azithromycin', 'Antibiotic', 'B-6612', '2026-11-10', 25, 410.00, 490.00);

INSERT INTO sales (invoice_no, customer_name, subtotal, discount, total_amount, payment_method, sold_by, created_at) VALUES
('ZA-1001', 'Ali Raza', 700.00, 0.00, 700.00, 'Cash', 'ZA Admin', DATE_SUB(NOW(), INTERVAL 2 DAY)),
('ZA-1002', 'Sara Khan', 1260.00, 60.00, 1200.00, 'Card', 'ZA Admin', DATE_SUB(NOW(), INTERVAL 1 DAY)),
('ZA-1003', 'Walk-in Customer', 455.00, 0.00, 455.00, 'Cash', 'ZA Admin', NOW());

INSERT INTO sale_items (sale_id, medicine_id, medicine_name, quantity, unit_price, total_price) VALUES
(1, 1, 'Panadol 500mg', 20, 35.00, 700.00),
(2, 2, 'Augmentin 625mg', 3, 420.00, 1260.00),
(3, 1, 'Panadol 500mg', 5, 35.00, 175.00),
(3, 3, 'Risek 20mg', 1, 280.00, 280.00);