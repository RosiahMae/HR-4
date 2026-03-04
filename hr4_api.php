<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); 
header('Access-Control-Allow-Methods: POST, GET');

require_once 'db.php';

$request_body = file_get_contents('php://input');
$data = json_decode($request_body, true) ?: $_POST;
$action = $_GET['action'] ?? $data['action'] ?? '';

switch ($action) {

    // --- AUTHENTICATION ---
    case 'admin_login':
        $email = trim($data['email']);
        $password = $data['password'];
        $stmt = $pdo->prepare("SELECT * FROM hr4_admins WHERE email = ?");
        $stmt->execute([$email]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            echo json_encode(["status" => "success", "admin" => ["name" => $admin['full_name']]]);
        } else {
            $count = $pdo->query("SELECT COUNT(*) FROM hr4_admins")->fetchColumn();
            if ($count == 0) {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare("INSERT INTO hr4_admins (email, password_hash, full_name) VALUES (?, ?, 'Finance Admin')")->execute([$email, $hash]);
                echo json_encode(["status" => "success", "admin" => ["name" => "Finance Admin"]]);
            } else {
                echo json_encode(["status" => "error", "message" => "Invalid credentials."]);
            }
        }
        break;

    case 'employee_login':
        $stmt = $pdo->prepare("SELECT * FROM hr4_employees WHERE email = ? AND full_name = ?");
        $stmt->execute([trim($data['email']), trim($data['name'])]);
        $emp = $stmt->fetch();
        if ($emp) {
            if($emp['status'] !== 'Active') {
                echo json_encode(["status" => "error", "message" => "Account is no longer active."]);
            } else {
                echo json_encode(["status" => "success", "employee" => $emp]);
            }
        } else {
            echo json_encode(["status" => "error", "message" => "Employee not found."]);
        }
        break;

    // --- HR ANALYTICS ---
    case 'get_analytics':
        $headcount = $pdo->query("SELECT COUNT(*) FROM hr4_employees WHERE status = 'Active'")->fetchColumn();
        $avg_salary = $pdo->query("SELECT AVG(base_salary) FROM hr4_employees WHERE status = 'Active'")->fetchColumn();
        
        $total_base = $pdo->query("SELECT SUM(base_salary) FROM hr4_employees WHERE status = 'Active'")->fetchColumn();
        $total_hmo = $pdo->query("SELECT SUM(p.monthly_premium) FROM hr4_employee_benefits eb JOIN hr4_benefits_plans p ON eb.plan_id = p.id WHERE eb.status = 'Active'")->fetchColumn();
        $estimated_cost = $total_base + $total_hmo;

        $dept_data = $pdo->query("SELECT department as label, SUM(base_salary) as value FROM hr4_employees WHERE status = 'Active' GROUP BY department")->fetchAll();
        $payroll_trend = $pdo->query("SELECT DATE_FORMAT(run_date, '%b %Y') as month, SUM(total_gross) as total FROM hr4_payroll_runs GROUP BY month ORDER BY run_date ASC LIMIT 6")->fetchAll();

        echo json_encode([
            "status" => "success", 
            "data" => [
                "headcount" => $headcount, 
                "avg_salary" => round((float)$avg_salary, 2),
                "estimated_cost" => round((float)$estimated_cost, 2),
                "dept_data" => $dept_data,
                "payroll_trend" => $payroll_trend
            ]
        ]);
        break;

    // --- HCM & COMPENSATION ---
    case 'get_employees':
        $stmt = $pdo->query("SELECT * FROM hr4_employees ORDER BY department ASC, full_name ASC");
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;

    case 'save_employee':
        try {
            if(!empty($data['id'])) {
                $stmt = $pdo->prepare("UPDATE hr4_employees SET full_name=?, email=?, role=?, department=?, salary_grade=?, base_salary=?, status=? WHERE id=?");
                $stmt->execute([$data['full_name'], $data['email'], $data['role'], $data['department'], $data['salary_grade'], $data['base_salary'], $data['status'], $data['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO hr4_employees (full_name, email, role, department, salary_grade, base_salary, hire_date) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$data['full_name'], $data['email'], $data['role'], $data['department'], $data['salary_grade'], $data['base_salary'], $data['hire_date']]);
            }
            echo json_encode(["status" => "success"]);
        } catch (PDOException $e) {
            // Check if error is related to duplicate email
            if ($e->getCode() == 23000) {
                echo json_encode(["status" => "error", "message" => "This email address is already registered to another employee."]);
            } else {
                echo json_encode(["status" => "error", "message" => "Database error: " . $e->getMessage()]);
            }
        }
        break;

    case 'delete_employee':
        try {
            $pdo->prepare("DELETE FROM hr4_employees WHERE id = ?")->execute([$data['id']]);
            echo json_encode(["status" => "success"]);
        } catch (Exception $e) {
            echo json_encode(["status" => "error", "message" => "Delete failed: " . $e->getMessage()]);
        }
        break;

    // --- PAYROLL ENGINE ---
    case 'get_payroll_runs':
        $stmt = $pdo->query("SELECT * FROM hr4_payroll_runs ORDER BY run_date DESC");
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;

    case 'run_payroll':
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO hr4_payroll_runs (period_start, period_end, run_date, total_gross, total_net, status) VALUES (?, ?, CURDATE(), 0, 0, 'Paid')");
            $stmt->execute([$data['period_start'], $data['period_end']]);
            $run_id = $pdo->lastInsertId();

            $employees = $pdo->query("SELECT * FROM hr4_employees WHERE status = 'Active'")->fetchAll();
            $batch_gross = 0; $batch_net = 0;

            foreach ($employees as $emp) {
                $basic = $emp['base_salary'] / 2; // Semi-monthly
                $sss = 500; $ph = 300; $pagibig = 100; $tax = $basic * 0.10;
                
                $hmo_deduct = 0;
                $hmo = $pdo->prepare("SELECT p.monthly_premium FROM hr4_employee_benefits eb JOIN hr4_benefits_plans p ON eb.plan_id = p.id WHERE eb.employee_id = ? AND eb.status = 'Active'");
                $hmo->execute([$emp['id']]);
                if($res = $hmo->fetch()) $hmo_deduct = $res['monthly_premium'] / 2;

                $net = $basic - ($sss + $ph + $pagibig + $tax + $hmo_deduct);
                $batch_gross += $basic; $batch_net += $net;

                $ps = $pdo->prepare("INSERT INTO hr4_payslips (payroll_run_id, employee_id, basic_pay, deduction_sss, deduction_philhealth, deduction_pagibig, deduction_tax, deduction_hmo, net_pay) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ps->execute([$run_id, $emp['id'], $basic, $sss, $ph, $pagibig, $tax, $hmo_deduct, $net]);
            }
            $pdo->prepare("UPDATE hr4_payroll_runs SET total_gross=?, total_net=? WHERE id=?")->execute([$batch_gross, $batch_net, $run_id]);
            $pdo->commit();
            echo json_encode(["status" => "success"]);
        } catch(Exception $e) {
            $pdo->rollBack();
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
        break;

    case 'get_run_details':
        $stmt = $pdo->prepare("SELECT p.*, e.full_name, e.department FROM hr4_payslips p JOIN hr4_employees e ON p.employee_id = e.id WHERE p.payroll_run_id = ?");
        $stmt->execute([$data['run_id']]);
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;

    case 'delete_payroll':
        try {
            $pdo->prepare("DELETE FROM hr4_payroll_runs WHERE id = ?")->execute([$data['id']]);
            echo json_encode(["status" => "success"]);
        } catch (Exception $e) {
            echo json_encode(["status" => "error", "message" => "Delete failed: " . $e->getMessage()]);
        }
        break;

    // --- BENEFITS ---
    case 'get_benefits':
        $stmt = $pdo->query("SELECT eb.*, e.full_name as name, p.plan_name as plan, p.coverage_amount FROM hr4_employee_benefits eb JOIN hr4_employees e ON eb.employee_id = e.id JOIN hr4_benefits_plans p ON eb.plan_id = p.id ORDER BY eb.enrollment_date DESC");
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;
        
    case 'enroll_benefit':
        try {
            $pdo->prepare("UPDATE hr4_employee_benefits SET status = 'Cancelled' WHERE employee_id = ?")->execute([$data['employee_id']]);
            $stmt = $pdo->prepare("INSERT INTO hr4_employee_benefits (employee_id, plan_id, enrollment_date, status) VALUES (?, ?, CURDATE(), 'Active')");
            $stmt->execute([$data['employee_id'], $data['plan_id']]);
            echo json_encode(["status" => "success"]);
        } catch (PDOException $e) {
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
        break;

    case 'cancel_benefit':
        try {
            $pdo->prepare("UPDATE hr4_employee_benefits SET status = 'Cancelled' WHERE id = ?")->execute([$data['id']]);
            echo json_encode(["status" => "success"]);
        } catch (PDOException $e) {
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
        break;

    // --- EMPLOYEE APP ENDPOINTS ---
    case 'get_my_payslips':
        $stmt = $pdo->prepare("SELECT p.*, r.period_start, r.period_end, r.run_date FROM hr4_payslips p JOIN hr4_payroll_runs r ON p.payroll_run_id = r.id WHERE p.employee_id = ? ORDER BY r.run_date DESC");
        $stmt->execute([$data['employee_id']]);
        echo json_encode(["status" => "success", "data" => $stmt->fetchAll()]);
        break;
    
    case 'get_my_benefits':
        $stmt = $pdo->prepare("SELECT eb.enrollment_date, p.plan_name, p.provider, p.coverage_amount FROM hr4_employee_benefits eb JOIN hr4_benefits_plans p ON eb.plan_id = p.id WHERE eb.employee_id = ? AND eb.status = 'Active'");
        $stmt->execute([$data['employee_id']]);
        echo json_encode(["status" => "success", "data" => $stmt->fetch()]);
        break;
}
?>
