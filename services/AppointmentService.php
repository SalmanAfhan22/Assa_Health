<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../repositories/AppointmentRepository.php';

class AppointmentService {
    private $appointmentRepo;
    
    public function __construct() {
        $this->appointmentRepo = new AppointmentRepository();
    }
    
    public function getAvailableSlots($doctorId, $date) {
        // Generate all possible slots
        $startTime = new DateTime(CLINIC_START_TIME);
        $endTime = new DateTime(CLINIC_END_TIME);
        $lunchStart = new DateTime(LUNCH_START);
        $lunchEnd = new DateTime(LUNCH_END);
        
        $slots = [];
        $current = clone $startTime;
        
        while ($current < $endTime) {
            $timeStr = $current->format('H:i');
            
            // Skip lunch break
            if ($current >= $lunchStart && $current < $lunchEnd) {
                $current->add(new DateInterval('PT' . SLOT_DURATION . 'M'));
                continue;
            }
            
            // Check if slot is available
            $isBooked = $this->appointmentRepo->isSlotBooked($doctorId, $date, $timeStr);
            
            // Check if time has passed (for today only)
            $isPast = false;
            if ($date === date('Y-m-d')) {
                $isPast = $current <= new DateTime();
            }
            
            $slots[] = [
                'time' => $timeStr,
                'display' => $current->format('g:i A'),
                'available' => !$isBooked && !$isPast,
                'booked' => $isBooked,
                'past' => $isPast
            ];
            
            $current->add(new DateInterval('PT' . SLOT_DURATION . 'M'));
        }
        
        return $slots;
    }
    
    public function bookAppointment($patientId, $doctorId, $date, $timeSlot, $notes = null) {
        // Start transaction
        global $db;
        $db->beginTransaction();
        
        try {
            // Lock and check availability
            $stmt = $db->prepare("
                SELECT COUNT(*) as count 
                FROM appointments 
                WHERE doctor_id = ? AND appointment_date = ? AND time_slot = ? 
                AND status NOT IN ('CANCELLED')
                FOR UPDATE
            ");
            $stmt->execute([$doctorId, $date, $timeSlot]);
            $result = $stmt->fetch();
            
            if ($result['count'] > 0) {
                $db->rollBack();
                return ['success' => false, 'message' => 'Time slot no longer available'];
            }
            
            // Create appointment
            $appointmentId = $this->appointmentRepo->create([
                'patient_id' => $patientId,
                'doctor_id' => $doctorId,
                'appointment_date' => $date,
                'time_slot' => $timeSlot,
                'status' => 'REVIEW',
                'notes' => $notes,
                'created_by' => $patientId
            ]);
            
            // Get consultation fee
            $fee = $this->appointmentRepo->getDoctorFee($doctorId);
            
            // Create payment record
            $this->createPaymentRecord($appointmentId, $patientId, $doctorId, $fee);
            
            $db->commit();
            
            return [
                'success' => true, 
                'appointment_id' => $appointmentId,
                'message' => 'Appointment booked successfully'
            ];
            
        } catch (Exception $e) {
            $db->rollBack();
            return ['success' => false, 'message' => 'Booking failed: ' . $e->getMessage()];
        }
    }
    
    private function createPaymentRecord($appointmentId, $patientId, $doctorId, $amount) {
        global $db;
        
        $stmt = $db->prepare("
            INSERT INTO payments (appointment_id, patient_id, doctor_id, amount, 
                                payment_status, created_at)
            VALUES (?, ?, ?, ?, 'PENDING', NOW())
        ");
        
        return $stmt->execute([$appointmentId, $patientId, $doctorId, $amount]);
    }
    
    public function getAppointmentsByPatient($patientId) {
        return $this->appointmentRepo->getByPatient($patientId);
    }
    
    public function getAppointmentsByDoctor($doctorId) {
        return $this->appointmentRepo->getByDoctor($doctorId);
    }
    
    public function updateAppointmentStatus($appointmentId, $status, $userId) {
        return $this->appointmentRepo->updateStatus($appointmentId, $status, $userId);
    }
}
?>
