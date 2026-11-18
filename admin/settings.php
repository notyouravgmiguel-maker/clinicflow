<?php
require_once __DIR__ . '/../config/init.php';
use App\Database;

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && empty($_SESSION['is_system']))) { header("Location: ../login.php"); exit; }
$db = new Database(); $conn = $db->getConnection();

$settings = [];
try {
    $stmt = $conn->query("SELECT setting_key, setting_value FROM clinic_settings");
    while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (\Exception $e) {}

$sms_balance = "Not Configured";
if(!empty($settings['sms_api_key'])) {
    $ch = curl_init('https://app.multitexter.com/v2/app/balance');
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $settings['sms_api_key'],
        'Accept: application/json'
    ]);
    $result = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
} elseif(!empty($settings['sms_email']) && !empty($settings['sms_password'])) {
    $data = array("email" => $settings['sms_email'], "password" => $settings['sms_password']);
    $data_string = json_encode($data);
    $ch = curl_init('https://app.multitexter.com/v2/app/getbalance');
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_POSTFIELDS, $data_string);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json','Content-Length: ' . strlen($data_string)));
    $result = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
}

if(isset($result) && $result) {
        $res_array = json_decode($result, true);
        if(isset($res_array['amount'])) {
            $sms_balance = $res_array['amount'] . " Units";
        } elseif(isset($res_array['userbalance']['amount'])) {
            $sms_balance = $res_array['userbalance']['amount'] . " Units";
        } elseif(isset($res_array['status']) && $res_array['status'] == 1 && isset($res_array['data']['balance'])) {
            $sms_balance = $res_array['data']['balance'] . " Units";
        } elseif(isset($res_array['balance'])) {
             $sms_balance = $res_array['balance'] . " Units";
        } elseif(isset($res_array['msg'])) {
             $sms_balance = $res_array['msg'];
        } elseif(isset($res_array['message'])) {
             $sms_balance = $res_array['message'] . " (Check Credentials or use API Key)";
        } else {
             $sms_balance = "Unknown Format: " . strip_tags($result);
        }
    } elseif(isset($err)) {
        $sms_balance = "API Error: " . ($err ? $err : 'Unreachable');
    }
$services = [];
try {
    $services = $conn->query("SELECT * FROM services ORDER BY category, name")->fetchAll(\PDO::FETCH_ASSOC);
} catch (\Exception $e) {}
?>
<!DOCTYPE html>
<html class="light" lang="en">
<head>
<meta charset="utf-8"/><meta content="width=device-width,initial-scale=1.0" name="viewport"/>
<title>Clinic Settings — ClinicFlow Admin</title>
<script src="https://cdn.tailwindcss.com?plugins=forms"></script>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Manrope:wght@600;700&display=swap" rel="stylesheet"/>
<script>tailwind.config={theme:{extend:{colors:{"primary":"#006c49","on-primary":"#ffffff","surface":"#f7f9fb","background":"#f7f9fb","surface-variant":"#e0e3e5","on-surface":"#191c1e","on-surface-variant":"#3c4a42","secondary-container":"#6df5e1","error-container":"#ffdad6","error":"#ba1a1a","surface-container-low":"#f2f4f6","surface-container-high":"#e6e8ea","surface-bright":"#ffffff","tertiary-fixed":"#d3e4fe","tertiary":"#505f76","secondary":"#006b5f"},fontFamily:{body:["Inter"],display:["Manrope"]}}}}</script>
<style>.material-symbols-outlined{font-variation-settings:'FILL' 0,'wght' 400,'GRAD' 0,'opsz' 24;}</style>
</head>
<body class="bg-background text-on-surface font-body min-h-screen flex">
<?php require_once __DIR__.'/../partials/admin_nav.php'; ?>

