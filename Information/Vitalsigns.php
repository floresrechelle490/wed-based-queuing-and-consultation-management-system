<?php
// vital_signs.php - Include this file in your dashboard.php page router

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patient_id       = intval($_POST['patient_id'] ?? 0);
    $bp               = trim($_POST['bp'] ?? '');
    $temperature      = floatval($_POST['temperature'] ?? 0);
    $pulse            = intval($_POST['pulse'] ?? 0);
    $respiratory_rate = intval($_POST['respiratory_rate'] ?? 0);
    $weight           = floatval($_POST['weight'] ?? 0);
    $height           = floatval($_POST['height'] ?? 0);
    $notes            = trim($_POST['notes'] ?? '');

    // BMI calculation
    $bmi = ($height > 0) ? round($weight / (($height / 100) ** 2), 2) : null;

    if ($patient_id > 0) {
        try {
            // $conn is assumed to be your PDO/MySQLi connection from dashboard.php
            $stmt = $conn->prepare("
                INSERT INTO vital_signs 
                    (patient_id, blood_pressure, temperature, pulse_rate, 
                     respiratory_rate, weight, height, bmi, notes, recorded_by, recorded_at)
                VALUES 
                    (:patient_id, :bp, :temperature, :pulse, 
                     :respiratory_rate, :weight, :height, :bmi, :notes, :recorded_by, NOW())
            ");
            $stmt->execute([
                ':patient_id'       => $patient_id,
                ':bp'               => $bp,
                ':temperature'      => $temperature,
                ':pulse'            => $pulse,
                ':respiratory_rate' => $respiratory_rate,
                ':weight'           => $weight,
                ':height'           => $height,
                ':bmi'              => $bmi,
                ':notes'            => $notes,
                ':recorded_by'      => $_SESSION['user_id'] ?? 1,
            ]);
            $success_message = "Vital signs saved successfully!";
        } catch (Exception $e) {
            $error_message = "Error saving vital signs: " . $e->getMessage();
        }
    }
}

// Fetch today's queued patients (waiting or in-progress)
try {
    $stmt = $conn->prepare("
        SELECT 
            q.id,
            q.queue_number  AS queue_no,
            p.id            AS patient_id,
            CONCAT(p.last_name, ', ', p.first_name, 
                   IFNULL(CONCAT(' ', p.middle_name), '')) AS name,
            TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE()) AS age,
            q.status
        FROM queue q
        JOIN patients p ON q.patient_id = p.id
        WHERE DATE(q.created_at) = CURDATE()
          AND q.status IN ('waiting', 'vitals')
        ORDER BY q.queue_number ASC
        LIMIT 20
    ");
    $stmt->execute();
    $recent_patients = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // Fallback sample data if DB query fails
    $recent_patients = [
        ['id' => 1, 'patient_id' => 1, 'queue_no' => 'Q-001', 'name' => 'Santos, Maria',    'age' => 65, 'status' => 'waiting'],
        ['id' => 2, 'patient_id' => 2, 'queue_no' => 'Q-002', 'name' => 'Dela Cruz, John',  'age' => 42, 'status' => 'waiting'],
        ['id' => 3, 'patient_id' => 3, 'queue_no' => 'Q-003', 'name' => 'Rodriguez, Ana',   'age' => 28, 'status' => 'waiting'],
    ];
}
?>

