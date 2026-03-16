<?php
// Sample ready patients (those with vitals recorded)
$ready_patients = [
    [
        'id' => 1,
        'queue_no' => 'Q-001',
        'name' => 'Maria Santos',
        'age' => 65,
        'priority' => 'Senior',
        'vitals' => ['BP' => '120/80', 'Temp' => '36.5°C', 'Pulse' => '72 bpm'],
        'reason' => 'Regular checkup'
    ],
    [
        'id' => 2,
        'queue_no' => 'Q-002',
        'name' => 'John Dela Cruz',
        'age' => 42,
        'priority' => 'Regular',
        'vitals' => ['BP' => '130/85', 'Temp' => '37.0°C', 'Pulse' => '80 bpm'],
        'reason' => 'Fever and cough'
    ],
];

// Available doctors
$doctors = [
    ['id' => 1, 'name' => 'Dr. Sarah Johnson', 'specialty' => 'General Medicine', 'queue_count' => 3],
    ['id' => 2, 'name' => 'Dr. Michael Chen', 'specialty' => 'Internal Medicine', 'queue_count' => 2],
    ['id' => 3, 'name' => 'Dr. Lisa Martinez', 'specialty' => 'Pediatrics', 'queue_count' => 4],
];
?>

<style>
    .routing-container {
        display: grid;
        grid-template-columns: 400px 1fr;
        gap: 1.5rem;
    }

    .patient-selection {
        background: var(--bg-card);
        border-radius: 12px;
        padding: 1.5rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--border-color);
        height: fit-content;
    }

    .ready-patients-list {
        display: flex;
        flex-direction: column;
        gap: 1rem;
        max-height: 600px;
        overflow-y: auto;
        padding-right: 0.5rem;
    }

    .ready-patient-card {
        padding: 1.25rem;
        border: 2px solid var(--border-color);
        border-radius: 10px;
        cursor: pointer;
        transition: all 0.3s ease;
        background: var(--bg-card);
    }

    .ready-patient-card:hover {
        border-color: var(--primary-color);
        background: rgba(44, 82, 130, 0.05);
        transform: translateX(4px);
    }

    .ready-patient-card.selected {
        background: linear-gradient(135deg, var(--primary-color), var(--primary-light));
        color: white;
        border-color: var(--primary-color);
    }

    .patient-card-header {
        display: flex;
        justify-content: space-between;
        align-items: start;
        margin-bottom: 0.75rem;
    }

    .ready-patient-card.selected .priority-badge {
        background: rgba(255, 255, 255, 0.25);
        color: white;
    }

    .patient-vitals-summary {
        display: flex;
        gap: 0.75rem;
        font-size: 0.875rem;
        margin-top: 0.75rem;
        padding-top: 0.75rem;
        border-top: 1px solid var(--border-color);
    }

    .ready-patient-card.selected .patient-vitals-summary {
        border-top-color: rgba(255, 255, 255, 0.3);
    }

    .vital-quick {
        display: flex;
        align-items: center;
        gap: 0.25rem;
        font-family: 'JetBrains Mono', monospace;
    }

    .ready-patient-card.selected .vital-quick {
        opacity: 0.95;
    }

    .doctor-routing {
        background: var(--bg-card);
        border-radius: 12px;
        padding: 2rem;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--border-color);
    }

    .selected-patient-info {
        background: linear-gradient(135deg, rgba(44, 82, 130, 0.1), rgba(49, 130, 206, 0.1));
        border: 2px solid var(--primary-color);
        border-radius: 12px;
        padding: 1.5rem;
        margin-bottom: 2rem;
    }

    .info-header {
        display: flex;
        justify-content: space-between;
        align-items: start;
        margin-bottom: 1rem;
    }

    .info-patient-name {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--text-primary);
    }

    .info-queue {
        font-family: 'JetBrains Mono', monospace;
        font-size: 1.25rem;
        font-weight: 700;
        color: var(--primary-color);
    }

    .vitals-display {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 1rem;
        margin-bottom: 1rem;
    }

    .vital-item {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
    }

    .vital-label-small {
        font-size: 0.75rem;
        color: var(--text-muted);
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .vital-value-large {
        font-size: 1.125rem;
        font-weight: 700;
        color: var(--text-primary);
        font-family: 'JetBrains Mono', monospace;
    }

    .reason-display {
        padding: 1rem;
        background: var(--bg-card);
        border-radius: 8px;
        border-left: 4px solid var(--primary-color);
    }

    .reason-label {
        font-size: 0.75rem;
        color: var(--text-muted);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 0.5rem;
    }

    .reason-text {
        color: var(--text-primary);
    }

    .doctors-section {
        margin-top: 2rem;
    }

    .doctors-grid {
        display: grid;
        gap: 1rem;
        margin-top: 1rem;
    }

    .doctor-card {
        padding: 1.25rem;
        border: 2px solid var(--border-color);
        border-radius: 10px;
        cursor: pointer;
        transition: all 0.3s ease;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .doctor-card:hover {
        border-color: var(--primary-color);
        background: rgba(44, 82, 130, 0.05);
    }

    .doctor-card.selected {
        background: linear-gradient(135deg, var(--accent-color), var(--accent-hover));
        color: white;
        border-color: var(--accent-color);
    }

    .doctor-info {
        flex: 1;
    }

    .doctor-name {
        font-weight: 700;
        font-size: 1.125rem;
        margin-bottom: 0.25rem;
    }

    .doctor-specialty {
        font-size: 0.875rem;
        opacity: 0.8;
    }

    .doctor-queue-badge {
        padding: 0.5rem 1rem;
        background: var(--bg-main);
        border-radius: 8px;
        font-weight: 600;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.25rem;
    }

    .doctor-card.selected .doctor-queue-badge {
        background: rgba(255, 255, 255, 0.25);
        color: white;
    }

    .queue-count {
        font-size: 1.5rem;
        font-weight: 700;
        font-family: 'JetBrains Mono', monospace;
    }

    .queue-label {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .empty-state {
        text-align: center;
        padding: 3rem 2rem;
        color: var(--text-muted);
    }

    .empty-state i {
        font-size: 3rem;
        margin-bottom: 1rem;
        opacity: 0.5;
    }

    @media (max-width: 1024px) {
        .routing-container {
            grid-template-columns: 1fr;
        }

        .ready-patients-list {
            flex-direction: row;
            overflow-x: auto;
            max-height: none;
            padding-bottom: 0.5rem;
        }

        .ready-patient-card {
            min-width: 280px;
        }

        .doctor-routing {
            padding: 1.5rem;
        }
    }

    @media (max-width: 640px) {
        .vitals-display {
            grid-template-columns: 1fr;
        }

        .info-header {
            flex-direction: column;
            gap: 0.5rem;
        }
    }
</style>

<div class="page-header">
    <h1 class="page-title">Route to Doctor</h1>
    <p class="page-subtitle">Assign patients to available doctors</p>
</div>

<div class="routing-container">
    <!-- Ready Patients List -->
    <div class="patient-selection">
        <h3 class="section-title">
            <i class="fas fa-clipboard-check"></i>
            Ready Patients
        </h3>
        
        <?php if (empty($ready_patients)): ?>
        <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <p>No patients ready for routing</p>
        </div>
        <?php else: ?>
        <div class="ready-patients-list">
            <?php foreach ($ready_patients as $index => $patient): ?>
            <div class="ready-patient-card <?php echo $index === 0 ? 'selected' : ''; ?>" 
                 onclick="selectPatient(this, <?php echo htmlspecialchars(json_encode($patient)); ?>)">
                <div class="patient-card-header">
                    <div>
                        <div class="patient-queue"><?php echo $patient['queue_no']; ?></div>
                        <div class="patient-name"><?php echo htmlspecialchars($patient['name']); ?></div>
                        <div class="patient-age"><?php echo $patient['age']; ?> years old</div>
                    </div>
                    <?php
                    $priority_class = '';
                    switch ($patient['priority']) {
                        case 'Senior': $priority_class = 'priority-senior'; break;
                        case 'Pregnant': $priority_class = 'priority-pregnant'; break;
                        case 'PWD': $priority_class = 'priority-pwd'; break;
                        default: $priority_class = 'priority-regular';
                    }
                    ?>
                    <span class="priority-badge <?php echo $priority_class; ?>">
                        <?php echo $patient['priority']; ?>
                    </span>
                </div>
                
                <div class="patient-vitals-summary">
                    <?php foreach ($patient['vitals'] as $key => $value): ?>
                    <span class="vital-quick"><?php echo $key; ?>: <?php echo $value; ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Doctor Assignment -->
    <div class="doctor-routing">
        <div id="patientInfoSection">
            <?php if (!empty($ready_patients)): ?>
            <div class="selected-patient-info">
                <div class="info-header">
                    <div>
                        <div class="info-patient-name" id="selectedPatientName">
                            <?php echo htmlspecialchars($ready_patients[0]['name']); ?>
                        </div>
                        <div class="patient-age" id="selectedPatientAge">
                            <?php echo $ready_patients[0]['age']; ?> years old
                        </div>
                    </div>
                    <div class="info-queue" id="selectedPatientQueue">
                        <?php echo $ready_patients[0]['queue_no']; ?>
                    </div>
                </div>
                
                <div class="vitals-display" id="selectedPatientVitals">
                    <?php foreach ($ready_patients[0]['vitals'] as $key => $value): ?>
                    <div class="vital-item">
                        <span class="vital-label-small"><?php echo $key; ?></span>
                        <span class="vital-value-large"><?php echo $value; ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="reason-display">
                    <div class="reason-label">Reason for Visit</div>
                    <div class="reason-text" id="selectedPatientReason">
                        <?php echo htmlspecialchars($ready_patients[0]['reason']); ?>
                    </div>
                </div>
            </div>
            
            <div class="doctors-section">
                <h3 class="section-title">
                    <i class="fas fa-user-md"></i>
                    Select Doctor
                </h3>
                
                <div class="doctors-grid">
                    <?php foreach ($doctors as $doctor): ?>
                    <div class="doctor-card" onclick="selectDoctor(this, <?php echo $doctor['id']; ?>)">
                        <div class="doctor-info">
                            <div class="doctor-name"><?php echo htmlspecialchars($doctor['name']); ?></div>
                            <div class="doctor-specialty"><?php echo htmlspecialchars($doctor['specialty']); ?></div>
                        </div>
                        <div class="doctor-queue-badge">
                            <span class="queue-count"><?php echo $doctor['queue_count']; ?></span>
                            <span class="queue-label">In Queue</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <div class="form-actions" style="margin-top: 2rem;">
                <button class="btn btn-secondary">
                    <i class="fas fa-times"></i>
                    Cancel
                </button>
                <button class="btn btn-accent" onclick="routePatient()">
                    <i class="fas fa-paper-plane"></i>
                    Send to Doctor
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
let selectedPatientData = null;
let selectedDoctorId = null;

function selectPatient(element, patientData) {
    // Remove active class from all patient cards
    document.querySelectorAll('.ready-patient-card').forEach(card => {
        card.classList.remove('selected');
    });
    
    // Add active class to clicked card
    element.classList.add('selected');
    
    // Store patient data
    selectedPatientData = patientData;
    
    // Update patient info display
    document.getElementById('selectedPatientName').textContent = patientData.name;
    document.getElementById('selectedPatientAge').textContent = patientData.age + ' years old';
    document.getElementById('selectedPatientQueue').textContent = patientData.queue_no;
    document.getElementById('selectedPatientReason').textContent = patientData.reason;
    
    // Update vitals
    const vitalsContainer = document.getElementById('selectedPatientVitals');
    vitalsContainer.innerHTML = '';
    Object.entries(patientData.vitals).forEach(([key, value]) => {
        vitalsContainer.innerHTML += `
            <div class="vital-item">
                <span class="vital-label-small">${key}</span>
                <span class="vital-value-large">${value}</span>
            </div>
        `;
    });
    
    // Reset doctor selection
    document.querySelectorAll('.doctor-card').forEach(card => {
        card.classList.remove('selected');
    });
    selectedDoctorId = null;
}

function selectDoctor(element, doctorId) {
    // Remove active class from all doctor cards
    document.querySelectorAll('.doctor-card').forEach(card => {
        card.classList.remove('selected');
    });
    
    // Add active class to clicked card
    element.classList.add('selected');
    
    // Store doctor ID
    selectedDoctorId = doctorId;
}

function routePatient() {
    if (!selectedPatientData || !selectedDoctorId) {
        alert('Please select both a patient and a doctor');
        return;
    }
    
    if (confirm(`Route ${selectedPatientData.name} (${selectedPatientData.queue_no}) to doctor?`)) {
        alert('Patient successfully routed to doctor!');
        // Implement actual routing logic here
        // This would typically make an AJAX call to update the database
    }
}
</script>