<div class="flex-1 md:ml-[280px] p-8">
<div class="max-w-4xl mx-auto space-y-8">
  
  <div>
    <h1 class="text-3xl font-display font-bold">Settings</h1>
    <p class="text-on-surface-variant mt-1">Manage global clinic configuration and service prices</p>
  </div>

  <?php if(isset($_GET['success'])): ?>
    <div class="bg-secondary-container/20 border border-secondary-container/50 px-4 py-3 rounded-lg text-sm text-on-secondary-container font-semibold flex items-center gap-2">
        <span class="material-symbols-outlined text-[18px]">check_circle</span> Settings updated successfully.
    </div>
  <?php endif; ?>

  <div class="bg-surface border border-surface-variant rounded-xl shadow-sm overflow-hidden">
    <div class="p-6 border-b border-surface-variant bg-surface-bright flex items-center gap-2">
        <span class="material-symbols-outlined text-primary">tune</span>
        <h2 class="text-lg font-bold">General Configuration</h2>
    </div>
    <form method="POST" action="../api/admin_settings.php" class="p-6 space-y-6">
        <input type="hidden" name="action" value="update_settings">
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div>
                <label class="block text-sm font-semibold mb-1">Clinic Name</label>
                <input type="text" name="clinic_name" value="<?php echo htmlspecialchars($settings['clinic_name'] ?? ''); ?>" placeholder="e.g. Brita View Eye Clinic" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1">Currency Symbol</label>
                <input type="text" name="currency_symbol" value="<?php echo htmlspecialchars($settings['currency_symbol'] ?? 'N'); ?>" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-semibold mb-1">Clinic Address</label>
                <input type="text" name="clinic_address" value="<?php echo htmlspecialchars($settings['clinic_address'] ?? ''); ?>" placeholder="e.g. 122 Hospital Road Adjacent Acquinas college gate Akure" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1">Clinic Phone</label>
                <input type="text" name="clinic_phone" value="<?php echo htmlspecialchars($settings['clinic_phone'] ?? ''); ?>" placeholder="e.g. 0803 3583 037" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1">Clinic WhatsApp</label>
                <input type="text" name="clinic_whatsapp" value="<?php echo htmlspecialchars($settings['clinic_whatsapp'] ?? ''); ?>" placeholder="e.g. 0803 3583 037" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1">Clinic Email</label>
                <input type="email" name="clinic_email" value="<?php echo htmlspecialchars($settings['clinic_email'] ?? ''); ?>" placeholder="e.g. britaview@yahoo.co.uk" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1">Emergency Contact</label>
                <input type="text" name="emergency_contact" value="<?php echo htmlspecialchars($settings['emergency_contact'] ?? ''); ?>" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1">Opening Time</label>
                <input type="time" name="opening_time" value="<?php echo htmlspecialchars($settings['opening_time'] ?? '08:00'); ?>" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
            </div>
            <div>
                <label class="block text-sm font-semibold mb-1">Closing Time</label>
                <input type="time" name="closing_time" value="<?php echo htmlspecialchars($settings['closing_time'] ?? '18:00'); ?>" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
            </div>
            <div class="md:col-span-2">
                <label class="block text-sm font-semibold mb-1">Total Consultation Rooms</label>
                <input type="number" name="total_rooms" value="<?php echo htmlspecialchars($settings['total_rooms'] ?? '5'); ?>" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                <p class="text-xs text-on-surface-variant mt-1">Used to calculate capacity metrics.</p>
            </div>
        </div>

        <div class="flex justify-end pt-4 border-t border-surface-variant">
            <button type="submit" class="px-6 py-2 bg-primary text-on-primary rounded-lg font-bold hover:bg-primary/90 transition-colors">Save Settings</button>
        </div>
    </form>
  </div>

  <div class="bg-surface border border-surface-variant rounded-xl shadow-sm overflow-hidden">
    <div class="p-6 border-b border-surface-variant bg-surface-bright flex items-center justify-between">
        <div class="flex items-center gap-2">
            <span class="material-symbols-outlined text-primary">notifications_active</span>
            <h2 class="text-lg font-bold">Notifications &amp; APIs</h2>
        </div>
        <div class="flex items-center gap-2 text-sm font-bold bg-secondary-container/20 text-on-secondary-container px-3 py-1.5 rounded-lg border border-secondary-container/30">
            <span class="material-symbols-outlined text-[18px]">sms</span>
            SMS Balance: <?php echo htmlspecialchars($sms_balance); ?>
        </div>
    </div>
    <form method="POST" action="../api/admin_settings.php" class="p-6 space-y-8">
        <input type="hidden" name="action" value="update_settings">
        
        <!-- SMS Config -->
        <div>
            <h3 class="text-sm font-bold uppercase tracking-wider text-on-surface-variant mb-4 border-b border-surface-variant pb-2">MultiTexter SMS API</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-semibold mb-1">Enable SMS?</label>
                    <select name="sms_enabled" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                        <option value="0" <?php echo ($settings['sms_enabled']??'0')=='0'?'selected':''; ?>>No (Disabled)</option>
                        <option value="1" <?php echo ($settings['sms_enabled']??'0')=='1'?'selected':''; ?>>Yes (Enabled)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">Sender Name</label>
                    <input type="text" name="sms_sender_name" value="<?php echo htmlspecialchars($settings['sms_sender_name'] ?? ''); ?>" placeholder="e.g. ClinicFlow" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">Account Email</label>
                    <input type="email" name="sms_email" value="<?php echo htmlspecialchars($settings['sms_email'] ?? ''); ?>" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">Account Password</label>
                    <input type="password" name="sms_password" value="<?php echo htmlspecialchars($settings['sms_password'] ?? ''); ?>" placeholder="••••••••" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-semibold mb-1 text-primary">API Key (Recommended over Email/Password)</label>
                    <input type="password" name="sms_api_key" value="<?php echo htmlspecialchars($settings['sms_api_key'] ?? ''); ?>" placeholder="Bearer Token..." class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                    <p class="text-xs text-on-surface-variant mt-1">Get this from your Multitexter Dashboard. If provided, Email/Password are ignored.</p>
                </div>
            </div>
        </div>

        <!-- Email Config -->
        <div>
            <h3 class="text-sm font-bold uppercase tracking-wider text-on-surface-variant mb-4 border-b border-surface-variant pb-2">SMTP Email API</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-semibold mb-1">Enable Email?</label>
                    <select name="email_enabled" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                        <option value="0" <?php echo ($settings['email_enabled']??'0')=='0'?'selected':''; ?>>No (Disabled)</option>
                        <option value="1" <?php echo ($settings['email_enabled']??'0')=='1'?'selected':''; ?>>Yes (Enabled)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">SMTP Host</label>
                    <input type="text" name="email_host" value="<?php echo htmlspecialchars($settings['email_host'] ?? ''); ?>" placeholder="smtp.gmail.com" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">SMTP Username</label>
                    <input type="text" name="email_username" value="<?php echo htmlspecialchars($settings['email_username'] ?? ''); ?>" placeholder="youremail@gmail.com" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">SMTP Password</label>
                    <input type="password" name="email_password" value="<?php echo htmlspecialchars($settings['email_password'] ?? ''); ?>" placeholder="••••••••" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">SMTP Port</label>
                    <input type="text" name="email_port" value="<?php echo htmlspecialchars($settings['email_port'] ?? '465'); ?>" placeholder="465 or 587" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                </div>
                <div>
                    <label class="block text-sm font-semibold mb-1">Sender Email</label>
                    <input type="email" name="email_sender" value="<?php echo htmlspecialchars($settings['email_sender'] ?? ''); ?>" placeholder="no-reply@clinic.com" class="w-full px-4 py-2 border border-surface-variant rounded-lg bg-surface">
                </div>
            </div>
        </div>

        <div class="flex justify-end pt-4 border-t border-surface-variant">
            <button type="submit" class="px-6 py-2 bg-primary text-on-primary rounded-lg font-bold hover:bg-primary/90 transition-colors">Save API Settings</button>
        </div>
    </form>
  </div>

  <div class="bg-surface border border-surface-variant rounded-xl shadow-sm overflow-hidden">
    <div class="p-6 border-b border-surface-variant bg-surface-bright flex items-center justify-between">
        <h2 class="text-lg font-bold flex items-center gap-2"><span class="material-symbols-outlined text-primary">payments</span> Service Price List</h2>
    </div>
    
    <form method="POST" action="../api/admin_settings.php" class="p-4 bg-surface-container-low border-b border-surface-variant flex gap-3 flex-wrap items-end">
        <input type="hidden" name="action" value="add_service">
        <div class="flex-1 min-w-[200px]">
            <label class="block text-xs font-semibold mb-1">New Service Name</label>
            <input type="text" name="name" required class="w-full px-3 py-2 border border-surface-variant rounded-lg text-sm bg-surface">
        </div>
        <div class="w-40">
            <label class="block text-xs font-semibold mb-1">Category</label>
            <select name="category" class="w-full px-3 py-2 border border-surface-variant rounded-lg text-sm bg-surface">
                <option value="consultation">Consultation</option>
                <option value="lenses">Lenses</option>
                <option value="frames">Frames</option>
                <option value="medication">Medication</option>
                <option value="procedure">Procedure</option>
                <option value="lab">Lab Test</option>
                <option value="other">Other</option>
            </select>
        </div>
        <div class="w-32">
            <label class="block text-xs font-semibold mb-1">Price (<?php echo $settings['currency_symbol']??'GHS'; ?>)</label>
            <input type="number" step="0.01" name="price" required class="w-full px-3 py-2 border border-surface-variant rounded-lg text-sm bg-surface">
        </div>
        <button type="submit" class="px-4 py-2 bg-secondary text-white rounded-lg font-bold text-sm h-[38px] flex items-center hover:bg-secondary/90">Add</button>
    </form>

    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-surface-bright text-xs text-on-surface-variant uppercase border-b border-surface-variant">
                <tr>
                    <th class="px-6 py-3 font-bold">Service</th>
                    <th class="px-6 py-3 font-bold">Category</th>
                    <th class="px-6 py-3 font-bold">Price</th>
                    <th class="px-6 py-3 font-bold">Status</th>
                    <th class="px-6 py-3 font-bold">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-surface-variant">
                <?php foreach($services as $s): ?>
                <tr class="hover:bg-secondary-container/5 transition-colors <?php echo !$s['is_active'] ? 'opacity-50' : ''; ?>">
                    <td class="px-6 py-3 font-semibold"><?php echo htmlspecialchars($s['name']); ?></td>
                    <td class="px-6 py-3 capitalize text-on-surface-variant"><?php echo htmlspecialchars($s['category']); ?></td>
                    <td class="px-6 py-3 font-bold text-primary"><?php echo ($settings['currency_symbol']??'GHS').' '.number_format($s['price'],2); ?></td>
                    <td class="px-6 py-3">
                        <span class="px-2 py-1 text-xs rounded font-semibold <?php echo $s['is_active'] ? 'bg-secondary-container/40 text-on-secondary-container' : 'bg-surface-variant text-on-surface-variant'; ?>">
                            <?php echo $s['is_active'] ? 'Active' : 'Disabled'; ?>
                        </span>
                    </td>
                    <td class="px-6 py-3">
                        <form method="POST" action="../api/admin_settings.php">
                            <input type="hidden" name="action" value="toggle_service">
                            <input type="hidden" name="service_id" value="<?php echo $s['id']; ?>">
                            <button type="submit" class="px-3 py-1 rounded border border-surface-variant text-xs font-bold hover:bg-surface-variant transition-colors">
                                <?php echo $s['is_active'] ? 'Disable' : 'Enable'; ?>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
  </div>

  <!-- FACTORY RESET -->
  <div class="bg-error-container border border-error/20 rounded-xl shadow-sm overflow-hidden mt-8">
      <div class="p-6 border-b border-error/20 flex items-center gap-2 text-error">
          <span class="material-symbols-outlined">warning</span>
          <h2 class="text-lg font-bold">Danger Zone: Factory Reset</h2>
      </div>
      <div class="p-6">
          <p class="text-error font-semibold mb-4">This action will PERMANENTLY DELETE ALL patient records, appointments, billing history, and clinical data. Staff, Doctor, and System accounts will be preserved.</p>
          <button onclick="document.getElementById('resetModal').classList.remove('hidden')" class="px-6 py-2 bg-error text-white rounded-lg font-bold hover:bg-error/90 transition-colors">
              Factory Reset System
          </button>
      </div>
  </div>

