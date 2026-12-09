<?php
session_start();
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'teacher') { header('Location: index.php'); exit; }
if (isset($_POST['logout'])) { session_unset(); session_destroy(); header('Location: index.php'); exit; }

$connection = @new mysqli('localhost', 'root', '', 'osms');
if ($connection->connect_error) { die('Database connection failed. Please start MySQL.'); }
$connection->set_charset('utf8mb4');
$connection->query("CREATE TABLE IF NOT EXISTS class_subjects (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    class_id INT UNSIGNED NOT NULL,
    subject_name VARCHAR(120) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_class_subject (class_id, subject_name),
    CONSTRAINT subjects_class_fk FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE
) ENGINE=InnoDB");
$connection->query("CREATE TABLE IF NOT EXISTS subject_marks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    subject_id INT UNSIGNED NOT NULL,
    marks DECIMAL(5,2) NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_student_subject (student_id, subject_id),
    CONSTRAINT subject_marks_student_fk FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT subject_marks_subject_fk FOREIGN KEY (subject_id) REFERENCES class_subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB");
$connection->query("CREATE TABLE IF NOT EXISTS student_conduct (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    conduct_marks DECIMAL(5,2) DEFAULT NULL,
    mistake TEXT DEFAULT NULL,
    updated_by INT UNSIGNED NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_student_conduct (student_id),
    CONSTRAINT conduct_student_fk FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    CONSTRAINT conduct_dos_fk FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB");

if (!isset($_SESSION['teacher_csrf'])) { $_SESSION['teacher_csrf'] = bin2hex(random_bytes(32)); }
$teacherId = (int) $_SESSION['user_id'];
$classId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$classId) { header('Location: teacher_classes.php'); exit; }

$classStatement = $connection->prepare('SELECT id, class_name FROM classes WHERE id = ? AND teacher_id = ? LIMIT 1');
$classStatement->bind_param('ii', $classId, $teacherId);
$classStatement->execute();
$class = $classStatement->get_result()->fetch_assoc();
if (!$class) { http_response_code(404); die('Class not found.'); }

$studentNumberColumn = $connection->query("SHOW COLUMNS FROM students LIKE 'student_number'");
if ($studentNumberColumn && $studentNumberColumn->num_rows === 0) {
    $connection->query("ALTER TABLE students ADD COLUMN student_number INT UNSIGNED DEFAULT NULL AFTER class_id, ADD COLUMN student_code VARCHAR(140) DEFAULT NULL AFTER student_number");
}
$studentNumberIndex = $connection->query("SHOW INDEX FROM students WHERE Key_name = 'unique_class_student_number'");
if ($studentNumberIndex && $studentNumberIndex->num_rows === 0) {
    $connection->query("ALTER TABLE students ADD UNIQUE KEY unique_class_student_number (class_id, student_number)");
}
$studentPrefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $class['class_name']));
if ($studentPrefix === '') { $studentPrefix = 'CLASS'; }
$maximumStatement = $connection->prepare('SELECT COALESCE(MAX(student_number), 0) AS maximum_number FROM students WHERE class_id = ?');
$maximumStatement->bind_param('i', $classId); $maximumStatement->execute();
$nextExistingNumber = (int)$maximumStatement->get_result()->fetch_assoc()['maximum_number'] + 1;
$missingStatement = $connection->prepare('SELECT id FROM students WHERE class_id = ? AND (student_number IS NULL OR student_code IS NULL) ORDER BY created_at, id');
$missingStatement->bind_param('i', $classId); $missingStatement->execute(); $missingStudents = $missingStatement->get_result();
$assignCode = $connection->prepare('UPDATE students SET student_number = ?, student_code = ? WHERE id = ?');
while ($missingStudent = $missingStudents->fetch_assoc()) {
    $generatedCode = $studentPrefix . str_pad((string)$nextExistingNumber, 3, '0', STR_PAD_LEFT);
    $missingId = (int)$missingStudent['id'];
    $assignCode->bind_param('isi', $nextExistingNumber, $generatedCode, $missingId);
    $assignCode->execute();
    $nextExistingNumber++;
}

$message = isset($_GET['created']) ? 'Class created successfully.' : '';
$messageType = $message ? 'success' : '';