<style>
    /* ── Layout ── */
    .vitals-container {
        display: grid;
        grid-template-columns: 280px 1fr;
        gap: 1.5rem;
    }

    /* ── Patient Selector Panel ── */
    .patient-selector {
        background: var(--bg-card);
        border-radius: 12px;
        padding: 1.5rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--border-color);
        height: fit-content;
        position: sticky;
        top: 1rem;
    }

    .selector-title {
        font-weight: 600;
        color: var(--text-primary);
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.95rem;
    }

    .patient-list {
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
        max-height: 420px;
        overflow-y: auto;
    }

    .patient-item {
        padding: 0.875rem;
        border: 2px solid var(--border-color);
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.2s ease;
    }

    .patient-item:hover  { border-color: var(--primary-color); background: rgba(44,82,130,0.05); }
    .patient-item.active {
        background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
        color: white;
        border-color: var(--primary-color);
    }

    .patient-queue { font-family:'JetBrains Mono',monospace; font-weight:600; font-size:0.8rem; margin-bottom:0.2rem; }
    .patient-name  { font-weight:600; margin-bottom:0.2rem; font-size:0.9rem; }
    .patient-age   { font-size:0.8rem; opacity:0.75; }

    .no-patients {
        text-align: center;
        padding: 2rem 1rem;
        color: var(--text-muted);
        font-size: 0.875rem;
    }

    /* ── Vitals Form ── */
    .vitals-form-container {
        background: var(--bg-card);
        border-radius: 12px;
        padding: 2rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--border-color);
    }

    .form-section-title {
        font-weight: 600;
        color: var(--text-primary);
        margin-bottom: 1.25rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding-bottom: 0.75rem;
        border-bottom: 2px solid var(--border-color);
    }

    .vitals-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1.25rem;
        margin-bottom: 1.5rem;
    }

    .vital-card {
        background: var(--bg-main);
        padding: 1.25rem;
        border-radius: 10px;
        border: 2px solid var(--border-color);
        transition: all 0.3s ease;
    }

    .vital-card:focus-within {
        border-color: var(--primary-color);
        background: var(--bg-card);
        box-shadow: var(--shadow-sm);
    }

    .vital-label {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-weight: 600;
        color: var(--text-primary);
        margin-bottom: 0.75rem;
        font-size: 0.875rem;
    }

    .vital-label i { color: var(--primary-color); font-size: 1rem; }

    .vital-input-wrapper { position: relative; }

    .vital-input {
        width: 100%;
        padding: 0.7rem 3rem 0.7rem 0.9rem;
        border: 2px solid var(--border-color);
        border-radius: 8px;
        font-size: 1.1rem;
        font-weight: 600;
        font-family: 'JetBrains Mono', monospace;
        background: transparent;
        color: var(--text-primary);
        transition: all 0.2s ease;
        box-sizing: border-box;
    }

    .vital-input:focus {
        outline: none;
        border-color: var(--primary-color);
    }

    .vital-unit {
        position: absolute;
        right: 0.75rem;
        top: 50%;
        transform: translateY(-50%);
        color: var(--text-muted);
        font-size: 0.75rem;
        font-weight: 600;
        pointer-events: none;
    }

    .vital-help {
        margin-top: 0.4rem;
        font-size: 0.72rem;
        color: var(--text-muted);
    }

    /* BMI display */
    .bmi-display {
        background: var(--bg-main);
        padding: 1.25rem;
        border-radius: 10px;
        border: 2px dashed var(--border-color);
        text-align: center;
    }

    .bmi-value { font-size: 2rem; font-weight: 700; color: var(--primary-color); font-family:'JetBrains Mono',monospace; }
    .bmi-label { font-size: 0.75rem; color: var(--text-muted); font-weight: 600; margin-top: 0.25rem; }
    .bmi-category { font-size: 0.8rem; font-weight: 600; margin-top: 0.35rem; }

    /* Alert messages */
    .alert { padding: 0.875rem 1.25rem; border-radius: 8px; margin-bottom: 1.25rem; font-weight: 500; display:flex; align-items:center; gap:0.5rem; }
    .alert-success { background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }
    .alert-danger   { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }

    /* Responsive */
    @media (max-width: 1024px) {
        .vitals-container { grid-template-columns: 1fr; }
        .patient-selector { position: static; }
        .patient-list { flex-direction: row; overflow-x: auto; max-height: none; padding-bottom: 0.5rem; }
        .patient-item { min-width: 180px; }
    }

    @media (max-width: 640px) {
        .vitals-grid { grid-template-columns: 1fr 1fr; }
        .vitals-form-container { padding: 1.25rem; }
    }

    @media (max-width: 420px) {
        .vitals-grid { grid-template-columns: 1fr; }
    }
