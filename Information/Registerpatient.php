<?php
// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Process patient registration
    // This would normally save to database
    $success_message = "Patient registered successfully! Queue Number: Q-" . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT);
}
?>

<style>
    .form-container {
        max-width: 900px;
        background: var(--bg-card);
        border-radius: 12px;
        padding: 2rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--border-color);
    }

    .form-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .form-group.full-width {
        grid-column: 1 / -1;
    }

    .form-label {
        font-weight: 600;
        color: var(--text-primary);
        font-size: 0.9rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .required {
        color: var(--danger-color);
    }

    .form-input,
    .form-select,
    .form-textarea {
        padding: 0.875rem 1rem;
        border: 2px solid var(--border-color);
        border-radius: 8px;
        font-size: 0.95rem;
        font-family: 'Archivo', sans-serif;
        transition: all 0.3s ease;
        background: var(--bg-card);
    }

    .form-input:focus,
    .form-select:focus,
    .form-textarea:focus {
        outline: none;
        border-color: var(--primary-color);
        box-shadow: 0 0 0 3px rgba(44, 82, 130, 0.1);
    }

    .form-textarea {
        min-height: 100px;
        resize: vertical;
    }

    .radio-group {
        display: flex;
        gap: 1.5rem;
        flex-wrap: wrap;
    }

    .radio-option {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        cursor: pointer;
    }

    .radio-option input[type="radio"] {
        width: 18px;
        height: 18px;
        cursor: pointer;
        accent-color: var(--primary-color);
    }

    .checkbox-group {
        display: flex;
        flex-wrap: wrap;
        gap: 1rem;
    }

    .checkbox-option {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0.625rem 1rem;
        border: 2px solid var(--border-color);
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .checkbox-option:hover {
        border-color: var(--primary-color);
        background: rgba(44, 82, 130, 0.05);
    }

    .checkbox-option input[type="checkbox"] {
        width: 18px;
        height: 18px;
        cursor: pointer;
        accent-color: var(--primary-color);
    }

    .checkbox-option input[type="checkbox"]:checked + label {
        color: var(--primary-color);
        font-weight: 600;
    }

    .form-actions {
        display: flex;
        gap: 1rem;
        justify-content: flex-end;
        margin-top: 2rem;
        padding-top: 2rem;
        border-top: 1px solid var(--border-color);
    }

    .btn {
        padding: 0.875rem 2rem;
        border: none;
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.95rem;
        cursor: pointer;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 0.5rem;
        text-decoration: none;
    }

    .btn-primary {
        background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
        color: white;
        box-shadow: var(--shadow-sm);
    }

    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-md);
    }

    .btn-secondary {
        background: var(--bg-card);
        color: var(--text-primary);
        border: 2px solid var(--border-color);
    }

    .btn-secondary:hover {
        border-color: var(--primary-color);
        color: var(--primary-color);
    }

    .btn-accent {
        background: linear-gradient(135deg, var(--accent-color), var(--accent-hover));
        color: white;
        box-shadow: var(--shadow-sm);
    }

    .btn-accent:hover {
        transform: translateY(-2px);
        box-shadow: var(--shadow-md);
    }

    .success-alert {
        background: rgba(72, 187, 120, 0.15);
        color: var(--accent-color);
        padding: 1rem 1.5rem;
        border-radius: 8px;
        margin-bottom: 1.5rem;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        border-left: 4px solid var(--accent-color);
    }

    .success-alert i {
        font-size: 1.25rem;
    }

    @media (max-width: 768px) {
        .form-container {
            padding: 1.5rem;
        }

        .form-grid {
            grid-template-columns: 1fr;
        }

        .form-actions {
            flex-direction: column-reverse;
        }

        .btn {
            width: 100%;
            justify-content: center;
        }
    }
</style>

<div class="page-header">
    <h1 class="page-title">Register Patient</h1>
    <p class="page-subtitle">Add new patient information to the system</p>
</div>

