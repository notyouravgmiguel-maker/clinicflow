<?php
require_once __DIR__ . '/../config/init.php';
\App\Tenant::requireModule('billing');
use App\Database;
require_once __DIR__ . '/../src/NotificationService.php';

header('Content-Type: application/json');
ini_set('display_errors', '0');
error_reporting(E_ALL);
ob_start();

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = new Database();
$conn = $db->getConnection();

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'create_invoice') {
    $patientId = $_POST['patient_id'] ?? '';
    $visitId   = $_POST['visit_id'] ?: null;
    $items     = $_POST['items'] ?? [];
    $subtotal  = $_POST['subtotal'] ?? 0;
    $tax       = $_POST['tax'] ?? 0;
    $total     = $_POST['total'] ?? 0;

    if (empty($patientId) || empty($items)) {
        echo json_encode(['success' => false, 'message' => 'Missing patient or items']);
        exit;
    }

    try {
        $conn->beginTransaction();

        $invoiceNumber = 'INV-' . strtoupper(substr(uniqid(), -6));
        $advance = (float)($_POST['advance_payment'] ?? 0);
        
        $status = 'unpaid';
        if ($advance > 0) {
            $status = ($advance >= $total) ? 'paid' : 'partial';
        }

        $stmt = $conn->prepare("INSERT INTO invoices (patient_id, visit_id, invoice_number, subtotal, tax, total, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$patientId, $visitId, $invoiceNumber, $subtotal, $tax, $total, $status]);
        $invoiceId = $conn->lastInsertId();
        
        if ($advance > 0) {
            $stmtPay = $conn->prepare("INSERT INTO payments (invoice_id, amount, payment_method, recorded_by) VALUES (?, ?, 'cash', ?)");
            $stmtPay->execute([$invoiceId, $advance, $_SESSION['user_id']]);
        }

        $stmtItem = $conn->prepare("INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?)");
        
        foreach ($items as $item) {
            $desc = $item['desc'] ?? '';
            $qty = (int)($item['qty'] ?? 1);
            $price = (float)($item['price'] ?? 0);
            $itemTotal = $qty * $price;
            
            if ($desc !== '' && $qty > 0) {
                $stmtItem->execute([$invoiceId, $desc, $qty, $price, $itemTotal]);
            }
        }

        $conn->commit();
        
        // Notification for invoice generation
        $stmtPat = $conn->prepare("SELECT first_name, last_name, phone, email FROM patients WHERE id = ?");
        $stmtPat->execute([$patientId]);
        $pat = $stmtPat->fetch(PDO::FETCH_ASSOC);
        if ($pat) {
            $msg = "A new invoice {$invoiceNumber} for GHS " . number_format((float)$total, 2) . " has been generated. Please proceed to billing.";
            if (!empty($pat['phone'])) {
                \App\NotificationService::sendSMS($pat['phone'], $msg, $patientId, $conn);
            }
            if (!empty($pat['email'])) {
                $html = \App\NotificationService::buildEmailBody($pat['first_name'], "Invoice Generated", "<p>{$msg}</p>");
                \App\NotificationService::sendEmail($pat['email'], $pat['first_name'] . ' ' . $pat['last_name'], "Invoice Generated", $html, $patientId, $conn);
            }
        }

        echo json_encode(['success' => true, 'invoice_id' => $invoiceId]);
    } catch (Exception $e) {
        $conn->rollBack();
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

if ($action === 'get_invoice') {
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) {
        echo json_encode(['success' => false, 'message' => 'Invalid ID']);
        exit;
    }

    $stmt = $conn->prepare("SELECT i.*, p.first_name, p.last_name, p.phone, COALESCE((SELECT SUM(amount) FROM payments WHERE invoice_id = i.id), 0) as advance FROM invoices i JOIN patients p ON i.patient_id = p.id WHERE i.id = ?");
    $stmt->execute([$id]);
    $invoice = $stmt->fetch(\PDO::FETCH_ASSOC);

    if (!$invoice) {
        echo json_encode(['success' => false, 'message' => 'Invoice not found']);
        exit;
    }

    $stmt = $conn->prepare("SELECT * FROM invoice_items WHERE invoice_id = ?");
    $stmt->execute([$id]);
    $items = $stmt->fetchAll(\PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'invoice' => $invoice, 'items' => $items]);
    exit;
}

if ($action === 'record_payment') {
    $invoiceId = $_POST['invoice_id'] ?? '';
    $amount = $_POST['amount'] ?? 0;
    $method = $_POST['payment_method'] ?? 'cash';
    $userId = $_SESSION['user_id'];

    if (!$invoiceId || !$amount) {
        echo json_encode(['success' => false, 'message' => 'Missing data']);
        exit;
    }

    try {
        $conn->beginTransaction();

        $stmt = $conn->prepare("INSERT INTO payments (invoice_id, amount, payment_method, recorded_by) VALUES (?, ?, ?, ?)");
        $stmt->execute([$invoiceId, $amount, $method, $userId]);

        // Update invoice status
        // A simple check: if paid amount >= total amount, status = paid.
        $stmt = $conn->prepare("SELECT total, (SELECT SUM(amount) FROM payments WHERE invoice_id = ?) as total_paid FROM invoices WHERE id = ?");
        $stmt->execute([$invoiceId, $invoiceId]);
        $inv = $stmt->fetch(\PDO::FETCH_ASSOC);

        $newStatus = 'partial';
        if ($inv['total_paid'] >= $inv['total']) {
            $newStatus = 'paid';
        }

        $stmt = $conn->prepare("UPDATE invoices SET status = ? WHERE id = ?");
        $stmt->execute([$newStatus, $invoiceId]);

        $conn->commit();
        
        // Notify patient of payment
        $stmt = $conn->prepare("SELECT p.id as patient_id, p.phone, p.email, p.first_name, p.last_name, i.invoice_number FROM invoices i JOIN patients p ON i.patient_id = p.id WHERE i.id = ?");
        $stmt->execute([$invoiceId]);
        $pat = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($pat) {
            $msg = "Dear {$pat['first_name']}, we have received your payment of " . number_format((float)$amount, 2) . " for Invoice {$pat['invoice_number']}. Thank you!";
            if (!empty($pat['phone'])) {
                \App\NotificationService::sendSMS($pat['phone'], $msg, $pat['patient_id'] ?? null, $conn);
            }
            if (!empty($pat['email'])) {
                $html = \App\NotificationService::buildEmailBody($pat['first_name'], "Payment Receipt", "<p>{$msg}</p>");
                \App\NotificationService::sendEmail($pat['email'], $pat['first_name'], "Payment Receipt", $html, $pat['patient_id'] ?? null, $conn);
            }
        }
        
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        $conn->rollBack();
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

if ($action === 'send_reminder') {
    $invoiceId = $_POST['invoice_id'] ?? '';
    if (!$invoiceId) {
        echo json_encode(['success' => false, 'message' => 'Missing data']);
        exit;
    }

    $stmt = $conn->prepare("SELECT i.*, p.first_name, p.last_name, p.phone, p.email, COALESCE((SELECT SUM(amount) FROM payments WHERE invoice_id = i.id), 0) as advance FROM invoices i JOIN patients p ON i.patient_id = p.id WHERE i.id = ?");
    $stmt->execute([$invoiceId]);
    $inv = $stmt->fetch(\PDO::FETCH_ASSOC);

    if ($inv) {
        $balance = $inv['total'] - $inv['advance'];
        if ($balance > 0) {
            $msg = "Dear {$inv['first_name']}, this is a friendly reminder that you have an outstanding balance of ₦" . number_format((float)$balance, 2) . " for Invoice {$inv['invoice_number']}. Thank you for choosing ClinicFlow!";
            
            if (!empty($inv['phone'])) {
                \App\NotificationService::sendSMS($inv['phone'], $msg, $inv['patient_id'], $conn);
            }
            if (!empty($inv['email'])) {
                $html = \App\NotificationService::buildEmailBody($inv['first_name'], "Payment Reminder", "<p>{$msg}</p>");
                \App\NotificationService::sendEmail($inv['email'], $inv['first_name'], "Payment Reminder", $html, $inv['patient_id'], $conn);
            }
            echo json_encode(['success' => true]);
            exit;
        } else {
            echo json_encode(['success' => false, 'message' => 'Invoice is fully paid']);
            exit;
        }
    }
    echo json_encode(['success' => false, 'message' => 'Invoice not found']);
    ob_end_flush();
    exit;
}


if ($action === 'update_invoice') {
    $invoiceId = (int)($_POST['invoice_id'] ?? 0);
    $items     = $_POST['edit_items'] ?? [];
    $subtotal  = (float)($_POST['subtotal'] ?? 0);
    $tax       = (float)($_POST['tax'] ?? 0);
    $total     = (float)($_POST['total'] ?? 0);
    // advance is explicitly submitted — null means "don't touch payments"
    $advanceRaw = $_POST['advance'] ?? null;
    $newAdvance = $advanceRaw !== null ? max(0, (float)$advanceRaw) : null;

    if (!$invoiceId || empty($items)) {
        echo json_encode(['success' => false, 'message' => 'Missing invoice ID or items']);
        exit;
    }

    try {
        $conn->beginTransaction();

        // Delete all existing items for this invoice and re-insert
        $stmt = $conn->prepare("DELETE FROM invoice_items WHERE invoice_id = ?");
        $stmt->execute([$invoiceId]);

        $stmtItem = $conn->prepare("INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?)");
        foreach ($items as $item) {
            $desc      = trim($item['desc'] ?? '');
            $qty       = (int)($item['qty'] ?? 1);
            $price     = (float)($item['price'] ?? 0);
            $lineTotal = $qty * $price;
            if ($desc !== '' && $qty > 0) {
                $stmtItem->execute([$invoiceId, $desc, $qty, $price, $lineTotal]);
            }
        }

        // Update invoice totals
        $stmt = $conn->prepare("UPDATE invoices SET subtotal = ?, tax = ?, total = ? WHERE id = ?");
        $stmt->execute([$subtotal, $tax, $total, $invoiceId]);

        // If the caller supplied a new advance value, reconcile the payments table:
        // delete all existing payments and insert one consolidated record for the new amount.
        if ($newAdvance !== null) {
            $stmt = $conn->prepare("DELETE FROM payments WHERE invoice_id = ?");
            $stmt->execute([$invoiceId]);

            if ($newAdvance > 0) {
                $stmt = $conn->prepare("INSERT INTO payments (invoice_id, amount, payment_method, recorded_by) VALUES (?, ?, 'cash', ?)");
                $stmt->execute([$invoiceId, $newAdvance, $_SESSION['user_id']]);
            }
            $totalPaid = $newAdvance;
        } else {
            // No advance change — read current total paid from payments
            $stmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) as total_paid FROM payments WHERE invoice_id = ?");
            $stmt->execute([$invoiceId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            $totalPaid = (float)$row['total_paid'];
        }

        // Derive status from the (possibly updated) total paid vs new total
        $newStatus = 'unpaid';
        if ($totalPaid > 0) {
            $newStatus = ($totalPaid >= $total) ? 'paid' : 'partial';
        }

        $stmt = $conn->prepare("UPDATE invoices SET status = ? WHERE id = ?");
        $stmt->execute([$newStatus, $invoiceId]);

        $conn->commit();
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        $conn->rollBack();
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

$output = ob_get_clean();
echo json_encode(['success' => false, 'message' => 'Invalid action']);
