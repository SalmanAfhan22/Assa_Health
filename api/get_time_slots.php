<?php
require_once '../config/config.php';
require_once '../services/AppointmentService.php';

header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');

// Disable error display for clean JSON
error_reporting(E_ALL);
ini_set('display_errors', 0);

if (!isset($_GET['doctor_id']) || !isset($_GET['date'])) {
    echo json_encode(['error' => 'Missing required parameters: doctor_id and date']);
    exit;
}

try {
    $doctorId = intval($_GET['doctor_id']);
    $date = $_GET['date'];

    // Validate date format
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        throw new Exception('Invalid date format. Use YYYY-MM-DD');
    }

    // Validate doctor ID
    if ($doctorId <= 0) {
        throw new Exception('Invalid doctor ID');
    }

    // Check if date is in the past
    if ($date < date('Y-m-d')) {
        echo json_encode(['error' => 'Cannot book appointments in the past']);
        exit;
    }

    $appointmentService = new AppointmentService();
    $slots = $appointmentService->getAvailableSlots($doctorId, $date);

    // ENHANCED: Apply same-day booking restrictions
    $enhancedSlots = applySmartTimeRestrictions($slots, $date);

    // Return valid JSON
    echo json_encode($enhancedSlots, JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log("get_time_slots.php error: " . $e->getMessage());

    echo json_encode([
        'error' => 'Failed to load time slots',
        'message' => $e->getMessage(),
        'debug' => [
            'doctor_id' => $doctorId ?? null,
            'date' => $date ?? null,
            'current_time' => date('Y-m-d H:i:s')
        ]
    ]);
}

/**
 * Apply ASAA Healthcare smart time restrictions
 * Clinic Hours: 8 AM - 10 PM (with 12-1 PM lunch break)
 * Same-day cutoff: 7 PM (no booking for remaining evening slots)
 */
function applySmartTimeRestrictions($slots, $date)
{
    $currentDateTime = new DateTime();
    $appointmentDate = new DateTime($date);
    $isToday = ($currentDateTime->format('Y-m-d') === $date);

    // Define clinic operating hours and restrictions
    $clinicStart = 8;  // 8 AM
    $clinicEnd = 22;   // 10 PM
    $lunchStart = 12;  // 12 PM
    $lunchEnd = 13;    // 1 PM
    $sameDayCutoff = 19; // 7 PM (cutoff for same-day booking)

    $currentHour = (int) $currentDateTime->format('H');
    $currentMinute = (int) $currentDateTime->format('i');
    $currentTimeInMinutes = ($currentHour * 60) + $currentMinute;

    $enhancedSlots = [];

    // Generate all possible time slots
    for ($hour = $clinicStart; $hour <= $clinicEnd; $hour++) {
        // Skip lunch hour
        if ($hour >= $lunchStart && $hour < $lunchEnd) {
            continue;
        }

        $timeString = sprintf('%02d:00:00', $hour);
        $displayTime = date('g:i A', strtotime($timeString));
        $slotTimeInMinutes = $hour * 60;

        $slot = [
            'time' => $timeString,
            'display' => $displayTime,
            'available' => true,
            'booked' => false,
            'past' => false,
            'reason' => ''
        ];

        // Check if this slot is already booked (from existing slots data)
        $existingSlot = null;
        if (is_array($slots)) {
            foreach ($slots as $existingSlotData) {
                if (
                    isset($existingSlotData['time']) &&
                    date('H:i:s', strtotime($existingSlotData['time'])) === $timeString
                ) {
                    $existingSlot = $existingSlotData;
                    break;
                }
            }
        }

        // Apply existing slot data
        if ($existingSlot) {
            $slot['available'] = $existingSlot['available'] ?? true;
            $slot['booked'] = $existingSlot['booked'] ?? false;
            $slot['past'] = $existingSlot['past'] ?? false;
        }

        // ENHANCED: Apply same-day booking restrictions
        if ($isToday) {
            // If current time is past the slot time, mark as past
            if ($slotTimeInMinutes <= $currentTimeInMinutes) {
                $slot['available'] = false;
                $slot['past'] = true;
                $slot['reason'] = 'Past time';
            }
            // If current time is after 7 PM, disable remaining evening slots
            elseif ($currentHour >= $sameDayCutoff && $hour >= $sameDayCutoff) {
                $slot['available'] = false;
                $slot['past'] = true;
                $slot['reason'] = 'Same-day cutoff (after 7 PM)';
            }
            // If current time is very close to slot time (within 3 hours), mark as past
            elseif (($slotTimeInMinutes - $currentTimeInMinutes) < 180) {
                $slot['available'] = false;
                $slot['past'] = true;
                $slot['reason'] = 'Too close to appointment time';
            }
        }

        $enhancedSlots[] = $slot;
    }

    return $enhancedSlots;
}