<?php if (isset($success_message)): ?>
<div class="success-alert">
    <i class="fas fa-check-circle"></i>
    <span><?php echo $success_message; ?></span>
</div>
<?php endif; ?>

<div class="form-container">
    <form method="POST" action="">
        <div class="form-grid">
            <!-- Full Name -->
            <div class="form-group full-width">
                <label class="form-label">
                    Full Name <span class="required">*</span>
                </label>
                <input type="text" name="full_name" class="form-input" required placeholder="Enter patient's full name">
            </div>

            <!-- Age -->
            <div class="form-group">
                <label class="form-label">
                    Age <span class="required">*</span>
                </label>
                <input type="number" name="age" class="form-input" required min="0" max="150" placeholder="0">
            </div>

            <!-- Date of Birth -->
            <div class="form-group">
                <label class="form-label">
                    Date of Birth <span class="required">*</span>
                </label>
                <input type="date" name="dob" class="form-input" required>
            </div>

            <!-- Sex -->
            <div class="form-group">
                <label class="form-label">
                    Sex <span class="required">*</span>
                </label>
                <div class="radio-group">
                    <label class="radio-option">
                        <input type="radio" name="sex" value="Male" required>
                        <span>Male</span>
                    </label>
                    <label class="radio-option">
                        <input type="radio" name="sex" value="Female" required>
                        <span>Female</span>
                    </label>
                </div>
            </div>

            <!-- Contact Number -->
            <div class="form-group">
                <label class="form-label">
                    Contact Number <span class="required">*</span>
                </label>
                <input type="tel" name="contact" class="form-input" required placeholder="09XX XXX XXXX">
            </div>

            <!-- Email -->
            <div class="form-group">
                <label class="form-label">
                    Email Address
                </label>
                <input type="email" name="email" class="form-input" placeholder="patient@example.com">
            </div>

            <!-- Address -->
            <div class="form-group full-width">
                <label class="form-label">
                    Address <span class="required">*</span>
                </label>
                <input type="text" name="address" class="form-input" required placeholder="Complete address">
            </div>

            <!-- Patient Type -->
            <div class="form-group">
                <label class="form-label">
                    Patient Type <span class="required">*</span>
                </label>
                <select name="patient_type" class="form-select" required>
                    <option value="">Select patient type</option>
                    <option value="New">New Patient</option>
                    <option value="Returning">Returning Patient</option>
                </select>
            </div>

            <!-- Priority Tag -->
            <div class="form-group full-width">
                <label class="form-label">
                    Priority Tag
                </label>
                <div class="checkbox-group">
                    <label class="checkbox-option">
                        <input type="radio" name="priority" value="Regular" checked>
                        <span>Regular</span>
                    </label>
                    <label class="checkbox-option">
                        <input type="radio" name="priority" value="Senior">
                        <span>Senior Citizen (60+)</span>
                    </label>
                    <label class="checkbox-option">
                        <input type="radio" name="priority" value="PWD">
                        <span>PWD</span>
                    </label>
                    <label class="checkbox-option">
                        <input type="radio" name="priority" value="Pregnant">
                        <span>Pregnant</span>
                    </label>
                    <label class="checkbox-option">
                        <input type="radio" name="priority" value="Emergency">
                        <span>Emergency</span>
                    </label>
                </div>
            </div>

            <!-- Reason for Visit -->
            <div class="form-group full-width">
                <label class="form-label">
                    Reason for Visit <span class="required">*</span>
                </label>
                <textarea name="reason" class="form-textarea" required placeholder="Describe the reason for visit..."></textarea>
            </div>
        </div>

        <!-- Form Actions -->
        <div class="form-actions">
            <button type="reset" class="btn btn-secondary">
                <i class="fas fa-redo"></i>
                Reset Form
            </button>
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i>
                Save Patient
            </button>
            <a href="?page=vital_signs" class="btn btn-accent">
                <i class="fas fa-arrow-right"></i>
                Proceed to Vital Signs
            </a>
        </div>
    </form>
</div>