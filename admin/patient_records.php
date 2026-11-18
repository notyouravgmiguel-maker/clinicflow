<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) {
    die("Unauthorized");
}

$patientId = $_GET['id'] ?? 0;

$db = new Database();
$conn = $db->getConnection();

$stmt = $conn->prepare("SELECT * FROM patients WHERE id = ?");
$stmt->execute([$patientId]);
$patient = $stmt->fetch(\PDO::FETCH_ASSOC);

if (!$patient) die("Patient not found");

$stmt = $conn->prepare("
    SELECT a.appointment_date, a.clinical_notes, u.name as doctor_name
    FROM appointments a
    JOIN users u ON a.doctor_id = u.id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date DESC
");
$stmt->execute([$patientId]);
$records = $stmt->fetchAll(\PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Patient Records - <?php echo htmlspecialchars($patient['first_name']); ?></title>
    <style>
        body { font-family: sans-serif; padding: 20px; background: #F8FAFC; }
        .card { background: white; padding: 20px; border-radius: 8px; max-width: 800px; margin: 0 auto; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .record { border-bottom: 1px solid #ddd; padding: 10px 0; }
        .btn { display: inline-block; padding: 8px 12px; background: #0EA5E9; color: white; text-decoration: none; border-radius: 4px; margin-bottom: 20px; }
    </style>
</head>
<body>
    <div class="card">
        <a href="dashboard.php" class="btn">&larr; Back to Dashboard</a>
        <h2>Records for <?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></h2>
        <p><strong>Email:</strong> <?php echo htmlspecialchars($patient['email']); ?></p>
        <p><strong>Phone:</strong> <?php echo htmlspecialchars($patient['phone']); ?></p>
        <p><strong>DOB:</strong> <?php echo htmlspecialchars($patient['dob']); ?></p>
        
        <h3>Consultation History</h3>
        <?php if(empty($records)): ?>
            <p>No historical records found.</p>
        <?php else: ?>
            <?php foreach($records as $r): ?>
                <div class="record">
                    <p><strong>Date:</strong> <?php echo htmlspecialchars($r['appointment_date']); ?> | <strong>Doctor:</strong> <?php echo htmlspecialchars($r['doctor_name']); ?></p>
                    <p><strong>Notes:</strong><br> <?php echo nl2br(htmlspecialchars($r['clinical_notes'])); ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</body>
</html>
