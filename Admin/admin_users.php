<?php
require_once __DIR__ . '/auth_admin.php';
require_once __DIR__ . '/db.php';

$page_title    = 'Manage Users';
$page_subtitle = 'Add, edit, activate or deactivate user accounts';
$current_page  = 'admin_users';

$success = $error = '';

// POST: Add user
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['add_user'])) {
    $username  = trim($_POST['username']);
    $full_name = trim($_POST['full_name']);
    $role      = $_POST['role'];
    $password  = $_POST['password'];
    $status    = $_POST['status'] ?? 'active';

    if (!$username || !$full_name || !$role || !$password) {
        $error = "All fields are required.";
    } else {
        try {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $conn->prepare("INSERT INTO users (username, password, full_name, role, status) VALUES (?,?,?,?,?)");
            $stmt->execute([$username, $hash, $full_name, $role, $status]);
            $success = "User '{$full_name}' added successfully.";
        } catch (Exception $e) {
            $error = str_contains($e->getMessage(), 'Duplicate') ? "Username already exists." : $e->getMessage();
        }
    }
}

// POST: Toggle status
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['toggle_status'])) {
    $uid        = (int)$_POST['user_id'];
    $new_status = $_POST['new_status'];
    if ($uid !== (int)$_SESSION['user_id']) {
        try {
            $conn->prepare("UPDATE users SET status=? WHERE id=?")->execute([$new_status, $uid]);
            $success = "User status updated.";
        } catch (Exception $e) { $error = $e->getMessage(); }
    } else {
        $error = "You cannot deactivate your own account.";
    }
}

// POST: Reset password
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['reset_password'])) {
    $uid      = (int)$_POST['user_id'];
    $new_pass = $_POST['new_password'];
    if (strlen($new_pass) < 6) {
        $error = "Password must be at least 6 characters.";
    } else {
        try {
            $hash = password_hash($new_pass, PASSWORD_BCRYPT);
            $conn->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hash, $uid]);
            $success = "Password reset successfully.";
        } catch (Exception $e) { $error = $e->getMessage(); }
    }
}

// Filter
$filter_role   = $_GET['role'] ?? 'all';
$filter_status = $_GET['status'] ?? 'all';
$search        = trim($_GET['search'] ?? '');

$where = "WHERE 1=1";
if ($filter_role !== 'all')   $where .= " AND role=" . $conn->quote($filter_role);
if ($filter_status !== 'all') $where .= " AND status=" . $conn->quote($filter_status);
if ($search) $where .= " AND (username LIKE " . $conn->quote('%'.$search.'%') . " OR full_name LIKE " . $conn->quote('%'.$search.'%') . ")";

$users = [];
try {
    $users = $conn->query("SELECT * FROM users $where ORDER BY role, full_name")->fetchAll();
} catch (Exception $e) {}

$roles = ['Information Desk','Doctor','Laboratory','Treatment Room','Pharmacy','Administrator'];
$roleColors = ['Information Desk'=>'#0EA5E9','Doctor'=>'#6366F1','Laboratory'=>'#10B981','Treatment Room'=>'#F59E0B','Pharmacy'=>'#14B8A6','Administrator'=>'#EF4444'];

require_once __DIR__ . '/header.php';
?>

<?php if ($success): ?><div class="alert alert-success animate-1"><i class="fas fa-check-circle"></i><?php echo $success; ?></div><?php endif; ?>
<?php if ($error):   ?><div class="alert alert-danger animate-1"><i class="fas fa-exclamation-circle"></i><?php echo $error; ?></div><?php endif; ?>

<!-- FILTER + ADD -->
<div class="panel animate-2" style="margin-bottom:1.5rem">
    <div class="panel-body" style="padding:1rem 1.5rem">
        <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem">
            <form method="GET" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
                <select name="role" class="form-select" style="padding:.5rem 1rem;font-size:.875rem;width:180px" onchange="this.form.submit()">
                    <option value="all" <?php echo $filter_role==='all'?'selected':''; ?>>All Roles</option>
                    <?php foreach ($roles as $r): ?>
                    <option value="<?php echo $r; ?>" <?php echo $filter_role===$r?'selected':''; ?>><?php echo $r; ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="status" class="form-select" style="padding:.5rem 1rem;font-size:.875rem;width:140px" onchange="this.form.submit()">
                    <option value="all" <?php echo $filter_status==='all'?'selected':''; ?>>All Status</option>
                    <option value="active" <?php echo $filter_status==='active'?'selected':''; ?>>Active</option>
                    <option value="inactive" <?php echo $filter_status==='inactive'?'selected':''; ?>>Inactive</option>
                </select>
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search name or username..." class="form-input" style="padding:.5rem 1rem;font-size:.875rem;width:220px">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i></button>
                <?php if ($search||$filter_role!=='all'||$filter_status!=='all'): ?>
                <a href="admin_users.php" class="btn btn-secondary btn-sm"><i class="fas fa-times"></i></a>
                <?php endif; ?>
            </form>
            <button onclick="document.getElementById('addModal').classList.add('active')" class="btn btn-primary btn-sm"><i class="fas fa-user-plus"></i> Add User</button>
        </div>
    </div>
</div>

