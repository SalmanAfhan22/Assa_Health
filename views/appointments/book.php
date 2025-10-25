<?php
require_once '../../config/config.php';
require_once '../../services/AppointmentService.php';
require_once '../../repositories/AppointmentRepository.php';

requireLogin();

$appointmentService = new AppointmentService();
$appointmentRepository = new AppointmentRepository();

// FIXED: Get doctors with proper specialization_id
try {
    global $db;
    $doctorsQuery = "
        SELECT u.user_id, u.first_name, u.last_name, u.email,
               dd.specialization_id, dd.consultation_fee, dd.experience_years, dd.qualifications,
               s.specialization_name
        FROM users u
        JOIN roles r ON u.role_id = r.role_id
        JOIN doctor_details dd ON u.user_id = dd.user_id
        JOIN specializations s ON dd.specialization_id = s.specialization_id
        WHERE r.role_slug = 'doctor' AND u.status = 'ACTIVE'
        ORDER BY s.specialization_name, u.first_name
    ";
    $stmt = $db->prepare($doctorsQuery);
    $stmt->execute();
    $doctors = $stmt->fetchAll();

    $specializations = $appointmentRepository->getAllSpecializations();
} catch (Exception $e) {
    $doctors = [];
    $specializations = [];
    error_log("Error loading doctors: " . $e->getMessage());
}

$success = '';
$error = '';

