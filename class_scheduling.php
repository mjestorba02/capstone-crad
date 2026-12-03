<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'db.php';

/* =========================================================
   TEACHER DATA
========================================================= */

$teachers = [
    'Dr. Maria Santos',
    'Prof. John Mendoza',
    'Ms. Carla Lopez',
    'Dr. Michael Reyes',
    'Prof. Ana Garcia',
    'Mr. Rafael Castillo'
];

$teacherInfo = [
    'Dr. Maria Santos' => [
        'photo' => 'Uploads/Prof.jpg',
        'department' => 'Information Technology',
        'position' => 'Associate Professor',
        'specialization' => 'Web Development'
    ],
    'Prof. John Mendoza' => [
        'photo' => 'uploads/john-mendoza.jpg',
        'department' => 'Information Technology',
        'position' => 'Professor',
        'specialization' => 'Data Structures'
    ],
    'Ms. Carla Lopez' => [
        'photo' => 'uploads/carla-lopez.jpg',
        'department' => 'Information Technology',
        'position' => 'Instructor',
        'specialization' => 'Database Systems'
    ],
    'Dr. Michael Reyes' => [
        'photo' => 'uploads/michael-reyes.jpg',
        'department' => 'Information Technology',
        'position' => 'Department Faculty',
        'specialization' => 'Network Security'
    ],
    'Prof. Ana Garcia' => [
        'photo' => 'uploads/ana-garcia.jpg',
        'department' => 'Information Technology',
        'position' => 'Professor',
        'specialization' => 'Programming'
    ],
    'Mr. Rafael Castillo' => [
        'photo' => 'uploads/rafael-castillo.jpg',
        'department' => 'Information Technology',
        'position' => 'Instructor',
        'specialization' => 'Computer Ethics'
    ]
];

if (!isset($_SESSION['teacher_info'])) {
    $_SESSION['teacher_info'] = $teacherInfo;
}

$teacherRosterError = '';
try {
    $teacherRecords = $pdo->query(
        "SELECT name, department, position, specialization, photo_path
         FROM advisers
         WHERE status = 'Active'
         ORDER BY name"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($teacherRecords as $record) {
        $name = trim((string) $record['name']);
        if ($name === '') {
            continue;
        }
        if (!in_array($name, $teachers, true)) {
            $teachers[] = $name;
        }
        $teacherInfo[$name] = array_merge(
            $teacherInfo[$name] ?? [],
            array_filter([
                'department' => $record['department'],
                'position' => $record['position'],
                'specialization' => $record['specialization'],
                'photo' => $record['photo_path']
            ], static fn($value) => $value !== null && $value !== '')
        );
    }
} catch (PDOException $exception) {
    error_log('Class scheduling teacher roster load failed: ' . $exception->getMessage());
    $teacherRosterError = 'Teacher profile records could not be loaded. Existing schedules are still available.';
}

$teacherInfo = array_merge($_SESSION['teacher_info'], $teacherInfo);
$teachers = array_values(array_unique(array_merge(
    $teachers,
    array_keys($_SESSION['teacher_info'])
)));

$subjects = [
    'IT 101 - Web Fundamentals',
    'IT 102 - Data Structures',
    'IT 103 - Database Systems',
    'IT 104 - Network Security',
    'IT 105 - Programming',
    'IT 106 - Computer Ethics'
];

$sections = ['1A', '2B', '3C', '3D', '4A'];

$buildings = [
    'Main Building',
    'Science Building'
];

$roomTypes = [
    'Regular Classroom',
    'Laboratory',
    'Computer Laboratory'
];

/* =========================================================
   ROOM DATA
========================================================= */

$rooms = [
    [
        'number' => '101',
        'building' => 'Main Building',
        'type' => 'Regular Classroom',
        'capacity' => 40,
        'status' => 'Available'
    ],
    [
        'number' => '102',
        'building' => 'Main Building',
        'type' => 'Regular Classroom',
        'capacity' => 40,
        'status' => 'Available'
    ],
    [
        'number' => '201',
        'building' => 'Main Building',
        'type' => 'Laboratory',
        'capacity' => 30,
        'status' => 'Occupied'
    ],
    [
        'number' => '202',
        'building' => 'Main Building',
        'type' => 'Laboratory',
        'capacity' => 30,
        'status' => 'Available'
    ],
    [
        'number' => '301',
        'building' => 'Science Building',
        'type' => 'Computer Laboratory',
        'capacity' => 25,
        'status' => 'Available'
    ],
    [
        'number' => '302',
        'building' => 'Science Building',
        'type' => 'Regular Classroom',
        'capacity' => 50,
        'status' => 'Maintenance'
    ],
    [
        'number' => '401',
        'building' => 'Science Building',
        'type' => 'Regular Classroom',
        'capacity' => 50,
        'status' => 'Available'
    ],
    [
        'number' => '402',
        'building' => 'Science Building',
        'type' => 'Regular Classroom',
        'capacity' => 40,
        'status' => 'Available'
    ]
];

/* =========================================================
   INITIAL CLASS SCHEDULES
========================================================= */

if (!isset($_SESSION['class_schedules'])) {
    $_SESSION['class_schedules'] = [
        [
            'teacher' => 'Dr. Maria Santos',
            'subject' => 'IT 101 - Web Fundamentals',
            'section' => '1A',
            'day' => 'Mon',
            'time' => '7:00 AM - 8:00 AM',
            'room' => 'Lab 1'
        ],
        [
            'teacher' => 'Prof. John Mendoza',
            'subject' => 'IT 102 - Data Structures',
            'section' => '2B',
            'day' => 'Tue',
            'time' => '8:00 AM - 9:00 AM',
            'room' => 'Lab 2'
        ],
        [
            'teacher' => 'Ms. Carla Lopez',
            'subject' => 'IT 103 - Database Systems',
            'section' => '3C',
            'day' => 'Wed',
            'time' => '10:00 AM - 11:00 AM',
            'room' => 'Lab 3'
        ],
        [
            'teacher' => 'Dr. Michael Reyes',
            'subject' => 'IT 104 - Network Security',
            'section' => '3C',
            'day' => 'Thu',
            'time' => '1:00 PM - 2:00 PM',
            'room' => 'Lab 2'
        ],
        [
            'teacher' => 'Prof. Ana Garcia',
            'subject' => 'IT 105 - Programming',
            'section' => '2A',
            'day' => 'Fri',
            'time' => '9:00 AM - 10:00 AM',
            'room' => 'Lab 1'
        ],
        [
            'teacher' => 'Mr. Rafael Castillo',
            'subject' => 'IT 106 - Computer Ethics',
            'section' => '4A',
            'day' => 'Tue',
            'time' => '3:00 PM - 4:00 PM',
            'room' => 'Lab 4'
        ]
    ];
}

/* =========================================================
   ADD / EDIT / DELETE SCHEDULE
========================================================= */

$scheduleActionError = '';
$teacherActionError = '';
$postedSchedule = [];
$postedTeacherProfile = [
    'name' => '',
    'department' => '',
    'position' => '',
    'specialization' => ''
];
if (!isset($_SESSION['class_scheduling_csrf'])) {
    $_SESSION['class_scheduling_csrf'] = bin2hex(random_bytes(32));
}
$scheduleCsrfToken = $_SESSION['class_scheduling_csrf'];

if (!function_exists('classScheduleTimeMinutes')) {
    function classScheduleTimeMinutes(string $timeRange): ?array
    {
        if (!preg_match('/^\s*(\d{1,2}:\d{2}\s*[AP]M)\s*-\s*(\d{1,2}:\d{2}\s*[AP]M)\s*$/i', $timeRange, $matches)) {
            return null;
        }

        $start = DateTime::createFromFormat('!g:i A', strtoupper(preg_replace('/\s+/', ' ', trim($matches[1]))));
        $startErrors = DateTime::getLastErrors();
        $end = DateTime::createFromFormat('!g:i A', strtoupper(preg_replace('/\s+/', ' ', trim($matches[2]))));
        $endErrors = DateTime::getLastErrors();
        if (
            !$start ||
            !$end ||
            ($startErrors && ($startErrors['warning_count'] || $startErrors['error_count'])) ||
            ($endErrors && ($endErrors['warning_count'] || $endErrors['error_count']))
        ) {
            return null;
        }

        $startMinutes = ((int) $start->format('G') * 60) + (int) $start->format('i');
        $endMinutes = ((int) $end->format('G') * 60) + (int) $end->format('i');
        return $endMinutes > $startMinutes ? [$startMinutes, $endMinutes] : null;
    }
}

if (!function_exists('classScheduleRoomKey')) {
    function classScheduleRoomKey(string $room): string
    {
        $room = strtolower(trim($room));
        return preg_replace('/^(?:room|rm\.?)\s*/', '', $room);
    }
}