</div>
</div>

<!-- Reset Modal -->
<div id="resetModal" class="fixed inset-0 bg-black/60 z-50 hidden flex items-center justify-center">
    <div class="bg-surface p-8 rounded-xl max-w-md w-full shadow-2xl border-2 border-error">
        <h3 class="text-2xl font-bold text-error mb-2">Are you absolutely sure?</h3>
        <p class="text-on-surface-variant mb-6 font-semibold">Type <span class="font-bold text-error bg-error-container px-2 py-0.5 rounded">DELETE</span> to confirm.</p>
        <form method="POST" action="../api/admin_settings.php">
            <input type="hidden" name="action" value="factory_reset">
            <input type="text" id="deleteConfirm" class="w-full px-4 py-2 border border-surface-variant rounded-lg mb-6 text-center font-bold" oninput="document.getElementById('resetBtn').disabled = this.value !== 'DELETE';" placeholder="Type DELETE here">
            <div class="flex justify-end gap-4">
                <button type="button" onclick="document.getElementById('resetModal').classList.add('hidden')" class="px-6 py-2 bg-surface-variant text-on-surface rounded-lg font-bold">Cancel</button>
                <button type="submit" id="resetBtn" disabled class="px-6 py-2 bg-error text-white rounded-lg font-bold disabled:opacity-50 disabled:cursor-not-allowed">Delete All Data</button>
            </div>
        </form>
    </div>
</div>

</body>
</html>
