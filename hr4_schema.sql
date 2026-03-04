CREATE DATABASE IF NOT EXISTS gweens_hr4_db;
USE gweens_hr4_db;

-- 1. ADMIN TABLE
CREATE TABLE IF NOT EXISTS hr4_admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. CORE HCM (Human Capital Management) & Compensation
CREATE TABLE IF NOT EXISTS hr4_employees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(150) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    role VARCHAR(100) NOT NULL,
    department VARCHAR(100) NOT NULL,
    salary_grade VARCHAR(10) DEFAULT 'Grade 1',
    base_salary DECIMAL(10,2) NOT NULL,
    bank_account VARCHAR(50) NULL,
    hire_date DATE NOT NULL,
    status ENUM('Active', 'Terminated', 'Suspended') DEFAULT 'Active'
);

-- 3. BENEFITS & HMO PLANS
CREATE TABLE IF NOT EXISTS hr4_benefits_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plan_name VARCHAR(100) NOT NULL,
    provider VARCHAR(100) NOT NULL,
    coverage_amount DECIMAL(10,2) NOT NULL,
    monthly_premium DECIMAL(10,2) NOT NULL
);

-- 4. EMPLOYEE BENEFITS ENROLLMENT
CREATE TABLE IF NOT EXISTS hr4_employee_benefits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    plan_id INT NOT NULL,
    enrollment_date DATE NOT NULL,
    status ENUM('Active', 'Cancelled') DEFAULT 'Active',
    FOREIGN KEY (employee_id) REFERENCES hr4_employees(id) ON DELETE CASCADE,
    FOREIGN KEY (plan_id) REFERENCES hr4_benefits_plans(id) ON DELETE CASCADE
);

-- 5. PAYROLL PERIODS
CREATE TABLE IF NOT EXISTS hr4_payroll_runs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    period_start DATE NOT NULL,
    period_end DATE NOT NULL,
    run_date DATE NOT NULL,
    total_gross DECIMAL(15,2) NOT NULL,
    total_net DECIMAL(15,2) NOT NULL,
    status ENUM('Draft', 'Approved', 'Paid') DEFAULT 'Draft'
);

-- 6. INDIVIDUAL PAYSLIPS
CREATE TABLE IF NOT EXISTS hr4_payslips (
    id INT AUTO_INCREMENT PRIMARY KEY,
    payroll_run_id INT NOT NULL,
    employee_id INT NOT NULL,
    basic_pay DECIMAL(10,2) NOT NULL,
    deduction_sss DECIMAL(10,2) DEFAULT 0.00,
    deduction_philhealth DECIMAL(10,2) DEFAULT 0.00,
    deduction_pagibig DECIMAL(10,2) DEFAULT 0.00,
    deduction_tax DECIMAL(10,2) DEFAULT 0.00,
    deduction_hmo DECIMAL(10,2) DEFAULT 0.00,
    net_pay DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (payroll_run_id) REFERENCES hr4_payroll_runs(id) ON DELETE CASCADE,
    FOREIGN KEY (employee_id) REFERENCES hr4_employees(id) ON DELETE CASCADE
);

-- INITIAL MOCK DATA
INSERT IGNORE INTO hr4_employees (id, full_name, email, role, department, salary_grade, base_salary, hire_date) VALUES 
(1, 'Erica Ylagan', 'erica.y@example.com', 'Store Cashier', 'Front of House', 'Grade 1', 18000.00, '2025-01-15'),
(2, 'James De Leon', 'james.d@example.com', 'Pastry Chef', 'Kitchen', 'Grade 3', 25000.00, '2024-11-01'),
(3, 'Maria Santos', 'maria@example.com', 'Senior Barista', 'Beverage', 'Grade 2', 22000.00, '2024-05-10');

INSERT IGNORE INTO hr4_benefits_plans (id, plan_name, provider, coverage_amount, monthly_premium) VALUES 
(1, 'Gold Health HMO', 'MaxiCare', 150000.00, 1500.00),
(2, 'Standard Health HMO', 'IntelliCare', 100000.00, 1000.00);

INSERT IGNORE INTO hr4_employee_benefits (employee_id, plan_id, enrollment_date) VALUES 
(1, 2, '2025-02-01'), (2, 1, '2024-12-01'), (3, 1, '2024-06-01');