<!-- USERS TABLE -->
<div class="panel animate-3">
    <div class="panel-header">
        <div class="panel-title"><i class="fas fa-users"></i> Users (<?php echo count($users); ?>)</div>
    </div>
    <?php if (empty($users)): ?>
        <div class="empty-state"><i class="fas fa-users"></i><p>No users found</p></div>
    <?php else: ?>
    <div style="overflow-x:auto">
        <table class="data-table">
            <thead><tr><th>#</th><th>Full Name</th><th>Username</th><th>Role</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($users as $i=>$u):
                $col = $roleColors[$u['role']] ?? '#64748B';
                $isSelf = (int)$u['id'] === (int)$_SESSION['user_id'];
            ?>
            <tr>
                <td style="font-family:'JetBrains Mono',monospace;color:#94A3B8;font-size:.8rem"><?php echo $i+1; ?></td>
                <td>
                    <div style="display:flex;align-items:center;gap:.75rem">
                        <div style="width:36px;height:36px;border-radius:10px;background:<?php echo $col; ?>22;display:flex;align-items:center;justify-content:center;color:<?php echo $col; ?>;font-weight:800;font-size:.875rem;flex-shrink:0"><?php echo strtoupper(substr($u['full_name'],0,2)); ?></div>
                        <div>
                            <div style="font-weight:700;font-size:.875rem"><?php echo htmlspecialchars($u['full_name']); ?></div>
                            <?php if ($isSelf): ?><div style="font-size:.7rem;color:#EF4444;font-weight:600">You</div><?php endif; ?>
                        </div>
                    </div>
                </td>
                <td style="font-family:'JetBrains Mono',monospace;font-size:.85rem;color:#475569"><?php echo htmlspecialchars($u['username']); ?></td>
                <td><span style="background:<?php echo $col; ?>22;color:<?php echo $col; ?>;padding:.25rem .75rem;border-radius:20px;font-size:.72rem;font-weight:700"><?php echo htmlspecialchars($u['role']); ?></span></td>
                <td><span class="badge badge-<?php echo $u['status']; ?>"><?php echo ucfirst($u['status']); ?></span></td>
                <td><span class="time-mono"><?php echo date('M d, Y', strtotime($u['created_at'])); ?></span></td>
                <td>
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        <!-- Reset Password -->
                        <button onclick="openResetModal(<?php echo $u['id']; ?>,'<?php echo htmlspecialchars($u['full_name'],ENT_QUOTES); ?>')" class="btn btn-warning btn-xs"><i class="fas fa-key"></i></button>
                        <!-- Toggle Status -->
                        <?php if (!$isSelf): ?>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Change status of this user?')">
                            <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                            <input type="hidden" name="new_status" value="<?php echo $u['status']==='active'?'inactive':'active'; ?>">
                            <button type="submit" name="toggle_status" class="btn <?php echo $u['status']==='active'?'btn-danger':'btn-green'; ?> btn-xs">
                                <i class="fas <?php echo $u['status']==='active'?'fa-ban':'fa-check'; ?>"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- ADD USER MODAL -->
<div class="modal-overlay" id="addModal">
    <div class="modal">
        <div class="modal-header">
            <span class="modal-title"><i class="fas fa-user-plus" style="color:#EF4444"></i> Add New User</span>
            <button class="modal-close" onclick="document.getElementById('addModal').classList.remove('active')"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST">
            <div class="form-grid" style="grid-template-columns:1fr 1fr;margin-bottom:1rem">
                <div class="form-group full">
                    <label class="form-label">Full Name <span class="req">*</span></label>
                    <input type="text" name="full_name" class="form-input" placeholder="Juan Dela Cruz" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Username <span class="req">*</span></label>
                    <input type="text" name="username" class="form-input" placeholder="juan_delacruz" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Password <span class="req">*</span></label>
                    <input type="password" name="password" class="form-input" placeholder="Min. 6 characters" required minlength="6">
                </div>
                <div class="form-group">
                    <label class="form-label">Role <span class="req">*</span></label>
                    <select name="role" class="form-select" required>
                        <option value="">Select Role</option>
                        <?php foreach ($roles as $r): ?>
                        <option value="<?php echo $r; ?>"><?php echo $r; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="form-actions" style="border:none;padding:0;margin:0">
                <button type="button" onclick="document.getElementById('addModal').classList.remove('active')" class="btn btn-secondary">Cancel</button>
                <button type="submit" name="add_user" class="btn btn-primary"><i class="fas fa-save"></i> Add User</button>
            </div>
        </form>
    </div>
</div>

<!-- RESET PASSWORD MODAL -->
<div class="modal-overlay" id="resetModal">
    <div class="modal">
        <div class="modal-header">
            <span class="modal-title"><i class="fas fa-key" style="color:#F59E0B"></i> Reset Password</span>
            <button class="modal-close" onclick="document.getElementById('resetModal').classList.remove('active')"><i class="fas fa-times"></i></button>
        </div>
        <form method="POST">
            <input type="hidden" name="user_id" id="resetUserId">
            <p style="margin-bottom:1.25rem;color:#475569">Resetting password for: <strong id="resetUserName"></strong></p>
            <div class="form-group" style="margin-bottom:1.5rem">
                <label class="form-label">New Password <span class="req">*</span></label>
                <input type="password" name="new_password" class="form-input" placeholder="Min. 6 characters" required minlength="6">
            </div>
            <div class="form-actions" style="border:none;padding:0;margin:0">
                <button type="button" onclick="document.getElementById('resetModal').classList.remove('active')" class="btn btn-secondary">Cancel</button>
                <button type="submit" name="reset_password" class="btn btn-warning"><i class="fas fa-key"></i> Reset Password</button>
            </div>
        </form>
    </div>
</div>

<script>
function openResetModal(id, name) {
    document.getElementById('resetUserId').value = id;
    document.getElementById('resetUserName').textContent = name;
    document.getElementById('resetModal').classList.add('active');
}
document.querySelectorAll('.modal-overlay').forEach(m => {
    m.addEventListener('click', function(e) {
        if (e.target === this) this.classList.remove('active');
    });
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>