</style>

<div class="page-header">
    <h1 class="page-title"><i class="fas fa-heartbeat" style="color:var(--primary-color)"></i> Vital Signs</h1>
    <p class="page-subtitle">Record patient vital signs and measurements</p>
</div>

<?php if (!empty($success_message)): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_message); ?></div>
<?php endif; ?>
<?php if (!empty($error_message)): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_message); ?></div>
<?php endif; ?>

<div class="vitals-container">

    <!-- ── Patient Selector ── -->
    <div class="patient-selector">
        <div class="selector-title">
            <i class="fas fa-user-injured"></i> Today's Queue
        </div>
        <div class="patient-list" id="patientList">
            <?php if (empty($recent_patients)): ?>
                <div class="no-patients">
                    <i class="fas fa-inbox" style="font-size:2rem;opacity:0.4;display:block;margin-bottom:0.5rem;"></i>
                    No patients in queue today
                </div>
            <?php else: ?>
                <?php foreach ($recent_patients as $index => $patient): ?>
                <div class="patient-item <?php echo $index === 0 ? 'active' : ''; ?>"
                     onclick="selectPatient(this, <?php echo intval($patient['patient_id']); ?>)">
                    <div class="patient-queue"><?php echo htmlspecialchars($patient['queue_no']); ?></div>
                    <div class="patient-name"><?php echo htmlspecialchars($patient['name']); ?></div>
                    <div class="patient-age"><?php echo intval($patient['age']); ?> years old</div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- ── Vitals Form ── -->
    <div class="vitals-form-container">
        <div class="form-section-title">
            <i class="fas fa-stethoscope"></i> Enter Vital Signs
        </div>

        <form method="POST" action="?page=vital_signs" id="vitalsForm">
            <input type="hidden" name="patient_id" id="patient_id"
                   value="<?php echo !empty($recent_patients) ? intval($recent_patients[0]['patient_id']) : ''; ?>">

            <div class="vitals-grid">

                <!-- Blood Pressure -->
                <div class="vital-card">
                    <label class="vital-label">
                        <i class="fas fa-heart-pulse"></i> Blood Pressure
                    </label>
                    <div class="vital-input-wrapper">
                        <input type="text" name="bp" id="bp" class="vital-input"
                               placeholder="120/80" pattern="\d{2,3}/\d{2,3}"
                               title="Format: Systolic/Diastolic (e.g. 120/80)">
                        <span class="vital-unit">mmHg</span>
                    </div>
                    <div class="vital-help">Format: Systolic/Diastolic</div>
                </div>

                <!-- Temperature -->
                <div class="vital-card">
                    <label class="vital-label">
                        <i class="fas fa-thermometer-half"></i> Temperature
                    </label>
                    <div class="vital-input-wrapper">
                        <input type="number" name="temperature" id="temperature" class="vital-input"
                               placeholder="36.5" step="0.1" min="30" max="45">
                        <span class="vital-unit">°C</span>
                    </div>
                    <div class="vital-help">Normal: 36.5 – 37.5 °C</div>
                </div>

                <!-- Pulse Rate -->
                <div class="vital-card">
                    <label class="vital-label">
                        <i class="fas fa-heartbeat"></i> Pulse Rate
                    </label>
                    <div class="vital-input-wrapper">
                        <input type="number" name="pulse" id="pulse" class="vital-input"
                               placeholder="72" min="40" max="200">
                        <span class="vital-unit">bpm</span>
                    </div>
                    <div class="vital-help">Normal: 60 – 100 bpm</div>
                </div>

                <!-- Respiratory Rate -->
                <div class="vital-card">
                    <label class="vital-label">
                        <i class="fas fa-lungs"></i> Respiratory Rate
                    </label>
                    <div class="vital-input-wrapper">
                        <input type="number" name="respiratory_rate" id="respiratory_rate" class="vital-input"
                               placeholder="16" min="8" max="40">
                        <span class="vital-unit">rpm</span>
                    </div>
                    <div class="vital-help">Normal: 12 – 20 rpm</div>
                </div>

                <!-- Weight -->
                <div class="vital-card">
                    <label class="vital-label">
                        <i class="fas fa-weight-scale"></i> Weight
                    </label>
                    <div class="vital-input-wrapper">
                        <input type="number" name="weight" id="weight" class="vital-input"
                               placeholder="65.5" step="0.1" min="1" max="300"
                               oninput="calculateBMI()">
                        <span class="vital-unit">kg</span>
                    </div>
                    <div class="vital-help">In kilograms</div>
                </div>

                <!-- Height -->
                <div class="vital-card">
                    <label class="vital-label">
                        <i class="fas fa-ruler-vertical"></i> Height
                    </label>
                    <div class="vital-input-wrapper">
                        <input type="number" name="height" id="height" class="vital-input"
                               placeholder="165" step="0.1" min="50" max="250"
                               oninput="calculateBMI()">
                        <span class="vital-unit">cm</span>
                    </div>
                    <div class="vital-help">In centimeters</div>
                </div>

                <!-- BMI (auto-calculated) -->
                <div class="vital-card bmi-display" id="bmiCard">
                    <div class="vital-label" style="justify-content:center;">
                        <i class="fas fa-calculator"></i> BMI
                    </div>
                    <div class="bmi-value" id="bmiValue">—</div>
                    <div class="bmi-label">Body Mass Index</div>
                    <div class="bmi-category" id="bmiCategory"></div>
                </div>

            </div>

            <!-- Notes -->
            <div class="form-group" style="margin-bottom:1.5rem;">
                <label class="form-label">
                    <i class="fas fa-notes-medical"></i> Additional Notes
                </label>
                <textarea name="notes" class="form-textarea" rows="3"
                          placeholder="Any observations or remarks about the patient's condition..."></textarea>
            </div>

            <!-- Actions -->
            <div class="form-actions">
                <button type="reset" class="btn btn-secondary" onclick="resetBMI()">
                    <i class="fas fa-redo"></i> Clear
                </button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Vitals
                </button>
                <a href="?page=queue_management" class="btn btn-accent">
                    <i class="fas fa-paper-plane"></i> Send to Doctor Queue
                </a>
            </div>
        </form>
    </div>