if ($_POST && isset($_POST['book_appointment'])) {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Security validation failed';
    } else {
        $result = $appointmentService->bookAppointment(
            $_SESSION['user_id'],
            $_POST['doctor_id'],
            $_POST['appointment_date'],
            $_POST['time_slot'],
            $_POST['notes'] ?? null
        );

        if ($result['success']) {
            $success = $result['message'];
            header('Location: ../payments/pay.php?id=' . $result['appointment_id']);
            exit;
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Appointment - ASAA Healthcare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #207d87;
            --accent-color: #b2ebf2;
            --navbar-dark: #207d87;
            --navbar-light: #e6f2f5;
            --header-gradient: linear-gradient(135deg, #207d87 0%, #4dd0e1 50%, #b2ebf2 100%);
            --success-gradient: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            --light-bg: linear-gradient(135deg, #f0f8ff 0%, #e6f3ff 50%, #f0f8ff 100%);
            --card-shadow: 0 15px 50px rgba(32, 125, 135, 0.12);
            --card-shadow-hover: 0 20px 70px rgba(32, 125, 135, 0.18);
        }

        body {
            background: var(--light-bg);
            min-height: 100vh;
            padding: 2rem 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: #2c3e50;
        }

        .appointment-booking-container {
            max-width: 900px;
            margin: 0 auto;
            padding: 0 1rem;
        }

        /* Beautiful Light Theme Card */
        .booking-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(32, 125, 135, 0.1);
            border-radius: 24px;
            box-shadow: var(--card-shadow);
            overflow: hidden;
            transition: all 0.4s ease;
        }

        .booking-card:hover {
            box-shadow: var(--card-shadow-hover);
            transform: translateY(-5px);
        }

        .booking-header {
            background: var(--header-gradient);
            color: white;
            text-align: center;
            padding: 3.5rem 2rem 3rem 2rem;
            position: relative;
            overflow: hidden;
        }

        .booking-header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.15), transparent);
            animation: shimmer 4s infinite;
        }

        @keyframes shimmer {
            0% {
                transform: translateX(-100%) rotate(45deg);
            }

            100% {
                transform: translateX(100%) rotate(45deg);
            }
        }

        .booking-header h1 {
            font-size: 2.8rem;
            font-weight: bold;
            margin-bottom: 1rem;
            position: relative;
            z-index: 2;
        }

        .booking-header p {
            font-size: 1.2rem;
            opacity: 0.9;
            margin-bottom: 0;
            position: relative;
            z-index: 2;
        }

        .booking-body {
            padding: 3rem 2.5rem;
            background: linear-gradient(135deg, #ffffff 0%, #f8fdfe 100%);
        }

        /* Back Button */
        .back-nav {
            margin-bottom: 2rem;
        }

        .btn-back {
            background: linear-gradient(135deg, var(--primary-color), #4dd0e1);
            color: white;
            border: none;
            border-radius: 12px;
            padding: 0.75rem 1.5rem;
            font-weight: 500;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .btn-back:hover {
            background: linear-gradient(135deg, #196872, #26bbd1);
            color: white;
            transform: translateX(-5px);
            box-shadow: 0 4px 15px rgba(32, 125, 135, 0.3);
        }

        /* Enhanced Form Styling */
        .form-section {
            background: linear-gradient(135deg, #ffffff 0%, #f8fdfe 100%);
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 2rem;
            border: 1px solid rgba(32, 125, 135, 0.1);
            box-shadow: 0 4px 20px rgba(32, 125, 135, 0.05);
        }

        .form-label {
            font-weight: 600;
            color: var(--navbar-dark);
            margin-bottom: 0.75rem;
            font-size: 1.05rem;
            letter-spacing: 0.3px;
            display: flex;
            align-items: center;
        }

        .form-label i {
            margin-right: 0.75rem;
            color: var(--primary-color);
            font-size: 1.2rem;
        }

        .form-control,
        .form-select {
            border-radius: 14px;
            border: 2px solid #e6f3ff;
            padding: 1.1rem 1.5rem;
            font-size: 1.05rem;
            background: linear-gradient(135deg, #ffffff, #fafcfc);
            transition: all 0.3s ease;
            min-height: 56px;
            color: var(--navbar-dark);
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--primary-color);
            background: white;
            box-shadow: 0 0 0 6px rgba(32, 125, 135, 0.15);
            outline: none;
            transform: scale(1.02);
        }

        /* Premium Select2 Styling */
        .select2-container--default .select2-selection--single {
            border: 2px solid #e6f3ff !important;
            border-radius: 14px !important;
            height: 56px !important;
            background: linear-gradient(135deg, #ffffff, #fafcfc) !important;
            padding: 0 1.5rem !important;
            display: flex !important;
            align-items: center !important;
            transition: all 0.3s ease !important;
            box-shadow: 0 2px 8px rgba(32, 125, 135, 0.05) !important;
        }

        .select2-container--default .select2-selection--single:hover {
            border-color: var(--primary-color) !important;
            box-shadow: 0 4px 15px rgba(32, 125, 135, 0.12) !important;
        }

        .select2-container--default.select2-container--focus .select2-selection--single {
            border-color: var(--primary-color) !important;
            box-shadow: 0 0 0 6px rgba(32, 125, 135, 0.15) !important;
            transform: scale(1.02) !important;
        }

        .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: var(--navbar-dark) !important;
            line-height: 56px !important;
            padding: 0 !important;
            font-size: 1.05rem !important;
            font-weight: 500 !important;
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 54px !important;
            right: 15px !important;
        }

        .select2-dropdown {
            border-radius: 14px !important;
            border: 2px solid var(--primary-color) !important;
            box-shadow: 0 15px 50px rgba(32, 125, 135, 0.2) !important;
            background: white !important;
        }

        .select2-results__option {
            padding: 1.25rem !important;
            font-size: 1rem !important;
            border-bottom: 1px solid #f8f9fa !important;
        }

        .select2-results__option--highlighted {
            background: var(--header-gradient) !important;
            color: white !important;
        }

        .select2-search__field {
            border-radius: 10px !important;
            border: 2px solid #e6f3ff !important;
            padding: 0.75rem !important;
        }

        /* Step Indicator */
        .step-indicator {
            display: flex;
            justify-content: center;
            align-items: center;
            margin-bottom: 3rem;
            position: relative;
        }

        .step-indicator::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 20%;
            right: 20%;
            height: 3px;
            background: linear-gradient(90deg, #e6f3ff, var(--accent-color), #e6f3ff);
            z-index: 1;
        }

        .step {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin: 0 2rem;
            color: #6c757d;
            position: relative;
            z-index: 2;
            background: white;
            padding: 0 1rem;
        }

        .step.active {
            color: var(--primary-color);
            font-weight: bold;
        }

        .step.completed {
            color: #28a745;
        }

        .step-number {
            background: linear-gradient(135deg, #e6f3ff, #f0f8ff);
            border: 2px solid #dee2e6;
            border-radius: 50%;
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-bottom: 0.75rem;
            transition: all 0.3s ease;
            font-size: 1.1rem;
        }

        .step.active .step-number {
            background: var(--header-gradient);
            color: white;
            transform: scale(1.2);
            box-shadow: 0 6px 20px rgba(32, 125, 135, 0.3);
            border-color: var(--primary-color);
        }

        .step.completed .step-number {
            background: var(--success-gradient);
            color: white;
            transform: scale(1.1);
            border-color: #28a745;
        }

        /* Doctor Info Card */
        .doctor-info {
            background: var(--header-gradient);
            color: white;
            border-radius: 18px;
            padding: 2.5rem;
            margin: 2rem 0;
            display: none;
            position: relative;
            overflow: hidden;
            box-shadow: 0 8px 30px rgba(32, 125, 135, 0.2);
        }

        .doctor-info::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 200px;
            height: 200px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            animation: pulse 4s ease-in-out infinite;
        }

        @keyframes pulse {

            0%,
            100% {
                transform: scale(1);
                opacity: 0.7;
            }

            50% {
                transform: scale(1.1);
                opacity: 0.3;
            }
        }

        .doctor-info.show {
            display: block;
            animation: slideUp 0.5s ease;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .doctor-avatar {
            width: 75px;
            height: 75px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2rem;
            font-weight: bold;
            margin-right: 2rem;
            border: 3px solid rgba(255, 255, 255, 0.3);
        }

        /* Time Slots Grid */
        .time-slots-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
            gap: 1.25rem;
            margin-top: 2rem;
        }

        .time-slot {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            border: 2px solid #e6f3ff;
            border-radius: 16px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: center;
            min-height: 90px;
            font-weight: 500;
            background: linear-gradient(135deg, #ffffff, #f8fdfe);
            position: relative;
            overflow: hidden;
        }

        .time-slot::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--primary-color);
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }

        .time-slot:hover:not(.booked):not(.past) {
            border-color: var(--primary-color);
            background: linear-gradient(135deg, var(--accent-color), #f0f8ff);
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(32, 125, 135, 0.2);
        }

        .time-slot:hover::before {
            transform: scaleX(1);
        }

        .time-slot.available {
            border-color: #28a745;
            background: linear-gradient(135deg, #f8fff8, #e8f5e8);
            color: #155724;
        }

        .time-slot.available:hover {
            background: var(--success-gradient);
            color: #155724;
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(40, 167, 69, 0.3);
        }

        .time-slot.selected {
            background: var(--header-gradient);
            color: white;
            border-color: var(--navbar-dark);
            transform: translateY(-5px) scale(1.05);
            box-shadow: 0 12px 35px rgba(32, 125, 135, 0.4);
        }

        .time-slot.selected::before {
            transform: scaleX(1);
            background: rgba(255, 255, 255, 0.4);
            height: 6px;
        }

        .time-slot.booked {
            border-color: #dc3545;
            background: linear-gradient(135deg, #fff5f5, #ffe6e6);
            color: #721c24;
            cursor: not-allowed;
            opacity: 0.6;
        }

        .time-slot.past {
            border-color: #6c757d;
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            color: #6c757d;
            cursor: not-allowed;
            opacity: 0.5;
        }

        /* Submit Button */
        .btn-book-appointment {
            background: var(--success-gradient);
            border: none;
            border-radius: 16px;
            padding: 1.5rem 2rem;
            font-size: 1.25rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            width: 100%;
            transition: all 0.4s ease;
            position: relative;
            overflow: hidden;
            text-transform: uppercase;
            box-shadow: 0 6px 20px rgba(40, 167, 69, 0.2);
        }

        .btn-book-appointment:hover:not(:disabled) {
            transform: translateY(-3px);
            box-shadow: 0 12px 35px rgba(40, 167, 69, 0.4);
        }

        .btn-book-appointment:disabled {
            background: linear-gradient(135deg, #dee2e6, #adb5bd);
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        /* Loading States */
        .loading-slots {
            text-align: center;
            padding: 3rem;
            color: var(--primary-color);
            background: linear-gradient(135deg, rgba(32, 125, 135, 0.05), rgba(178, 235, 242, 0.15));
            border-radius: 16px;
            border: 2px dashed rgba(32, 125, 135, 0.2);
        }

        .loading-spinner {
            animation: spin 1s linear infinite;
            font-size: 1.5rem;
        }

        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        /* Alert Styling */
        .alert {
            border-radius: 16px;
            border: none;
            padding: 1.5rem;
            font-weight: 500;
        }

        .alert-danger {
            background: linear-gradient(135deg, #fff5f5, #ffe6e6);
            color: #721c24;
        }

        .alert-success {
            background: linear-gradient(135deg, #f0fff4, #e6ffed);
            color: #155724;
        }

        .alert-warning {
            background: linear-gradient(135deg, #fffbf0, #fff3cd);
            color: #856404;
        }

        /* Mobile Responsive */
        @media (max-width: 768px) {
            body {
                padding: 1rem 0;
            }

            .booking-header {
                padding: 2.5rem 1.5rem 2rem 1.5rem;
            }

            .booking-header h1 {
                font-size: 2.2rem;
            }

            .booking-body {
                padding: 2rem 1.5rem;
            }

            .form-section {
                padding: 1.5rem;
                margin-bottom: 1.5rem;
            }

            .time-slots-grid {
                grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
                gap: 1rem;
            }

            .time-slot {
                padding: 1.25rem 1rem;
                min-height: 80px;
                font-size: 0.95rem;
            }
        }

        @media (max-width: 480px) {
            .time-slots-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .step {
                margin: 0 1rem;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <!-- Enhanced Back Navigation -->
        <div class="back-nav">
            <a href="../dashboard/patient.php" class="btn btn-back">
                <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
            </a>
        </div>

        <div class="appointment-booking-container">
            <div class="booking-card">
                <div class="booking-header">
                    <h1><i class="fas fa-calendar-plus me-3"></i>Book Your Appointment</h1>
                    <p>Schedule your visit with our expert medical professionals</p>
                </div>

                <div class="booking-body">
                    <!-- Step Indicator -->
                    <div class="step-indicator">
                        <div class="step active" id="step1">
                            <div class="step-number">1</div>
                            <span>Choose Doctor</span>
                        </div>
                        <div class="step" id="step2">
                            <div class="step-number">2</div>
                            <span>Date & Time</span>
                        </div>
                        <div class="step" id="step3">
                            <div class="step-number">3</div>
                            <span>Confirm</span>
                        </div>
                    </div>

                    <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong><?= htmlspecialchars($error) ?></strong>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <strong><?= htmlspecialchars($success) ?></strong>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST" id="bookingForm">
                        <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">

                        <!-- Step 1: Doctor Selection -->
                        <div class="form-section">
                            <h4 class="mb-4" style="color: var(--primary-color);">
                                <i class="fas fa-user-md me-2"></i>Choose Your Healthcare Provider
                            </h4>

                            <div class="row">
                                <div class="col-lg-6">
                                    <div class="mb-4">
                                        <label for="specialization" class="form-label">
                                            <i class="fas fa-stethoscope"></i>Medical Specialization
                                        </label>
                                        <select class="form-select" id="specialization">
                                            <option value="">🏥 Browse All Specializations</option>
                                            <?php foreach ($specializations as $spec): ?>
                                                <option value="<?= $spec['specialization_id'] ?>">
                                                    <?= htmlspecialchars($spec['specialization_name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="text-muted">
                                            <i class="fas fa-lightbulb me-1"></i>
                                            Filter doctors by medical specialty
                                        </small>
                                    </div>
                                </div>

                                <div class="col-lg-6">
                                    <div class="mb-4">
                                        <label for="doctor_id" class="form-label">
                                            <i class="fas fa-user-md"></i>Select Doctor *
                                        </label>
                                        <select class="form-select" id="doctor_id" name="doctor_id" required>
                                            <option value="">🔍 Search & Choose Your Doctor</option>
                                            <?php foreach ($doctors as $doctor): ?>
                                                <option value="<?= $doctor['user_id'] ?>"
                                                    data-specialization-id="<?= $doctor['specialization_id'] ?>"
                                                    data-specialization="<?= $doctor['specialization_name'] ?>"
                                                    data-fee="<?= $doctor['consultation_fee'] ?>"
                                                    data-experience="<?= $doctor['experience_years'] ?>"
                                                    data-qualifications="<?= $doctor['qualifications'] ?>">
                                                    Dr. <?= htmlspecialchars($doctor['first_name'] . ' ' . $doctor['last_name']) ?>
                                                    - <?= htmlspecialchars($doctor['specialization_name']) ?>
                                                    (LKR <?= number_format($doctor['consultation_fee'], 2) ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- Doctor Information Card -->
                            <div class="doctor-info" id="doctorInfo">
                                <div class="d-flex align-items-center position-relative" style="z-index: 2;">
                                    <div class="doctor-avatar">
                                        <i class="fas fa-user-md"></i>
                                    </div>
                                    <div class="flex-grow-1">
                                        <h4 class="mb-2" id="selectedDoctorName">Doctor Name</h4>
                                        <p class="mb-2 opacity-75" id="selectedDoctorSpec">
                                            <i class="fas fa-stethoscope me-2"></i>Specialization
                                        </p>
                                        <p class="mb-1 fw-bold" id="selectedDoctorFee">
                                            <i class="fas fa-tag me-2"></i>Consultation Fee
                                        </p>
                                        <p class="mb-0 opacity-75" id="selectedDoctorExp">
                                            <i class="fas fa-award me-2"></i>Experience & Qualifications
                                        </p>
                                    </div>
                                    <div class="text-end">
                                        <div class="badge bg-light text-dark" style="font-size: 1rem; padding: 0.75rem 1.25rem; border-radius: 25px;">
                                            <i class="fas fa-check-circle me-2" style="color: #28a745;"></i>Selected
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Step 2: Date & Time Selection -->
                        <div class="form-section">
                            <h4 class="mb-4" style="color: var(--primary-color);">
                                <i class="fas fa-calendar me-2"></i>Select Date & Time
                            </h4>

                            <div class="mb-4">
                                <label for="appointment_date" class="form-label">
                                    <i class="fas fa-calendar"></i>Preferred Appointment Date *
                                </label>
                                <input type="date" class="form-control" id="appointment_date"
                                    name="appointment_date" min="<?= date('Y-m-d') ?>"
                                    max="<?= date('Y-m-d', strtotime('+3 months')) ?>" required>
                                <small class="text-muted">
                                    <i class="fas fa-info-circle me-1"></i>
                                    Appointments available up to 1 months in advance
                                </small>
                            </div>

                            <div class="mb-4">
                                <label class="form-label">
                                    <i class="fas fa-clock"></i>Choose Your Preferred Time Slot *
                                </label>
                                <div id="time-slots-container">
                                    <div class="loading-slots">
                                        <i class="fas fa-info-circle me-2"></i>
                                        Please select a doctor and date to view available time slots
                                    </div>
                                </div>
                                <input type="hidden" name="time_slot" id="selected_time_slot" required>
                            </div>
                        </div>

                        <!-- Step 3: Additional Information -->
                        <div class="form-section">
                            <h4 class="mb-4" style="color: var(--primary-color);">
                                <i class="fas fa-notes-medical me-2"></i>Additional Information
                            </h4>

                            <div class="mb-4">
                                <label for="notes" class="form-label">
                                    <i class="fas fa-file-medical-alt"></i>Symptoms & Notes
                                </label>
                                <textarea class="form-control" id="notes" name="notes" rows="4"
                                    style="resize: vertical;"
                                    placeholder="Help your doctor prepare for your visit:&#10;&#10;• Describe your current symptoms&#10;• How long have you been experiencing them?&#10;• Any medications you're currently taking&#10;• Specific concerns or questions&#10;&#10;Example: Experiencing chest pain for 3 days, especially during physical activity. Currently taking aspirin daily."></textarea>
                                <small class="text-muted">
                                    <i class="fas fa-lightbulb me-1"></i>
                                    Detailed information helps provide better healthcare (optional)
                                </small>
                            </div>

                            <!-- Submit Section -->
                            <div class="text-center" style="background: linear-gradient(135deg, rgba(32, 125, 135, 0.08), rgba(178, 235, 242, 0.15)); border-radius: 16px; padding: 2.5rem; border: 1px solid rgba(32, 125, 135, 0.1);">
                                <div class="d-grid">
                                    <button type="submit" name="book_appointment" class="btn btn-book-appointment" id="submitBtn" disabled>
                                        <i class="fas fa-calendar-check me-2"></i>
                                        <span class="btn-text">Book Appointment & Proceed to Payment</span>
                                    </button>
                                </div>

                                <div class="mt-3">
                                    <small class="text-muted">
                                        <i class="fas fa-shield-alt me-1"></i>
                                        Your appointment will be confirmed after secure payment processing
                                    </small>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        // FIXED: Store all doctors data with proper structure
        const allDoctors = <?= json_encode($doctors) ?>;

        $(document).ready(function() {
            console.log('🏥 Available doctors loaded:', allDoctors);

            setMinimumBookingDate();

            // Initialize Select2 for doctor selection
            initializeDoctorSelect();

            // FIXED: Specialization filtering (when user selects specialization first)
            $('#specialization').on('change', function() {
                const specId = $(this).val();
                console.log('🔍 Specialization selected:', specId);

                filterDoctorsBySpecialization(specId);
                hideDoctorInfo();
                clearTimeSlots();
                updateStepIndicator(1);
            });

            // FIXED: Auto-select specialization when doctor is chosen (bidirectional sync)
            $('#doctor_id').on('change', function() {
                const doctorId = $(this).val();

                if (doctorId) {
                    // Find the doctor in our data array
                    const selectedDoctor = allDoctors.find(doctor => doctor.user_id == doctorId);
                    console.log('👨‍⚕️ Doctor selected:', doctorId, 'Doctor data:', selectedDoctor);

                    if (selectedDoctor && selectedDoctor.specialization_id) {
                        // FIXED: Auto-select specialization WITHOUT triggering filtering
                        $('#specialization').off('change');
                        $('#specialization').val(selectedDoctor.specialization_id);
                        $('#specialization').on('change', function() {
                            const specId = $(this).val();
                            filterDoctorsBySpecialization(specId);
                            hideDoctorInfo();
                            clearTimeSlots();
                            updateStepIndicator(1);
                        });

                        // Show doctor info with all details
                        showDoctorInfo(selectedDoctor);
                        updateStepIndicator(2);
                        loadTimeSlots();
                    }
                } else {
                    hideDoctorInfo();
                    updateStepIndicator(1);
                    clearTimeSlots();
                }
            });

            // Date change handler
            $('#appointment_date').on('change', function() {
                if ($('#doctor_id').val() && $(this).val()) {
                    loadTimeSlots();
                }
            });
        });

        function initializeDoctorSelect() {
            $('#doctor_id').select2({
                placeholder: "🔍 Search for a doctor by name or specialization...",
                allowClear: true,
                width: '100%',
                templateResult: formatDoctorOption,
                templateSelection: formatDoctorSelection
            });
        }

        function formatDoctorOption(option) {
            if (!option.id) return option.text;

            // Find doctor data
            const doctor = allDoctors.find(d => d.user_id == option.id);
            if (!doctor) return option.text;

            return $(`
                <div class="d-flex justify-content-between align-items-center py-1">
                    <div>
                        <strong>Dr. ${doctor.first_name} ${doctor.last_name}</strong><br>
                        <small class="text-muted">
                            <i class="fas fa-stethoscope me-1"></i>${doctor.specialization_name}
                            <span class="mx-2">•</span>
                            <i class="fas fa-clock me-1"></i>${doctor.experience_years} years
                        </small>
                    </div>
                    <div class="text-end">
                        <strong style="color: var(--primary-color);">LKR ${parseFloat(doctor.consultation_fee).toLocaleString()}</strong>
                    </div>
                </div>
            `);
        }

        function formatDoctorSelection(option) {
            if (!option.id) return option.text;

            const doctor = allDoctors.find(d => d.user_id == option.id);
            return doctor ? `Dr. ${doctor.first_name} ${doctor.last_name}` : option.text;
        }

        // FIXED: Filter doctors by specialization
        function filterDoctorsBySpecialization(specId) {
            const doctorSelect = $('#doctor_id');

            console.log('🔍 Filtering doctors for specialization ID:', specId);

            // Clear current selection
            doctorSelect.val(null).trigger('change');

            // Destroy Select2 to rebuild options
            doctorSelect.select2('destroy');

            // Remove all options except placeholder
            doctorSelect.find('option:not(:first)').remove();

            // FIXED: Add filtered doctors based on specialization_id match
            const filteredDoctors = specId ?
                allDoctors.filter(doctor => doctor.specialization_id == specId) :
                allDoctors;

            console.log('🏥 Doctors after filtering:', filteredDoctors);

            filteredDoctors.forEach(doctor => {
                const optionText = `Dr. ${doctor.first_name} ${doctor.last_name} - ${doctor.specialization_name} (LKR ${parseFloat(doctor.consultation_fee).toLocaleString()})`;
                const option = new Option(optionText, doctor.user_id);

                // Set all required data attributes
                $(option).attr('data-specialization-id', doctor.specialization_id);
                $(option).attr('data-specialization', doctor.specialization_name);
                $(option).attr('data-fee', doctor.consultation_fee);
                $(option).attr('data-experience', doctor.experience_years);
                $(option).attr('data-qualifications', doctor.qualifications);

                doctorSelect.append(option);
            });

            // Reinitialize Select2 with updated placeholder
            const selectedSpecName = specId ? $('#specialization option:selected').text() : 'doctor';
            const placeholderText = specId ?
                `🔍 Search ${selectedSpecName} specialists...` :
                "🔍 Search for a doctor by name or specialization...";

            doctorSelect.select2({
                placeholder: placeholderText,
                allowClear: true,
                width: '100%',
                templateResult: formatDoctorOption,
                templateSelection: formatDoctorSelection
            });
        }

        // FIXED: Show doctor info with complete data
        function showDoctorInfo(doctor) {
            const doctorInfo = $('#doctorInfo');

            $('#selectedDoctorName').text(`Dr. ${doctor.first_name} ${doctor.last_name}`);
            $('#selectedDoctorSpec').html(`<i class="fas fa-stethoscope me-2"></i>${doctor.specialization_name}`);
            $('#selectedDoctorFee').html(`<i class="fas fa-tag me-2"></i>LKR ${parseFloat(doctor.consultation_fee).toLocaleString('en-US', {minimumFractionDigits: 2})}`);
            $('#selectedDoctorExp').html(`<i class="fas fa-award me-2"></i>${doctor.experience_years} years • ${doctor.qualifications}`);

            doctorInfo.addClass('show');
        }

        function hideDoctorInfo() {
            $('#doctorInfo').removeClass('show');
        }

        function loadTimeSlots() {
            const doctorId = $('#doctor_id').val();
            const date = $('#appointment_date').val();
            const container = $('#time-slots-container');
            const submitBtn = $('#submitBtn');

            if (!doctorId || !date) {
                clearTimeSlots();
                return;
            }

            // Enhanced loading with doctor name
            const doctorName = $('#doctor_id option:selected').text().split(' - ')[0];
            container.html(`
                <div class="loading-slots">
                    <i class="fas fa-spinner fa-spin loading-spinner me-2"></i>
                    <strong>Loading available slots...</strong><br>
                    <small>Checking ${doctorName}'s availability for ${new Date(date).toLocaleDateString()}</small>
                </div>
            `);

            $.ajax({
                url: '../../api/get_time_slots.php',
                method: 'GET',
                data: {
                    doctor_id: doctorId,
                    date: date
                },
                dataType: 'json',
                timeout: 15000,
                success: function(response) {
                    console.log('⏰ Time slots loaded:', response);

                    if (Array.isArray(response) && response.length > 0) {
                        displayTimeSlots(response);
                    } else if (response.error) {
                        showError('❌ Error: ' + response.error);
                    } else {
                        showNoSlots();
                    }
                },
                error: function(xhr, status, error) {
                    console.error('❌ AJAX Error:', error);
                    console.error('📄 Response:', xhr.responseText);

                    showError(`
                        <strong>Unable to load appointment slots</strong><br>
                        Please check your connection and try again.<br>
                        <small class="text-muted">Technical error: ${error}</small>
                    `);
                }
            });
        }

        function setMinimumBookingDate() {
            const now = new Date();
            const currentHour = now.getHours();

            let minDate;

            // If current time is 10 PM or later, minimum date is tomorrow
            if (currentHour >= 22) {
                const tomorrow = new Date(now);
                tomorrow.setDate(tomorrow.getDate() + 1);
                minDate = tomorrow.toISOString().split('T')[0];

                // Show info message
                showToast('⏰ Same-day booking closed after 10 PM. Minimum date set to tomorrow.', 'info');
            } else {
                minDate = now.toISOString().split('T')[0];
            }

            // Set minimum date on date input
            $('#appointment_date').attr('min', minDate);

            console.log(`📅 Minimum booking date set to: ${minDate} (Current hour: ${currentHour})`);
        }

        function displayTimeSlots(slots) {
            const selectedDate = $('#appointment_date').val();
            const today = new Date().toISOString().split('T')[0];
            const isToday = (selectedDate === today);
            const currentHour = new Date().getHours();

            let html = '<div class="time-slots-grid">';

            slots.forEach(slot => {
                const classes = ['time-slot'];
                let slotIcon = '<i class="fas fa-clock"></i>';
                let statusText = 'Available';
                let reasonText = '';

                if (slot.available) {
                    classes.push('available');
                    slotIcon = '<i class="fas fa-check-circle"></i>';
                    statusText = 'Available';
                } else if (slot.booked) {
                    classes.push('booked');
                    slotIcon = '<i class="fas fa-user-times"></i>';
                    statusText = 'Booked';
                } else if (slot.past) {
                    classes.push('past');
                    slotIcon = '<i class="fas fa-history"></i>';
                    statusText = slot.reason || 'Past';
                    reasonText = slot.reason ? `<br><small>${slot.reason}</small>` : '';
                }

                html += `
            <div class="${classes.join(' ')}" 
                 data-time="${slot.time}" 
                 ${!slot.available ? 'style="pointer-events: none;"' : ''}
                 title="${slot.reason || statusText}">
                 ${slotIcon}
                 <strong>${slot.display}</strong>
                 <small>${statusText}${reasonText}</small>
            </div>
        `;
            });

            html += '</div>';

            // Add same-day booking notice if applicable
            if (isToday && currentHour >= 19) {
                html += `
            <div class="alert alert-info mt-3" style="border-radius: 12px;">
                <i class="fas fa-info-circle me-2"></i>
                <strong>Same-day booking notice:</strong> 
                Evening slots are not available after 7:00 PM on the same day. 
                Please select tomorrow or a future date for evening appointments.
            </div>
        `;
            }

            $('#time-slots-container').html(html);

            // Add click handlers for available slots
            $('.time-slot.available').click(function() {
                $('.time-slot').removeClass('selected');
                $(this).addClass('selected');
                $('#selected_time_slot').val($(this).data('time'));

                $('#submitBtn').prop('disabled', false);
                updateStepIndicator(3);

                const selectedTime = $(this).find('strong').text();
                showToast(`✅ Time slot ${selectedTime} selected successfully!`, 'success');
            });
        }


        function showNoSlots() {
            $('#time-slots-container').html(`
                <div class="alert alert-warning">
                    <i class="fas fa-calendar-times fa-2x mb-3"></i><br>
                    <strong>No available slots for this date</strong><br>
                    Please try selecting a different date or another doctor.
                </div>
            `);
        }

        function showError(message) {
            $('#time-slots-container').html(`
                <div class="alert alert-danger">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    ${message}
                </div>
            `);
        }

        function clearTimeSlots() {
            $('#time-slots-container').html(`
                <div class="loading-slots">
                    <i class="fas fa-info-circle me-2"></i>
                    Please select a doctor and date to view available time slots
                </div>
            `);
            $('#selected_time_slot').val('');
            $('#submitBtn').prop('disabled', true);
        }

        function updateStepIndicator(activeStep) {
            $('.step').removeClass('active completed');

            for (let i = 1; i <= 3; i++) {
                const step = $(`#step${i}`);
                if (i < activeStep) {
                    step.addClass('completed');
                } else if (i === activeStep) {
                    step.addClass('active');
                }
            }
        }

        // Enhanced form submission
        $('#bookingForm').submit(function(e) {
            const submitBtn = $('#submitBtn');
            const btnText = submitBtn.find('.btn-text');

            if (!$('#selected_time_slot').val()) {
                e.preventDefault();
                showToast('⚠️ Please select a time slot before booking!', 'error');
                return false;
            }

            // Enhanced loading state
            btnText.text('Processing Your Appointment...');
            submitBtn.prepend('<i class="fas fa-heartbeat fa-beat me-2"></i>');
            submitBtn.prop('disabled', true);
            submitBtn.css('background', 'linear-gradient(135deg, #17a2b8, #138496)');

            showToast('🏥 Processing your appointment request...', 'info');
        });

        // Toast notification system
        function showToast(message, type = 'info') {
            const toastContainer = getToastContainer();
            const colors = {
                success: '#28a745',
                error: '#dc3545',
                warning: '#ffc107',
                info: 'var(--primary-color)'
            };
            const icons = {
                success: 'check-circle',
                error: 'exclamation-triangle',
                warning: 'exclamation-triangle',
                info: 'info-circle'
            };

            const toastId = 'toast_' + Date.now();
            const toastHtml = `
                <div class="toast align-items-center text-white border-0" role="alert" 
                     style="background: ${colors[type]}; border-radius: 12px; min-width: 320px;" id="${toastId}">
                    <div class="d-flex">
                        <div class="toast-body fw-bold">
                            <i class="fas fa-${icons[type]} me-2"></i>${message}
                        </div>
                        <button type="button" class="btn-close btn-close-white me-2 m-auto" 
                                data-bs-dismiss="toast"></button>
                    </div>
                </div>
            `;

            toastContainer.insertAdjacentHTML('beforeend', toastHtml);
            const toast = new bootstrap.Toast(document.getElementById(toastId), {
                delay: 4000
            });
            toast.show();
        }

        function getToastContainer() {
            let container = document.getElementById('toastContainer');
            if (!container) {
                container = document.createElement('div');
                container.id = 'toastContainer';
                container.className = 'toast-container position-fixed top-0 end-0 p-3';
                container.style.zIndex = '1100';
                document.body.appendChild(container);
            }
            return container;
        }
    </script>
</body>

</html>