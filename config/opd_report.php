<?php

return [
    // Appointment destination, not the department of the visit that created the appointment.
    'appointment_department_column' => 'depcode',
    'doctor_departments' => ['009'],
    'home_departments' => ['999'],
    'not_found_diagnoses' => ['Z532'],
    // Cancellation dates come from ovst_cancel and the first department from ovst_service_time.
];