function saveUploadedTeacherPhoto(array $upload): string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The teacher photo upload did not complete.');
    }
    if (!isset($upload['size']) || $upload['size'] < 1 || $upload['size'] > 3 * 1024 * 1024) {
        throw new RuntimeException('Teacher photos must be no larger than 3 MB.');
    }
    if (!is_uploaded_file($upload['tmp_name'] ?? '')) {
        throw new RuntimeException('The uploaded teacher photo could not be verified.');
    }

    $image = getimagesize($upload['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];
    $mimeType = $image['mime'] ?? '';
    if (!$image || !isset($extensions[$mimeType])) {
        throw new RuntimeException('Upload a valid JPG, PNG, or WebP teacher photo.');
    }

    $directory = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'teacher_photos';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('The teacher photo upload directory could not be created.');
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
    if (!move_uploaded_file($upload['tmp_name'], $directory . DIRECTORY_SEPARATOR . $fileName)) {
        throw new RuntimeException('The teacher photo could not be saved.');
    }

    return 'uploads/teacher_photos/' . $fileName;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $postedTeacherProfile = [
        'name' => is_string($_POST['teacher_name'] ?? null) ? trim($_POST['teacher_name']) : '',
        'department' => is_string($_POST['teacher_department'] ?? null) ? trim($_POST['teacher_department']) : '',
        'position' => is_string($_POST['teacher_position'] ?? null) ? trim($_POST['teacher_position']) : '',
        'specialization' => is_string($_POST['teacher_specialization'] ?? null) ? trim($_POST['teacher_specialization']) : ''
    ];
    if (!hash_equals($scheduleCsrfToken, (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(400);
        $scheduleActionError = 'The form expired. Reload the page and try again.';
    }
    $postedSchedule['action'] = $action;
    if ($action === 'edit') {
        $scheduleIndex = filter_var($_POST['schedule_index'] ?? -1, FILTER_VALIDATE_INT);
        $postedSchedule['schedule_index'] = $scheduleIndex === false ? -1 : $scheduleIndex;
    }

    /* =====================================================
       DELETE SCHEDULE
    ===================================================== */

    if ($scheduleActionError === '' && $action === 'delete') {

        $index = isset($_POST['schedule_index'])
            ? (int) $_POST['schedule_index']
            : -1;

        if ($index >= 0 && isset($_SESSION['class_schedules'][$index])) {
            unset($_SESSION['class_schedules'][$index]);

            $_SESSION['class_schedules'] = array_values(
                $_SESSION['class_schedules']
            );
            header('Location: class_scheduling.php?deleted=1');
            exit;
        } else {
            $scheduleActionError = 'The selected schedule no longer exists. Refresh and try again.';
        }
    }

    /* =====================================================
       EDIT SCHEDULE
    ===================================================== */

    if ($scheduleActionError === '' && $action === 'edit') {

        $index = isset($_POST['schedule_index'])
            ? (int) $_POST['schedule_index']
            : -1;

        if ($index < 0 || !isset($_SESSION['class_schedules'][$index])) {
            $scheduleActionError = 'The selected schedule no longer exists. Refresh and try again.';
        } else {
            $postedSchedule = [
                'teacher' => trim((string) ($_POST['teacher'] ?? '')),
                'subject' => trim((string) ($_POST['subject'] ?? '')),
                'section' => trim((string) ($_POST['section'] ?? '')),
                'day' => trim((string) ($_POST['day'] ?? '')),
                'time' => trim((string) ($_POST['time'] ?? '')),
                'room' => trim((string) ($_POST['room'] ?? ''))
            ];
            if (
                !in_array($postedSchedule['teacher'], $teachers, true) ||
                !in_array($postedSchedule['subject'], $subjects, true) ||
                !in_array($postedSchedule['section'], $sections, true) ||
                !in_array($postedSchedule['day'], ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], true) ||
                classScheduleTimeMinutes($postedSchedule['time']) === null ||
                $postedSchedule['room'] === '' ||
                strlen($postedSchedule['room']) > 100
            ) {
                $scheduleActionError = 'Select a valid teacher, subject, section, day, time range, and room.';
            } else {
                $range = classScheduleTimeMinutes($postedSchedule['time']);
                foreach ($_SESSION['class_schedules'] as $otherIndex => $otherSchedule) {
                    if ($otherIndex === $index || $otherSchedule['day'] !== $postedSchedule['day']) {
                        continue;
                    }
                    $otherRange = classScheduleTimeMinutes((string) $otherSchedule['time']);
                    $overlaps = $otherRange && $range[0] < $otherRange[1] && $range[1] > $otherRange[0];
                    if (
                        $overlaps &&
                        strcasecmp(trim($otherSchedule['teacher']), $postedSchedule['teacher']) === 0
                    ) {
                        $scheduleActionError = 'This teacher already has an overlapping class on the selected day.';
                        break;
                    }
                    if (
                        $overlaps &&
                        classScheduleRoomKey($otherSchedule['room']) === classScheduleRoomKey($postedSchedule['room'])
                    ) {
                        $scheduleActionError = 'This room already has an overlapping class on the selected day.';
                        break;
                    }
                }
                if ($scheduleActionError === '') {
                    $_SESSION['class_schedules'][$index] = $postedSchedule;
                    header('Location: class_scheduling.php?updated=1');
                    exit;
                }
            }
            $postedSchedule['action'] = 'edit';
            $postedSchedule['schedule_index'] = $index;
        }
    }

    /* =====================================================
       ADD SCHEDULE
    ===================================================== */

    if ($scheduleActionError === '' && $action === 'add') {
        $postedSchedule = [
            'teacher' => trim((string) ($_POST['teacher'] ?? '')),
            'subject' => trim((string) ($_POST['subject'] ?? '')),
            'section' => trim((string) ($_POST['section'] ?? '')),
            'day' => trim((string) ($_POST['day'] ?? '')),
            'time' => trim((string) ($_POST['time'] ?? '')),
            'room' => trim((string) ($_POST['room'] ?? ''))
        ];
        if (
            !in_array($postedSchedule['teacher'], $teachers, true) ||
            !in_array($postedSchedule['subject'], $subjects, true) ||
            !in_array($postedSchedule['section'], $sections, true) ||
            !in_array($postedSchedule['day'], ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], true) ||
            classScheduleTimeMinutes($postedSchedule['time']) === null ||
            $postedSchedule['room'] === '' ||
            strlen($postedSchedule['room']) > 100
        ) {
            $scheduleActionError = 'Select a valid teacher, subject, section, day, time range, and room.';
        } else {
            $range = classScheduleTimeMinutes($postedSchedule['time']);
            foreach ($_SESSION['class_schedules'] as $otherSchedule) {
                if ($otherSchedule['day'] !== $postedSchedule['day']) {
                    continue;
                }
                $otherRange = classScheduleTimeMinutes((string) $otherSchedule['time']);
                $overlaps = $otherRange && $range[0] < $otherRange[1] && $range[1] > $otherRange[0];
                if (
                    $overlaps &&
                    strcasecmp(trim($otherSchedule['teacher']), $postedSchedule['teacher']) === 0
                ) {
                    $scheduleActionError = 'This teacher already has an overlapping class on the selected day.';
                    break;
                }
                if (
                    $overlaps &&
                    classScheduleRoomKey($otherSchedule['room']) === classScheduleRoomKey($postedSchedule['room'])
                ) {
                    $scheduleActionError = 'This room already has an overlapping class on the selected day.';
                    break;
                }
            }
            if ($scheduleActionError === '') {
                $_SESSION['class_schedules'][] = $postedSchedule;
                header('Location: class_scheduling.php?assigned=1');
                exit;
            }
        }
        $postedSchedule['action'] = 'add';
    }

    if ($scheduleActionError === '' && $action === 'save_teacher') {
        $teacherName = $postedTeacherProfile['name'];
        $teacherDepartment = $postedTeacherProfile['department'];
        $teacherPosition = $postedTeacherProfile['position'];
        $teacherSpecialization = $postedTeacherProfile['specialization'];
        if (
            $teacherName === '' ||
            strlen($teacherName) > 150 ||
            strlen($teacherDepartment) > 150 ||
            strlen($teacherPosition) > 100 ||
            strlen($teacherSpecialization) > 200
        ) {
            $teacherActionError = 'Enter a teacher name (150 characters maximum) and keep profile details within their limits.';
        } else {
            try {
                $photoPath = null;
                $photoUpload = $_FILES['teacher_photo'] ?? null;
                if ($photoUpload && ($photoUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $photoPath = saveUploadedTeacherPhoto($photoUpload);
                }

                $findTeacher = $pdo->prepare('SELECT id, photo_path FROM advisers WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) ORDER BY id LIMIT 1');
                $findTeacher->execute([$teacherName]);
                $existingTeacher = $findTeacher->fetch(PDO::FETCH_ASSOC);
                if ($existingTeacher) {
                    $updateSql = 'UPDATE advisers SET department = ?, position = ?, specialization = ?';
                    $updateValues = [
                        $teacherDepartment !== '' ? $teacherDepartment : null,
                        $teacherPosition !== '' ? $teacherPosition : null,
                        $teacherSpecialization !== '' ? $teacherSpecialization : null
                    ];
                    if ($photoPath !== null) {
                        $updateSql .= ', photo_path = ?';
                        $updateValues[] = $photoPath;
                    }
                    $updateSql .= ' WHERE id = ?';
                    $updateValues[] = $existingTeacher['id'];
                    $update = $pdo->prepare($updateSql);
                    $update->execute($updateValues);
                } else {
                    $insert = $pdo->prepare(
                        "INSERT INTO advisers (name, department, position, specialization, photo_path, status)
                         VALUES (?, ?, ?, ?, ?, 'Active')"
                    );
                    $insert->execute([
                        $teacherName,
                        $teacherDepartment !== '' ? $teacherDepartment : null,
                        $teacherPosition !== '' ? $teacherPosition : null,
                        $teacherSpecialization !== '' ? $teacherSpecialization : null,
                        $photoPath
                    ]);
                }

                $_SESSION['teacher_info'][$teacherName] = array_filter([
                    'photo' => $photoPath ?? ($teacherInfo[$teacherName]['photo'] ?? null),
                    'department' => $teacherDepartment,
                    'position' => $teacherPosition,
                    'specialization' => $teacherSpecialization
                ], static fn($value) => $value !== null && $value !== '');
                header('Location: class_scheduling.php?teacher_saved=1');
                exit;
            } catch (RuntimeException $exception) {
                $teacherActionError = $exception->getMessage();
            } catch (PDOException $exception) {
                if (isset($photoPath) && $photoPath !== null) {
                    $savedPhoto = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $photoPath);
                    if (is_file($savedPhoto) && !unlink($savedPhoto)) {
                        error_log('Unable to remove unreferenced teacher photo: ' . $photoPath);
                    }
                }
                error_log('Teacher profile save failed: ' . $exception->getMessage());
                $teacherActionError = 'The teacher profile could not be saved. Check the database connection and try again.';
            }
        }
    }

    if ($action !== 'add' && $action !== 'edit' && $action !== 'delete' && $action !== 'save_teacher' && $scheduleActionError === '') {
        $scheduleActionError = 'The requested scheduling action is not recognized.';
    }
}

/* =========================================================
   FILTERS
========================================================= */

$term = is_string($_GET['term'] ?? null) ? $_GET['term'] : '1st Semester 2025-2026';
if (!in_array($term, ['1st Semester 2025-2026', '2nd Semester 2025-2026'], true)) {
    $term = '1st Semester 2025-2026';
}
$teacherFilter = is_string($_GET['teacher'] ?? null) ? $_GET['teacher'] : 'All Teachers';
if ($teacherFilter !== 'All Teachers' && !in_array($teacherFilter, $teachers, true)) {
    $teacherFilter = 'All Teachers';
}
$subjectFilter = is_string($_GET['subject'] ?? null) ? $_GET['subject'] : 'All Subjects';
if ($subjectFilter !== 'All Subjects' && !in_array($subjectFilter, $subjects, true)) {
    $subjectFilter = 'All Subjects';
}
$buildingFilter = is_string($_GET['building'] ?? null) ? $_GET['building'] : 'All Buildings';
if ($buildingFilter !== 'All Buildings' && !in_array($buildingFilter, $buildings, true)) {
    $buildingFilter = 'All Buildings';
}
$typeFilter = is_string($_GET['room_type'] ?? null) ? $_GET['room_type'] : 'All Room Types';
if ($typeFilter !== 'All Room Types' && !in_array($typeFilter, $roomTypes, true)) {
    $typeFilter = 'All Room Types';
}
$requestedDate = is_string($_GET['date'] ?? null) ? $_GET['date'] : '';
$parsedDate = DateTime::createFromFormat('!Y-m-d', $requestedDate);
$dateErrors = DateTime::getLastErrors();
$date = $parsedDate &&
    (!$dateErrors || (!$dateErrors['warning_count'] && !$dateErrors['error_count'])) &&
    $parsedDate->format('Y-m-d') === $requestedDate
    ? $requestedDate
    : date('Y-m-d');
$requestedTime = is_string($_GET['time'] ?? null) ? $_GET['time'] : '';
$parsedTime = DateTime::createFromFormat('!H:i', $requestedTime);
$timeErrors = DateTime::getLastErrors();
$time = $parsedTime &&
    (!$timeErrors || (!$timeErrors['warning_count'] && !$timeErrors['error_count'])) &&
    $parsedTime->format('H:i') === $requestedTime
    ? $requestedTime
    : '07:00';

/* =========================================================
   FILTER SCHEDULES
========================================================= */

$schedules = array_filter(
    $_SESSION['class_schedules'],
    function ($schedule) use ($teacherFilter, $subjectFilter) {

        return
            ($teacherFilter === 'All Teachers' ||
                $schedule['teacher'] === $teacherFilter)
            &&
            ($subjectFilter === 'All Subjects' ||
                $schedule['subject'] === $subjectFilter);
    }
);

$scheduleDays = [
    'Mon' => 'Monday',
    'Tue' => 'Tuesday',
    'Wed' => 'Wednesday',
    'Thu' => 'Thursday',
    'Fri' => 'Friday',
    'Sat' => 'Saturday'
];
$scheduleDayCounts = array_fill_keys(array_keys($scheduleDays), 0);
$scheduledTeachers = [];
$scheduledSections = [];
$scheduledSubjects = [];
foreach ($schedules as $schedule) {
    if (isset($scheduleDayCounts[$schedule['day'] ?? ''])) {
        $scheduleDayCounts[$schedule['day']]++;
    }
    if (!empty($schedule['teacher'])) {
        $scheduledTeachers[$schedule['teacher']] = true;
    }
    if (!empty($schedule['section'])) {
        $scheduledSections[$schedule['section']] = true;
    }
    if (!empty($schedule['subject'])) {
        $scheduledSubjects[$schedule['subject']] = true;
    }
}
$busiestDayCount = $scheduleDayCounts ? max($scheduleDayCounts) : 0;
$activeScheduleDays = count(array_filter($scheduleDayCounts));

/* =========================================================
   FILTER ROOMS
========================================================= */

$filteredRooms = array_values(
    array_filter(
        $rooms,
        function ($room) use ($buildingFilter, $typeFilter) {

            return
                ($buildingFilter === 'All Buildings' ||
                    $room['building'] === $buildingFilter)
                &&
                ($typeFilter === 'All Room Types' ||
                    $room['type'] === $typeFilter);
        }
    )
);

$availabilityDay = date('D', strtotime($date));
$availabilityMinute = ((int) date('G', strtotime($time))) * 60 + (int) date('i', strtotime($time));
foreach ($filteredRooms as &$room) {
    if ($room['status'] !== 'Available') {
        continue;
    }
    foreach ($_SESSION['class_schedules'] as $scheduledClass) {
        if (
            $scheduledClass['day'] !== $availabilityDay ||
            classScheduleRoomKey($scheduledClass['room']) !== classScheduleRoomKey($room['number'])
        ) {
            continue;
        }
        $scheduledRange = classScheduleTimeMinutes((string) $scheduledClass['time']);
        if ($scheduledRange && $availabilityMinute >= $scheduledRange[0] && $availabilityMinute < $scheduledRange[1]) {
            $room['status'] = 'Occupied';
            break;
        }
    }
}
unset($room);

$availableCount = count(
    array_filter(
        $filteredRooms,
        fn($room) => $room['status'] === 'Available'
    )
);

$occupiedCount = count(
    array_filter(
        $filteredRooms,
        fn($room) => $room['status'] === 'Occupied'
    )
);

$maintenanceCount = count(
    array_filter(
        $filteredRooms,
        fn($room) => $room['status'] === 'Maintenance'
    )
);

$username = $_SESSION['username'] ?? 'CRAD Staff';

/* =========================================================
   HELPER FUNCTIONS
========================================================= */

if (!function_exists('teacherInitials')) {
    function teacherInitials($name)
    {
        $words = preg_split('/\s+/', trim($name));

        if (count($words) >= 2) {
            return strtoupper(
                substr($words[count($words) - 2], 0, 1) .
                substr($words[count($words) - 1], 0, 1)
            );
        }

        return strtoupper(substr($name, 0, 2));
    }
}

if (!function_exists('teacherPhoto')) {
    function teacherPhoto($teacher, $teacherInfo)
    {
        $photo = $teacherInfo[$teacher]['photo'] ?? '';
        if (!is_string($photo) || $photo === '') {
            return '';
        }

        $photoPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $photo);
        $absolutePath = preg_match('/^[A-Za-z]:\\\\|^\\\\\\\\/', $photoPath)
            ? $photoPath
            : __DIR__ . DIRECTORY_SEPARATOR . ltrim($photoPath, DIRECTORY_SEPARATOR);
        return is_file($absolutePath) ? $photo : '';
    }
}

