<?php
session_start();

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

// Handle login submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once 'database.php';
    
    $username = mysqli_real_escape_string($conn, $_POST['username']);
    $password = $_POST['password'];
    $role = mysqli_real_escape_string($conn, $_POST['role']);
    
    $query = "SELECT * FROM users WHERE username = '$username' AND role = '$role' AND status = 'active'";
    $result = mysqli_query($conn, $query);
    
    if ($result && mysqli_num_rows($result) === 1) {
        $user = mysqli_fetch_assoc($result);
        
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            
            $user_id = $user['id'];
            $log_query = "INSERT INTO activity_logs (user_id, action, timestamp) VALUES ('$user_id', 'User logged in', NOW())";
            mysqli_query($conn, $log_query);
            
            switch ($user['role']) {
                case 'Information Desk':
                    header("Location: Information/dashboard.php");
                    break;
                case 'Doctor':
                    header("Location: Doctor/doctor_dashboard.php");
                    break;
                case 'Laboratory':
                    header("Location: Laboratory/lab_dashboard.php");
                    break;
                case 'Treatment Room':
                    header("Location: Nurse/nurse_dashboard.php");
                    break;
                case 'Pharmacy':
                    header("Location: Pharmacist/pharmacy_dashboard.php");
                    break;
                case 'Administrator':
                    header("Location: Admin/admin_dashboard.php");
                    break;
                default:
                    header("Location: dashboard.php");
            }
            exit();
        } else {
            $error = "Invalid username or password!";
        }
    } else {
        $error = "Invalid username or password!";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - RHU Inabanga</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        ::-webkit-scrollbar { width: 10px; }
        ::-webkit-scrollbar-track { background: #E0F2FE; }
        ::-webkit-scrollbar-thumb { background: linear-gradient(135deg, #3B82F6, #6366F1); border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: linear-gradient(135deg, #2563EB, #4F46E5); }
        * { scrollbar-width: thin; scrollbar-color: #3B82F6 #E0F2FE; }

        body {
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            background: linear-gradient(135deg, #E0F2FE 0%, #DBEAFE 50%, #E0E7FF 100%);
            background-attachment: fixed;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
            overflow-y: auto;
        }

        .bg-decoration { position: fixed; border-radius: 50%; pointer-events: none; opacity: 0.4; z-index: 0; }
        .circle-1 { width: 300px; height: 300px; background: linear-gradient(135deg, #3B82F6, #8B5CF6); top: -150px; left: -150px; animation: float 6s ease-in-out infinite; }
        .circle-2 { width: 200px; height: 200px; background: linear-gradient(135deg, #10B981, #14B8A6); top: 10%; right: 5%; animation: float 8s ease-in-out infinite; }
        .circle-3 { width: 150px; height: 150px; background: linear-gradient(135deg, #F59E0B, #EF4444); bottom: 10%; left: 10%; animation: float 7s ease-in-out infinite; }
        .circle-4 { width: 250px; height: 250px; background: linear-gradient(135deg, #8B5CF6, #EC4899); bottom: -100px; right: -100px; animation: float 9s ease-in-out infinite; }
        @keyframes float { 0%, 100% { transform: translateY(0) scale(1); } 50% { transform: translateY(-20px) scale(1.05); } }

        .login-container {
            display: flex;
            width: 100%;
            max-width: 1100px;
            min-height: 600px;
            background: white;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.1), 0 0 0 1px rgba(0, 0, 0, 0.05);
            position: relative;
            z-index: 1;
            animation: slideUp 0.8s ease-out;
            margin: 20px auto;
        }

        @keyframes slideUp { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: translateY(0); } }

        .left-panel { flex: 1; position: relative; overflow: hidden; min-height: 600px; }
        .rhu-image { width: 100%; height: 100%; object-fit: cover; display: block; }
        .image-overlay {
            position: absolute; inset: 0;
            background: linear-gradient(135deg, rgba(14, 165, 233, 0.85) 0%, rgba(59, 130, 246, 0.75) 50%, rgba(99, 102, 241, 0.85) 100%);
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            padding: 3rem; color: white; text-align: center;
        }
        .overlay-icon {
            width: 100px; height: 100px; background: rgba(255,255,255,0.2); border-radius: 50%;
            display: flex; align-items: center; justify-content: center; font-size: 3rem;
            margin-bottom: 2rem; backdrop-filter: blur(10px); border: 3px solid rgba(255,255,255,0.3);
            animation: pulse 2s ease-in-out infinite;
        }
        @keyframes pulse { 0%,100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(255,255,255,0.4); } 50% { transform: scale(1.05); box-shadow: 0 0 0 15px rgba(255,255,255,0); } }
        .overlay-title { font-family: 'Poppins', sans-serif; font-size: 2.5rem; font-weight: 800; margin-bottom: 1rem; line-height: 1.2; text-shadow: 0 2px 10px rgba(0,0,0,0.2); }
        .overlay-subtitle { font-size: 1.25rem; font-weight: 500; opacity: 0.95; max-width: 400px; line-height: 1.5; }

        .right-panel { flex: 1; padding: 2.5rem 2rem; display: flex; flex-direction: column; justify-content: center; background: white; }
        .login-box { width: 100%; max-width: 360px; margin: 0 auto; }
        .logo-section { text-align: center; margin-bottom: 1.75rem; }
        .logo-circle { width: 70px; height: 70px; margin: 0 auto 1rem; background: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 15px rgba(0,0,0,0.08); animation: fadeInDown 0.6s ease-out; }
        .logo-circle img { width: 55px; height: 55px; object-fit: contain; }
        @keyframes fadeInDown { from { opacity: 0; transform: translateY(-20px); } to { opacity: 1; transform: translateY(0); } }
        .login-title { font-family: 'Poppins', sans-serif; font-size: 2rem; font-weight: 800; color: #1E40AF; margin-bottom: 0.5rem; animation: fadeInDown 0.6s ease-out 0.1s both; }
        .login-subtitle { color: #64748B; font-size: 0.9375rem; font-weight: 500; animation: fadeInDown 0.6s ease-out 0.2s both; }
        .login-form { margin-top: 1.75rem; animation: fadeInUp 0.6s ease-out 0.3s both; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }

        .alert { padding: 0.875rem 1rem; background: #FEE2E2; border: 1.5px solid #FECACA; border-radius: 10px; color: #DC2626; margin-bottom: 1.25rem; display: flex; align-items: center; gap: 0.625rem; font-size: 0.875rem; font-weight: 500; animation: shake 0.5s ease; }
        @keyframes shake { 0%,100% { transform: translateX(0); } 10%,30%,50%,70%,90% { transform: translateX(-5px); } 20%,40%,60%,80% { transform: translateX(5px); } }

        .form-group { margin-bottom: 1.25rem; }
        .form-label { display: block; color: #0F172A; font-weight: 600; font-size: 0.8125rem; margin-bottom: 0.5rem; }
        .input-wrapper { position: relative; }
        .input-icon { position: absolute; left: 0.875rem; top: 50%; transform: translateY(-50%); color: #64748B; font-size: 1rem; pointer-events: none; transition: color 0.3s ease; }
        .form-input, .form-select { width: 100%; padding: 0.75rem 0.875rem 0.75rem 2.5rem; border: 2px solid #E2E8F0; border-radius: 10px; font-size: 0.875rem; font-family: 'Inter', sans-serif; color: #0F172A; background: #FFFFFF; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        .form-input::placeholder { color: #94A3B8; }
        .form-input:focus, .form-select:focus { outline: none; border-color: #3B82F6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1); }
        .input-wrapper:focus-within .input-icon { color: #3B82F6; }
        .form-select { appearance: none; cursor: pointer; background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 16 16'%3E%3Cpath fill='%2364748B' d='M4 6l4 4 4-4z'/%3E%3C/svg%3E"); background-repeat: no-repeat; background-position: right 0.875rem center; padding-right: 2.25rem; }

        .password-toggle { position: absolute; right: 0.875rem; top: 50%; transform: translateY(-50%); background: none; border: none; color: #64748B; cursor: pointer; padding: 0.375rem; font-size: 1rem; border-radius: 6px; transition: all 0.2s ease; }
        .password-toggle:hover { color: #3B82F6; background: rgba(59, 130, 246, 0.05); }

        .form-footer { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 0.625rem; }
        .remember-wrapper { display: flex; align-items: center; gap: 0.5rem; }
        .custom-checkbox { position: relative; display: inline-block; width: 18px; height: 18px; }
        .custom-checkbox input { position: absolute; opacity: 0; cursor: pointer; width: 100%; height: 100%; margin: 0; }
        .checkbox-mark { position: absolute; top: 0; left: 0; height: 18px; width: 18px; background: white; border: 2px solid #CBD5E1; border-radius: 4px; transition: all 0.2s ease; }
        .custom-checkbox:hover .checkbox-mark { border-color: #3B82F6; }
        .custom-checkbox input:checked ~ .checkbox-mark { background: #3B82F6; border-color: #3B82F6; }
        .checkbox-mark::after { content: ''; position: absolute; display: none; left: 4px; top: 1px; width: 4px; height: 8px; border: solid white; border-width: 0 2px 2px 0; transform: rotate(45deg); }
        .custom-checkbox input:checked ~ .checkbox-mark::after { display: block; }
        .remember-label { font-size: 0.8125rem; color: #475569; font-weight: 500; cursor: pointer; user-select: none; }
        .forgot-link { color: #3B82F6; text-decoration: none; font-size: 0.8125rem; font-weight: 600; transition: color 0.2s ease; }
        .forgot-link:hover { color: #1D4ED8; }

        .login-button { width: 100%; padding: 0.875rem 1.25rem; background: linear-gradient(135deg, #0EA5E9 0%, #3B82F6 50%, #6366F1 100%); color: white; border: none; border-radius: 10px; font-size: 0.9375rem; font-weight: 700; font-family: 'Inter', sans-serif; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 0.5rem; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 0 4px 12px rgba(59, 130, 246, 0.25); position: relative; overflow: hidden; }
        .login-button::before { content: ''; position: absolute; top: 0; left: -100%; width: 100%; height: 100%; background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent); transition: left 0.5s ease; }
        .login-button:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(59, 130, 246, 0.35); }
        .login-button:hover::before { left: 100%; }
        .login-button:active { transform: translateY(0); }
        .login-button.loading { pointer-events: none; opacity: 0.85; }
        .spinner { display: none; width: 16px; height: 16px; border: 2.5px solid rgba(255,255,255,0.3); border-top-color: white; border-radius: 50%; animation: spin 0.7s linear infinite; }
        .login-button.loading .spinner { display: block; }
        @keyframes spin { to { transform: rotate(360deg); } }

        .footer-text { text-align: center; margin-top: 1.5rem; color: #64748B; font-size: 0.75rem; line-height: 1.5; }

        @media (max-width: 968px) {
            body { padding: 20px 15px; align-items: flex-start; }
            .login-container { flex-direction: column; max-width: 480px; margin: 20px auto; }
            .left-panel { min-height: 280px; max-height: 280px; }
            .overlay-title { font-size: 2rem; }
            .overlay-subtitle { font-size: 1rem; }
            .overlay-icon { width: 80px; height: 80px; font-size: 2.5rem; }
            .right-panel { padding: 2rem 1.5rem; }
            .login-title { font-size: 1.75rem; }
        }
        @media (max-width: 480px) {
            body { padding: 15px 10px; align-items: flex-start; }
            .login-container { border-radius: 16px; min-height: auto; margin: 10px auto; }
            .left-panel { min-height: 220px; max-height: 220px; }
            .right-panel { padding: 1.75rem 1.25rem; }
            .logo-circle { width: 60px; height: 60px; }
            .logo-circle img { width: 48px; height: 48px; }
            .login-title { font-size: 1.5rem; }
            .form-footer { flex-direction: column; align-items: flex-start; }
            .bg-decoration { display: none; }
        }
    </style>
</head>
<body>
    <div class="bg-decoration circle-1"></div>
    <div class="bg-decoration circle-2"></div>
    <div class="bg-decoration circle-3"></div>
    <div class="bg-decoration circle-4"></div>

    <div class="login-container">
        <div class="left-panel">
            <img src="assets/images/rhu-inabanga.jpg" alt="RHU Inabanga" class="rhu-image"
                onerror="this.style.display='none'; this.nextElementSibling.style.background='linear-gradient(135deg, #0EA5E9 0%, #3B82F6 50%, #6366F1 100%)'">
            <div class="image-overlay">
                <div class="overlay-icon"><i class="fas fa-hospital"></i></div>
                <h1 class="overlay-title">RHU Inabanga</h1>
                <p class="overlay-subtitle">Patient Queuing & Healthcare Management System</p>
            </div>
        </div>

        <div class="right-panel">
            <div class="login-box">
                <div class="logo-section">
                    <div class="logo-circle">
                        <img src="assets/images/logo.png" alt="RHU Logo"
                            onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22%3E%3Ccircle cx=%2250%22 cy=%2250%22 r=%2245%22 fill=%22%233B82F6%22/%3E%3Ctext x=%2250%22 y=%2258%22 font-size=%2228%22 fill=%22white%22 text-anchor=%22middle%22 font-weight=%22bold%22 font-family=%22Arial%22%3ERHU%3C/text%3E%3C/svg%3E'">
                    </div>
                    <h2 class="login-title">LOGIN</h2>
                    <p class="login-subtitle">Please login to your account</p>
                </div>

                <?php if (isset($error)): ?>
                    <div class="alert">
                        <i class="fas fa-exclamation-circle"></i>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="" class="login-form" id="loginForm">
                    <div class="form-group">
                        <label class="form-label" for="role">Select Your Role</label>
                        <div class="input-wrapper">
                            <i class="fas fa-user-tag input-icon"></i>
                            <select name="role" id="role" class="form-select" required>
                                <option value="Role">Select Your Role</option>
                                <option value="Information Desk">📋 Information Desk Staff</option>
                                <option value="Doctor">👨‍⚕️ Doctor / Physician</option>
                                <option value="Laboratory">🔬 Laboratory Staff</option>
                                <option value="Treatment Room">💉 Treatment Room Nurse</option>
                                <option value="Pharmacy">💊 Pharmacy Staff</option>
                                <option value="Administrator">⚙️ System Administrator</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="username">Username</label>
                        <div class="input-wrapper">
                            <i class="fas fa-user input-icon"></i>
                            <input type="text" name="username" id="username" class="form-input"
                                placeholder="Enter your username" required autocomplete="username">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="password">Password</label>
                        <div class="input-wrapper">
                            <i class="fas fa-lock input-icon"></i>
                            <input type="password" name="password" id="password" class="form-input"
                                placeholder="Enter your password" required autocomplete="current-password">
                            <button type="button" class="password-toggle" onclick="togglePassword()">
                                <i class="fas fa-eye" id="toggleIcon"></i>
                            </button>
                        </div>
                    </div>

                    <div class="form-footer">
                        <div class="remember-wrapper">
                            <label class="custom-checkbox">
                                <input type="checkbox" name="remember" id="remember">
                                <span class="checkbox-mark"></span>
                            </label>
                            <label for="remember" class="remember-label">Remember me</label>
                        </div>
                        <a href="forgot-password.php" class="forgot-link">Forgot Password?</a>
                    </div>

                    <button type="submit" class="login-button" id="loginBtn">
                        <span>Login</span>
                        <i class="fas fa-arrow-right"></i>
                        <span class="spinner"></span>
                    </button>
                </form>

                <div class="footer-text">
                    © 2026 RHU Inabanga. All rights reserved.<br>
                    Developed for Capstone Project
                </div>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('toggleIcon');
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        }

        document.getElementById('loginForm').addEventListener('submit', function() {
            const loginBtn = document.getElementById('loginBtn');
            loginBtn.classList.add('loading');
            loginBtn.querySelector('span:first-child').textContent = 'Signing In...';
            loginBtn.querySelector('.fa-arrow-right').style.display = 'none';
        });

        window.addEventListener('load', function() {
            document.getElementById('role').focus();
        });

        const inputs = ['role', 'username', 'password'];
        inputs.forEach((inputId, index) => {
            document.getElementById(inputId).addEventListener('keypress', function(e) {
                if (e.key === 'Enter' && index < inputs.length - 1) {
                    e.preventDefault();
                    document.getElementById(inputs[index + 1]).focus();
                }
            });
        });
    </script>
</body>
</html>