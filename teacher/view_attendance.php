<?php
/**
 * Teacher Subject Attendance Summaries & Student Breakdown
 * College Attendance Management System
 */

$page_title = "Subject Attendance Summary";
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

require_role('teacher');
$user = current_user();
$teacher_id = $user['id'];

// Fetch teacher's assigned subjects
$stmt = $pdo->prepare("
    SELECT s.id, s.subject_code, s.subject_name, d.code AS dept_code,
           sem.id AS semester_id, sem.name AS sem_name, sem.code AS sem_code
    FROM subjects s
    JOIN subject_teacher st ON s.id = st.subject_id
    JOIN departments d ON s.department_id = d.id
    JOIN semesters sem ON s.semester_id = sem.id
    WHERE st.teacher_id = :teach
    ORDER BY s.subject_code ASC
");
$stmt->execute([':teach' => $teacher_id]);
$assigned_subjects = $stmt->fetchAll();

$selected_subject_id = (int)($_GET['subject_id'] ?? ($assigned_subjects[0]['id'] ?? 0));
$selected_semester_id = (int)($_GET['semester_id'] ?? 0);
$attendance_date = clean_input($_GET['attendance_date'] ?? '');
$from_date = clean_input($_GET['from_date'] ?? '');
$to_date   = clean_input($_GET['to_date'] ?? '');

$assigned_subject_ids = array_map('intval', array_column($assigned_subjects, 'id'));
if (!in_array($selected_subject_id, $assigned_subject_ids, true)) {
    $selected_subject_id = 0;
}

$assigned_semesters = [];
foreach ($assigned_subjects as $subject) {
    $assigned_semesters[(int)$subject['semester_id']] = [
        'id' => (int)$subject['semester_id'],
        'name' => $subject['sem_name'],
        'code' => $subject['sem_code'],
    ];
}
$print_semester = 'All Assigned Semesters';
if (isset($assigned_semesters[$selected_semester_id])) {
    $print_semester = $assigned_semesters[$selected_semester_id]['name'] . ' (' . $assigned_semesters[$selected_semester_id]['code'] . ')';
}
$print_date_filter = $attendance_date !== ''
    ? format_date($attendance_date)
    : (($from_date !== '' || $to_date !== '')
        ? ($from_date !== '' ? format_date($from_date) : 'Any date') . ' to ' . ($to_date !== '' ? format_date($to_date) : 'Any date')
        : 'All dates');

$student_summaries = [];
$total_classes_conducted = 0;
$current_subject = null;

if ($selected_subject_id > 0) {
    // Subject Info
    $stmt = $pdo->prepare("
        SELECT s.*, d.name AS dept_name, sem.name AS sem_name
        FROM subjects s
        JOIN subject_teacher st ON st.subject_id = s.id
        JOIN departments d ON s.department_id = d.id
        JOIN semesters sem ON s.semester_id = sem.id
        WHERE s.id = :id AND st.teacher_id = :teacher_id
    ");
    $stmt->execute([':id' => $selected_subject_id, ':teacher_id' => $teacher_id]);
    $current_subject = $stmt->fetch();

    // Query Conditions
    $where = ["a.subject_id = :subj"];
    $params = [':subj' => $selected_subject_id];

    if ($selected_semester_id > 0) {
        $where[] = "a.subject_id IN (SELECT id FROM subjects WHERE semester_id = :semester_id)";
        $params[':semester_id'] = $selected_semester_id;
    }
    if ($attendance_date !== '') {
        $where[] = "a.attendance_date = :attendance_date";
        $params[':attendance_date'] = $attendance_date;
    }
    if ($attendance_date === '' && !empty($from_date)) {
        $where[] = "a.attendance_date >= :from_date";
        $params[':from_date'] = $from_date;
    }
    if ($attendance_date === '' && !empty($to_date)) {
        $where[] = "a.attendance_date <= :to_date";
        $params[':to_date'] = $to_date;
    }
    $where_clause = implode(" AND ", $where);

    // Total distinct class sessions
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT attendance_date, time_slot) 
        FROM attendance a
        WHERE {$where_clause}
    ");
    $stmt->execute($params);
    $total_classes_conducted = (int)$stmt->fetchColumn();

    // Enrolled Students with Attendance Breakdown
    $stmt = $pdo->prepare("
        SELECT 
            u.id AS student_id,
            u.roll_no,
            u.full_name,
            u.email,
            COUNT(a.id) AS total_marked,
            SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
            SUM(CASE WHEN a.status = 'Late' THEN 1 ELSE 0 END) AS late_count,
            SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) AS absent_count
        FROM users u
        JOIN subject_student ss ON u.id = ss.student_id
        LEFT JOIN attendance a ON u.id = a.student_id AND {$where_clause}
        WHERE ss.subject_id = :subj_id AND u.role = 'student'
        GROUP BY u.id, u.roll_no, u.full_name, u.email
        ORDER BY u.roll_no ASC
    ");
    // Merge params with subject_id for enrolled list
    $enrolled_params = array_merge($params, [':subj_id' => $selected_subject_id]);
    $stmt->execute($enrolled_params);
    $student_summaries = $stmt->fetchAll();
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid px-0">
    <div class="print-only mb-3">
        <h3>Subject Attendance Summary</h3>
        <p><strong>Subject:</strong> <?= e($current_subject ? $current_subject['subject_code'] . ' - ' . $current_subject['subject_name'] : 'None selected') ?>
            &nbsp; <strong>Semester:</strong> <?= e($print_semester) ?>
            &nbsp; <strong>Date:</strong> <?= e($print_date_filter) ?></p>
    </div>
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3 no-print">
        <div>
            <h3 class="fw-bold text-slate-900 mb-1">Subject Attendance Summary</h3>
            <p class="text-muted mb-0">Monitor student attendance rates, cumulative percentages, and threshold shortages.</p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#attendanceActionModal">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export Subject CSV
            </button>
            <button type="button" class="btn btn-outline-dark" data-bs-toggle="modal" data-bs-target="#attendanceActionModal">
                <i class="bi bi-printer me-1"></i> Print Summary
            </button>
        </div>
    </div>

    <div class="modal fade no-print" id="attendanceActionModal" tabindex="-1" aria-labelledby="attendanceActionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="attendanceActionModalLabel">Filter Subject Attendance</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="view_attendance.php" method="GET">
                    <div class="modal-body">
                        <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label fw-semibold small">Choose Semester:</label>
                    <select name="semester_id" class="form-select">
                        <option value="">All Assigned Semesters</option>
                        <?php foreach ($assigned_semesters as $semester): ?>
                            <option value="<?= $semester['id'] ?>" <?= $semester['id'] === $selected_semester_id ? 'selected' : '' ?>>
                                <?= e($semester['name']) ?> (<?= e($semester['code']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label fw-semibold small">Choose Subject:</label>
                    <select name="subject_id" class="form-select" required>
                        <?php foreach ($assigned_subjects as $s): ?>
                            <option value="<?= $s['id'] ?>" <?= (int)$s['id'] === $selected_subject_id ? 'selected' : '' ?>>
                                <?= e($s['subject_code']) ?> - <?= e($s['subject_name']) ?> (<?= e($s['dept_code']) ?>, <?= e($s['sem_name']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold small">Specific Day (Optional)</label>
                    <input type="date" name="attendance_date" class="form-control" value="<?= e($attendance_date) ?>">
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold small">From Date (Optional)</label>
                    <input type="date" name="from_date" class="form-control" value="<?= e($from_date) ?>">
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-semibold small">To Date (Optional)</label>
                    <input type="date" name="to_date" class="form-control" value="<?= e($to_date) ?>">
                </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <a href="view_attendance.php" class="btn btn-light border me-auto">Reset Filters</a>
                        <button type="submit" class="btn btn-primary" formaction="view_attendance.php">Apply Filters</button>
                        <button type="submit" class="btn btn-outline-dark" formaction="view_attendance.php" name="print" value="1">
                            <i class="bi bi-printer me-1"></i> Apply &amp; Print
                        </button>
                        <button type="submit" class="btn btn-outline-success" formaction="<?= BASE_URL ?>admin/export.php" name="format" value="csv">
                            <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php if ($current_subject): ?>
        <!-- Quick Stats Banner -->
        <div class="row g-3 mb-4">
            <div class="col-sm-4">
                <div class="card p-3 bg-light border shadow-sm text-center">
                    <span class="text-muted small fw-semibold">Total Classes Conducted</span>
                    <h3 class="fw-bold my-1 text-slate-800"><?= $total_classes_conducted ?></h3>
                    <span class="text-muted small">Recorded sessions</span>
                </div>
            </div>
            <div class="col-sm-4">
                <div class="card p-3 bg-primary-subtle border-0 shadow-sm text-center">
                    <span class="text-primary small fw-semibold">Enrolled Students</span>
                    <h3 class="fw-bold my-1 text-primary"><?= count($student_summaries) ?></h3>
                    <span class="text-muted small">In class roster</span>
                </div>
            </div>
            <div class="col-sm-4">
                <div class="card p-3 bg-success-subtle border-0 shadow-sm text-center">
                    <span class="text-success small fw-semibold">Attendance Threshold</span>
                    <h3 class="fw-bold my-1 text-success"><?= ATTENDANCE_THRESHOLD ?>%</h3>
                    <span class="text-muted small">Minimum requirement</span>
                </div>
            </div>
        </div>

        <!-- Student Roster Attendance Breakdown Table -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-bold text-slate-800">
                    <i class="bi bi-mortarboard-fill text-primary me-2"></i>
                    <?= e($current_subject['subject_code']) ?> - <?= e($current_subject['subject_name']) ?> (Student Performance)
                </span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Roll No</th>
                                <th>Student Name</th>
                                <th>Email</th>
                                <th>Classes</th>
                                <th>Present</th>
                                <th>Late</th>
                                <th>Absent</th>
                                <th>Attendance Rate</th>
                                <th>Eligibility Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($student_summaries)): ?>
                                <tr>
                                    <td colspan="9" class="text-center py-4 text-muted">No students enrolled in this subject.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($student_summaries as $sm): 
                                    $t_classes = (int)$sm['total_marked'];
                                    $p_count   = (int)$sm['present_count'];
                                    $l_count   = (int)$sm['late_count'];
                                    $a_count   = (int)$sm['absent_count'];
                                    $pct = calculate_attendance_percentage($p_count, $l_count, $t_classes);
                                ?>
                                    <tr>
                                        <td><span class="badge bg-light text-dark border fw-semibold"><?= e($sm['roll_no']) ?></span></td>
                                        <td><strong><?= e($sm['full_name']) ?></strong></td>
                                        <td><small class="text-muted"><?= e($sm['email']) ?></small></td>
                                        <td><?= $t_classes ?></td>
                                        <td><span class="text-success fw-bold"><?= $p_count ?></span></td>
                                        <td><span class="text-late fw-bold"><?= $l_count ?></span></td>
                                        <td><span class="text-danger fw-bold"><?= $a_count ?></span></td>
                                        <td>
                                            <?php if ($t_classes > 0): ?>
                                                <?= get_percentage_badge($pct) ?>
                                            <?php else: ?>
                                                <span class="badge bg-light text-muted border">No logs</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($t_classes === 0): ?>
                                                <span class="badge bg-light text-muted border">Pending</span>
                                            <?php elseif ($pct >= ATTENDANCE_THRESHOLD): ?>
                                                <span class="badge bg-success-subtle text-success"><i class="bi bi-check-circle me-1"></i>Good Standing</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger text-white"><i class="bi bi-exclamation-triangle-fill me-1"></i>Attendance Shortage</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php if (($_GET['print'] ?? '') === '1'): ?>
    <script>
        window.addEventListener('load', function () {
            const url = new URL(window.location.href);
            url.searchParams.delete('print');
            window.history.replaceState(null, '', url.pathname + url.search + url.hash);
            window.print();
        });
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