?>
<!doctype html>
<html lang="en">

<head>

    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>Class Scheduling System | CRAD</title>

    <link
        rel="icon"
        type="image/png"
        href="logo.png"
    >

    <link
        rel="stylesheet"
        href="assets/style.css"
    >

    <style>

        /* =====================================================
           PAGE
        ===================================================== */

        .schedule-page {
            background:
                linear-gradient(
                    135deg,
                    #f4f8fc 0%,
                    #eef4fb 50%,
                    #f8fafc 100%
                );
            min-height: 100vh;
        }

        .schedule-content {
            padding: 26px 30px 45px;
        }

        /* =====================================================
           HEADER
        ===================================================== */

        .schedule-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 22px;
        }

        .schedule-heading h1 {
            margin: 0;
            color: #172b4d;
            font-size: 27px;
            font-weight: 800;
            letter-spacing: -.3px;
        }

        .schedule-heading p {
            margin: 6px 0 0;
            color: #718096;
            font-size: 12px;
        }

        .heading-badge {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 9px 13px;
            border-radius: 8px;
            background: #fff;
            border: 1px solid #dce7f4;
            color: #49617d;
            font-size: 11px;
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(28, 56, 99, .05);
        }

        .heading-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #27ae7a;
            box-shadow: 0 0 0 4px #e2f7ee;
        }

        .schedule-insights {
            margin: 0 0 20px;
            padding: 17px;
            border: 1px solid #dce7f2;
            border-radius: 12px;
            background: linear-gradient(135deg, #fff 0%, #f7fbff 100%);
            box-shadow: 0 5px 18px rgba(28, 56, 99, .055);
        }

        .schedule-insights-heading {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 13px;
        }

        .schedule-insights-heading h2 {
            margin: 0;
            color: #1c3154;
            font-size: 15px;
        }

        .schedule-insights-heading p {
            margin: 5px 0 0;
            color: #7a8799;
            font-size: 10px;
            line-height: 1.5;
        }

        .schedule-insights-scope {
            flex: 0 0 auto;
            padding: 6px 9px;
            border: 1px solid #d8e6f4;
            border-radius: 20px;
            background: #f2f7fd;
            color: #43678e;
            font-size: 9px;
            font-weight: 700;
        }

        .schedule-metrics {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 9px;
        }

        .schedule-metric {
            padding: 11px 12px;
            border: 1px solid #e8edf3;
            border-radius: 8px;
            background: #fff;
        }

        .schedule-metric strong {
            display: block;
            color: #1e3a66;
            font-size: 19px;
        }

        .schedule-metric span {
            display: block;
            margin-top: 3px;
            color: #7b8798;
            font-size: 9px;
            font-weight: 700;
        }

        .weekday-breakdown {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 8px;
            margin-top: 12px;
        }

        .weekday-item {
            min-width: 0;
            padding: 9px 10px;
            border-radius: 7px;
            background: #f5f8fc;
        }

        .weekday-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 5px;
            color: #718096;
            font-size: 9px;
        }

        .weekday-meta strong {
            color: #29466e;
            font-size: 11px;
        }

        .weekday-track {
            height: 5px;
            margin-top: 8px;
            overflow: hidden;
            border-radius: 10px;
            background: #e4eaf1;
        }

        .weekday-track span {
            display: block;
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #3477cc, #4b9cac);
        }

        .schedule-insights-empty {
            margin: 10px 0 0;
            color: #738196;
            font-size: 10px;
        }

        /* =====================================================
           NOTICE
        ===================================================== */

        .notice {
            margin-bottom: 17px;
            padding: 12px 15px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
        }

        .notice.success {
            background: #e9f8f1;
            border: 1px solid #ccefe0;
            color: #16734f;
        }

        .notice.update {
            background: #edf4ff;
            border: 1px solid #d5e5ff;
            color: #2468d8;
        }

        .notice.delete {
            background: #fff0f0;
            border: 1px solid #f1d1d1;
            color: #c43a3a;
        }

        /* =====================================================
           MAIN LAYOUT
        ===================================================== */

        .schedule-layout {
            display: grid;
            grid-template-columns:
                minmax(0, 1.25fr)
                minmax(360px, .95fr);
            gap: 20px;
            align-items: start;
        }

        .schedule-panel {
            background: rgba(255,255,255,.98);
            border: 1px solid #dfe8f2;
            border-radius: 12px;
            box-shadow:
                0 5px 20px rgba(28, 56, 99, .07);
            overflow: hidden;
        }

        /* =====================================================
           PANEL HEADER
        ===================================================== */

        .panel-head {
            padding: 18px 19px 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .panel-head h2 {
            margin: 0;
            font-size: 16px;
            color: #1c3154;
            font-weight: 800;
        }

        .panel-head p {
            margin: 5px 0 0;
            font-size: 11px;
            color: #8491a5;
        }

        .panel-icon {
            width: 38px;
            height: 38px;
            flex-shrink: 0;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #edf4ff;
            color: #2468d8;
            font-size: 18px;
            font-weight: 800;
        }

        /* =====================================================
           BUTTONS
        ===================================================== */

        .filter-button,
        .assign-button {
            height: 34px;
            padding: 0 13px;
            border: 0;
            border-radius: 6px;
            background: #2468d8;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s ease;
        }

        .filter-button:hover,
        .assign-button:hover {
            background: #1859bd;
            transform: translateY(-1px);
        }

        .assign-button {
            white-space: nowrap;
        }

        .panel-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 7px;
        }

        .teacher-manage-button {
            border: 1px solid #d9e5f4;
            background: #f2f7ff;
            color: #315d9f;
        }

        .teacher-manage-button:hover {
            background: #e7f0ff;
        }

        /* =====================================================
           FILTER BAR
        ===================================================== */

        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            padding: 0 19px 15px;
            border-bottom: 1px solid #edf1f5;
        }

        .filter-bar label {
            flex: 1 1 115px;
            min-width: 110px;
            color: #718096;
            font-size: 10px;
            font-weight: 700;
        }

        .filter-bar select,
        .filter-bar input {
            display: block;
            width: 100%;
            height: 34px;
            margin-top: 5px;
            padding: 0 9px;
            border: 1px solid #d8e0e9;
            border-radius: 6px;
            background: #fff;
            color: #35445d;
            font: inherit;
            font-size: 11px;
            outline: none;
            transition: .2s;
        }

        .filter-bar select:focus,
        .filter-bar input:focus {
            border-color: #2468d8;
            box-shadow: 0 0 0 3px rgba(36,104,216,.08);
        }

        /* =====================================================
           TABLE
        ===================================================== */

        .table-wrap {
            overflow-x: auto;
        }

        .schedule-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }

        .schedule-table th {
            padding: 11px 12px;
            background: #f7f9fc;
            color: #7b8798;
            text-align: left;
            font-size: 9px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .4px;
            white-space: nowrap;
        }

        .schedule-table td {
            padding: 12px;
            border-top: 1px solid #edf1f5;
            color: #40506a;
            white-space: nowrap;
            vertical-align: middle;
        }

        .schedule-table tbody tr {
            transition: .15s ease;
        }

        .schedule-table tbody tr:hover {
            background: #f9fbff;
        }

        /* =====================================================
           TEACHER PROFILE
        ===================================================== */

        .teacher-cell {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 185px;
        }

        .teacher-avatar {
            width: 39px;
            height: 39px;
            flex-shrink: 0;
            border-radius: 50%;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background:
                linear-gradient(
                    135deg,
                    #2468d8,
                    #6a8fda
                );
            color: #fff;
            font-size: 11px;
            font-weight: 800;
            border: 2px solid #fff;
            box-shadow:
                0 2px 7px rgba(31,64,112,.18);
        }

        .teacher-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .teacher-name {
            color: #203a69;
            font-weight: 800;
            font-size: 11px;
        }

        .teacher-role {
            margin-top: 3px;
            color: #8b98a9;
            font-size: 9px;
        }

        /* =====================================================
           SUBJECT
        ===================================================== */

        .subject-code {
            color: #2468d8;
            font-size: 9px;
            font-weight: 800;
            margin-bottom: 3px;
        }

        .subject-name {
            color: #40506a;
            font-size: 10px;
        }

        /* =====================================================
           SECTION
        ===================================================== */

        .section-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 34px;
            padding: 5px 8px;
            border-radius: 5px;
            background: #edf4ff;
            color: #2468d8;
            font-size: 10px;
            font-weight: 800;
        }

        /* =====================================================
           DAY / TIME
        ===================================================== */

        .day-label {
            color: #203a69;
            font-weight: 800;
            margin-bottom: 3px;
        }

        .time-label {
            color: #7b8798;
            font-size: 10px;
        }

        /* =====================================================
           ROOM
        ===================================================== */

        .room-label {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 8px;
            border-radius: 5px;
            background: #f5f7fa;
            color: #52627c;
            font-size: 10px;
            font-weight: 700;
        }

        /* =====================================================
           ACTION BUTTONS
        ===================================================== */

        .schedule-actions {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .view-button,
        .edit-button,
        .delete-button {
            border-radius: 5px;
            padding: 5px 9px;
            font-size: 10px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s ease;
            white-space: nowrap;
        }

        .view-button {
            border: 1px solid #cbdaf0;
            background: #f4f8ff;
            color: #2563b8;
        }

        .view-button:hover {
            background: #e7f0ff;
        }

        .edit-button {
            border: 1px solid #f0d78c;
            background: #fff8df;
            color: #9a6a00;
        }

        .edit-button:hover {
            background: #ffefb7;
        }

        .delete-button {
            border: 1px solid #f1cccc;
            background: #fff0f0;
            color: #c43a3a;
        }

        .delete-button:hover {
            background: #ffe0e0;
        }

        /* =====================================================
           ROOM SUMMARY
        ===================================================== */

        .room-summary {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 9px;
            padding: 15px 19px;
        }

        .summary-box {
            position: relative;
            padding: 13px;
            border-radius: 8px;
            background: #f7fafc;
            border: 1px solid #edf1f5;
            overflow: hidden;
        }

        .summary-box::after {
            content: "";
            position: absolute;
            right: -15px;
            bottom: -15px;
            width: 55px;
            height: 55px;
            border-radius: 50%;
            background: rgba(255,255,255,.55);
        }

        .summary-box strong {
            display: block;
            font-size: 21px;
            color: #1c3154;
        }

        .summary-box span {
            display: block;
            margin-top: 3px;
            color: #718096;
            font-size: 9px;
            font-weight: 700;
        }

        .summary-box.available {
            background: #f0fbf7;
            border-color: #d4f2e5;
        }

        .summary-box.available strong {
            color: #15966a;
        }

        .summary-box.occupied {
            background: #fff5f5;
            border-color: #f6dddd;
        }

        .summary-box.occupied strong {
            color: #d14343;
        }

        .summary-box.maintenance {
            background: #f6f8fa;
        }

        /* =====================================================
           STATUS
        ===================================================== */

        .status {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 8px;
            border-radius: 20px;
            font-size: 9px;
            font-weight: 800;
        }

        .status::before {
            content: "";
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .status-available {
            background: #dff7eb;
            color: #13845d;
        }

        .status-occupied {
            background: #ffe5e5;
            color: #c43a3a;
        }

        .status-maintenance {
            background: #edf0f3;
            color: #6b7280;
        }

        /* =====================================================
           FOOTER
        ===================================================== */

        .table-footer {
            padding: 12px 19px;
            color: #8994a5;
            font-size: 10px;
            background: #fbfcfe;
            border-top: 1px solid #edf1f5;
        }

        /* =====================================================
           MODAL
        ===================================================== */

        .schedule-modal {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 1100;
            background: rgba(16, 31, 57, .48);
            align-items: center;
            justify-content: center;
            padding: 20px;
            backdrop-filter: blur(3px);
        }

        .schedule-modal.open {
            display: flex;
        }

        .modal-card {
            width: min(540px, 100%);
            max-height: calc(100vh - 40px);
            overflow-y: auto;
            background: #fff;
            border-radius: 13px;
            padding: 22px;
            box-shadow:
                0 20px 60px rgba(16, 31, 57, .25);
            animation: modalIn .18s ease;
        }

        @keyframes modalIn {

            from {
                opacity: 0;
                transform: translateY(8px) scale(.98);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }

        }

        .modal-title {
            display: flex;
            align-items: center;
            gap: 11px;
            margin-bottom: 18px;
        }

        .modal-title-icon {
            width: 40px;
            height: 40px;
            border-radius: 9px;
            background: #edf4ff;
            color: #2468d8;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            font-weight: 800;
        }

        .modal-card h2 {
            margin: 0;
            color: #1c3154;
            font-size: 18px;
        }

        .modal-card-subtitle {
            margin-top: 3px;
            color: #8994a5;
            font-size: 10px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 13px;
        }

        .form-grid label {
            color: #718096;
            font-size: 10px;
            font-weight: 800;
        }

        .form-grid select,
        .form-grid input {
            display: block;
            width: 100%;
            height: 36px;
            margin-top: 5px;
            padding: 0 9px;
            border: 1px solid #d8e0e9;
            border-radius: 6px;
            font: inherit;
            font-size: 11px;
            color: #35445d;
            background: #fff;
            outline: none;
        }

        .form-grid select:focus,
        .form-grid input:focus {
            border-color: #2468d8;
            box-shadow: 0 0 0 3px rgba(36,104,216,.08);
        }

        .modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #edf1f5;
        }

        .teacher-photo-help {
            grid-column: 1 / -1;
            color: #7c899b;
            font-size: 9px;
            line-height: 1.45;
        }

        .teacher-photo-preview {
            grid-column: 1 / -1;
            display: flex;
            align-items: center;
            gap: 10px;
            color: #64748b;
            font-size: 9px;
        }

        .teacher-photo-preview img {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            object-fit: cover;
            background: #edf4ff;
        }

        .schedule-details {
            width: min(440px, calc(100% - 30px));
            padding: 0;
            border: 0;
            border-radius: 13px;
            box-shadow: 0 20px 60px rgba(16, 31, 57, .25);
        }

        .schedule-details::backdrop {
            background: rgba(16, 31, 57, .48);
            backdrop-filter: blur(3px);
        }

        .details-content {
            padding: 20px;
        }

        .details-teacher {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .details-teacher .teacher-avatar {
            width: 52px;
            height: 52px;
        }

        .details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .details-field {
            padding: 9px;
            border-radius: 6px;
            background: #f6f9fd;
        }

        .details-field small {
            display: block;
            color: #8390a1;
            font-size: 8px;
        }

        .details-field strong {
            display: block;
            margin-top: 4px;
            color: #31445f;
            font-size: 10px;
        }

        .cancel-button {
            height: 34px;
            padding: 0 13px;
            border: 1px solid #d8e0e9;
            border-radius: 6px;
            background: #fff;
            color: #52627c;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
        }

        .cancel-button:hover {
            background: #f5f7fa;
        }

        /* =====================================================
           RESPONSIVE
        ===================================================== */

        @media (max-width: 1100px) {

            .schedule-layout {
                grid-template-columns: 1fr;
            }

        }

        @media (max-width: 640px) {

            .schedule-content {
                padding: 18px 14px 30px;
            }

            .schedule-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .heading-badge {
                display: none;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .topbar {
                padding: 0 18px;
            }

            .panel-head {
                align-items: flex-start;
                flex-direction: column;
            }

            .assign-button {
                width: 100%;
            }

            .panel-actions {
                width: 100%;
            }

            .room-summary {
                grid-template-columns: 1fr;
            }

            .schedule-actions {
                flex-wrap: wrap;
            }

            .schedule-insights-heading {
                flex-direction: column;
            }

            .schedule-metrics {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .weekday-breakdown {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

        }

    </style>

</head>

<body class="schedule-page">

<?php include 'includes/sidebar.php'; ?>

<main class="main">

    <!-- TOPBAR -->

    <header class="topbar">

        <button
            class="menu-button"
            type="button"
            onclick="toggleSidebar()"
            aria-label="Toggle sidebar"
        >
            ☰
        </button>

        <div class="topbar-right">

            <div
                class="notification"
                aria-label="Notifications"
            >
                ♧
            </div>

            <div class="user-circle">
                <?= e(strtoupper(substr($username, 0, 2))) ?>
            </div>

        </div>

    </header>

    <section class="schedule-content">

        <!-- PAGE HEADING -->

        <div class="schedule-heading">

            <div>

                <h1>Class Scheduling System</h1>

                <p>
                    Manage teacher schedules and check room availability
                    for efficient class planning.
                </p>

                <div style="margin-top:10px"><?= crad_export_buttons('classes', []) ?></div>

            </div>

            <div class="heading-badge">

                <span class="heading-dot"></span>

                Academic Scheduling

            </div>

        </div>

        <!-- SUCCESS / UPDATE / DELETE NOTICE -->

        <?php if (isset($_GET['assigned'])): ?>

            <div class="notice success">
                ✓ Schedule assigned successfully and added to the teacher schedule mapping.
            </div>

        <?php endif; ?>

        <?php if (isset($_GET['updated'])): ?>

            <div class="notice update">
                ✓ Schedule updated successfully.
            </div>

        <?php endif; ?>

        <?php if (isset($_GET['deleted'])): ?>

            <div class="notice delete">
                ✓ Schedule deleted successfully.
            </div>

        <?php endif; ?>

        <?php if (isset($_GET['teacher_saved'])): ?>
            <div class="notice success" role="status">✓ Teacher profile and photo saved successfully.</div>
        <?php endif; ?>

        <?php if ($teacherRosterError !== ''): ?>
            <div class="notice delete" role="alert"><?= e($teacherRosterError) ?></div>
        <?php endif; ?>

        <?php if ($scheduleActionError !== ''): ?>
            <div class="notice delete" role="alert"><?= e($scheduleActionError) ?></div>
        <?php endif; ?>

        <?php if ($teacherActionError !== ''): ?>
            <div class="notice delete" role="alert"><?= e($teacherActionError) ?></div>
        <?php endif; ?>

        <section class="schedule-insights" aria-labelledby="scheduleInsightsTitle">
            <div class="schedule-insights-heading">
                <div>
                    <h2 id="scheduleInsightsTitle">Schedule overview</h2>
                    <p>Summary of classes matching the selected teacher and subject filters.</p>
                </div>
                <span class="schedule-insights-scope">
                    <?= count($schedules) ?> matching <?= count($schedules) === 1 ? 'class' : 'classes' ?>
                </span>
            </div>

            <div class="schedule-metrics">
                <div class="schedule-metric">
                    <strong><?= count($schedules) ?></strong>
                    <span>Scheduled classes</span>
                </div>
                <div class="schedule-metric">
                    <strong><?= count($scheduledTeachers) ?></strong>
                    <span>Teachers assigned</span>
                </div>
                <div class="schedule-metric">
                    <strong><?= count($scheduledSections) ?></strong>
                    <span>Sections covered</span>
                </div>
                <div class="schedule-metric">
                    <strong><?= $activeScheduleDays ?></strong>
                    <span>Teaching days</span>
                </div>
            </div>

            <div class="weekday-breakdown" aria-label="Class counts by weekday">
                <?php foreach ($scheduleDays as $dayCode => $dayName): ?>
                    <?php
                    $dayCount = $scheduleDayCounts[$dayCode];
                    $dayShare = $busiestDayCount > 0
                        ? (int) round(($dayCount / $busiestDayCount) * 100)
                        : 0;
                    ?>
                    <div class="weekday-item" title="<?= e($dayName) ?>: <?= $dayCount ?> <?= $dayCount === 1 ? 'class' : 'classes' ?>">
                        <div class="weekday-meta">
                            <span><?= e($dayName) ?></span>
                            <strong><?= $dayCount ?></strong>
                        </div>
                        <div
                            class="weekday-track"
                            role="progressbar"
                            aria-label="<?= e($dayName) ?> classes relative to busiest day"
                            aria-valuemin="0"
                            aria-valuemax="<?= $busiestDayCount ?>"
                            aria-valuenow="<?= $dayCount ?>"
                        >
                            <span style="width:<?= $dayShare ?>%"></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (count($schedules) === 0): ?>
                <p class="schedule-insights-empty">No classes match these filters yet. Try selecting all teachers and subjects or add a schedule.</p>
            <?php endif; ?>
        </section>

        <div class="schedule-layout">

            <!-- =====================================================
                 TEACHER SCHEDULE
            ====================================================== -->

            <section class="schedule-panel">

                <div class="panel-head">

                    <div style="display:flex;align-items:center;gap:11px;">

                        <div class="panel-icon">
                            👨‍🏫
                        </div>

                        <div>

                            <h2>
                                Teacher Schedule Mapping
                            </h2>

                            <p>
                                View and manage the teaching schedule of faculty members.
                            </p>

                        </div>

                    </div>

                    <div class="panel-actions">
                        <button
                            class="assign-button"
                            type="button"
                            onclick="openScheduleModal()"
                        >
                            ＋ Assign Schedule
                        </button>
                        <button
                            class="assign-button teacher-manage-button"
                            type="button"
                            onclick="openTeacherModal()"
                        >
                            👤 Add Teacher / Photo
                        </button>
                    </div>

                </div>

                <!-- FILTERS -->

                <form
                    class="filter-bar"
                    method="get"
                >

                    <label>
                        Academic Term

                        <select name="term">

                            <option
                                value="1st Semester 2025-2026"
                                <?= $term === '1st Semester 2025-2026' ? 'selected' : '' ?>
                            >
                                1st Semester 2025-2026
                            </option>

                            <option
                                value="2nd Semester 2025-2026"
                                <?= $term === '2nd Semester 2025-2026' ? 'selected' : '' ?>
                            >
                                2nd Semester 2025-2026
                            </option>

                        </select>

                    </label>

                    <label>
                        Teacher

                        <select name="teacher">

                            <option value="All Teachers">
                                All Teachers
                            </option>

                            <?php foreach ($teachers as $teacher): ?>

                                <option
                                    value="<?= e($teacher) ?>"
                                    <?= $teacherFilter === $teacher ? 'selected' : '' ?>
                                >
                                    <?= e($teacher) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <label>
                        Subject

                        <select name="subject">

                            <option value="All Subjects">
                                All Subjects
                            </option>

                            <?php foreach ($subjects as $subject): ?>

                                <option
                                    value="<?= e($subject) ?>"
                                    <?= $subjectFilter === $subject ? 'selected' : '' ?>
                                >
                                    <?= e($subject) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <button
                        class="filter-button"
                        type="submit"
                    >
                        Apply
                    </button>

                </form>

                <!-- SCHEDULE TABLE -->

                <div class="table-wrap">

                    <table class="schedule-table">

                        <thead>

                            <tr>

                                <th>Teacher</th>
                                <th>Subject</th>
                                <th>Section</th>
                                <th>Day &amp; Time</th>
                                <th>Room</th>
                                <th>Actions</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($schedules)): ?>

                                <tr>

                                    <td
                                        colspan="6"
                                        style="text-align:center;padding:30px;color:#8994a5;"
                                    >
                                        No schedules found.
                                    </td>

                                </tr>

                            <?php else: ?>

                                <?php foreach ($schedules as $scheduleIndex => $schedule): ?>

                                    <?php

                                    $teacher = $schedule['teacher'];

                                    $info = $teacherInfo[$teacher] ?? [];

                                    $photo = teacherPhoto(
                                        $teacher,
                                        $teacherInfo
                                    );

                                    ?>

                                    <tr>

                                        <!-- TEACHER -->

                                        <td>

                                            <div class="teacher-cell">

                                                <div class="teacher-avatar">

                                                    <?php if ($photo): ?>

                                                        <img
                                                            src="<?= e($photo) ?>"
                                                            alt="<?= e($teacher) ?>"
                                                            onerror="this.style.display='none';this.nextElementSibling.style.display='flex';"
                                                        >

                                                        <span style="display:none;">
                                                            <?= e(teacherInitials($teacher)) ?>
                                                        </span>

                                                    <?php else: ?>

                                                        <?= e(teacherInitials($teacher)) ?>

                                                    <?php endif; ?>

                                                </div>

                                                <div>

                                                    <div class="teacher-name">
                                                        <?= e($teacher) ?>
                                                    </div>

                                                    <div class="teacher-role">
                                                        <?= e($info['position'] ?? 'Faculty Member') ?>
                                                    </div>

                                                </div>

                                            </div>

                                        </td>

                                        <!-- SUBJECT -->

                                        <td>

                                            <?php

                                            $subjectParts = explode(
                                                ' - ',
                                                $schedule['subject'],
                                                2
                                            );

                                            ?>

                                            <div class="subject-code">
                                                <?= e($subjectParts[0]) ?>
                                            </div>

                                            <div class="subject-name">
                                                <?= e(
                                                    $subjectParts[1]
                                                        ?? $schedule['subject']
                                                ) ?>
                                            </div>

                                        </td>

                                        <!-- SECTION -->

                                        <td>

                                            <span class="section-badge">
                                                <?= e($schedule['section']) ?>
                                            </span>

                                        </td>

                                        <!-- TIME -->

                                        <td>

                                            <div class="day-label">
                                                <?= e($schedule['day']) ?>
                                            </div>

                                            <div class="time-label">
                                                <?= e($schedule['time']) ?>
                                            </div>

                                        </td>

                                        <!-- ROOM -->

                                        <td>

                                            <span class="room-label">
                                                ▣ <?= e($schedule['room']) ?>
                                            </span>

                                        </td>

                                        <!-- ACTIONS -->

                                        <td>

                                            <div class="schedule-actions">

                                                <!-- VIEW -->

                                                <button
                                                    class="view-button"
                                                    type="button"
                                                    onclick="viewTeacher(
                                                        <?= htmlspecialchars(json_encode($teacher), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($schedule['subject']), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($schedule['section']), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($schedule['day']), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($schedule['time']), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($schedule['room']), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($info['department'] ?? ''), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($info['position'] ?? 'Faculty Member'), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($info['specialization'] ?? ''), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($photo), ENT_QUOTES, 'UTF-8') ?>
                                                    )"
                                                >
                                                    View
                                                </button>

                                                <!-- EDIT -->

                                                <button
                                                    class="edit-button"
                                                    type="button"
                                                    onclick="openEditModal(
                                                        <?= (int)$scheduleIndex ?>,
                                                        <?= htmlspecialchars(json_encode($teacher), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($schedule['subject']), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($schedule['section']), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($schedule['day']), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($schedule['time']), ENT_QUOTES, 'UTF-8') ?>,
                                                        <?= htmlspecialchars(json_encode($schedule['room']), ENT_QUOTES, 'UTF-8') ?>
                                                    )"
                                                >
                                                    Edit
                                                </button>

                                                <!-- DELETE -->

                                                <form
                                                    method="post"
                                                    style="display:inline;"
                                                    onsubmit="return confirm('Are you sure you want to delete this schedule?');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="action"
                                                        value="delete"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="schedule_index"
                                                        value="<?= (int)$scheduleIndex ?>"
                                                    >
                                                    <input type="hidden" name="csrf_token" value="<?= e($scheduleCsrfToken) ?>">

                                                    <button
                                                        type="submit"
                                                        class="delete-button"
                                                    >
                                                        Delete
                                                    </button>

                                                </form>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <div class="table-footer">

                    Showing
                    <?= count($schedules) ?>
                    of
                    <?= count($_SESSION['class_schedules']) ?>
                    schedules

                </div>

            </section>

            <!-- =====================================================
                 ROOM AVAILABILITY
            ====================================================== -->

            <section class="schedule-panel">

                <div class="panel-head">

                    <div style="display:flex;align-items:center;gap:11px;">

                        <div class="panel-icon">
                            🏫
                        </div>

                        <div>

                            <h2>
                                Room Availability Checker
                            </h2>

                            <p>
                                Check available rooms for a specific date and time.
                            </p>

                        </div>

                    </div>

                </div>

                <!-- ROOM FILTER -->

                <form
                    class="filter-bar"
                    method="get"
                >

                    <label>
                        Date

                        <input
                            type="date"
                            name="date"
                            value="<?= e($date) ?>"
                        >

                    </label>

                    <label>
                        Time

                        <input
                            type="time"
                            name="time"
                            value="<?= e($time) ?>"
                        >

                    </label>

                    <label>
                        Building

                        <select name="building">

                            <option value="All Buildings">
                                All Buildings
                            </option>

                            <?php foreach ($buildings as $building): ?>

                                <option
                                    value="<?= e($building) ?>"
                                    <?= $buildingFilter === $building ? 'selected' : '' ?>
                                >
                                    <?= e($building) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <label>
                        Room Type

                        <select name="room_type">

                            <option value="All Room Types">
                                All Room Types
                            </option>

                            <?php foreach ($roomTypes as $roomType): ?>

                                <option
                                    value="<?= e($roomType) ?>"
                                    <?= $typeFilter === $roomType ? 'selected' : '' ?>
                                >
                                    <?= e($roomType) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </label>

                    <button
                        class="filter-button"
                        type="submit"
                    >
                        Check Availability
                    </button>

                </form>

                <!-- ROOM SUMMARY -->

                <div class="room-summary">

                    <div class="summary-box available">

                        <strong>
                            <?= $availableCount ?>
                        </strong>

                        <span>
                            Available Rooms
                        </span>

                    </div>

                    <div class="summary-box occupied">

                        <strong>
                            <?= $occupiedCount ?>
                        </strong>

                        <span>
                            Occupied Rooms
                        </span>

                    </div>

                    <div class="summary-box maintenance">

                        <strong>
                            <?= $maintenanceCount ?>
                        </strong>

                        <span>
                            Maintenance
                        </span>

                    </div>

                </div>

                <!-- ROOM TABLE -->

                <div class="table-wrap">

                    <table class="schedule-table">

                        <thead>

                            <tr>

                                <th>Room #</th>
                                <th>Building</th>
                                <th>Room Type</th>
                                <th>Capacity</th>
                                <th>Status</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if (empty($filteredRooms)): ?>

                                <tr>

                                    <td
                                        colspan="5"
                                        style="text-align:center;padding:30px;color:#8994a5;"
                                    >
                                        No rooms found.
                                    </td>

                                </tr>

                            <?php else: ?>

                                <?php foreach ($filteredRooms as $room): ?>

                                    <tr>

                                        <td>
                                            <strong>
                                                <?= e($room['number']) ?>
                                            </strong>
                                        </td>

                                        <td>
                                            <?= e($room['building']) ?>
                                        </td>

                                        <td>
                                            <?= e($room['type']) ?>
                                        </td>

                                        <td>
                                            <?= e($room['capacity']) ?>
                                            seats
                                        </td>

                                        <td>

                                            <span
                                                class="status status-<?= strtolower($room['status']) ?>"
                                            >
                                                <?= e($room['status']) ?>
                                            </span>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <div class="table-footer">

                    Showing
                    <?= count($filteredRooms) ?>
                    of
                    <?= count($rooms) ?>
                    rooms for
                    <?= e($date) ?>
                    at
                    <?= e(date('g:i A', strtotime($time))) ?>

                </div>

            </section>

        </div>

    </section>

</main>


<!-- =========================================================
     ADD SCHEDULE MODAL
========================================================== -->

<div
    class="schedule-modal<?= $scheduleActionError !== '' && ($postedSchedule['action'] ?? '') === 'add' ? ' open' : '' ?>"
    id="scheduleModal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="assignTitle"
>

    <form
        class="modal-card"
        method="post"
    >

        <div class="modal-title">

            <div class="modal-title-icon">
                ＋
            </div>

            <div>

                <h2 id="assignTitle">
                    Assign Teacher Schedule
                </h2>

                <div class="modal-card-subtitle">
                    Create a new class schedule mapping
                </div>

            </div>

        </div>

        <input
            type="hidden"
            name="action"
            value="add"
        >
        <input type="hidden" name="csrf_token" value="<?= e($scheduleCsrfToken) ?>">

        <div class="form-grid">

            <label>
                Teacher

                <select
                    name="teacher"
                    required
                >

                    <?php foreach ($teachers as $teacher): ?>

                        <option value="<?= e($teacher) ?>">
                            <?= e($teacher) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <label>
                Subject

                <select
                    name="subject"
                    required
                >

                    <?php foreach ($subjects as $subject): ?>

                        <option value="<?= e($subject) ?>">
                            <?= e($subject) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <label>
                Section

                <select
                    name="section"
                    required
                >

                    <?php foreach ($sections as $section): ?>

                        <option value="<?= e($section) ?>">
                            <?= e($section) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <label>
                Day

                <select
                    name="day"
                    required
                >

                    <?php foreach (
                        ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
                        as $day
                    ): ?>

                        <option value="<?= e($day) ?>">
                            <?= e($day) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <label>
                Time

                <input
                    name="time"
                    required
                    placeholder="7:00 AM - 8:00 AM"
                >

            </label>

            <label>
                Assigned Room

                <input
                    name="room"
                    required
                    placeholder="Lab 1"
                >

            </label>

        </div>

        <div class="modal-actions">

            <button
                class="cancel-button"
                type="button"
                onclick="closeScheduleModal()"
            >
                Cancel
            </button>

            <button
                class="assign-button"
                type="submit"
            >
                Save Schedule
            </button>

        </div>

    </form>

</div>


<!-- =========================================================
     EDIT SCHEDULE MODAL
========================================================== -->

<div
    class="schedule-modal<?= $scheduleActionError !== '' && ($postedSchedule['action'] ?? '') === 'edit' ? ' open' : '' ?>"
    id="editScheduleModal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="editTitle"
>

    <form
        class="modal-card"
        method="post"
    >

        <div class="modal-title">

            <div class="modal-title-icon">
                ✎
            </div>

            <div>

                <h2 id="editTitle">
                    Edit Teacher Schedule
                </h2>

                <div class="modal-card-subtitle">
                    Update the selected class schedule
                </div>

            </div>

        </div>

        <input
            type="hidden"
            name="action"
            value="edit"
        >

        <input
            type="hidden"
            name="schedule_index"
            id="editScheduleIndex"
        >
        <input type="hidden" name="csrf_token" value="<?= e($scheduleCsrfToken) ?>">

        <div class="form-grid">

            <label>
                Teacher

                <select
                    name="teacher"
                    id="editTeacher"
                    required
                >

                    <?php foreach ($teachers as $teacher): ?>

                        <option value="<?= e($teacher) ?>">
                            <?= e($teacher) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <label>
                Subject

                <select
                    name="subject"
                    id="editSubject"
                    required
                >

                    <?php foreach ($subjects as $subject): ?>

                        <option value="<?= e($subject) ?>">
                            <?= e($subject) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <label>
                Section

                <select
                    name="section"
                    id="editSection"
                    required
                >

                    <?php foreach ($sections as $section): ?>

                        <option value="<?= e($section) ?>">
                            <?= e($section) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <label>
                Day

                <select
                    name="day"
                    id="editDay"
                    required
                >

                    <?php foreach (
                        ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
                        as $day
                    ): ?>

                        <option value="<?= e($day) ?>">
                            <?= e($day) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </label>

            <label>
                Time

                <input
                    name="time"
                    id="editTime"
                    required
                    placeholder="7:00 AM - 8:00 AM"
                >

            </label>

            <label>
                Assigned Room

                <input
                    name="room"
                    id="editRoom"
                    required
                    placeholder="Lab 1"
                >

            </label>

        </div>

        <div class="modal-actions">

            <button
                class="cancel-button"
                type="button"
                onclick="closeEditModal()"
            >
                Cancel
            </button>

            <button
                class="assign-button"
                type="submit"
            >
                Update Schedule
            </button>

        </div>

    </form>

</div>

<div
    class="schedule-modal<?= $teacherActionError !== '' ? ' open' : '' ?>"
    id="teacherModal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="teacherTitle"
>
    <form class="modal-card" method="post" enctype="multipart/form-data">
        <div class="modal-title">
            <div class="modal-title-icon">👤</div>
            <div>
                <h2 id="teacherTitle">Add Teacher / Update Profile</h2>
                <div class="modal-card-subtitle">Add a faculty profile and optional photo.</div>
            </div>
        </div>
        <input type="hidden" name="action" value="save_teacher">
        <input type="hidden" name="csrf_token" value="<?= e($scheduleCsrfToken) ?>">
        <div class="form-grid">
            <label>
                Teacher name
                <input
                    name="teacher_name"
                    maxlength="150"
                    required
                    value="<?= e($postedTeacherProfile['name']) ?>"
                    placeholder="e.g. Dr. Alex Reyes"
                >
            </label>
            <label>
                Department
                <input name="teacher_department" maxlength="150" value="<?= e($postedTeacherProfile['department']) ?>" placeholder="Department">
            </label>
            <label>
                Position
                <input name="teacher_position" maxlength="100" value="<?= e($postedTeacherProfile['position']) ?>" placeholder="Faculty position">
            </label>
            <label>
                Specialization
                <input name="teacher_specialization" maxlength="200" value="<?= e($postedTeacherProfile['specialization']) ?>" placeholder="Area of expertise">
            </label>
            <label>
                Teacher photo
                <input id="teacherPhotoInput" type="file" name="teacher_photo" accept="image/jpeg,image/png,image/webp">
            </label>
            <div class="teacher-photo-preview">
                <img id="teacherPhotoPreview" alt="Selected teacher photo preview" hidden>
                <span id="teacherPhotoPreviewLabel">Select a JPG, PNG, or WebP photo to preview it.</span>
            </div>
            <div class="teacher-photo-help">Maximum file size: 3 MB. Photos are saved to this teacher’s faculty profile; leaving the photo empty keeps an existing photo unchanged.</div>
        </div>
        <div class="modal-actions">
            <button class="cancel-button" type="button" onclick="closeTeacherModal()">Cancel</button>
            <button class="assign-button" type="submit">Save Teacher</button>
        </div>
    </form>
</div>

<dialog class="schedule-details" id="scheduleDetails" aria-labelledby="detailsTitle">
    <div class="details-content">
        <div class="modal-title">
            <div class="modal-title-icon">▣</div>
            <div>
                <h2 id="detailsTitle">Schedule Details</h2>
                <div class="modal-card-subtitle">Teacher and class information</div>
            </div>
        </div>
        <div class="details-teacher">
            <div class="teacher-avatar" id="detailsAvatar">
                <img id="detailsPhoto" alt="" hidden>
                <span id="detailsInitials"></span>
            </div>
            <div>
                <strong id="detailsTeacherName"></strong>
                <div class="modal-card-subtitle" id="detailsPosition"></div>
            </div>
        </div>
        <div class="details-grid">
            <div class="details-field"><small>Department</small><strong id="detailsDepartment"></strong></div>
            <div class="details-field"><small>Specialization</small><strong id="detailsSpecialization"></strong></div>
            <div class="details-field"><small>Subject</small><strong id="detailsSubject"></strong></div>
            <div class="details-field"><small>Section</small><strong id="detailsSection"></strong></div>
            <div class="details-field"><small>Day</small><strong id="detailsDay"></strong></div>
            <div class="details-field"><small>Time</small><strong id="detailsTime"></strong></div>
            <div class="details-field"><small>Room</small><strong id="detailsRoom"></strong></div>
        </div>
        <div class="modal-actions">
            <button class="cancel-button" type="button" onclick="document.getElementById('scheduleDetails').close()">Close</button>
        </div>
    </div>
</dialog>


<!-- =========================================================
     JAVASCRIPT
========================================================== -->

<script>

function toggleSidebar() {
    document.body.classList.toggle('sidebar-hidden');
}


/* =========================================================
   ADD MODAL
========================================================= */

function openScheduleModal() {

    document
        .getElementById('scheduleModal')
        .classList.add('open');
}

function closeScheduleModal() {

    document
        .getElementById('scheduleModal')
        .classList.remove('open');
}


/* =========================================================
   EDIT MODAL
========================================================= */

function openEditModal(
    index,
    teacher,
    subject,
    section,
    day,
    time,
    room
) {

    document.getElementById('editScheduleIndex').value = index;

    document.getElementById('editTeacher').value = teacher;

    document.getElementById('editSubject').value = subject;

    document.getElementById('editSection').value = section;

    document.getElementById('editDay').value = day;

    document.getElementById('editTime').value = time;

    document.getElementById('editRoom').value = room;

    document
        .getElementById('editScheduleModal')
        .classList.add('open');
}

function closeEditModal() {

    document
        .getElementById('editScheduleModal')
        .classList.remove('open');
}

function openTeacherModal() {
    document.getElementById('teacherModal').classList.add('open');
}

function closeTeacherModal() {
    document.getElementById('teacherModal').classList.remove('open');
}

function setFormValues(formId, values) {
    const modal = document.getElementById(formId);
    const form = modal && (modal.matches('form') ? modal : modal.querySelector('form'));
    if (!form || !values) return;
    Object.keys(values).forEach(function(name) {
        const field = form.elements.namedItem(name);
        if (field && typeof values[name] === 'string') {
            field.value = values[name];
        }
    });
}

const submittedSchedule = <?= json_encode(
    $postedSchedule,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?>;
if (submittedSchedule.action === 'add') {
    setFormValues('scheduleModal', submittedSchedule);
} else if (submittedSchedule.action === 'edit') {
    setFormValues('editScheduleModal', submittedSchedule);
    document.getElementById('editScheduleIndex').value = submittedSchedule.schedule_index ?? '';
}

document
    .getElementById('teacherModal')
    .addEventListener('click', function(event) {
        if (event.target === this) closeTeacherModal();
    });

document
    .getElementById('scheduleDetails')
    .addEventListener('click', function(event) {
        const bounds = this.getBoundingClientRect();
        if (
            event.clientX < bounds.left || event.clientX > bounds.right ||
            event.clientY < bounds.top || event.clientY > bounds.bottom
        ) {
            this.close();
        }
    });

const teacherPhotoInput = document.getElementById('teacherPhotoInput');
const teacherPhotoPreview = document.getElementById('teacherPhotoPreview');
const teacherPhotoPreviewLabel = document.getElementById('teacherPhotoPreviewLabel');
let teacherPhotoPreviewUrl = '';
teacherPhotoInput.addEventListener('change', function() {
    if (teacherPhotoPreviewUrl) URL.revokeObjectURL(teacherPhotoPreviewUrl);
    teacherPhotoPreviewUrl = '';
    const file = this.files && this.files[0];
    if (!file) {
        teacherPhotoPreview.hidden = true;
        teacherPhotoPreview.removeAttribute('src');
        teacherPhotoPreviewLabel.textContent = 'Select a JPG, PNG, or WebP photo to preview it.';
        return;
    }
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        this.value = '';
        teacherPhotoPreview.hidden = true;
        teacherPhotoPreviewLabel.textContent = 'Choose a JPG, PNG, or WebP image.';
        return;
    }
    teacherPhotoPreviewUrl = URL.createObjectURL(file);
    teacherPhotoPreview.src = teacherPhotoPreviewUrl;
    teacherPhotoPreview.hidden = false;
    teacherPhotoPreviewLabel.textContent = file.name;
});


/* =========================================================
   CLOSE MODALS WHEN CLICKING OUTSIDE
========================================================= */

document
    .getElementById('scheduleModal')
    .addEventListener('click', function(event) {

        if (event.target === this) {
            closeScheduleModal();
        }

    });


document
    .getElementById('editScheduleModal')
    .addEventListener('click', function(event) {

        if (event.target === this) {
            closeEditModal();
        }

    });


/* =========================================================
   TEACHER SCHEDULE DETAILS
========================================================= */

function viewTeacher(
    teacher,
    subject,
    section,
    day,
    time,
    room,
    department,
    position,
    specialization,
    photo
) {
    const values = {
        detailsTeacherName: teacher,
        detailsPosition: position || 'Faculty Member',
        detailsDepartment: department || 'Not provided',
        detailsSpecialization: specialization || 'Not provided',
        detailsSubject: subject,
        detailsSection: section,
        detailsDay: day,
        detailsTime: time,
        detailsRoom: room
    };
    Object.keys(values).forEach(function(id) {
        document.getElementById(id).textContent = values[id];
    });
    document.getElementById('detailsInitials').textContent = (teacher || '')
        .trim().split(/\s+/).slice(-2).map(function(part) { return part.charAt(0); }).join('').toUpperCase();
    const photoElement = document.getElementById('detailsPhoto');
    photoElement.onerror = function() {
        this.hidden = true;
        document.getElementById('detailsInitials').hidden = false;
    };
    if (photo) {
        photoElement.src = photo;
        photoElement.hidden = false;
        document.getElementById('detailsInitials').hidden = true;
    } else {
        photoElement.removeAttribute('src');
        photoElement.hidden = true;
        document.getElementById('detailsInitials').hidden = false;
    }
    document.getElementById('scheduleDetails').showModal();
}


/* =========================================================
   ESC KEY CLOSE MODAL
========================================================= */

document.addEventListener('keydown', function(event) {

    if (event.key === 'Escape') {

        closeScheduleModal();

        closeEditModal();

        closeTeacherModal();

    }

});

</script>

</body>

</html>