</div>

<script>
function selectPatient(element, patientId) {
    document.querySelectorAll('.patient-item').forEach(i => i.classList.remove('active'));
    element.classList.add('active');
    document.getElementById('patient_id').value = patientId;
}

function calculateBMI() {
    const weight = parseFloat(document.getElementById('weight').value);
    const height = parseFloat(document.getElementById('height').value);
    const bmiVal = document.getElementById('bmiValue');
    const bmiCat = document.getElementById('bmiCategory');

    if (weight > 0 && height > 0) {
        const bmi = weight / ((height / 100) ** 2);
        bmiVal.textContent = bmi.toFixed(1);

        let cat = '', color = '';
        if      (bmi < 18.5) { cat = 'Underweight'; color = '#3b82f6'; }
        else if (bmi < 25)   { cat = 'Normal';       color = '#10b981'; }
        else if (bmi < 30)   { cat = 'Overweight';   color = '#f59e0b'; }
        else                 { cat = 'Obese';         color = '#ef4444'; }

        bmiCat.textContent = cat;
        bmiCat.style.color = color;
        document.getElementById('bmiValue').style.color = color;
    } else {
        resetBMI();
    }
}

function resetBMI() {
    document.getElementById('bmiValue').textContent    = '—';
    document.getElementById('bmiValue').style.color    = 'var(--primary-color)';
    document.getElementById('bmiCategory').textContent = '';
}
</script>