function validToken() {
    return isset($_POST['csrf_token']) && hash_equals($_SESSION['teacher_csrf'], $_POST['csrf_token']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_student'])) {
    $firstName = trim(isset($_POST['first_name']) ? $_POST['first_name'] : '');
    $lastName = trim(isset($_POST['last_name']) ? $_POST['last_name'] : '');
    if (!validToken()) { $message = 'The request expired. Please try again.'; $messageType = 'error'; }
    elseif ($firstName === '' || $lastName === '') { $message = 'Enter the student first and last name.'; $messageType = 'error'; }
    else {
        $connection->begin_transaction();
        $numberStatement = $connection->prepare('SELECT COALESCE(MAX(student_number), 0) + 1 AS next_number FROM students WHERE class_id = ? FOR UPDATE');
        $numberStatement->bind_param('i', $classId); $numberStatement->execute();
        $studentNumber = (int)$numberStatement->get_result()->fetch_assoc()['next_number'];
        $studentCode = $studentPrefix . str_pad((string)$studentNumber, 3, '0', STR_PAD_LEFT);
        $insert = $connection->prepare('INSERT INTO students (class_id, student_number, student_code, first_name, last_name) VALUES (?, ?, ?, ?, ?)');
        $insert->bind_param('iisss', $classId, $studentNumber, $studentCode, $firstName, $lastName);
        if ($insert->execute()) { $connection->commit(); header('Location: teacher_class.php?id=' . $classId . '&student_added=1'); exit; }
        $connection->rollback();
        $message = 'Could not add the student.'; $messageType = 'error';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_subject'])) {
    $subjectName = trim(isset($_POST['subject_name']) ? $_POST['subject_name'] : '');
    if (!validToken()) { $message = 'The request expired. Please try again.'; $messageType = 'error'; }
    elseif ($subjectName === '') { $message = 'Enter a subject name.'; $messageType = 'error'; }
    else {
        $insert = $connection->prepare('INSERT INTO class_subjects (class_id, subject_name) VALUES (?, ?)');
        $insert->bind_param('is', $classId, $subjectName);
        if ($insert->execute()) { header('Location: teacher_class.php?id=' . $classId . '&subject_added=1'); exit; }
        $message = $insert->errno === 1062 ? 'This subject already exists in the class.' : 'Could not add the subject.';
        $messageType = 'error';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_mark'])) {
    $autoSave = isset($_POST['autosave']);
    $studentId = filter_var(isset($_POST['student_id']) ? $_POST['student_id'] : null, FILTER_VALIDATE_INT);
    $subjectId = filter_var(isset($_POST['subject_id']) ? $_POST['subject_id'] : null, FILTER_VALIDATE_INT);
    $marksInput = isset($_POST['marks']) ? trim($_POST['marks']) : '';
    if (!validToken()) { $message = 'The request expired. Please try again.'; $messageType = 'error'; }
    elseif (!$studentId || !$subjectId || $marksInput === '' || !is_numeric($marksInput)) { $message = 'Enter valid marks.'; $messageType = 'error'; }
    elseif ((float)$marksInput < 0 || (float)$marksInput > 100) { $message = 'Marks must be between 0 and 100.'; $messageType = 'error'; }
    else {
        $ownership = $connection->prepare('SELECT s.id FROM students s JOIN class_subjects cs ON cs.class_id = s.class_id JOIN classes c ON c.id = s.class_id WHERE s.id = ? AND cs.id = ? AND c.id = ? AND c.teacher_id = ? LIMIT 1');
        $ownership->bind_param('iiii', $studentId, $subjectId, $classId, $teacherId);
        $ownership->execute();
        if ($ownership->get_result()->num_rows === 0) { $message = 'Invalid student or subject.'; $messageType = 'error'; }
        else {
            $marksValue = (float)$marksInput;
            $save = $connection->prepare('INSERT INTO subject_marks (student_id, subject_id, marks) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE marks = VALUES(marks)');
            $save->bind_param('iid', $studentId, $subjectId, $marksValue);
            if ($save->execute()) {
                if ($autoSave) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'message' => 'Saved']);
                    exit;
                }
                header('Location: teacher_class.php?id=' . $classId . '&mark_saved=1'); exit;
            }
            $message = 'Could not save the marks.'; $messageType = 'error';
        }
    }
    if ($autoSave) {
        header('Content-Type: application/json');
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    }
}

if (isset($_GET['student_added'])) { $message = 'Student added successfully.'; $messageType = 'success'; }
if (isset($_GET['subject_added'])) { $message = 'Subject added to the class.'; $messageType = 'success'; }
if (isset($_GET['mark_saved'])) { $message = 'Student marks saved.'; $messageType = 'success'; }

