<?php
require_once __DIR__ . '/../config/init.php';
\App\Tenant::requireModule('billing');
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'staff' && empty($_SESSION['is_system']))) {
    header("Location: ../login.php");
    exit;
}

$db = new Database();
$conn = $db->getConnection();

// Fetch all patients for the dropdown
$stmt = $conn->query("SELECT id, first_name, last_name, phone FROM patients ORDER BY first_name ASC");
$patientsList = $stmt->fetchAll(\PDO::FETCH_ASSOC);

// Fetch all invoices with payment sums
$stmt = $conn->query("
    SELECT i.*, p.first_name, p.last_name, p.phone,
           DATE_FORMAT(i.created_at, '%b %d, %Y') as date_fmt,
           COALESCE((SELECT SUM(amount) FROM payments WHERE invoice_id = i.id), 0) as advance
    FROM invoices i
    JOIN patients p ON i.patient_id = p.id
    ORDER BY i.created_at DESC
    LIMIT 100
");
$invoices = $stmt->fetchAll(\PDO::FETCH_ASSOC);

// Fetch all active services
$stmt = $conn->query("SELECT * FROM services WHERE is_active = 1 ORDER BY category, name");
$servicesList = $stmt->fetchAll(\PDO::FETCH_ASSOC);

// Fetch pending visits to alert staff
// For example, patients who had a visit today but no invoice yet
$stmt = $conn->query("
    SELECT v.id as visit_id, p.id as patient_id, p.first_name, p.last_name, DATE_FORMAT(v.visit_date, '%h:%i %p') as time_fmt
    FROM visits v
    JOIN patients p ON v.patient_id = p.id
    LEFT JOIN invoices i ON i.visit_id = v.id
    WHERE DATE(v.visit_date) = CURDATE() AND i.id IS NULL
");
$pendingVisits = $stmt->fetchAll(\PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>Billing & Invoices - Staff</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet"/>
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    colors: {
                        primary: "#006c49", "on-primary": "#ffffff", surface: "#f7f9fb", background: "#f7f9fb",
                        "surface-variant": "#e0e3e5", "on-surface": "#191c1e", "on-surface-variant": "#3c4a42",
                        "secondary-container": "#6df5e1", "on-secondary-container": "#006f64",
                        error: "#ba1a1a", "surface-container-low": "#f2f4f6", "outline-variant": "#bbcabf"
                    },
                    fontFamily: { body: ["Inter"], display: ["Manrope"] }
                }
            }
        }
    </script>
    <style>
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .hide-scrollbar::-webkit-scrollbar { display: none; }
        .hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="bg-background text-on-surface font-body min-h-screen flex antialiased overflow-hidden">
    <?php require_once __DIR__ . '/../partials/staff_nav.php'; ?>

    <!-- Main Content Wrapper -->
    <main class="flex-1 flex flex-col md:ml-[280px] h-screen overflow-hidden bg-background relative">
        <header class="flex justify-between items-center px-8 py-4 bg-surface border-b border-surface-variant shrink-0 z-40">
            <div>
                <h1 class="text-2xl font-display font-bold text-primary">Billing &amp; Invoices</h1>
                <p class="text-sm text-on-surface-variant mt-0.5">Manage patient invoices and record payments</p>
            </div>
            <button onclick="openInvoiceModal()" class="bg-primary text-on-primary px-5 py-2.5 rounded-lg font-bold text-sm hover:bg-primary/90 transition-colors flex items-center gap-2 shadow-sm">
                <span class="material-symbols-outlined text-[18px]">add</span>
                Create Invoice
            </button>
        </header>

        <div class="flex-1 overflow-y-auto p-8 relative">
            
            <?php if(!empty($pendingVisits)): ?>
            <!-- Alert for Pending Invoices -->
            <div class="mb-8 bg-error/10 border border-error/20 rounded-xl p-5 shadow-sm">
                <h2 class="text-sm font-bold text-error flex items-center gap-2 mb-3">
                    <span class="material-symbols-outlined text-[18px]">warning</span>
                    Pending Invoices (Consultations Completed Today)
                </h2>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <?php foreach($pendingVisits as $pv): ?>
                        <div class="bg-surface rounded-lg p-3 border border-error/20 flex justify-between items-center">
                            <div>
                                <p class="font-bold text-sm text-on-surface"><?php echo htmlspecialchars($pv['first_name'] . ' ' . $pv['last_name']); ?></p>
                                <p class="text-xs text-on-surface-variant">Visit Time: <?php echo $pv['time_fmt']; ?></p>
                            </div>
                            <button onclick="openInvoiceModal(<?php echo $pv['patient_id']; ?>, <?php echo $pv['visit_id']; ?>)" class="text-primary hover:bg-primary/10 p-1.5 rounded-full transition-colors" title="Generate Invoice">
                                <span class="material-symbols-outlined text-[20px]">receipt_long</span>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Invoices List -->
            <div class="bg-surface rounded-xl border border-surface-variant shadow-sm overflow-hidden flex flex-col">
                <div class="grid grid-cols-12 gap-2 px-4 py-3 border-b border-surface-variant bg-surface-container-low font-bold text-[11px] text-on-surface-variant uppercase tracking-wider">
                    <div class="col-span-2">Invoice #</div>
                    <div class="col-span-2">Patient</div>
                    <div class="col-span-1">Date</div>
                    <div class="col-span-2">Total</div>
                    <div class="col-span-2 text-primary">Advance</div>
                    <div class="col-span-1 text-error">Balance</div>
                    <div class="col-span-1">Status</div>
                    <div class="col-span-1 text-right">Action</div>
                </div>
                
                <div class="divide-y divide-surface-variant" id="invoiceListContainer">
                    <?php foreach($invoices as $inv): 
                        $balance = max(0, $inv['total'] - $inv['advance']);
                    ?>
                        <div class="grid grid-cols-12 gap-2 px-4 py-3 items-center hover:bg-surface-container-low/50 transition-colors">
                            <div class="col-span-2 font-mono text-sm font-bold text-primary">#<?php echo htmlspecialchars($inv['invoice_number']); ?></div>
                            <div class="col-span-2">
                                <p class="font-bold text-sm text-on-surface truncate"><?php echo htmlspecialchars($inv['first_name'] . ' ' . $inv['last_name']); ?></p>
                                <p class="text-xs text-on-surface-variant"><?php echo htmlspecialchars($inv['phone'] ?: 'No Phone'); ?></p>
                            </div>
                            <div class="col-span-1 text-[11px] text-on-surface-variant"><?php echo htmlspecialchars($inv['date_fmt']); ?></div>
                            <div class="col-span-2 font-bold text-sm">₦<?php echo number_format($inv['total'], 2); ?></div>
                            <div class="col-span-2 font-bold text-sm text-primary">₦<?php echo number_format($inv['advance'], 2); ?></div>
                            <div class="col-span-1 font-bold text-sm <?php echo $balance > 0 ? 'text-error' : 'text-on-surface-variant'; ?>">₦<?php echo number_format($balance, 2); ?></div>
                            <div class="col-span-1">
                                <?php 
                                    $statusClass = "bg-surface-variant text-on-surface-variant";
                                    if($inv['status'] === 'paid') $statusClass = "bg-secondary-container/50 text-on-secondary-container";
                                    if($inv['status'] === 'partial') $statusClass = "bg-orange-100 text-orange-800";
                                    if($inv['status'] === 'unpaid') $statusClass = "bg-error/10 text-error";
                                ?>
                                <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-bold uppercase tracking-wider <?php echo $statusClass; ?>">
                                    <?php echo $inv['status']; ?>
                                </span>
                            </div>
                            <div class="col-span-1 flex justify-end gap-1">
                                <button onclick="openEditModal(<?php echo $inv['id']; ?>)" class="text-on-surface-variant hover:text-amber-600 transition-colors p-1" title="Edit Invoice">
                                    <span class="material-symbols-outlined text-[20px]">edit</span>
                                </button>
                                <button onclick="viewInvoice(<?php echo $inv['id']; ?>)" class="text-on-surface-variant hover:text-primary transition-colors p-1" title="View / Pay">
                                    <span class="material-symbols-outlined text-[20px]">visibility</span>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    
                    <?php if(empty($invoices)): ?>
                        <div class="p-8 text-center text-on-surface-variant text-sm">No invoices found. Create one to get started.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <!-- Create Invoice Modal (Slideover) -->
    <div id="invoiceModal" class="fixed inset-0 bg-on-surface/20 z-50 flex justify-end transform transition-all duration-300 opacity-0 pointer-events-none">
        <div class="w-[500px] h-full bg-surface border-l border-surface-variant shadow-2xl flex flex-col transform translate-x-full transition-transform duration-300" id="invoiceModalContent">
            <div class="p-6 border-b border-surface-variant flex justify-between items-center bg-surface-bright shrink-0">
                <h2 class="text-xl font-display font-bold text-primary">New Invoice</h2>
                <button onclick="closeInvoiceModal()" class="text-on-surface-variant hover:bg-surface-container p-1 rounded-full transition-colors">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto p-6 space-y-6">
                <form id="createInvoiceForm" onsubmit="submitInvoice(event)">
                    <input type="hidden" name="action" value="create_invoice">
                    <input type="hidden" id="modalVisitId" name="visit_id" value="">
                    
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">Patient *</label>
                            <select id="modalPatientId" name="patient_id" required class="w-full px-3 py-2 border border-surface-variant rounded-lg bg-surface text-sm focus:outline-none focus:border-primary transition-colors">
                                <option value="">Select a patient...</option>
                                <?php foreach($patientsList as $p): ?>
                                    <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['first_name'] . ' ' . $p['last_name'] . ' (' . $p['phone'] . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <div class="flex justify-between items-center mb-1.5">
                                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider">Line Items *</label>
                                <button type="button" onclick="addInvoiceItem()" class="text-primary text-xs font-bold hover:underline flex items-center gap-1">
                                    <span class="material-symbols-outlined text-[14px]">add</span> Add Item
                                </button>
                            </div>
                            
                            <div id="invoiceItems" class="space-y-2">
                                <!-- Default item -->
                                <div class="flex gap-2 items-start invoice-item-row">
                                    <select name="items[0][desc]" onchange="updatePrice(this)" required class="flex-1 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface">
                                        <option value="">-- Select Service --</option>
                                        <?php foreach($servicesList as $s): ?>
                                            <option value="<?php echo htmlspecialchars($s['name']); ?>" data-price="<?php echo $s['price']; ?>"><?php echo htmlspecialchars($s['name']); ?></option>
                                        <?php endforeach; ?>
                                        <option value="Custom Service">Custom Service (Type description)</option>
                                    </select>
                                    <input type="number" name="items[0][qty]" value="1" min="1" oninput="calcTotal()" required class="w-16 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface text-center qty-input">
                                    <input type="number" name="items[0][price]" placeholder="Price" min="0" step="0.01" oninput="calcTotal()" required class="w-24 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface price-input">
                                    <button type="button" onclick="removeInvoiceItem(this)" class="p-2 text-error hover:bg-error/10 rounded-lg transition-colors mt-0.5">
                                        <span class="material-symbols-outlined text-[18px]">delete</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="pt-4 border-t border-surface-variant">
                            <div class="flex justify-between items-center mb-2">
                                <span class="text-sm font-semibold text-on-surface-variant">Subtotal</span>
                                <span class="text-sm font-bold text-on-surface" id="dispSubtotal">₦0.00</span>
                                <input type="hidden" name="subtotal" id="inpSubtotal" value="0">
                            </div>
                            <div class="flex justify-between items-center mb-4">
                                <span class="text-sm font-semibold text-on-surface-variant flex items-center gap-2">Tax <input type="number" name="tax" id="inpTax" value="0" min="0" step="0.01" oninput="calcTotal()" class="w-16 px-2 py-0.5 border border-surface-variant rounded text-xs"></span>
                                <span class="text-sm font-bold text-on-surface" id="dispTax">₦0.00</span>
                            </div>
                            <div class="flex justify-between items-center text-lg mb-4">
                                <span class="font-bold text-on-surface">Total</span>
                                <span class="font-display font-bold text-primary" id="dispTotal">₦0.00</span>
                                <input type="hidden" name="total" id="inpTotal" value="0">
                            </div>
                            
                            <!-- Initial Payment Option -->
                            <div class="bg-surface-container-low p-3 rounded-lg border border-surface-variant">
                                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2">Initial Advance Payment (₦)</label>
                                <input type="number" name="advance_payment" id="inpAdvance" value="0" min="0" step="0.01" oninput="calcTotal()" class="w-full px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface mb-2">
                                <div class="flex justify-between items-center text-sm font-bold">
                                    <span class="text-error">Balance Remaining</span>
                                    <span class="text-error" id="dispBalance">₦0.00</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mt-8 flex gap-3">
                        <button type="button" onclick="closeInvoiceModal()" class="flex-1 px-4 py-2 border border-outline-variant text-on-surface rounded-lg font-bold text-sm hover:bg-surface-container transition-colors">Cancel</button>
                        <button type="submit" id="submitInvoiceBtn" class="flex-1 px-4 py-2 bg-primary text-on-primary rounded-lg font-bold text-sm hover:bg-primary/90 transition-colors">Save Invoice</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- View Invoice / Pay Modal -->
    <div id="viewModal" class="fixed inset-0 bg-on-surface/20 z-50 flex justify-center items-center transform transition-all duration-300 opacity-0 pointer-events-none">
        <div class="w-[600px] max-h-[90vh] bg-surface rounded-2xl shadow-2xl flex flex-col transform scale-95 transition-transform duration-300" id="viewModalContent">
            <div class="p-6 border-b border-surface-variant flex justify-between items-center shrink-0">
                <h2 class="text-xl font-display font-bold text-primary" id="viewInvNumber">Invoice</h2>
                <button onclick="closeViewModal()" class="text-on-surface-variant hover:bg-surface-container p-1 rounded-full transition-colors">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto p-8" id="viewInvBody">
                <div class="flex justify-center my-10">
                    <span class="material-symbols-outlined animate-spin text-primary text-3xl">sync</span>
                </div>
            </div>
            <div class="p-6 border-t border-surface-variant shrink-0 bg-surface-bright flex gap-3" id="viewInvFooter">
                <button type="button" onclick="window.print()" class="px-4 py-2 border border-outline-variant text-on-surface rounded-lg font-bold text-sm hover:bg-surface-container transition-colors flex items-center gap-2">
                    <span class="material-symbols-outlined text-[18px]">print</span> Print
                </button>
                <div class="flex-1"></div>
                <!-- Dynamic Pay Button will be injected here if unpaid -->
            </div>
        </div>
    </div>

    <!-- Edit Invoice Modal (Slideover) -->
    <div id="editInvoiceModal" class="fixed inset-0 bg-on-surface/20 z-50 flex justify-end transform transition-all duration-300 opacity-0 pointer-events-none">
        <div class="w-[500px] h-full bg-surface border-l border-surface-variant shadow-2xl flex flex-col transform translate-x-full transition-transform duration-300" id="editInvoiceModalContent">
            <div class="p-6 border-b border-surface-variant flex justify-between items-center bg-surface-bright shrink-0">
                <h2 class="text-xl font-display font-bold text-amber-700" id="editModalTitle">Edit Invoice</h2>
                <button onclick="closeEditModal()" class="text-on-surface-variant hover:bg-surface-container p-1 rounded-full transition-colors">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto p-6" id="editModalBody">
                <div class="flex justify-center my-10">
                    <span class="material-symbols-outlined animate-spin text-primary text-3xl">sync</span>
                </div>
            </div>
        </div>
    </div>

    <script>
        let itemIndex = 1;
        let editItemIndex = 200;

        // ---- Edit Invoice Modal ----
        function openEditModal(id) {
            document.getElementById('editModalTitle').textContent = 'Edit Invoice';
            document.getElementById('editModalBody').innerHTML = `<div class="flex justify-center my-10"><span class="material-symbols-outlined animate-spin text-primary text-3xl">sync</span></div>`;
            document.getElementById('editInvoiceModal').classList.remove('opacity-0', 'pointer-events-none');
            setTimeout(() => document.getElementById('editInvoiceModalContent').classList.remove('translate-x-full'), 10);

            fetch(`../api/billing_actions.php?action=get_invoice&id=${id}`)
                .then(r => r.json())
                .then(data => {
                    if (!data.success) throw new Error(data.message);
                    renderEditForm(data.invoice, data.items);
                })
                .catch(err => {
                    document.getElementById('editModalBody').innerHTML = `<p class="text-error text-center py-10">${err.message || 'Failed to load'}</p>`;
                });
        }

        function closeEditModal() {
            document.getElementById('editInvoiceModalContent').classList.add('translate-x-full');
            setTimeout(() => document.getElementById('editInvoiceModal').classList.add('opacity-0', 'pointer-events-none'), 300);
        }

        function renderEditForm(inv, items) {
            document.getElementById('editModalTitle').textContent = 'Edit Invoice #' + inv.invoice_number;
            editItemIndex = 200;
            let itemsHtml = '';
            items.forEach((it, i) => {
                const idx = editItemIndex++;
                let optionsHtml = '<option value="">-- Select Service --</option>';
                servicesList.forEach(s => {
                    const sel = s.name === it.description ? 'selected' : '';
                    optionsHtml += `<option value="${s.name}" data-price="${s.price}" ${sel}>${s.name}</option>`;
                });
                const matchedService = servicesList.find(s => s.name === it.description);
                if (!matchedService) {
                    optionsHtml += `<option value="${it.description}" selected>${it.description}</option>`;
                }
                optionsHtml += '<option value="Custom Service">Custom Service (Type description)</option>';
                itemsHtml += `
                    <div class="flex gap-2 items-start edit-item-row">
                        <input type="hidden" name="edit_items[${idx}][item_id]" value="${it.id}">
                        <select name="edit_items[${idx}][desc]" onchange="updateEditPrice(this)" required class="flex-1 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface">${optionsHtml}</select>
                        <input type="number" name="edit_items[${idx}][qty]" value="${it.quantity}" min="1" oninput="calcEditTotal()" required class="w-16 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface text-center edit-qty-input">
                        <input type="number" name="edit_items[${idx}][price]" value="${it.unit_price}" min="0" step="0.01" oninput="calcEditTotal()" required class="w-24 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface edit-price-input">
                        <button type="button" onclick="removeEditItem(this)" class="p-2 text-error hover:bg-error/10 rounded-lg transition-colors mt-0.5">
                            <span class="material-symbols-outlined text-[18px]">delete</span>
                        </button>
                    </div>`;
            });

            document.getElementById('editModalBody').innerHTML = `
                <form id="editInvoiceForm" onsubmit="submitEditInvoice(event)">
                    <input type="hidden" name="action" value="update_invoice">
                    <input type="hidden" name="invoice_id" value="${inv.id}">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-1.5">Patient</label>
                            <p class="px-3 py-2 bg-surface-container-low rounded-lg text-sm font-bold text-on-surface border border-surface-variant">${inv.first_name} ${inv.last_name}</p>
                        </div>
                        <div>
                            <div class="flex justify-between items-center mb-1.5">
                                <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider">Line Items *</label>
                                <button type="button" onclick="addEditItem()" class="text-primary text-xs font-bold hover:underline flex items-center gap-1">
                                    <span class="material-symbols-outlined text-[14px]">add</span> Add Item
                                </button>
                            </div>
                            <div id="editInvoiceItems" class="space-y-2">${itemsHtml}</div>
                        </div>
                        <div class="pt-4 border-t border-surface-variant">
                            <div class="flex justify-between items-center mb-2">
                                <span class="text-sm font-semibold text-on-surface-variant">Subtotal</span>
                                <span class="text-sm font-bold text-on-surface" id="editDispSubtotal">₦0.00</span>
                                <input type="hidden" name="subtotal" id="editInpSubtotal" value="0">
                            </div>
                            <div class="flex justify-between items-center mb-4">
                                <span class="text-sm font-semibold text-on-surface-variant flex items-center gap-2">Tax <input type="number" name="tax" id="editInpTax" value="${inv.tax}" min="0" step="0.01" oninput="calcEditTotal()" class="w-16 px-2 py-0.5 border border-surface-variant rounded text-xs"></span>
                                <span class="text-sm font-bold text-on-surface" id="editDispTax">₦0.00</span>
                            </div>
                            <div class="flex justify-between items-center text-lg mb-4">
                                <span class="font-bold text-on-surface">Total</span>
                                <span class="font-display font-bold text-primary" id="editDispTotal">₦0.00</span>
                                <input type="hidden" name="total" id="editInpTotal" value="0">
                            </div>
                        </div>
                        <!-- Advance & Balance -->
                        <div class="bg-surface-container-low p-3 rounded-lg border border-surface-variant">
                            <label class="block text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2">Total Advance Paid (₦)</label>
                            <input type="number" name="advance" id="editInpAdvance" value="${parseFloat(inv.advance).toFixed(2)}" min="0" step="0.01" oninput="calcEditTotal()" class="w-full px-3 py-2 border border-surface-variant rounded-lg text-sm bg-surface mb-3">
                            <div class="flex justify-between items-center font-bold">
                                <span class="text-error text-sm">Balance Remaining</span>
                                <span class="text-error text-sm" id="editDispBalance">₦0.00</span>
                            </div>
                        </div>
                        <div class="mt-4 flex gap-3">
                            <button type="button" onclick="closeEditModal()" class="flex-1 px-4 py-2 border border-outline-variant text-on-surface rounded-lg font-bold text-sm hover:bg-surface-container transition-colors">Cancel</button>
                            <button type="submit" id="submitEditBtn" class="flex-1 px-4 py-2 bg-amber-600 text-white rounded-lg font-bold text-sm hover:bg-amber-700 transition-colors">Save Changes</button>
                        </div>
                    </div>
                </form>`;
            calcEditTotal();
        }

        function updateEditPrice(selectEl) {
            const priceInput = selectEl.parentElement.querySelector('.edit-price-input');
            if (selectEl.value === 'Custom Service') {
                const desc = prompt('Enter custom service description:');
                if (desc) { const opt = document.createElement('option'); opt.value = desc; opt.textContent = desc; opt.selected = true; selectEl.appendChild(opt); }
                else { selectEl.selectedIndex = 0; }
                priceInput.value = '';
            } else {
                const sel = selectEl.options[selectEl.selectedIndex];
                priceInput.value = sel && sel.dataset.price ? sel.dataset.price : '';
            }
            calcEditTotal();
        }

        function addEditItem() {
            const container = document.getElementById('editInvoiceItems');
            const row = document.createElement('div');
            row.className = 'flex gap-2 items-start edit-item-row';
            let optionsHtml = '<option value="">-- Select Service --</option>';
            servicesList.forEach(s => { optionsHtml += `<option value="${s.name}" data-price="${s.price}">${s.name}</option>`; });
            optionsHtml += '<option value="Custom Service">Custom Service (Type description)</option>';
            row.innerHTML = `
                <input type="hidden" name="edit_items[${editItemIndex}][item_id]" value="">
                <select name="edit_items[${editItemIndex}][desc]" onchange="updateEditPrice(this)" required class="flex-1 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface">${optionsHtml}</select>
                <input type="number" name="edit_items[${editItemIndex}][qty]" value="1" min="1" oninput="calcEditTotal()" required class="w-16 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface text-center edit-qty-input">
                <input type="number" name="edit_items[${editItemIndex}][price]" placeholder="Price" min="0" step="0.01" oninput="calcEditTotal()" required class="w-24 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface edit-price-input">
                <button type="button" onclick="removeEditItem(this)" class="p-2 text-error hover:bg-error/10 rounded-lg transition-colors mt-0.5"><span class="material-symbols-outlined text-[18px]">delete</span></button>`;
            container.appendChild(row);
            editItemIndex++;
        }

        function removeEditItem(btn) { btn.parentElement.remove(); calcEditTotal(); }

        function calcEditTotal() {
            let subtotal = 0;
            document.querySelectorAll('.edit-item-row').forEach(row => {
                const qty   = parseFloat(row.querySelector('.edit-qty-input').value) || 0;
                const price = parseFloat(row.querySelector('.edit-price-input').value) || 0;
                subtotal += qty * price;
            });
            const taxEl = document.getElementById('editInpTax');
            const tax   = taxEl ? parseFloat(taxEl.value) || 0 : 0;
            const total = subtotal + tax;
            const advEl = document.getElementById('editInpAdvance');
            const advance = advEl ? Math.min(parseFloat(advEl.value) || 0, total) : 0;
            const balance = Math.max(0, total - advance);

            const set = (id, val) => { const el = document.getElementById(id); if (el) el[el.tagName === 'INPUT' ? 'value' : 'textContent'] = val; };
            set('editInpSubtotal',  subtotal.toFixed(2));
            set('editInpTotal',     total.toFixed(2));
            set('editDispSubtotal', '₦' + subtotal.toFixed(2));
            set('editDispTax',      '₦' + tax.toFixed(2));
            set('editDispTotal',    '₦' + total.toFixed(2));
            set('editDispBalance',  '₦' + balance.toFixed(2));
        }

        async function submitEditInvoice(e) {
            e.preventDefault();
            const btn = document.getElementById('submitEditBtn');
            const orig = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<span class="material-symbols-outlined animate-spin text-[18px]">sync</span> Saving...`;
            try {
                const fd   = new FormData(e.target);
                const res  = await fetch('../api/billing_actions.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Failed to save');
                alert('Invoice updated successfully.');
                window.location.reload();
            } catch (err) {
                alert(err.message || 'An error occurred.');
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        }


        function openInvoiceModal(patientId = '', visitId = '') {
            document.getElementById('modalPatientId').value = patientId;
            document.getElementById('modalVisitId').value = visitId;
            document.getElementById('invoiceModal').classList.remove('opacity-0', 'pointer-events-none');
            setTimeout(() => {
                document.getElementById('invoiceModalContent').classList.remove('translate-x-full');
            }, 10);
        }

        function closeInvoiceModal() {
            document.getElementById('invoiceModalContent').classList.add('translate-x-full');
            setTimeout(() => {
                document.getElementById('invoiceModal').classList.add('opacity-0', 'pointer-events-none');
            }, 300);
        }

        const servicesList = <?php echo json_encode($servicesList); ?>;
        
        function updatePrice(selectEl) {
            const priceInput = selectEl.parentElement.querySelector('.price-input');
            if (selectEl.value === 'Custom Service') {
                const desc = prompt("Enter custom service description:");
                if(desc) {
                    const opt = document.createElement('option');
                    opt.value = desc;
                    opt.textContent = desc;
                    opt.selected = true;
                    selectEl.appendChild(opt);
                } else {
                    selectEl.selectedIndex = 0;
                }
                priceInput.value = '';
            } else {
                const selectedOpt = selectEl.options[selectEl.selectedIndex];
                if(selectedOpt && selectedOpt.dataset.price) {
                    priceInput.value = selectedOpt.dataset.price;
                } else {
                    priceInput.value = '';
                }
            }
            calcTotal();
        }

        function addInvoiceItem() {
            const container = document.getElementById('invoiceItems');
            const row = document.createElement('div');
            row.className = 'flex gap-2 items-start invoice-item-row';
            
            let optionsHtml = '<option value="">-- Select Service --</option>';
            servicesList.forEach(s => {
                optionsHtml += `<option value="${s.name}" data-price="${s.price}">${s.name}</option>`;
            });
            optionsHtml += '<option value="Custom Service">Custom Service (Type description)</option>';

            row.innerHTML = `
                <select name="items[${itemIndex}][desc]" onchange="updatePrice(this)" required class="flex-1 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface">
                    ${optionsHtml}
                </select>
                <input type="number" name="items[${itemIndex}][qty]" value="1" min="1" oninput="calcTotal()" required class="w-16 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface text-center qty-input">
                <input type="number" name="items[${itemIndex}][price]" placeholder="Price" min="0" step="0.01" oninput="calcTotal()" required class="w-24 px-3 py-2 border border-surface-variant rounded flex text-sm bg-surface price-input">
                <button type="button" onclick="removeInvoiceItem(this)" class="p-2 text-error hover:bg-error/10 rounded-lg transition-colors mt-0.5">
                    <span class="material-symbols-outlined text-[18px]">delete</span>
                </button>
            `;
            container.appendChild(row);
            itemIndex++;
        }

        function removeInvoiceItem(btn) {
            btn.parentElement.remove();
            calcTotal();
        }

        function calcTotal() {
            let subtotal = 0;
            document.querySelectorAll('.invoice-item-row').forEach(row => {
                const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
                const price = parseFloat(row.querySelector('.price-input').value) || 0;
                subtotal += (qty * price);
            });
            const tax = parseFloat(document.getElementById('inpTax').value) || 0;
            const total = subtotal + tax;

            document.getElementById('inpSubtotal').value = subtotal.toFixed(2);
            document.getElementById('inpTotal').value = total.toFixed(2);

            document.getElementById('dispSubtotal').textContent = '₦' + subtotal.toFixed(2);
            document.getElementById('dispTax').textContent = '₦' + tax.toFixed(2);
            document.getElementById('dispTotal').textContent = '₦' + total.toFixed(2);
            
            let advance = parseFloat(document.getElementById('inpAdvance').value) || 0;
            let balance = Math.max(0, total - advance);
            document.getElementById('dispBalance').textContent = '₦' + balance.toFixed(2);
        }

        async function submitInvoice(e) {
            e.preventDefault();
            const btn = document.getElementById('submitInvoiceBtn');
            const originalText = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<span class="material-symbols-outlined animate-spin text-[18px]">sync</span> Saving...`;

            try {
                const fd = new FormData(e.target);
                const res = await fetch('../api/billing_actions.php', { method: 'POST', body: fd });
                const data = await res.json();
                if(!data.success) throw new Error(data.message || 'Failed to save');
                
                alert("Invoice created successfully.");
                window.location.reload();
            } catch (err) {
                alert(err.message || "An error occurred.");
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        }

        // --- View & Pay Invoice logic ---
        function closeViewModal() {
            document.getElementById('viewModalContent').classList.remove('scale-100');
            document.getElementById('viewModalContent').classList.add('scale-95');
            setTimeout(() => {
                document.getElementById('viewModal').classList.add('opacity-0', 'pointer-events-none');
            }, 300);
        }

        async function viewInvoice(id) {
            document.getElementById('viewInvBody').innerHTML = `<div class="flex justify-center my-10"><span class="material-symbols-outlined animate-spin text-primary text-3xl">sync</span></div>`;
            document.getElementById('viewInvFooter').innerHTML = `<button type="button" onclick="window.print()" class="px-4 py-2 border border-outline-variant text-on-surface rounded-lg font-bold text-sm hover:bg-surface-container transition-colors flex items-center gap-2"><span class="material-symbols-outlined text-[18px]">print</span> Print</button><div class="flex-1"></div>`;
            document.getElementById('viewInvNumber').textContent = "Loading...";
            
            document.getElementById('viewModal').classList.remove('opacity-0', 'pointer-events-none');
            setTimeout(() => {
                document.getElementById('viewModalContent').classList.remove('scale-95');
                document.getElementById('viewModalContent').classList.add('scale-100');
            }, 10);

            try {
                const res = await fetch(`../api/billing_actions.php?action=get_invoice&id=${id}`);
                const data = await res.json();
                if(!data.success) throw new Error(data.message);

                const inv = data.invoice;
                const items = data.items;

                document.getElementById('viewInvNumber').textContent = "Invoice #" + inv.invoice_number;

                let itemsHtml = items.map(it => `
                    <div class="flex justify-between py-2 border-b border-surface-variant last:border-0">
                        <div class="text-sm">
                            <p class="font-bold text-on-surface">${it.description}</p>
                            <p class="text-xs text-on-surface-variant">Qty: ${it.quantity} @ ₦${it.unit_price}</p>
                        </div>
                        <div class="text-sm font-bold text-on-surface">₦${it.total_price}</div>
                    </div>
                `).join('');

                let statusBadge = '';
                if(inv.status === 'paid') statusBadge = `<span class="bg-secondary-container/50 text-on-secondary-container px-3 py-1 rounded text-xs font-bold uppercase">PAID</span>`;
                else if(inv.status === 'unpaid') statusBadge = `<span class="bg-error/10 text-error px-3 py-1 rounded text-xs font-bold uppercase">UNPAID</span>`;
                else statusBadge = `<span class="bg-surface-variant text-on-surface-variant px-3 py-1 rounded text-xs font-bold uppercase">${inv.status}</span>`;

                const clinicName = <?php echo json_encode($GLOBALS['CLINIC']['name'] ?? 'ClinicFlow'); ?>;
                const clinicAddress = <?php echo json_encode($GLOBALS['CLINIC']['address'] ?? ''); ?>;
                const clinicPhone = <?php echo json_encode($GLOBALS['CLINIC']['phone'] ?? ''); ?>;
                const clinicEmail = <?php echo json_encode($GLOBALS['CLINIC']['email'] ?? ''); ?>;
                const clinicWhatsApp = <?php echo json_encode($GLOBALS['CLINIC']['whatsapp'] ?? ''); ?>;

                document.getElementById('viewInvBody').innerHTML = `
                    <div class="mb-8 border-b border-surface-variant pb-6 text-center">
                        <h2 class="text-2xl font-bold text-primary mb-1">${clinicName}</h2>
                        ${clinicAddress ? `<p class="text-sm text-on-surface-variant">${clinicAddress}</p>` : ''}
                        <div class="text-sm text-on-surface-variant mt-2 flex flex-wrap justify-center gap-x-4 gap-y-1">
                            ${clinicPhone ? `<span>📞 ${clinicPhone}</span>` : ''}
                            ${clinicWhatsApp ? `<span>💬 WA: ${clinicWhatsApp}</span>` : ''}
                            ${clinicEmail ? `<span>✉️ ${clinicEmail}</span>` : ''}
                        </div>
                    </div>
                    <div class="flex justify-between items-start mb-8">
                        <div>
                            <h3 class="font-bold text-lg text-on-surface">Patient: ${inv.first_name} ${inv.last_name}</h3>
                            <p class="text-sm text-on-surface-variant">${inv.phone || 'No Phone'}</p>
                            <p class="text-sm text-on-surface-variant mt-2">Date: ${inv.created_at}</p>
                        </div>
                        <div>${statusBadge}</div>
                    </div>
                    <div class="bg-surface-container-low rounded-lg p-4 mb-6">
                        <h4 class="font-bold text-xs uppercase text-on-surface-variant tracking-wider mb-3 border-b border-surface-variant pb-2">Line Items</h4>
                        ${itemsHtml}
                    </div>
                    <div class="flex justify-end">
                        <div class="w-64 space-y-2">
                            <div class="flex justify-between text-sm text-on-surface-variant"><span>Subtotal</span><span>₦${inv.subtotal}</span></div>
                            <div class="flex justify-between text-sm text-on-surface-variant border-b border-surface-variant pb-2"><span>Tax</span><span>₦${inv.tax}</span></div>
                            <div class="flex justify-between text-lg font-bold text-on-surface"><span>Total Charged</span><span>₦${inv.total}</span></div>
                            ${inv.advance > 0 ? `<div class="flex justify-between text-sm font-bold text-primary"><span>Advance Paid</span><span>- ₦${parseFloat(inv.advance).toFixed(2)}</span></div>` : ''}
                            <div class="flex justify-between text-xl font-display font-bold text-error border-t border-surface-variant pt-2 mt-2"><span>Balance Due</span><span>₦${Math.max(0, inv.total - inv.advance).toFixed(2)}</span></div>
                        </div>
                    </div>
                `;

                if(inv.status !== 'paid') {
                    const remaining = Math.max(0, inv.total - inv.advance).toFixed(2);
                    const payBtnHtml = `
                        <button onclick="sendReminder(${inv.id})" class="px-4 py-2 border border-orange-300 text-orange-700 bg-orange-50 rounded-lg font-bold text-sm hover:bg-orange-100 transition-colors flex items-center gap-2 mr-2">
                            <span class="material-symbols-outlined text-[18px]">notifications_active</span> Send Reminder
                        </button>
                        <button onclick="recordPayment(${inv.id}, ${remaining})" class="px-5 py-2 bg-primary text-on-primary rounded-lg font-bold text-sm hover:bg-primary/90 transition-colors flex items-center gap-2">
                            <span class="material-symbols-outlined text-[18px]">payments</span> Record Payment
                        </button>
                    `;
                    document.getElementById('viewInvFooter').innerHTML += payBtnHtml;
                }

            } catch (err) {
                document.getElementById('viewInvBody').innerHTML = `<p class="text-error text-center py-10">${err.message || 'Failed to load invoice'}</p>`;
            }
        }

        async function recordPayment(invoiceId, amount) {
            const method = prompt("Enter payment method (cash, card, transfer):", "cash");
            if(!method) return;
            
            try {
                const fd = new FormData();
                fd.append('action', 'record_payment');
                fd.append('invoice_id', invoiceId);
                fd.append('amount', amount);
                fd.append('payment_method', method.toLowerCase());

                const res = await fetch('../api/billing_actions.php', { method: 'POST', body: fd });
                const data = await res.json();
                if(!data.success) throw new Error(data.message || 'Payment failed');

                alert("Payment recorded successfully!");
                window.location.reload();
            } catch (err) {
                alert(err.message || "An error occurred.");
            }
        }

        async function sendReminder(invoiceId) {
            if(!confirm("Send a payment reminder SMS/Email to this patient?")) return;
            
            try {
                const fd = new FormData();
                fd.append('action', 'send_reminder');
                fd.append('invoice_id', invoiceId);
                const res = await fetch('../api/billing_actions.php', { method: 'POST', body: fd });
                const data = await res.json();
                if(data.success) {
                    alert('Reminder sent successfully!');
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (err) {
                alert('Failed to send reminder.');
            }
        }
    </script>
</body>
</html>