$studentsStatement = $connection->prepare('SELECT s.id, s.student_code, s.first_name, s.last_name, sc.conduct_marks, sc.mistake FROM students s LEFT JOIN student_conduct sc ON sc.student_id = s.id WHERE s.class_id = ? ORDER BY s.first_name, s.last_name');
$studentsStatement->bind_param('i', $classId); $studentsStatement->execute();
$studentsResult = $studentsStatement->get_result(); $students = [];
while ($row = $studentsResult->fetch_assoc()) { $students[] = $row; }

$subjectsStatement = $connection->prepare('SELECT id, subject_name FROM class_subjects WHERE class_id = ? ORDER BY subject_name');
$subjectsStatement->bind_param('i', $classId); $subjectsStatement->execute();
$subjectsResult = $subjectsStatement->get_result(); $subjects = [];
while ($row = $subjectsResult->fetch_assoc()) { $subjects[] = $row; }

$marks = [];
$marksStatement = $connection->prepare('SELECT sm.student_id, sm.subject_id, sm.marks FROM subject_marks sm JOIN students s ON s.id = sm.student_id WHERE s.class_id = ?');
$marksStatement->bind_param('i', $classId); $marksStatement->execute();
$marksResult = $marksStatement->get_result();
while ($row = $marksResult->fetch_assoc()) { $marks[$row['student_id']][$row['subject_id']] = $row['marks']; }
$subjectCount = count($subjects);
foreach ($students as &$student) {
    $totalMarks = 0;
    foreach ($subjects as $subject) {
        $totalMarks += isset($marks[$student['id']][$subject['id']]) ? (float)$marks[$student['id']][$subject['id']] : 0;
    }
    $student['total_marks'] = $totalMarks;
    $student['percentage'] = $subjectCount > 0 ? ($totalMarks / ($subjectCount * 100)) * 100 : 0;
}
unset($student);
usort($students, function ($a, $b) {
    if ($a['percentage'] == $b['percentage']) {
        return strcasecmp($a['first_name'] . ' ' . $a['last_name'], $b['first_name'] . ' ' . $b['last_name']);
    }
    return $a['percentage'] < $b['percentage'] ? 1 : -1;
});
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo htmlspecialchars($class['class_name']); ?> | OSMS</title><style>
*{box-sizing:border-box}body{margin:0;font-family:Arial,sans-serif;background:#f4f8f8;color:#183044}.shell{display:grid;grid-template-columns:240px minmax(0,1fr);min-height:100vh}.side{padding:28px 20px;background:#0d233f;color:#fff}.brand{font-size:24px;font-weight:800}.brand small{display:block;color:#4dd0c8;font-size:9px;letter-spacing:2px;margin-top:5px}.nav{margin-top:42px}.nav a{display:block;padding:13px 14px;margin:7px 0;border-radius:10px;color:#b9c9d5;text-decoration:none}.nav a.active{background:#176b87;color:#fff}.main{min-width:0;padding:32px}.top{display:flex;align-items:center;justify-content:space-between}.back{display:inline-block;margin-bottom:11px;color:#176b87;font-size:13px;font-weight:700;text-decoration:none}.top h1{margin:0;font-size:27px}.top p{margin:7px 0 0;color:#73828e}.logout{padding:10px 14px;border:1px solid #d8e2e3;border-radius:9px;background:#fff;color:#234;cursor:pointer}.stats{display:grid;grid-template-columns:repeat(2,190px);gap:14px;margin-top:26px}.stat{padding:19px;border:1px solid #e0e8e8;border-radius:14px;background:#fff}.stat span{color:#71828e;font-size:12px}.stat strong{display:block;margin-top:7px;font-size:27px}.forms{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;margin-top:20px}.form-card{padding:21px;border:1px solid #e0e8e8;border-radius:15px;background:#fff}.form-card h2{margin:0 0 5px;font-size:18px}.form-card p{margin:0 0 15px;color:#778792;font-size:12px}.form-row{display:flex;gap:9px}.form-row input{flex:1}.form-row button{padding:0 17px;border:0;border-radius:9px;color:#fff;background:#176b87;font-weight:700;cursor:pointer}input{height:45px;padding:0 12px;border:1.5px solid #b8c8ce;border-radius:9px;outline:none}input:focus{border-color:#168d91;box-shadow:0 0 0 3px rgba(22,141,145,.12)}.panel{margin-top:20px;overflow:hidden;border:1px solid #e0e8e8;border-radius:16px;background:#fff}.panel-head{padding:20px 22px;border-bottom:1px solid #e8eeee}.panel-head h2{margin:0;font-size:18px}.panel-head p{margin:6px 0 0;color:#7c8b95;font-size:12px}.table-wrap{overflow-x:auto}table{width:100%;min-width:650px;border-collapse:collapse}th,td{padding:8px 12px;border:1px solid #e7eded;text-align:center;font-size:13px}th{color:#fff;background:#176b87;font-size:12px}th:first-child,td:first-child{position:sticky;left:0;text-align:left}th:first-child{z-index:2;background:#0d546e}td:first-child{z-index:1;background:#fff}.student-name{min-width:180px;font-weight:700}.mark-cell{min-width:130px;white-space:nowrap}.mark-input{width:78px;height:32px;padding:0 7px;text-align:center;font-weight:700}.mark-input.saving{border-color:#d59b26;background:#fff9e9}.mark-input.saved{border-color:#16835c;background:#edfaf5}.mark-input.error{border-color:#bd3c4c;background:#fff0f2}.save-state{display:inline-block;margin-left:5px;color:#16835c;font-size:10px}.notice{margin-top:18px;padding:12px 14px;border-radius:9px;font-size:13px}.notice.success{color:#126b4c;background:#e4f7ef}.notice.error{color:#a33340;background:#fff0f2}.empty{padding:48px 20px;color:#7c8c96;text-align:center}@media(max-width:800px){.forms{grid-template-columns:1fr}}@media(max-width:700px){.shell{grid-template-columns:1fr}.side{padding:20px}.nav{display:flex;margin-top:18px}.nav a{margin-right:6px}.main{padding:22px}.top h1{font-size:22px}.stats{grid-template-columns:1fr 1fr}.form-row{align-items:stretch;flex-direction:column}.form-row button{height:44px}}
.summary-cell{min-width:105px;font-weight:700}.rank-cell{min-width:70px;font-weight:800}.student-name small{display:block;margin-top:3px;color:#6d8793;font-size:10px;letter-spacing:.5px}.conduct-cell{min-width:135px;font-weight:800;color:#8a5c00;background:#fff9e9}.conduct-cell small{display:block;max-width:170px;margin-top:3px;color:#8a7760;font-size:9px;font-weight:400;white-space:normal}.low-score td{color:#a42938;background:#fff0f2}.low-score td:first-child{background:#fff0f2}.low-score .student-name small{color:#a75b64}.low-score .mark-input{border-color:#e1aab1;background:#fff8f8}.low-score .conduct-cell{background:#fff0f2}.percent-value{font-weight:800}
</style></head><body><div class="shell"><aside class="side"><div class="brand">OSMS<small>TEACHER PORTAL</small></div><nav class="nav"><a href="teacher_dashboard.php">Dashboard</a><a class="active" href="teacher_classes.php">My Classes</a></nav></aside><main class="main"><header class="top"><div><a class="back" href="teacher_classes.php">&larr; Back to classes</a><h1><?php echo htmlspecialchars($class['class_name']); ?></h1></div></header>
<?php if($message!==''):?><div class="notice <?php echo $messageType;?>"><?php echo htmlspecialchars($message);?></div><?php endif;?>
<section class="forms"><div class="form-card"><h2>Add Student</h2><p>First and last names only.</p><form method="post"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['teacher_csrf']);?>"><div class="form-row"><input name="first_name" placeholder="First name" maxlength="80" required><input name="last_name" placeholder="Last name" maxlength="80" required><button name="add_student">Add new</button></div></form></div><div class="form-card"><h2>Add Subject</h2><p>The subject will apply to the full class.</p><form method="post"><input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['teacher_csrf']);?>"><div class="form-row"><input name="subject_name" placeholder="Subject name" maxlength="120" required><button name="add_subject">Add subject</button></div></form></div></section>
<section class="panel"><div class="panel-head"><h2>Student Marks</h2><p>Enter a mark, then leave the input to save automatically. DOS conduct marks are read-only.</p></div><?php if(count($students)===0):?><div class="empty">Add students before entering marks.</div><?php elseif(count($subjects)===0):?><div class="table-wrap"><table><thead><tr><th>Student Name</th><th>Student ID</th></tr></thead><tbody><?php foreach($students as $student):?><tr><td class="student-name"><?php echo htmlspecialchars($student['first_name'].' '.$student['last_name']);?></td><td><strong><?php echo htmlspecialchars($student['student_code']);?></strong></td></tr><?php endforeach;?></tbody></table></div><div class="empty">Add a subject for this class to begin entering marks.</div><?php else:?><div class="table-wrap"><table><thead><tr><th>Student Name / ID</th><?php foreach($subjects as $subject):?><th><?php echo htmlspecialchars($subject['subject_name']);?></th><?php endforeach;?><th>Conduct Mark</th><th>Total Marks</th><th>Marks %</th><th>Rank</th></tr></thead><tbody id="marksBody"><?php foreach($students as $studentIndex=>$student):?><tr class="student-row <?php echo $student['percentage']<50?'low-score':'';?>"><td class="student-name"><?php echo htmlspecialchars($student['first_name'].' '.$student['last_name']);?><small><?php echo htmlspecialchars($student['student_code']);?></small></td><?php foreach($subjects as $subject):$current=isset($marks[$student['id']][$subject['id']])?$marks[$student['id']][$subject['id']]:'';?><td class="mark-cell"><input class="mark-input" type="number" min="0" max="100" step="0.01" value="<?php echo htmlspecialchars($current);?>" placeholder="0-100" data-student="<?php echo (int)$student['id'];?>" data-subject="<?php echo (int)$subject['id'];?>" data-original="<?php echo htmlspecialchars($current);?>"><span class="save-state"></span></td><?php endforeach;?><td class="conduct-cell"><?php echo $student['conduct_marks']!==null?rtrim(rtrim(number_format((float)$student['conduct_marks'],2),'0'),'.').'/100':'&mdash;';?><?php if(!empty($student['mistake'])):?><small><?php echo htmlspecialchars($student['mistake']);?></small><?php endif;?></td><td class="summary-cell total-value"><?php echo rtrim(rtrim(number_format($student['total_marks'],2),'0'),'.');?></td><td class="summary-cell percent-value"><?php echo number_format($student['percentage'],1);?>%</td><td class="rank-cell"><?php echo $studentIndex+1;?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
</main></div><script>
const csrfToken = <?php echo json_encode($_SESSION['teacher_csrf']); ?>;
function recalculateRankings() {
    const body = document.getElementById('marksBody');
    if (!body) return;
    const rows = Array.from(body.querySelectorAll('.student-row'));
    rows.forEach((row) => {
        const inputs = Array.from(row.querySelectorAll('.mark-input'));
        const total = inputs.reduce((sum, field) => sum + (parseFloat(field.value) || 0), 0);
        const percentage = inputs.length ? total / (inputs.length * 100) * 100 : 0;
        row.dataset.percentage = percentage;
        row.querySelector('.total-value').textContent = Number.isInteger(total) ? total : total.toFixed(2).replace(/0+$/, '').replace(/\.$/, '');
        row.querySelector('.percent-value').textContent = percentage.toFixed(1) + '%';
        row.classList.toggle('low-score', percentage < 50);
    });
    rows.sort((a, b) => parseFloat(b.dataset.percentage) - parseFloat(a.dataset.percentage) || a.querySelector('.student-name').textContent.localeCompare(b.querySelector('.student-name').textContent));
    rows.forEach((row, index) => { row.querySelector('.rank-cell').textContent = index + 1; body.appendChild(row); });
}
document.querySelectorAll('.mark-input').forEach((input) => {
    input.addEventListener('blur', async () => {
        if (input.value === input.dataset.original) return;
        const state = input.parentElement.querySelector('.save-state');
        input.classList.remove('saved', 'error');
        input.classList.add('saving');
        state.textContent = 'Saving...';
        const data = new FormData();
        data.append('csrf_token', csrfToken);
        data.append('student_id', input.dataset.student);
        data.append('subject_id', input.dataset.subject);
        data.append('marks', input.value);
        data.append('save_mark', '1');
        data.append('autosave', '1');
        try {
            const response = await fetch(window.location.href, { method: 'POST', body: data });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Could not save');
            input.dataset.original = input.value;
            input.classList.remove('saving');
            input.classList.add('saved');
            state.textContent = 'Saved';
            recalculateRankings();
        } catch (error) {
            input.classList.remove('saving');
            input.classList.add('error');
            state.textContent = error.message;
        }
    });
});
</script></body></html>
